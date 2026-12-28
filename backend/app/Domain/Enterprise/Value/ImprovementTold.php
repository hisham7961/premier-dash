<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Value;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Enterprise\Assurance\LeakTold;
use App\Domain\Enterprise\Tower\RequestsOfTheCenter;
use App\Domain\Enterprise\Trust\FigureNow;
use App\Domain\Enterprise\Written\People;
use App\Domain\Fabric\Identity\DecisionRefused;
use App\Domain\Money\Money;
use App\Domain\Strategy\Board\BoardPages;
use App\Domain\Strategy\Board\PacketMaker;
use App\Domain\Strategy\Figures\CompanyFigures;
use App\Domain\Strategy\Said;
use App\Models\EnterpriseImprovement;
use App\Models\EnterpriseImprovementLink;
use App\Models\EnterpriseImprovementOverlap;
use App\Models\EnterpriseImprovementStep;
use App\Models\EnterpriseLeak;
use App\Models\EnterpriseValue;
use App\Models\FabricCase;
use App\Models\LegalEntity;
use App\Models\StrategyDecision;
use App\Models\StrategyIncident;
use App\Models\StrategyInitiative;
use App\Models\StrategyOpportunity;
use App\Models\Task;
use App\Models\User;
use App\Models\WhatIfScenario;

/** One improvement as somebody works on it: what it is, how far it came, what each word says it is worth, and what this reader may do next. */
final readonly class ImprovementTold
{
    private const int STEPS = 60;

    public function __construct(private Links $links, private Lessons $lessons, private CompanyFigures $figures) {}

    public static function title(EnterpriseImprovement $its): Said
    {
        return $its->titled !== null ? Said::fromKept($its->titled) : Said::of('enterprise_assure.as_told', ['what' => (string) $its->title]);
    }

    /** @return array<string, mixed> */
    public function one(EnterpriseImprovement $its, LegalEntity $company, User $reader): array
    {
        $its->load(['values.writer', 'owner', 'assignee', 'approver', 'doer', 'lessonAuthor', 'lessonReader', 'links', 'joinedTo']);
        $standing = $its->values->whereNull('ended_at')->keyBy('kind');

        return [
            'id' => (int) $its->id, 'kind' => $its->kind, 'cause' => $its->cause, 'about' => $its->about, 'title' => self::title($its), 'stage' => $its->stage, 'areas' => $its->areas, 'from_day' => $its->from_day->toDateString(), 'until_day' => $its->until_day->toDateString(),
            'found' => $its->found, 'options' => $its->options, 'recommended' => $its->recommended, 'measure' => $this->measure($its), 'currency' => $its->currency === null ? null : trim($its->currency),
            'owner' => self::person($its->owner), 'assignee' => self::person($its->assignee), 'asked' => ! $its->isAsked() ? null : ['where' => $its->approval_id === null ? 'board' : 'approvals', 'link' => $its->approval_id === null ? $this->decisionOf($its) : RequestsOfTheCenter::page((int) $its->approval_id, (int) $company->id, $reader)],
            'approved_by' => $its->approver?->name, 'approved_at' => $its->approved_at?->toIso8601ZuluString(), 'done_on' => $its->done_on?->toDateString(), 'done_by' => $its->doer?->name, 'done_note' => $its->done_note, 'look_on' => $its->look_on?->toDateString(), 'outcome' => $its->outcome,
            'values' => array_map(fn (string $kind): array => ['kind' => $kind] + ($standing->has($kind) ? self::value($standing[$kind]) : ['amount' => null]), EnterpriseValue::KINDS),
            'earlier' => $its->values->whereNotNull('ended_at')->sortByDesc('id')->take(10)->map(static fn (EnterpriseValue $one): array => ['kind' => $one->kind] + self::value($one))->values()->all(),
            'links' => $its->links->map(fn (EnterpriseImprovementLink $one): array => $this->link($one, $company, $reader))->all(), 'overlaps' => $this->overlaps($its), 'steps' => $this->steps($its),
            'lesson' => $its->lesson === null ? null : ['text' => $its->lesson, 'language' => $its->lesson_language, 'state' => $its->lesson_state, 'by' => $its->lessonAuthor?->name, 'read_by' => $its->lessonReader?->name], 'before' => $this->before($company, $its->cause, (int) $its->id),
            'joined_to' => $its->joinedTo === null ? null : ['id' => (int) $its->joined_to_id, 'title' => self::title($its->joinedTo)], 'ended_at' => $its->ended_at?->toIso8601ZuluString(), 'ended_why' => $its->joined_to_id === null ? $its->ended_why : null,
            'may' => $this->may($its, $reader), 'lock_version' => (int) $its->lock_version,
        ];
    }

    /** @return array<string, mixed> what somebody chooses from when they work on one */
    public function choices(LegalEntity $company, User $reader): array
    {
        $figures = array_values(array_filter($this->figures->offered($company), fn (string $one): bool => array_all($this->figures->needs($company, [$one]), static fn (string $need): bool => CompanyAuthority::holdsForEntity($reader, $need, (int) $company->id))));

        return [
            'causes' => Causes::ALL, 'areas' => Causes::AREAS, 'kinds' => EnterpriseImprovement::KINDS, 'currency' => FigureNow::currencyOf($company), 'figures' => array_map(static fn (string $one): array => ['key' => $one, 'name' => self::named($one)], $figures),
            'people' => People::toChoose($company),
            'others' => EnterpriseImprovement::query()->where('legal_entity_id', $company->id)->whereNull('ended_at')->orderByDesc('id')->limit(200)->get()->map(static fn (EnterpriseImprovement $one): array => ['id' => (int) $one->id, 'title' => self::title($one), 'stage' => $one->stage])->all(),
        ];
    }

    /** @return list<array<string, mixed>> what this company learned from others of this cause */
    public function before(LegalEntity $company, string $cause, ?int $but = null): array
    {
        return $this->lessons->of($company, $cause, $but)->load(['values' => static fn ($some) => $some->whereNull('ended_at')->where('kind', EnterpriseValue::VERIFIED)])
            ->map(static fn (EnterpriseImprovement $one): array => ['id' => (int) $one->id, 'title' => self::title($one), 'lesson' => $one->lesson, 'outcome' => $one->outcome, 'verified' => Ledger::amount($one->values->first()), 'ended_on' => $one->ended_at?->toDateString()])->all();
    }

    private static function named(string $metric): Said
    {
        return Said::of('enterprise_assure.as_told', ['what' => PacketMaker::nameOf($metric)]);
    }

    /** @return array{id: int, name: string}|null */
    private static function person(?User $one): ?array
    {
        return $one === null ? null : ['id' => (int) $one->id, 'name' => $one->name];
    }

    /** @return array<string, mixed> */
    private static function value(EnterpriseValue $one): array
    {
        $cost = $one->cost === null ? Metric::unavailable(Unavailable::NOBODY_RECORDED_IT) : Metric::ok(Money::fromDatabase($one->cost, $one->money()));
        $ground = $one->ground;

        return [
            'version' => (int) $one->version, 'amount' => Ledger::amount($one), 'cost' => $cost, 'net' => Ledger::net($one), 'from' => $one->amount_from, 'to' => $one->amount_to, 'cost_said' => $one->cost, 'from_day' => $one->from_day->toDateString(), 'until_day' => $one->until_day->toDateString(),
            'ground' => ['by' => $ground['by'] ?? Amount::PERSON] + (! isset($ground['metric']) ? [] : ['name' => self::named($ground['metric']), 'before' => self::read($ground['before'] ?? null), 'after' => self::read($ground['after'] ?? null)]),
            'beside' => $one->beside, 'note' => $one->note, 'by' => $one->writer?->name, 'at' => $one->written_at->toIso8601ZuluString(),
            'moved' => $one->moved_at === null ? null : ['at' => $one->moved_at->toIso8601ZuluString(), 'amount' => Metric::ok(Money::fromDatabase($one->moved_to['amount'], $one->money()))],
        ];
    }

    /** @return array<string, mixed>|null */
    private static function read(?array $kept): ?array
    {
        return $kept === null ? null : ['value' => isset($kept['metric']) ? Metric::fromKept($kept['metric']) : null, 'waits' => isset($kept['waits']) ? Said::fromKept($kept['waits']) : null, 'from' => $kept['from'], 'to' => $kept['to']];
    }

    /** @return array<string, mixed>|null */
    private function measure(EnterpriseImprovement $its): ?array
    {
        return $its->measure === null ? null : ['metric' => $its->measure['metric'], 'name' => self::named($its->measure['metric']), 'higher_is_better' => $its->measure['higher_is_better'], 'from' => $its->measure['from'], 'to' => $its->measure['to'], 'before' => self::read($its->measure['before'])];
    }

    /** A record this reader may not open is there without a name. */
    private function link(EnterpriseImprovementLink $one, LegalEntity $company, User $reader): array
    {
        $its = ['id' => (int) $one->id, 'kind' => $one->kind, 'record_id' => null, 'name' => null, 'link' => null];

        try {
            $record = $one->kind === EnterpriseImprovementLink::TASK ? Task::query()->find($one->record_id) : $this->links->record((int) $company->id, $one->kind, (int) $one->record_id, $reader);
        } catch (DecisionRefused) {
            $record = null;
        }

        $at = '?entity='.$company->id;
        // A person wrote it in one language; a guardian and a finder of chances tell what they found in both.
        $plain = static fn (string|array|null $what): Said => Said::of('enterprise_assure.as_told', ['what' => $what ?? '']);

        [$name, $link] = match (true) {
            $record instanceof Task => [$plain($record->title), '/legal/inbox?task='.$record->id],
            $record instanceof FabricCase => [Said::of('enterprise_ties.kinds.'.$record->kind), '/enterprise/cases/'.$record->id.$at],
            $record instanceof EnterpriseLeak => [LeakTold::kind($record->kind), LeakTold::page($record)],
            $record instanceof StrategyDecision => [$record->question === null ? Said::fromKept($record->asked) : $plain($record->question), BoardPages::decision($record, (int) $company->id)],
            $record instanceof StrategyIncident => [$plain($record->titled), '/strategy/incidents/'.$record->id.$at],
            $record instanceof StrategyOpportunity => [$plain($record->titled), '/strategy/pipeline/'.$record->id.$at],
            $record instanceof StrategyInitiative => [$plain($record->name), null],
            $record instanceof WhatIfScenario => [$plain($record->name), '/what-if'],
            default => [null, null],
        };

        return $name === null ? $its : ['record_id' => (int) $one->record_id, 'name' => $name, 'link' => $link] + $its;
    }

    private function decisionOf(EnterpriseImprovement $its): ?string
    {
        $asked = Improvements::broughtTo($its);

        return $asked === null ? null : BoardPages::decision((int) $asked->id, (int) $its->legal_entity_id);
    }

    /** @return list<array<string, mixed>> */
    private function overlaps(EnterpriseImprovement $its): array
    {
        $some = EnterpriseImprovementOverlap::query()->with(['first', 'second', 'sayer'])->where('legal_entity_id', $its->legal_entity_id)->where(static fn ($one) => $one->where('first_id', $its->id)->orWhere('second_id', $its->id))->orderBy('id')->get();

        return $some->map(static function (EnterpriseImprovementOverlap $one) use ($its): ?array {
            $isLater = (int) $one->second_id === (int) $its->id;
            $other = $isLater ? $one->first : $one->second;

            return $other === null || $other->stage === EnterpriseImprovement::DROPPED ? null : ['with' => ['id' => (int) $other->id, 'title' => self::title($other), 'stage' => $other->stage], 'state' => $one->state, 'share' => $one->share === null ? null : rtrim(rtrim($one->share, '0'), '.'), 'is_later' => $isLater, 'seen_by' => $one->seen_by, 'why' => $one->why, 'by' => $one->sayer?->name];
        })->filter()->values()->all();
    }

    /** @return list<array<string, mixed>> the last one first */
    private function steps(EnterpriseImprovement $its): array
    {
        return EnterpriseImprovementStep::query()->with('maker')->where('enterprise_improvement_id', $its->id)->orderByDesc('id')->limit(self::STEPS)->get()
            ->map(static fn (EnterpriseImprovementStep $one): array => ['what' => $one->what, 'stage' => $one->stage, 'by' => $one->maker?->name, 'why' => $one->why, 'at' => $one->made_at->toIso8601ZuluString()])->all();
    }

    /** @return list<string> what may be done now, by this person */
    private function may(EnterpriseImprovement $its, User $reader): array
    {
        $holds = static fn (string $right): bool => CompanyAuthority::holdsForEntity($reader, $right, (int) $its->legal_entity_id);
        $isWork = in_array($its->stage, Improvements::OPEN_WORK, true) && ! $its->isAsked();
        $isMeasured = $its->values->contains(static fn (EnterpriseValue $one): bool => $one->kind === EnterpriseValue::MEASURED && $one->ended_at === null);
        $isTheirs = in_array((int) $reader->id, Hands::inTheResult($its), true);
        $acts = $its->isOver() ? [] : [
            'look_into' => $isWork, 'find' => $isWork, 'judge_by' => $isWork, 'recommend' => $isWork, 'link' => true, 'hand' => ! $its->isAsked(),
            'ask' => $its->stage === EnterpriseImprovement::RECOMMENDED && $isWork, 'to_board' => $its->stage === EnterpriseImprovement::RECOMMENDED && $isWork && $holds(P::STRATEGY_VIEW), 'ask_no_more' => $its->isAsked() && (int) $its->asked_by === (int) $reader->id,
            'assign' => in_array($its->stage, [EnterpriseImprovement::APPROVED, EnterpriseImprovement::ASSIGNED], true), 'carry_out' => in_array($its->stage, [EnterpriseImprovement::APPROVED, EnterpriseImprovement::ASSIGNED], true),
            'measure' => in_array($its->stage, [EnterpriseImprovement::CARRIED_OUT, EnterpriseImprovement::VERIFIED], true), 'say_overlap' => true, 'join' => ! $its->isPast(EnterpriseImprovement::CARRIED_OUT) && ! $its->isAsked(),
            'write_lesson' => $its->stage === EnterpriseImprovement::VERIFIED && $its->lesson_state !== Lessons::PROPOSED, 'read_lesson' => $its->lesson_state === Lessons::PROPOSED && (int) $its->lesson_by !== (int) $reader->id, 'drop' => ! $its->isPast(EnterpriseImprovement::VERIFIED) && ! $its->isAsked(),
        ];

        return [
            ...($holds(P::ENTERPRISE_IMPROVE) ? array_keys(array_filter($acts)) : []),
            ...(! $its->isOver() && $isMeasured && ! $isTheirs && $holds(P::ENTERPRISE_VERIFY_VALUE) ? ['verify'] : []),
        ];
    }
}
