<?php

declare(strict_types=1);

namespace App\Domain\Legal\Audit;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;

/**
 * What came of one period: why nothing in it could be judged, or what was compared and what was found.
 *
 * "Compared and nothing found" is only ever said through {@see self::examined()}, so it cannot be reached
 * by a check that gave up half-way.
 */
final readonly class PeriodOutcome
{
    /**
     * @param  array{en: string, ar: string}|null  $said  the same reason as a sentence
     * @param  list<int>  $versionIds  the approved versions it was judged by
     * @param  list<AuditFinding>  $findings
     * @param  array<string, mixed>|null  $compared  what was set beside what, by rows and days
     * @param  string|null  $readOn  the day the law was read at, where that is not the first of the period
     */
    private function __construct(
        public ?string $reason,
        public ?array $said,
        public array $versionIds,
        public array $findings,
        public ?array $compared,
        public ?string $readOn,
    ) {}

    /**
     * @param  string  $reason  one of {@see Unavailable}'s
     * @param  array{en: string, ar: string}  $said
     * @param  array<string, mixed>|null  $compared
     */
    public static function notChecked(string $reason, array $said, ?array $compared = null): self
    {
        return new self($reason, $said, [], [], $compared, null);
    }

    /** The same, for the reason a figure is missing. */
    public static function because(Metric $missing, ?array $compared = null): self
    {
        $usual = Unavailable::describe((string) $missing->reason);

        return self::notChecked((string) $missing->reason, [
            'en' => $missing->detail ?? $usual['en'],
            'ar' => $missing->detailAr ?? $usual['ar'],
        ], $compared);
    }

    /**
     * @param  list<int>  $versionIds
     * @param  list<AuditFinding>  $findings
     * @param  array<string, mixed>|null  $compared
     */
    public static function examined(array $versionIds, array $findings = [], ?array $compared = null, ?string $readOn = null): self
    {
        $versionIds = array_values(array_unique($versionIds));
        sort($versionIds);

        return new self(null, null, $versionIds, $findings, $compared, $readOn);
    }

    public function wasExamined(): bool
    {
        return $this->reason === null;
    }
}
