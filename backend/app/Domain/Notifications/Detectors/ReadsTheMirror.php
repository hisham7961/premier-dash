<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Detectors;

use App\Domain\Notifications\DetectionWindow;
use App\Models\Company;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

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
    /** Whether the last read hit its row limit. See ReportsTruncation. */
    private bool $wasTruncated = false;

    public function truncated(): bool
    {
        return $this->wasTruncated;
    }

    /**
     * Read at most $limit rows, and remember whether there were more.
     *
     * One row over the limit is fetched to find out, which costs nothing and saves a second
     * COUNT query. A detector's window moves on whether or not it read everything in it, so
     * dropping the rest silently turns a flood into a gap nobody can see.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Collection<int, TModel>
     */
    protected function atMost(Builder $query, int $limit): Collection
    {
        $this->wasTruncated = false;

        $rows = $query->limit($limit + 1)->get();

        if ($rows->count() <= $limit) {
            return $rows;
        }

        $this->wasTruncated = true;

        Log::warning('notifications.detector_truncated', [
            'detector' => static::class,
            'type' => $this->type(),
            'limit' => $limit,
        ]);

        return $rows->take($limit);
    }

    /** The most rows one detector will read in a single pass. */
    protected function readLimit(): int
    {
        return max(1, (int) config('premier.notifications.detector_row_limit', 200));
    }

    /**
     * The companies to read, without those whose books are still arriving.
     *
     * Those are left out here and not only afterwards: the history of an account that is being read for
     * the first time would fill the few hundred rows a pass reads, and push out what is new in another.
     *
     * @return list<int>
     */
    protected function activeCompanyIds(DetectionWindow $window): array
    {
        return Company::query()
            ->where('is_active', true)
            // A company the owner has taken out of Premier should not raise alerts about
            // itself either (V3 §9).
            ->where('is_selected', true)
            ->whereNotIn('id', $window->stillArriving)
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
