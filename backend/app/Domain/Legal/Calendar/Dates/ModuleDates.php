<?php

declare(strict_types=1);

namespace App\Domain\Legal\Calendar\Dates;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Legal\Calendar\CalendarEntry;
use App\Domain\Legal\Calendar\CalendarSpan;
use App\Domain\Legal\Calendar\DatedRecords;
use App\Domain\Legal\Calendar\DateStanding;
use App\Domain\Legal\Modules\ComplianceModuleRegistry;
use App\Domain\Legal\Modules\Due\DueItem;
use App\Domain\Legal\Modules\Due\DueItems;
use App\Domain\Legal\Modules\Records\RecordPosition;
use App\Domain\Legal\Modules\Records\RecordVocabulary;
use App\Domain\Legal\Monitoring\RuleProvenance;
use App\Models\ComplianceRecord;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * The days the compliance areas have to meet: an entry of a register, a requirement, a control or a
 * step of a workflow.
 *
 * The due list says which of them is still open, so the two never disagree. A legal case is left to
 * its own dates here, and a day the law gives a requirement to the duty it was read from.
 */
final class ModuleDates implements DatedRecords
{
    public const REGISTER = 'register';

    public const REQUIREMENT = 'requirement';

    public const CONTROL = 'control';

    public const WORKFLOW = 'workflow';

    private const SUBJECTS = [
        self::REGISTER => [DueItem::RECORD],
        self::REQUIREMENT => [DueItem::REQUIREMENT],
        self::CONTROL => [DueItem::CONTROL_TEST, DueItem::CONTROL_EXCEPTION],
        self::WORKFLOW => [DueItem::WORKFLOW_STEP],
    ];

    /**
     * What each day of the due list is for. The day personal data is erased is not among them: it
     * happens by itself, and asks nothing of anybody.
     */
    private const MOMENTS = [
        'ends_on' => 'runs_out',
        'due_on' => 'falls_due',
        'review_on' => 'review_by',
        'next_review_on' => 'review_by',
        'clock' => 'act_by',
        'test' => 'test_by',
        'target_date' => 'put_right_by',
        'step' => 'aimed_for',
    ];

    /** The days the business gave itself. One typed on an entry can come from a contract or an authority. */
    private const OUR_OWN = ['next_review_on', 'test', 'target_date', 'step'];

    public function __construct(private readonly string $sort, private readonly DueItems $due = new DueItems) {}

    public function kind(): string
    {
        return $this->sort;
    }

    public function between(CalendarSpan $span): iterable
    {
        $ahead = (int) BusinessTime::today()->diffInDays(CarbonImmutable::parse($span->to, BusinessTime::zone()), false);
        $items = array_filter(
            $this->due->ofSeveral($this->entities($span), $ahead, subjects: self::SUBJECTS[$this->sort])['items'],
            static fn (DueItem $item): bool => $span->holds($item->dueOn)
                && isset(self::MOMENTS[self::dayOf($item)])
                && ! ($item->subject === DueItem::REQUIREMENT && $item->setByLaw),
        );
        $trust = RuleProvenance::of(array_map(static fn (DueItem $item): ?int => $item->ruleVersionId, $items));

        foreach ($items as $item) {
            $day = self::dayOf($item);
            [$standing, $because] = match (true) {
                $item->setByLaw => DateStanding::underARule($trust[(int) $item->ruleVersionId] ?? null),
                in_array($day, self::OUR_OWN, true) => [DateStanding::OURS, 'the_team_chose_it'],
                $item->checked => [DateStanding::CONFIRMED, 'a_person_checked_it'],
                default => [DateStanding::RECORDED, 'typed_by_a_person'],
            };

            yield new CalendarEntry(
                kind: $this->sort,
                // The row the day stands on, because one incident can have a clock in two countries.
                id: (int) $item->rowId,
                moment: self::MOMENTS[$day],
                on: $item->dueOn,
                standing: $standing,
                because: $because,
                title: ['en' => $item->title, 'ar' => $item->titleAr],
                legalEntityId: $item->legalEntityId,
                jurisdictionId: $item->jurisdictionId,
                zone: $item->setByLaw ? $item->timezone : null,
                link: DueItem::page($item->module, $item->subject, $item->subjectId),
                holderId: $item->ownerId,
                ruleVersionId: $item->ruleVersionId,
                namesSomebody: self::isClosed($item->module),
            );
        }
    }

    /** An entry that runs out and does not say when, and one whose day a machine read and nobody confirmed. */
    public function withoutADate(CalendarSpan $span): iterable
    {
        if ($this->sort !== self::REGISTER) {
            return;
        }

        $entries = $span->ofTheEntity(ComplianceRecord::query())->live()
            ->where(static fn (Builder $either): Builder => $either
                ->whereNull('ends_on')
                ->orWhere(static fn (Builder $read): Builder => $read->where('provenance', RecordVocabulary::EXTRACTED)->whereNull('confirmed_at')))
            ->orderBy('id')->get();

        foreach ($entries as $entry) {
            [$day, $because] = match (true) {
                $entry->awaitsConfirmation() => [
                    collect(['due_on', 'ends_on'])->first(static fn (string $column): bool => $entry->getAttribute($column) !== null),
                    'its_date_is_only_a_suggestion',
                ],
                RecordPosition::lacksItsLastDay($entry) => ['ends_on', 'no_last_day_is_on_record'],
                default => [null, null],
            };

            if ($day === null) {
                continue;
            }

            yield new CalendarEntry(
                kind: $this->sort,
                id: (int) $entry->id,
                moment: self::MOMENTS[$day],
                on: null,
                standing: DateStanding::NOT_WORKED_OUT,
                because: $because,
                title: ['en' => $entry->label, 'ar' => $entry->label_ar ?? $entry->label],
                legalEntityId: (int) $entry->legal_entity_id,
                jurisdictionId: $entry->jurisdiction_id === null ? null : (int) $entry->jurisdiction_id,
                link: DueItem::page((string) $entry->module_key, DueItem::RECORD, (int) $entry->id),
                holderId: $entry->owner_user_id === null ? null : (int) $entry->owner_user_id,
                namesSomebody: self::isClosed((string) $entry->module_key),
            );
        }
    }

    /** @return list<int> */
    private function entities(CalendarSpan $span): array
    {
        return $span->entityId !== null
            ? [$span->entityId]
            : LegalEntity::query()->pluck('id')->map(intval(...))->all();
    }

    /** The last word of the due list's own key, which says which of an entry's days it is. */
    private static function dayOf(DueItem $item): string
    {
        return explode('.', explode(':', $item->key, 3)[2], 2)[0];
    }

    /** An area only those who may read about people can open. The calendar keeps what is in it to them. */
    private static function isClosed(string $module): bool
    {
        return ComplianceModuleRegistry::get($module)?->permission !== Permissions::LEGAL_VIEW;
    }
}
