<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Due;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Legal\EntityClock;
use App\Domain\Legal\Modules\ComplianceModuleRegistry as Modules;
use App\Domain\Legal\Modules\Controls\ControlVocabulary;
use App\Domain\Legal\Modules\Requirements\RequirementVocabulary;
use App\Domain\Legal\Modules\Workflows\WorkflowVocabulary;
use App\Models\ComplianceControl;
use App\Models\ComplianceControlException;
use App\Models\ComplianceRecord;
use App\Models\ComplianceRecordDeadline;
use App\Models\ComplianceRequirement;
use App\Models\ComplianceWorkflowRunStep;
use App\Models\LegalCase;
use App\Models\LegalEntity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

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
     * @return array{items: list<DueItem>, not_confirmed: int} In the order of their dates.
     */
    public function ofSeveral(array $entities, int $withinDays, ?CarbonImmutable $now = null, array $subjects = DueItem::SUBJECTS, ?string $zone = null): array
    {
        $now ??= CarbonImmutable::now();
        $today = $now->setTimezone(BusinessTime::zone($zone))->startOfDay();
        $until = $today->addDays($withinDays);
        $items = [];
        $notConfirmed = 0;

        foreach ($subjects as $subject) {
            if ($subject === DueItem::RECORD) {
                [$records, $notConfirmed] = $this->records($entities, $today, $until);
                $items = [...$items, ...$records, ...$this->clocks($entities, $now, $until)];

                continue;
            }

            $items = [...$items, ...match ($subject) {
                DueItem::REQUIREMENT => $this->requirements($entities, $today, $until),
                DueItem::CONTROL_TEST => $this->controlTests($entities, $today, $until),
                DueItem::CONTROL_EXCEPTION => $this->exceptions($entities, $today, $until),
                DueItem::LEGAL_CASE => $this->cases($entities, $today, $until),
                DueItem::WORKFLOW_STEP => $this->steps($entities, $today, $until),
            }];
        }

        usort($items, static fn (DueItem $a, DueItem $b): int => [$a->dueOn, $a->key] <=> [$b->dueOn, $b->key]);

        return ['items' => $items, 'not_confirmed' => $notConfirmed];
    }

    /**
     * @param  list<int>  $entities
     * @return array{0: list<DueItem>, 1: int}
     */
    private function records(array $entities, CarbonImmutable $today, CarbonImmutable $until): array
    {
        $items = [];
        $notConfirmed = 0;

        $records = ComplianceRecord::query()
            ->whereIn('legal_entity_id', $entities)
            ->live()
            ->where(static function ($query) use ($until): void {
                foreach (array_keys(self::RECORD_DATES) as $column) {
                    $query->orWhereDate($column, '<=', $until->toDateString());
                }

                $query->orWhere(static fn ($kept) => $kept
                    ->whereNotNull('personal_data')->whereDate('retain_until', '<=', $until->toDateString()));
            })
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
                $date = $record->getAttribute($column);

                if ($date === null || $date->toDateString() > $until->toDateString()) {
                    continue;
                }

                $field = $kind->fieldIn($column);

                $items[] = $this->item(
                    $record, DueItem::RECORD, (int) $record->id, $column, $kind->module,
                    [(string) $record->label, (string) ($record->label_ar ?? $record->label)],
                    [$field->label ?? $event, $field->labelAr ?? $eventAr],
                    $date->toDateString(), $today, $record->owner,
                    kind: $kind->key,
                    // A reference is a number on a document, except where the document is a person's.
                    reference: $kind->namesPeople ? null : $record->reference,
                );
            }

            if ($record->getRawOriginal('personal_data') !== null && $record->retain_until !== null
                && $record->retain_until->toDateString() <= $until->toDateString()) {
                // Worth knowing beforehand: an entry still being worked on loses who it is about.
                $items[] = $this->item(
                    $record, DueItem::RECORD, (int) $record->id, 'retain_until', $kind->module,
                    [(string) $record->label, (string) ($record->label_ar ?? $record->label)],
                    ['Last day its personal data is kept', 'آخر يوم لحفظ بياناته الشخصية'],
                    $record->retain_until->toDateString(), $today, $record->owner,
                    kind: $kind->key,
                );
            }
        }

        return [$items, $notConfirmed];
    }

    /**
     * The clocks an approved rule started, counted in the time zone of the country that asks.
     *
     * @param  list<int>  $entities
     * @return list<DueItem>
     */
    private function clocks(array $entities, CarbonImmutable $now, CarbonImmutable $until): array
    {
        return array_values(ComplianceRecordDeadline::query()
            ->whereIn('legal_entity_id', $entities)
            ->dated()
            ->whereDate('due_on', '<=', $until->toDateString())
            ->whereHas('record', static fn ($record) => $record->live())
            ->with(['record.owner:id,name', 'jurisdiction'])
            ->get()
            ->map(function (ComplianceRecordDeadline $clock) use ($now): DueItem {
                $record = $clock->record;
                $kind = $record->definition();
                $zone = (string) ($clock->due_timezone ?? BusinessTime::zone());
                $country = $clock->jurisdiction;

                return $this->item(
                    $clock, DueItem::RECORD, (int) $record->id, 'clock.'.$clock->jurisdiction_id, (string) $record->module_key,
                    [(string) $record->label, (string) ($record->label_ar ?? $record->label)],
                    [
                        'Deadline set by law, '.($country?->name ?? ''),
                        'موعد يحدده القانون، '.($country?->name_ar ?? $country?->name ?? ''),
                    ],
                    $clock->due_on->toDateString(), $now->setTimezone($zone)->startOfDay(), $record->owner,
                    ruleVersionId: (int) $clock->legal_rule_version_id,
                    kind: $kind?->key,
                );
            })->all());
    }

    /**
     * @param  list<int>  $entities
     * @return list<DueItem>
     */
    private function requirements(array $entities, CarbonImmutable $today, CarbonImmutable $until): array
    {
        $items = [];

        $rows = ComplianceRequirement::query()
            ->whereIn('legal_entity_id', $entities)
            ->current()
            ->applying()
            ->where(static fn ($query) => $query
                ->whereDate('due_on', '<=', $until->toDateString())
                ->orWhereDate('next_review_on', '<=', $until->toDateString()))
            ->with('owner:id,name')
            ->get();

        foreach ($rows as $row) {
            $title = [(string) $row->title, (string) ($row->title_ar ?? $row->title)];

            if ($row->due_on !== null && $row->due_on->toDateString() <= $until->toDateString()
                && $row->status !== RequirementVocabulary::MET) {
                $items[] = $this->item(
                    $row, DueItem::REQUIREMENT, (int) $row->id, 'due_on', (string) $row->module_key, $title,
                    ['Requirement due', 'موعد استيفاء المتطلب'],
                    $row->due_on->toDateString(), $today, $row->owner,
                    ruleVersionId: $row->due_rule_version_id === null ? null : (int) $row->due_rule_version_id,
                );
            }

            if ($row->next_review_on !== null && $row->next_review_on->toDateString() <= $until->toDateString()) {
                $items[] = $this->item(
                    $row, DueItem::REQUIREMENT, (int) $row->id, 'next_review_on', (string) $row->module_key, $title,
                    ['Next review', 'المراجعة التالية'],
                    $row->next_review_on->toDateString(), $today, $row->owner,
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
    private function controlTests(array $entities, CarbonImmutable $today, CarbonImmutable $until): array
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

            if ($next->greaterThan($until)) {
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
    private function exceptions(array $entities, CarbonImmutable $today, CarbonImmutable $until): array
    {
        return array_values(ComplianceControlException::query()
            ->whereIn('legal_entity_id', $entities)
            ->stillOpen()
            ->whereDate('target_date', '<=', $until->toDateString())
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
    private function steps(array $entities, CarbonImmutable $today, CarbonImmutable $until): array
    {
        return array_values(ComplianceWorkflowRunStep::query()
            ->whereIn('legal_entity_id', $entities)
            ->whereIn('state', [WorkflowVocabulary::CURRENT, WorkflowVocabulary::AWAITING_APPROVAL])
            ->whereDate('due_on', '<=', $until->toDateString())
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
     * @param  Model  $row  What the date stands on: it says whose the line is, and in which country.
     * @param  array{0: string, 1: string}  $title
     * @param  array{0: string, 1: string}  $event
     */
    private function item(
        Model $row,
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
        $zone = $today->getTimezone();

        return new DueItem(
            legalEntityId: (int) $row->getAttribute('legal_entity_id'),
            key: $subject.':'.$subjectId.':'.$date,
            subject: $subject,
            subjectId: $subjectId,
            module: $module,
            title: $title[0],
            titleAr: $title[1],
            event: $event[0],
            eventAr: $event[1],
            dueOn: $dueOn,
            daysLeft: (int) $today->diffInDays(CarbonImmutable::parse($dueOn, $zone), false),
            timezone: $zone->getName(),
            setByLaw: $ruleVersionId !== null,
            ruleVersionId: $ruleVersionId,
            ownerId: $owner === null ? null : (int) $owner->id,
            ownerName: $owner?->name,
            kind: $kind,
            reference: $reference,
            rowId: (int) $row->getKey(),
            // A control and a step of a workflow are of the entity, and of no country.
            jurisdictionId: isset($row->getAttributes()['jurisdiction_id']) ? (int) $row->getAttributes()['jurisdiction_id'] : null,
            checked: $row instanceof ComplianceRecord && $row->confirmed_at !== null,
        );
    }
}
