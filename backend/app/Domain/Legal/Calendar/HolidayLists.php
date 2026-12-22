<?php

declare(strict_types=1);

namespace App\Domain\Legal\Calendar;

use App\Domain\Access\AuditLogger;
use App\Models\Jurisdiction;
use App\Models\LegalHoliday;
use App\Models\LegalHolidayYear;
use App\Models\LegalSourceVersion;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * What a person recorded about the days nobody works, and where they read it.
 *
 * Nothing here comes with the platform. A holiday nobody recorded is not a holiday this platform
 * knows about, and until somebody says a year's list is whole, a day missing from it proves nothing.
 */
final class HolidayLists
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Put a year's list on record in place of the one that was there.
     *
     * @param  list<array{on: string, name: string, name_ar: string, source_reference?: ?string}>  $days
     * @return array{0: ?LegalHolidayYear, 1: list<string>}
     */
    public function record(
        Jurisdiction $jurisdiction,
        int $year,
        bool $isComplete,
        string $reference,
        ?int $sourceVersionId,
        array $days,
        User $by,
    ): array {
        $reference = trim($reference);
        $problems = [];

        if ($reference === '') {
            $problems[] = 'a_holiday_says_where_it_was_read';
        }

        if ($sourceVersionId !== null && ! LegalSourceVersion::query()->whereKey($sourceVersionId)->exists()) {
            $problems[] = 'there_is_no_such_text';
        }

        $seen = [];

        foreach ($days as $day) {
            if (! str_starts_with($day['on'], $year.'-')) {
                $problems[] = 'a_day_belongs_to_another_year';
            }

            if (trim($day['name']) === '' || trim($day['name_ar']) === '') {
                $problems[] = 'a_holiday_is_named_in_both_languages';
            }

            $seen[] = $day['on'].'|'.trim($day['name']);
        }

        if (count($seen) !== count(array_unique($seen))) {
            $problems[] = 'a_holiday_is_listed_twice';
        }

        if ($isComplete && $days === []) {
            // An empty list called whole would make every day of that year a working day.
            $problems[] = 'an_empty_list_is_not_a_whole_one';
        }

        if ($problems !== []) {
            return [null, array_values(array_unique($problems))];
        }

        return DB::transaction(function () use ($jurisdiction, $year, $isComplete, $reference, $sourceVersionId, $days, $by): array {
            $list = LegalHolidayYear::query()->firstOrNew(['jurisdiction_id' => $jurisdiction->id, 'year' => $year]);
            $before = $list->exists ? [
                'days' => $list->holidays()->count(),
                'is_complete' => (bool) $list->is_complete,
                'source_reference' => (string) $list->source_reference,
                'legal_source_version_id' => $list->legal_source_version_id,
            ] : null;

            $list->forceFill([
                'is_complete' => $isComplete,
                'source_reference' => mb_substr($reference, 0, 255),
                'legal_source_version_id' => $sourceVersionId,
                'recorded_by' => $by->id,
            ])->save();

            $list->holidays()->delete();

            foreach ($days as $day) {
                $own = trim((string) ($day['source_reference'] ?? ''));

                LegalHoliday::query()->create([
                    'legal_holiday_year_id' => $list->id,
                    'jurisdiction_id' => $jurisdiction->id,
                    'observed_on' => $day['on'],
                    'name' => trim($day['name']),
                    'name_ar' => trim($day['name_ar']),
                    'source_reference' => mb_substr($own === '' ? $reference : $own, 0, 255),
                    'legal_source_version_id' => $own === '' ? $sourceVersionId : null,
                    'recorded_by' => $by->id,
                ]);
            }

            // Where it was read is written by hand, so it stays with the list and its own readers. The
            // trail says that it changed.
            $this->audit->log('legal.holidays_recorded', $list, [
                'days' => ['before' => $before['days'] ?? null, 'after' => count($days)],
                'is_complete' => ['before' => $before['is_complete'] ?? null, 'after' => $isComplete],
                'legal_source_version_id' => ['before' => $before['legal_source_version_id'] ?? null, 'after' => $sourceVersionId],
            ], [
                'jurisdiction_id' => (int) $jurisdiction->id,
                'year' => $year,
                'fields' => ($before['source_reference'] ?? null) === $list->source_reference ? [] : ['source_reference'],
            ], $by);

            return [$list->load('holidays'), []];
        });
    }

    /**
     * @param  list<int>|null  $days  ISO weekdays, or null to take the record back
     * @return list<string>
     */
    public function recordWeekend(Jurisdiction $jurisdiction, ?array $days, ?string $reference, User $by): array
    {
        $reference = trim((string) $reference);

        if ($days !== null && $reference === '') {
            return ['a_weekend_says_where_it_was_read'];
        }

        $days = $days === null ? null : array_values(array_unique(array_map(intval(...), $days)));
        $before = $jurisdiction->only(['weekend_days', 'weekend_reference']);

        $jurisdiction->forceFill([
            'weekend_days' => $days,
            'weekend_reference' => $days === null ? null : mb_substr($reference, 0, 255),
        ])->save();

        $this->audit->log('legal.weekend_recorded', $jurisdiction, [
            'weekend_days' => ['before' => $before['weekend_days'], 'after' => $days],
        ], [
            'fields' => $before['weekend_reference'] === $jurisdiction->weekend_reference ? [] : ['weekend_reference'],
        ], $by);

        return [];
    }
}
