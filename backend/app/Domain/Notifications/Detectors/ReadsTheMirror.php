<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Detectors;

use App\Models\Company;
use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * The small things every detector needs when reading across the whole mirror.
 *
 * Detectors run outside a request, so there is no authenticated user and no resolved
 * company scope. Each one therefore drops the company scope *explicitly* on the queries it
 * makes, rather than relying on the engine to have opened an unscoped window around it:
 * a security boundary that depends on a caller remembering something is not a boundary.
 * The scope that matters is applied later, per recipient, by the dispatcher.
 */
trait ReadsTheMirror
{
    /**
     * @return list<int>
     */
    protected function activeCompanyIds(): array
    {
        return Company::query()
            ->where('is_active', true)
            ->orderBy('sequence')
            ->pluck('id')
            ->map(intval(...))
            ->values()
            ->all();
    }

    /**
     * A party's name, ready to sit at the end of a sentence.
     *
     * Company names routinely end in "Co." or "Ltd.", and interpolating one before a full
     * stop produces "Co..", which reads like a typo in the one line a person actually sees.
     */
    protected function partyName(?string $name, string $fallback): string
    {
        $name = trim((string) $name);

        if ($name === '') {
            return $fallback;
        }

        return rtrim($name, " \t.");
    }

    /**
     * A stored date column as a business-timezone calendar date.
     *
     * Goes via the date string deliberately. `CarbonImmutable::parse($carbon, $timezone)`
     * does NOT reinterpret the instance in that timezone — it keeps the instance's own zone
     * and quietly ignores the argument. A date cast to UTC midnight then sits three hours on
     * the wrong side of a Kuwait midnight, which moves every day-count by one and is
     * invisible until a milestone lands a day late.
     */
    protected function businessDate(mixed $value, ?string $timezone = null): CarbonImmutable
    {
        $timezone ??= (string) config('premier.business_timezone', 'Asia/Kuwait');

        $date = $value instanceof DateTimeInterface
            ? $value->format('Y-m-d')
            : substr((string) $value, 0, 10);

        return CarbonImmutable::parse($date, $timezone)->startOfDay();
    }

    /** Trailing zeros on a quantity read as false precision: 3 units, not 3.000000. */
    protected function trimQuantity(string $value): string
    {
        if (! str_contains($value, '.')) {
            return $value;
        }

        return rtrim(rtrim($value, '0'), '.') ?: '0';
    }
}
