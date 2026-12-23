<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Legal\Officer\OfficerWords;
use App\Domain\Legal\RecordPage;
use App\Domain\Legal\Registry\LegalRecords;
use App\Models\LegalOfficerItem;
use App\Models\LegalOfficerRun;
use App\Models\LegalOfficerStep;
use App\Models\Task;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Relations\HasMany;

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

            $traces[(int) $item->record_id] = self::said($step, (string) $item->part, $item->stands_as, $item->rests_on_kind, $item->created_at);
        }

        return $kind === 'task' ? $traces + self::openedByTheReview(array_diff($ids, array_keys($traces))) : $traces;
    }

    /**
     * Work the month's review opened. The review goes on after the run that began it has ended, so its work stands
     * in no line of that run, and names the run itself.
     *
     * @param  array<int>  $ids
     * @return array<int, array<string, mixed>>
     */
    private static function openedByTheReview(array $ids): array
    {
        $traces = [];

        foreach (Task::query()
            ->whereKey($ids)
            ->where('origin', '=', Task::BY_THE_OFFICER)
            ->with(['officerRun.steps' => static fn (HasMany $steps): HasMany => $steps->where('step', '=', 'review')])
            ->get() as $task) {
            $step = $task->officerRun?->steps->first();

            if ($step !== null) {
                $traces[(int) $task->id] = self::said($step, LegalOfficerItem::MADE, LegalOfficerItem::AS_OPEN_WORK, null, $task->created_at);
            }
        }

        return $traces;
    }

    /** @return array<string, mixed> */
    private static function said(LegalOfficerStep $step, string $part, ?string $standsAs, ?string $restsOn, ?DateTimeInterface $at): array
    {
        $rests = $restsOn === null ? null : LegalRecords::get($restsOn);

        return [
            'part' => OfficerWords::of('part', $part),
            'stands_as' => $standsAs === null ? null : OfficerWords::of('stands_as', $standsAs),
            // The entry of the list, what the list said of it then, and what it was doing at the time.
            'operation' => OfficerWords::of('operation', (string) $step->operation),
            'class' => OfficerWords::of('class', (string) $step->autonomy),
            'because' => OfficerWords::of('step', (string) $step->step),
            'rests_on' => $rests === null ? null : ['en' => $rests->label, 'ar' => $rests->labelAr],
            'at' => $at?->format(DateTimeInterface::ATOM),
            'run' => [
                'id' => (int) $step->legal_officer_run_id,
                'to' => RecordPage::PAGES[LegalOfficerRun::class].$step->legal_officer_run_id.'?entity='.$step->legal_entity_id,
            ],
        ];
    }
}
