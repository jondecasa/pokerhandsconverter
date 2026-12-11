<?php

namespace App\Poker;

/** What a chunked conversion adds up to: the same figures a whole-file ConversionResult gives. */
class ChunkedResult
{
    public int $handCount = 0;

    /** @var array<int, array{hand: int|null, message: string}> the first few only; see for the total */
    public array $warnings = [];

    public int $warningCount = 0;

    public int $excludedBombPots = 0;

    public int $excludedSplashPots = 0;

    public int $splashPots = 0;

    public int $bombPots = 0;

    /** @var array<string, int> */
    public array $formatBreakdown = [];

    public ?float $maxBigBlind = null;

    public ?string $maxStakeLevel = null;

    /** The gate asked to stop: nothing after that point was converted. */
    public bool $stopped = false;
}
