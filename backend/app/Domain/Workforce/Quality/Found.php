<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Quality;

/**
 * What one check found: it holds, it holds with a remark, it does not hold, or there was nothing to hold it to.
 * `saw` are counts, days and codes, and never a figure of the books, a name or a sentence of the result.
 */
final readonly class Found
{
    public const PASSED = 'passed';

    public const NOTED = 'noted';

    public const FAILED = 'failed';

    public const NOT_APPLICABLE = 'not_applicable';

    /** @var list<string> */
    public const STATES = [self::PASSED, self::NOTED, self::FAILED, self::NOT_APPLICABLE];

    /** @param  array<string, int|string|bool|list<string>|null>  $saw */
    private function __construct(public string $state, public ?string $why = null, public array $saw = []) {}

    /** @param  array<string, int|string|bool|list<string>|null>  $saw */
    public static function passed(array $saw = []): self
    {
        return new self(self::PASSED, null, $saw);
    }

    /** It holds, and whoever reads it should know something.  @param  array<string, int|string|bool|list<string>|null>  $saw */
    public static function noted(string $why, array $saw = []): self
    {
        return new self(self::NOTED, $why, $saw);
    }

    /** @param  array<string, int|string|bool|list<string>|null>  $saw */
    public static function failed(string $why, array $saw = []): self
    {
        return new self(self::FAILED, $why, $saw);
    }

    public static function nothingToCheck(string $why): self
    {
        return new self(self::NOT_APPLICABLE, $why);
    }

    public function holds(): bool
    {
        return $this->state !== self::FAILED;
    }
}
