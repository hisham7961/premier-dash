<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Legal\Officer\OfficerWords;
use App\Domain\Legal\RecordPage;
use App\Domain\Legal\Registry\LegalRecords;
use App\Models\LegalOfficerItem;
use App\Models\LegalOfficerRun;

/**
 * How something the legal officer made came to be there: in which run, under which entry of the list of
 * what it may do by itself, and what it was looking at when it did.
 *
 * Printed on the record itself, so that nobody has to look through the runs to learn that a draft in
 * front of them was not written by a person. Asked only about a record its reader has already opened.
 */
final class OfficerTrace
{
    /** @return array<string, mixed>|null null for what the officer had no part in */
    public static function of(string $kind, int $id): ?array
    {
        return self::ofMany($kind, [$id])[$id] ?? null;
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, array<string, mixed>> by number, only for those it had a part in
     */
    public static function ofMany(string $kind, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $traces = [];

        // Oldest first and overwritten as it goes, so that the last thing it did to a record is what is said.
        foreach (LegalOfficerItem::query()
            ->where('kind', '=', $kind)
            ->whereIn('record_id', $ids)
            ->whereIn('part', [LegalOfficerItem::MADE, LegalOfficerItem::MOVED])
            ->with('step')
            ->orderBy('id')
            ->get() as $item) {
            $step = $item->step;

            if ($step === null) {
                continue;
            }

            $rests = $item->rests_on_kind === null ? null : LegalRecords::get((string) $item->rests_on_kind);
            $traces[(int) $item->record_id] = [
                'part' => OfficerWords::of('part', (string) $item->part),
                'stands_as' => $item->stands_as === null ? null : OfficerWords::of('stands_as', (string) $item->stands_as),
                // The entry of the list, what the list said of it then, and what it was doing at the time.
                'operation' => OfficerWords::of('operation', (string) $step->operation),
                'class' => OfficerWords::of('class', (string) $step->autonomy),
                'because' => OfficerWords::of('step', (string) $step->step),
                'rests_on' => $rests === null ? null : ['en' => $rests->label, 'ar' => $rests->labelAr],
                'at' => $item->created_at?->toIso8601String(),
                'run' => [
                    'id' => (int) $item->legal_officer_run_id,
                    'to' => RecordPage::PAGES[LegalOfficerRun::class].$item->legal_officer_run_id.'?entity='.$item->legal_entity_id,
                ],
            ];
        }

        return $traces;
    }
}
