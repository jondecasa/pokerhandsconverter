<?php

namespace Tests\Feature;

use App\Poker\ChunkedConversion;
use App\Poker\CoinPokerConverter;
use App\Poker\ConverterOptions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ChunkedConversionTest extends TestCase
{
    /** @return array<string, array{string}> */
    public static function files(): array
    {
        $paths = array_merge(glob(dirname(__DIR__, 2).'/tests/Fixtures/*.txt'), glob(dirname(__DIR__, 2).'/samples/*.txt'));

        return array_combine(array_map('basename', $paths), array_map(fn ($p) => [$p], $paths));
    }

    private function stream(string $contents)
    {
        $stream = fopen('php://temp', 'w+b');
        fwrite($stream, $contents);
        rewind($stream);

        return $stream;
    }

    #[Test]
    #[DataProvider('files')]
    public function slices_give_the_same_result_as_the_whole_file(string $path): void
    {
        $options = ConverterOptions::fromConfig();
        $raw = trim((string) file_get_contents($path));
        // Several copies, as one big export would have, so there are plenty of places to cut.
        $content = implode("\n\n\n", array_fill(0, 6, $raw))."\n";

        $whole = (new CoinPokerConverter($options))->convert($content);

        foreach ([300, 1000, 4096] as $chunkBytes) {
            $out = fopen('php://temp', 'w+b');
            $chunked = (new ChunkedConversion($options, $chunkBytes))->run($this->stream($content), $out, strlen($content));
            rewind($out);

            $this->assertSame($whole->output, stream_get_contents($out), "output differs at slices of {$chunkBytes} bytes");
            $this->assertSame($whole->handCount, $chunked->handCount);
            $this->assertSame($whole->formatBreakdown(), $chunked->formatBreakdown);
            $this->assertSame($whole->splashPotCount(), $chunked->splashPots);
            $this->assertSame($whole->bombPotCount(), $chunked->bombPots);
            $this->assertSame($whole->excludedBombPots, $chunked->excludedBombPots);
            $this->assertSame($whole->excludedSplashPots, $chunked->excludedSplashPots);
            $this->assertSame($whole->maxCashBigBlind(), $chunked->maxBigBlind);
            $this->assertSame($whole->maxCashStakeLevel(), $chunked->maxStakeLevel);
            $this->assertSame(count($whole->warnings), $chunked->warningCount);
            $this->assertSame($whole->warnings, $chunked->warnings, "warnings (and their hand numbers) differ at slices of {$chunkBytes} bytes");
        }
    }

    #[Test]
    public function windows_line_endings_are_cut_just_the_same(): void
    {
        $options = ConverterOptions::fromConfig();
        $raw = str_replace("\n", "\r\n", trim((string) file_get_contents(base_path('samples/coinpoker-nl50-example.txt'))));
        $content = implode("\r\n\r\n\r\n", array_fill(0, 5, $raw))."\r\n";

        $out = fopen('php://temp', 'w+b');
        $chunked = (new ChunkedConversion($options, 500))->run($this->stream($content), $out, strlen($content));
        rewind($out);

        $this->assertSame((new CoinPokerConverter($options))->convert($content)->output, stream_get_contents($out));
        $this->assertSame(20, $chunked->handCount);
    }

    #[Test]
    public function the_gate_can_stop_the_run_early_and_progress_is_reported(): void
    {
        $options = ConverterOptions::fromConfig();
        $raw = trim((string) file_get_contents(base_path('samples/coinpoker-nl50-example.txt')));
        $content = implode("\n\n\n", array_fill(0, 8, $raw))."\n";
        $seen = [];
        $slices = 0;

        $out = fopen('php://temp', 'w+b');
        $result = (new ChunkedConversion($options, 600))->run(
            $this->stream($content), $out, strlen($content),
            gate: function (?float $bigBlind) use (&$slices) {
                $slices++;

                return $slices < 2;
            },
            onProgress: function (int $percent) use (&$seen) {
                $seen[] = $percent;
            },
        );

        $this->assertTrue($result->stopped);
        $this->assertSame(2, $slices);
        $this->assertLessThan(32, $result->handCount);
        $this->assertSame([], array_filter($seen, fn ($p) => $p > 99));
    }

    #[Test]
    public function an_empty_file_is_zero_hands(): void
    {
        $out = fopen('php://temp', 'w+b');
        $result = (new ChunkedConversion(ConverterOptions::fromConfig()))->run($this->stream(''), $out);

        $this->assertSame(0, $result->handCount);
        $this->assertFalse($result->stopped);
    }
}
