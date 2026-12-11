<?php

namespace App\Jobs;

use App\Models\Conversion;
use App\Models\ConversionFailure;
use App\Poker\ChunkedConversion;
use App\Poker\ConverterOptions;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Converts a big upload in the background, a slice at a time, while the user watches a progress page.
 * The upload sits on the local disk (Conversion::$source_path) until this has run.
 */
class ProcessConversion implements ShouldQueue
{
    use Queueable;

    /** One go only: a half-converted file is not something to retry blindly. The page offers a new upload. */
    public int $tries = 1;

    /** Must stay below the queue's retry_after (config/queue.php), or a slow run would be started twice. */
    public int $timeout = 900;

    public bool $failOnTimeout = true;

    /** @param  array<string, mixed>  $options  the overrides ConverterOptions::fromConfig() takes */
    public function __construct(public int $conversionId, public array $options = []) {}

    public function handle(): void
    {
        $conversion = Conversion::find($this->conversionId);

        if (! $conversion || ! $conversion->isProcessing()) {
            return;
        }

        // Only one worker may have it, even if the job gets delivered twice.
        $claimed = Conversion::whereKey($conversion->id)->whereNull('started_at')->update(['started_at' => now()]);
        if (! $claimed) {
            return;
        }

        $disk = Storage::disk('local');
        $sourcePath = (string) $conversion->source_path;

        if ($sourcePath === '' || ! $disk->exists($sourcePath)) {
            $this->fail($conversion, 'exception', 'That upload is no longer available. Please upload the file again.', 'Source file missing: '.$sourcePath);

            return;
        }

        $outputPath = 'conversions/'.$conversion->user_id.'/'.Str::uuid()->toString().'.txt';
        $disk->makeDirectory(dirname($outputPath));

        $source = fopen($disk->path($sourcePath), 'rb');
        $output = fopen($disk->path($outputPath), 'wb');

        try {
            $plan = $conversion->user->currentPlan();
            $lastPercent = -1;

            $result = (new ChunkedConversion(ConverterOptions::fromConfig($this->options)))->run(
                $source,
                $output,
                (int) $conversion->input_bytes,
                // The stakes gate: stop as soon as a slice goes above the package, nothing more is converted.
                gate: fn (?float $bigBlind) => $plan === null || $bigBlind === null || $plan->coversBigBlind($bigBlind),
                onProgress: function (int $percent) use ($conversion, &$lastPercent) {
                    if ($percent !== $lastPercent) {
                        $lastPercent = $percent;
                        $conversion->forceFill(['progress' => $percent])->save();
                    }
                },
            );

            fclose($output);
            $output = null;

            if ($result->stopped) {
                $disk->delete($outputPath);
                $this->fail($conversion, 'stakes_cap',
                    "This file contains {$result->maxStakeLevel} hands but your package covers up to {$plan->stakes_cap}. Upgrade your package to convert it.",
                    "File stake level {$result->maxStakeLevel}, package cap {$plan->stakes_cap}, stopped after {$result->handCount} hand(s).",
                    $result->maxBigBlind);

                return;
            }

            if ($result->handCount === 0) {
                $disk->delete($outputPath);
                $excluded = $result->excludedBombPots + $result->excludedSplashPots;
                $this->fail($conversion, 'no_hands', $excluded > 0
                    ? 'Every hand in that file was a bomb pot or splash pot and you chose to exclude those.'
                    : 'No hands could be parsed from that file.',
                    implode("\n", array_filter([
                        'First line: '.$this->firstLine($disk->path($sourcePath)),
                        $excluded > 0 ? "Excluded bomb/splash pots: {$excluded}" : null,
                        $result->warnings ? 'Warnings: '.collect($result->warnings)->take(5)
                            ->map(fn ($w) => ($w['hand'] ? 'hand '.$w['hand'].': ' : '').$w['message'])->implode(' | ') : null,
                    ])));

                return;
            }

            $conversion->forceFill([
                'status' => Conversion::STATUS_DONE,
                'progress' => 100,
                'output_path' => $outputPath,
                'hand_count' => $result->handCount,
                'splash_pots' => $result->splashPots,
                'bomb_pots' => $result->bombPots,
                'warning_count' => $result->warningCount,
                'format_breakdown' => $result->formatBreakdown,
                'warnings' => array_slice($result->warnings, 0, 50),
                'source_path' => null,
            ])->save();
            $disk->delete($sourcePath);
        } catch (Throwable $e) {
            report($e);

            if (is_resource($output)) {
                fclose($output);
            }
            $disk->delete($outputPath);
            $this->fail($conversion, 'exception',
                'Something went wrong while converting that file. It has been logged and we will look into it.',
                get_class($e).': '.$e->getMessage().' at '.basename($e->getFile()).':'.$e->getLine());
        } finally {
            if (is_resource($source)) {
                fclose($source);
            }
            if (is_resource($output)) {
                fclose($output);
            }
        }
    }

    /** The worker was killed or timed out: the page must not wait for ever. */
    public function failed(Throwable $e): void
    {
        $conversion = Conversion::find($this->conversionId);

        if ($conversion && $conversion->isProcessing()) {
            $this->fail($conversion, 'exception',
                'Something went wrong while converting that file. It has been logged and we will look into it.',
                get_class($e).': '.$e->getMessage());
        }
    }

    /** Mark the conversion failed, drop the upload, and keep a trace in the admin log. */
    private function fail(Conversion $conversion, string $reason, string $message, ?string $details = null, ?float $maxBigBlind = null): void
    {
        $sourcePath = $conversion->source_path;

        $conversion->forceFill([
            'status' => Conversion::STATUS_FAILED,
            'error_reason' => $reason,
            'error_message' => $message,
            'max_big_blind' => $maxBigBlind,
            'source_path' => null,
        ])->save();

        if ($sourcePath) {
            Storage::disk('local')->delete($sourcePath);
        }

        try {
            ConversionFailure::create([
                'user_id' => $conversion->user_id,
                'original_filename' => Str::limit($conversion->original_filename, 255, ''),
                'file_size' => $conversion->input_bytes,
                'reason' => $reason,
                'message' => Str::limit($message, 1000, ''),
                'details' => $details !== null ? Str::limit('Converted in the background. '.$details, 4000, '…') : null,
            ]);
        } catch (Throwable $e) {
            report($e);
        }
    }

    private function firstLine(string $path): string
    {
        $handle = fopen($path, 'rb');

        while ($handle && ($line = fgets($handle, 400)) !== false) {
            if (trim($line) !== '') {
                fclose($handle);

                return Str::limit(trim($line), 160, '…');
            }
        }

        if ($handle) {
            fclose($handle);
        }

        return '(empty)';
    }
}
