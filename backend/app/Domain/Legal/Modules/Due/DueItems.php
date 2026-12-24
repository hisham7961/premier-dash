<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Due;

use App\Domain\Access\EntityClock;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Legal\Modules\ComplianceModuleRegistry as Modules;
use App\Domain\Legal\Modules\Controls\ControlVocabulary;
use App\Domain\Legal\Modules\Records\RecordKindRegistry;
use App\Domain\Legal\Modules\Requirements\RequirementVocabulary;
use App\Domain\Legal\Modules\Workflows\WorkflowVocabulary;
use App\Models\ComplianceControl;
use App\Models\ComplianceControlException;
use App\Models\ComplianceRecord;
use App\Models\ComplianceRecordDeadline;
use App\Models\ComplianceRequirement;
use App\Models\ComplianceWorkflowRunStep;
use App\Models\Jurisdiction;
use App\Models\LegalCase;
use App\Models\LegalEntity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Every date of an entity's compliance registers, read from where each is recorded.
 *
 * Nothing is copied into a table of deadlines: a renewed permit leaves this list the moment its
 * entry says so. What an unconfirmed machine reading claims is counted and not listed, because a
 * date nobody has checked is not a date to act on.
 */
final readonly class DueItems
{
    /** How far ahead a list looks where the reader names nothing. Everything overdue is on it. */
    public const DEFAULT_DAYS = 90;

    /** The fixed columns of a record that are a date to meet, and what to call one no field names. */
    private const RECORD_DATES = [
        'due_on' => ['Due', 'موعد الاستحقاق'],
        'ends_on' => ['Ends', 'ينتهي'],
        'review_on' => ['Next review', 'المراجعة التالية'],
    ];

    /**
     * @return array{items: list<DueItem>, not_confirmed: int} In the order of their dates.
     */
    public function of(LegalEntity $entity, int $withinDays = self::DEFAULT_DAYS, ?CarbonImmutable $now = null): array
    {
        return $this->ofSeveral([(int) $entity->id], $withinDays, $now, zone: (new EntityClock)->zoneOf($entity)['zone']);
    }

    /**
     * @param  list<int>  $entities
     * @param  list<string>  $subjects  What to look among: one sort of thing costs one question.
     * @param  string|null  $zone  Whose day it is counted from: the business's own where several are asked about.
     * @param  CarbonImmutable|null  $since  Leaves out the days before it, for a page that shows a stretch of days.
     * @return array{items: list<DueItem>, not_confirmed: int} In the order of their dates.
     */
    public function ofSeveral(array $entities, int $withinDays, ?CarbonImmutable $now = null, array $subjects = DueItem::SUBJECTS, ?string $zone = null, ?CarbonImmutable $since = null): array
    {
        $now ??= CarbonImmutable::now();
        $today = $now->setTimezone(BusinessTime::zone($zone))->startOfDay();
        $until = $today->addDays($withinDays);
        $items = [];
        $notConfirmed = 0;

        foreach ($subjects as $subject) {
            if ($subject === DueItem::RECORD) {
                [$records, $notConfirmed] = $this->records($entities, $today, $until, $since);
                $items = [...$items, ...$records, ...$this->clocks($entities, $now, $until, $since)];

                continue;
            }

            $items = [...$items, ...match ($subject) {
                DueItem::REQUIREMENT => $this->requirements($entities, $today, $until, $since),
                DueItem::CONTROL_TEST => $this->controlTests($entities, $today, $until, $since),
                DueItem::CONTROL_EXCEPTION => $this->exceptions($entities, $today, $until, $since),
                DueItem::LEGAL_CASE => $this->cases($entities, $today, $until),
                DueItem::WORKFLOW_STEP => $this->steps($entities, $today, $until, $since),
            }];
        }

        usort($items, static fn (DueItem $a, DueItem $b): int => [$a->dueOn, $a->key] <=> [$b->dueOn, $b->key]);

        return ['items' => $items, 'not_confirmed' => $notConfirmed];
    }

    /**
     * @param  list<int>  $entities
     * @return array{0: list<DueItem>, 1: int}
     */
    private function records(array $entities, CarbonImmutable $today, CarbonImmutable $until, ?CarbonImmutable $since = null): array
    {
        $items = [];
        $notConfirmed = 0;
        $from = self::firstOf($since);
        $last = $until->toDateString();
        // Told from the text of the day: a register has tens of thousands of entries, and building a date
        // for each of their columns is what a reader would wait for.
        $within = static fn (?string $day): bool => $day !== null && $day <= $last && ($since === null || $day >= $from);

        $records = ComplianceRecord::query()
            ->whereIn('legal_entity_id', $entities)
            ->live()
            ->where(static fn (Builder $either): Builder => self::fallingBetween($either, $from, $last)
                ->orWhere(static fn (Builder $kept): Builder => $kept
                    ->whereNotNull('personal_data')->whereBetween('retain_until', [$from, $last])))
            ->with('owner:id,name')
            ->get();

        foreach ($records as $record) {
            $kind = $record->definition();

            if ($kind === null) {
                continue;
            }

            if ($record->awaitsConfirmation()) {
                $notConfirmed++;

                continue;
            }

            foreach (self::RECORD_DATES as $column => [$event, $eventAr]) {
                $date = $record->getRawOriginal($column);

                if (! $within($date)) {
                    continue;
                }

                $field = $kind->fieldIn($column);

                $items[] = $this->item(
                    $record, DueItem::RECORD, (int) $record->id, $column, $kind->module,
                    [(string) $record->label, (string) ($record->label_ar ?? $record->label)],
                    [$field->label ?? $event, $field->labelAr ?? $eventAr],
                    $date, $today, $record->owner,
                    kind: $kind->key,
                    // A reference is a number on a document, except where the document is a person's.
                    reference: $kind->namesPeople ? null : $record->reference,
                );
            }

            if ($record->getRawOriginal('personal_data') !== null && $within($record->getRawOriginal('retain_until'))) {
                // Worth knowing beforehand: an entry still being worked on loses who it is about.
                $items[] = $this->item(
                    $record, DueItem::RECORD, (int) $record->id, 'retain_until', $kind->module,
                    [(string) $record->label, (string) ($record->label_ar ?? $record->label)],
                    ['Last day its personal data is kept', 'آخر يوم لحفظ بياناته الشخصية'],
                    $record->getRawOriginal('retain_until'), $today, $record->owner,
                    kind: $kind->key,
                );
            }
        }

        return [$items, $notConfirmed];
    }

    /**
     * The days of the registers between two dates, each with what a calendar says of it and nothing else.
     *
     * The same entries and the same days as {@see ofSeveral()} has, but for the day personal data is erased. A
     * calendar counts all of them and shows a few, and a business has tens of thousands: a whole record for
     * each is what its reader would wait for.
     *
     * @param  list<int>  $entities
     * @return array<string, array{id: int, column: string, on: string, entity: int, place: ?int, module: string, title: array{en: string, ar: string}, owner: ?int, checked: bool}> by the day and the key of the due list, which it puts them in order by
     */
    public function daysOnRecord(array $entities, string $from, string $to): array
    {
        $rows = self::fallingBetween(
            ComplianceRecord::query()->whereIn('legal_entity_id', $entities)->live(), $from, $to, bracketed: true,
        )->toBase()->get([
            'id', 'legal_entity_id', 'jurisdiction_id', 'kind', 'label', 'label_ar', 'owner_user_id', 'provenance', 'confirmed_at', ...array_keys(self::RECORD_DATES),
        ]);
        // Work that is on nobody's list any more has no owner, here as there.
        $here = self::ownersOf($rows);
        $days = [];

        foreach ($rows as $row) {
            $kind = RecordKindRegistry::get((string) $row->kind);

            if ($kind === null || ComplianceRecord::isASuggestion($row->provenance, $row->confirmed_at)) {
                continue;
            }

            foreach (array_keys(self::RECORD_DATES) as $column) {
                $on = $row->{$column};

                if ($on !== null && $on >= $from && $on <= $to) {
                    $days[$on.' '.DueItem::RECORD.':'.$row->id.':'.$column] = [
                        'id' => (int) $row->id, 'column' => $column, 'on' => $on, 'entity' => (int) $row->legal_entity_id,
                        'place' => $row->jurisdiction_id === null ? null : (int) $row->jurisdiction_id, 'module' => $kind->module,
                        'title' => ['en' => (string) $row->label, 'ar' => (string) ($row->label_ar ?? $row->label)],
                        'owner' => isset($here[$row->owner_user_id]) ? (int) $row->owner_user_id : null,
                        'checked' => $row->confirmed_at !== null,
                    ];
                }
            }
        }

        return $days;
    }

    /**
     * @param  Builder<ComplianceRecord>  $records
     * @return Builder<ComplianceRecord>
     */
    private static function fallingBetween(Builder $records, string $from, string $to, bool $bracketed = false): Builder
    {
        if ($bracketed) {
            return $records->where(static fn (Builder $either): Builder => self::fallingBetween($either, $from, $to));
        }

        foreach (array_keys(self::RECORD_DATES) as $column) {
            $records->orWhereBetween($column, [$from, $to]);
        }

        return $records;
    }

    /**
     * The clocks an approved rule started, counted in the time zone of the country that asks.
     *
     * @param  list<int>  $entities
     * @return list<DueItem>
     */
    public function clocks(array $entities, CarbonImmutable $now, CarbonImmutable $until, ?CarbonImmutable $since): array
    {
        // Rows and not records: a calendar reads every one of them, and shows the nearest.
        $clocks = ComplianceRecordDeadline::query()
            ->whereIn('legal_entity_id', $entities)
            ->dated()
            ->whereBetween('due_on', [self::firstOf($since), $until->toDateString()])
            ->whereHas('record', static fn ($record) => $record->live())
            ->toBase()->get(['id', 'compliance_record_id', 'legal_entity_id', 'jurisdiction_id', 'due_on', 'due_timezone', 'legal_rule_version_id']);
        $records = ComplianceRecord::query()->whereKey($clocks->pluck('compliance_record_id')->unique()->values()->all())
            ->toBase()->get(['id', 'module_key', 'kind', 'label', 'label_ar', 'owner_user_id'])->keyBy('id');
        $places = Jurisdiction::query()->whereKey($clocks->pluck('jurisdiction_id')->unique()->filter()->values()->all())
            ->toBase()->get(['id', 'name', 'name_ar'])->keyBy('id');
        $owners = self::ownersOf($records);
        $today = [];
        $items = [];

        foreach ($clocks as $clock) {
            $record = $records[$clock->compliance_record_id];
            $country = $places[$clock->jurisdiction_id] ?? null;
            $zone = (string) ($clock->due_timezone ?? BusinessTime::zone());

            $items[] = $this->item(
                $clock, DueItem::RECORD, (int) $record->id, 'clock.'.$clock->jurisdiction_id, (string) $record->module_key,
                [(string) $record->label, (string) ($record->label_ar ?? $record->label)],
                [
                    'Deadline set by law, '.($country?->name ?? ''),
                    'موعد يحدده القانون، '.($country?->name_ar ?? $country?->name ?? ''),
                ],
                (string) $clock->due_on, $today[$zone] ??= $now->setTimezone($zone)->startOfDay(), $owners[$record->owner_user_id] ?? null,
                ruleVersionId: (int) $clock->legal_rule_version_id,
                kind: RecordKindRegistry::get((string) $record->kind)?->key,
            );
        }

        return $items;
    }

    /**
     * @param  Collection<int, \stdClass>  $rows
     * @return array<int, User> by number, without whoever's account is gone
     */
    private static function ownersOf(Collection $rows): array
    {
        return User::query()->whereKey($rows->pluck('owner_user_id')->filter()->unique()->values()->all())->get(['id', 'name'])->keyBy('id')->all();
    }

    /**
     * @param  list<int>  $entities
     * @return list<DueItem>
     */
    private function requirements(array $entities, CarbonImmutable $today, CarbonImmutable $until, ?CarbonImmutable $since): array
    {
        $items = [];

        $rows = ComplianceRequirement::query()
            ->whereIn('legal_entity_id', $entities)
            ->current()
            ->applying()
            ->where(static fn ($query) => $query
                ->whereBetween('due_on', [self::firstOf($since), $until->toDateString()])
                ->orWhereBetween('next_review_on', [self::firstOf($since), $until->toDateString()]))
            // Without the text of what it asks for, which is long and on none of these lines.
            ->toBase()->get(['id', 'legal_entity_id', 'jurisdiction_id', 'module_key', 'title', 'title_ar', 'due_on', 'due_rule_version_id', 'next_review_on', 'status', 'owner_user_id']);

        $owners = self::ownersOf($rows);
        $isBetween = static fn (?string $day): bool => $day !== null && $day <= $until->toDateString() && ($since === null || $day >= $since->toDateString());

        foreach ($rows as $row) {
            $title = [(string) $row->title, (string) ($row->title_ar ?? $row->title)];
            $owner = $owners[$row->owner_user_id] ?? null;

            if ($isBetween($row->due_on) && $row->status !== RequirementVocabulary::MET) {
                $items[] = $this->item(
                    $row, DueItem::REQUIREMENT, (int) $row->id, 'due_on', (string) $row->module_key, $title,
                    ['Requirement due', 'موعد استيفاء المتطلب'],
                    $row->due_on, $today, $owner,
                    ruleVersionId: $row->due_rule_version_id === null ? null : (int) $row->due_rule_version_id,
                );
            }

            if ($isBetween($row->next_review_on)) {
                $items[] = $this->item(
                    $row, DueItem::REQUIREMENT, (int) $row->id, 'next_review_on', (string) $row->module_key, $title,
                    ['Next review', 'المراجعة التالية'],
                    $row->next_review_on, $today, $owner,
                );
            }
        }

        return $items;
    }

    /**
     * When each control is to be tested again, from its last test and how often it says it is.
     *
     * One that was never tested has no such date. It says "never tested" on its own line.
     *
     * @param  list<int>  $entities
     * @return list<DueItem>
     */
    private function controlTests(array $entities, CarbonImmutable $today, CarbonImmutable $until, ?CarbonImmutable $since): array
    {
        $items = [];

        $controls = ComplianceControl::query()
            ->whereIn('legal_entity_id', $entities)
            ->active()
            ->whereNotNull('test_frequency')
            ->withMax('tests as last_tested_on', 'tested_on')
            ->with('owner:id,name')
            ->get();

        foreach ($controls as $control) {
            $last = $control->getAttribute('last_tested_on');

            if ($last === null) {
                continue;
            }

            $next = self::nextTest(CarbonImmutable::parse((string) $last, $today->getTimezone()), (string) $control->test_frequency);

            if (! self::isBetween($next, $since, $until)) {
                continue;
            }

            $items[] = $this->item(
                $control, DueItem::CONTROL_TEST, (int) $control->id, 'test', Modules::INTERNAL_CONTROLS,
                [(string) $control->title, (string) $control->title_ar],
                ['Control to be tested again', 'موعد إعادة اختبار الضابط'],
                $next->toDateString(), $today, $control->owner,
            );
        }

        return $items;
    }

    /** As the database writes a day before every other, where nobody named the first. */
    private static function firstOf(?CarbonImmutable $since): string
    {
        return $since?->toDateString() ?? '-infinity';
    }

    private static function isBetween(CarbonImmutable $day, ?CarbonImmutable $since, CarbonImmutable $until): bool
    {
        return $day->toDateString() <= $until->toDateString() && ($since === null || $day->toDateString() >= $since->toDateString());
    }

    /** A month after the 31st is the last day of the next month, not a day in the one after it. */
    private static function nextTest(CarbonImmutable $last, string $frequency): CarbonImmutable
    {
        return match ($frequency) {
            ControlVocabulary::DAILY => $last->addDay(),
            ControlVocabulary::WEEKLY => $last->addWeek(),
            ControlVocabulary::MONTHLY => $last->addMonthsNoOverflow(1),
            ControlVocabulary::QUARTERLY => $last->addMonthsNoOverflow(3),
            default => $last->addMonthsNoOverflow(12),
        };
    }

    /**
     * @param  list<int>  $entities
     * @return list<DueItem>
     */
    private function exceptions(array $entities, CarbonImmutable $today, CarbonImmutable $until, ?CarbonImmutable $since): array
    {
        return array_values(ComplianceControlException::query()
            ->whereIn('legal_entity_id', $entities)
            ->stillOpen()
            ->whereBetween('target_date', [self::firstOf($since), $until->toDateString()])
            ->with(['control', 'owner:id,name'])
            ->get()
            ->map(fn (ComplianceControlException $row): DueItem => $this->item(
                $row, DueItem::CONTROL_EXCEPTION, (int) $row->id, 'target_date', Modules::INTERNAL_CONTROLS,
                [(string) $row->control?->title, (string) $row->control?->title_ar],
                ['Failed test to be put right', 'موعد معالجة إخفاق الاختبار'],
                $row->target_date->toDateString(), $today, $row->owner,
            ))->all());
    }

    /**
     * @param  list<int>  $entities
     * @return list<DueItem> Without the case's own title or reference: both can name a party.
     */
    private function cases(array $entities, CarbonImmutable $today, CarbonImmutable $until): array
    {
        $items = [];

        $cases = LegalCase::query()
            ->whereIn('legal_entity_id', $entities)
            ->authoritative()
            ->stillOpen()
            ->with('responsible:id,name')
            ->get();

        foreach ($cases as $case) {
            foreach ([
                'hearing_on' => ['Hearing', 'جلسة'],
                'action_deadline' => ['Last day to act', 'آخر يوم لاتخاذ إجراء'],
            ] as $column => $event) {
                $date = $case->getAttribute($column);

                if ($date === null || $date->toDateString() > $until->toDateString()
                    || ($column === 'hearing_on' && $date->toDateString() < $today->toDateString())) {
                    // A hearing that took place is not work left undone.
                    continue;
                }

                $items[] = $this->item(
                    $case, DueItem::LEGAL_CASE, (int) $case->id, $column, Modules::LEGAL_CASES,
                    ['Legal case', 'قضية قانونية'], $event,
                    $date->toDateString(), $today, $case->responsible,
                );
            }
        }

        return $items;
    }

    /**
     * @param  list<int>  $entities
     * @return list<DueItem>
     */
    private function steps(array $entities, CarbonImmutable $today, CarbonImmutable $until, ?CarbonImmutable $since): array
    {
        return array_values(ComplianceWorkflowRunStep::query()
            ->whereIn('legal_entity_id', $entities)
            ->whereIn('state', [WorkflowVocabulary::CURRENT, WorkflowVocabulary::AWAITING_APPROVAL])
            ->whereBetween('due_on', [self::firstOf($since), $until->toDateString()])
            ->whereHas('run', static fn ($run) => $run->where('state', WorkflowVocabulary::RUNNING))
            ->with(['owner:id,name', 'run'])
            ->get()
            ->map(fn (ComplianceWorkflowRunStep $step): DueItem => $this->item(
                // The run, because that is the page a step is worked on from.
                $step, DueItem::WORKFLOW_STEP, (int) $step->compliance_workflow_run_id, 'step.'.$step->id, Modules::COMPLIANCE_WORKFLOWS,
                [(string) $step->title, (string) ($step->title_ar ?? $step->title)],
                ['Workflow step', 'خطوة في مسار'],
                $step->due_on->toDateString(), $today, $step->owner,
            ))->all());
    }

    /**
     * @param  Model|\stdClass  $row  What the date stands on: it says whose the line is, and in which country.
     * @param  array{0: string, 1: string}  $title
     * @param  array{0: string, 1: string}  $event
     */
    private function item(
        Model|\stdClass $row,
        string $subject,
        int $subjectId,
        string $date,
        string $module,
        array $title,
        array $event,
        string $dueOn,
        CarbonImmutable $today,
        ?User $owner,
        ?int $ruleVersionId = null,
        ?string $kind = null,
        ?string $reference = null,
    ): DueItem {
        static $days = [];
        $held = $row instanceof Model ? $row->getAttributes() : (array) $row;
        $zone = $today->getTimezone();
        $counted = $today->toIso8601String().' '.$zone->getName();
        // One day at a time is remembered: thousands of entries fall on a few hundred dates.
        $days = isset($days[$counted]) ? $days : [$counted => []];

        return new DueItem(
            legalEntityId: (int) $held['legal_entity_id'],
            key: $subject.':'.$subjectId.':'.$date,
            subject: $subject,
            subjectId: $subjectId,
            module: $module,
            title: $title[0],
            titleAr: $title[1],
            event: $event[0],
            eventAr: $event[1],
            dueOn: $dueOn,
            daysLeft: $days[$counted][$dueOn] ??= (int) $today->diffInDays(CarbonImmutable::parse($dueOn, $zone), false),
            timezone: $zone->getName(),
            setByLaw: $ruleVersionId !== null,
            ruleVersionId: $ruleVersionId,
            ownerId: $owner === null ? null : (int) $owner->id,
            ownerName: $owner?->name,
            kind: $kind,
            reference: $reference,
            rowId: (int) $held['id'],
            // A control and a step of a workflow are of the entity, and of no country.
            jurisdictionId: isset($held['jurisdiction_id']) ? (int) $held['jurisdiction_id'] : null,
            checked: $row instanceof ComplianceRecord && $row->confirmed_at !== null,
        );
    }
}
