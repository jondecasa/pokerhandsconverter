<?php

namespace App\Poker;

/**
 * Converts a big hand-history file a slice at a time instead of loading it whole. Hands are independent of each
 * other, so the file is cut just before a hand header and each slice goes through the normal converter; the
 * output is the same as converting the whole file, but memory stays near the size of one slice.
 */
class ChunkedConversion
{
    public const DEFAULT_CHUNK_BYTES = 8 * 1024 * 1024;

    /** Keep only the first warnings (the page shows 50); the rest are only counted. */
    private const KEPT_WARNINGS = 200;

    public function __construct(
        private ConverterOptions $options,
        private int $chunkBytes = self::DEFAULT_CHUNK_BYTES,
    ) {}

    /**
     * @param  resource  $source  the CoinPoker file, readable
     * @param  resource  $output  where the converted text is appended, writable
     * @param  (callable(float|null, string|null): bool)|null  $gate  called after every slice with the highest cash stake so far; returning false stops the run
     * @param  (callable(int): void)|null  $onProgress  percent done, 0-99
     */
    public function run($source, $output, int $totalBytes = 0, ?callable $gate = null, ?callable $onProgress = null): ChunkedResult
    {
        $converter = new CoinPokerConverter($this->options);
        $result = new ChunkedResult;
        $carry = '';
        $read = 0;

        do {
            $data = fread($source, $this->chunkBytes);
            $data = $data === false ? '' : $data;
            $read += strlen($data);
            $atEnd = $data === '' || feof($source);
            $buffer = $carry.$data;

            if ($atEnd) {
                $slice = $buffer;
                $carry = '';
            } else {
                $cut = $this->lastHandStart($buffer);

                if ($cut === null) {
                    // No complete hand yet (or one enormous hand): keep reading.
                    $carry = $buffer;

                    continue;
                }

                $slice = substr($buffer, 0, $cut);
                $carry = substr($buffer, $cut);
            }

            $this->add($result, $converter->convert($slice), $output);

            if ($gate !== null && $gate($result->maxBigBlind, $result->maxStakeLevel) === false) {
                $result->stopped = true;

                return $result;
            }

            if ($onProgress !== null && $totalBytes > 0) {
                $onProgress(min(99, (int) floor(($read - strlen($carry)) / $totalBytes * 100)));
            }
        } while (! $atEnd);

        return $result;
    }

    /** Offset of the last hand header that starts a line after the first character, or null. */
    private function lastHandStart(string $buffer): ?int
    {
        $last = null;

        foreach (["\nCoinPoker Hand #", "\nPokerStars Hand #"] as $needle) {
            $at = strripos($buffer, $needle);

            if ($at !== false && ($last === null || $at > $last)) {
                $last = $at;
            }
        }

        return $last === null ? null : $last + 1;
    }

    private function add(ChunkedResult $total, ConversionResult $slice, $output): void
    {
        fwrite($output, $slice->output);

        // Hand numbers in warnings count from the start of their slice: shift them to count from the start of the file.
        foreach ($slice->warnings as $warning) {
            $total->warningCount++;

            if (count($total->warnings) < self::KEPT_WARNINGS) {
                $total->warnings[] = [
                    'hand' => $warning['hand'] === null ? null : $warning['hand'] + $total->handCount,
                    'message' => $warning['message'],
                ];
            }
        }

        $total->handCount += $slice->handCount;
        $total->excludedBombPots += $slice->excludedBombPots;
        $total->excludedSplashPots += $slice->excludedSplashPots;
        $total->splashPots += $slice->splashPotCount();
        $total->bombPots += $slice->bombPotCount();

        foreach ($slice->formatBreakdown() as $format => $count) {
            $total->formatBreakdown[$format] = ($total->formatBreakdown[$format] ?? 0) + $count;
        }

        $bigBlind = $slice->maxCashBigBlind();
        if ($bigBlind !== null && ($total->maxBigBlind === null || $bigBlind > $total->maxBigBlind)) {
            $total->maxBigBlind = $bigBlind;
            $total->maxStakeLevel = $slice->maxCashStakeLevel();
        }
    }
}
