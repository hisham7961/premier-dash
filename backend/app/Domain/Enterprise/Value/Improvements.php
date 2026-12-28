<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Value;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions as P;
use App\Domain\Approvals\ApprovalDigest;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Fabric\Identity\DecisionRefused;
use App\Domain\Legal\Work\TaskBoard;
use App\Domain\Strategy\Center\StrategySwitch;
use App\Domain\Strategy\Contracts\Proposal;
use App\Domain\Strategy\Contracts\Severity;
use App\Domain\Strategy\Contracts\TheBoard;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Said;
use App\Models\EnterpriseImprovement;
use App\Models\EnterpriseImprovementLink;
use App\Models\EnterpriseValue;
use App\Models\LegalEntity;
use App\Models\StrategyDecision;
use App\Models\StrategyDecisionVersion;
use App\Models\Task;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * The one place where an improvement is opened and moved on. One cause for one thing is one improvement, whoever sees it.
 *
 * Its stage follows from what was done. It is approved in the approval center or on the decision board and never here, it is
 * carried out by people outside who write down that they did, and what it was worth is said in {@see Results}.
 */
final readonly class Improvements
{
    private const string ORIGIN = 'enterprise.improvement:';

    /** What the board has said yes or no to. */
    private const array ANSWERED = [StrategyDecision::APPROVED, StrategyDecision::IN_PROGRESS, StrategyDecision::REJECTED];

    public function __construct(private Values $values, private Links $links, private ApprovalGate $gate, private TheBoard $board, private CompanyKnowledge $knowledge, private StrategySwitch $strategy, private TaskBoard $tasks, private AuditLogger $audit, private EntityClock $clock) {}

    /**
     * Seen before, it is the same one, with one more area and record. What it is worth is not counted a second time: the
     * amount that stands stays, and the other one is written into its steps.
     *
     * @throws DecisionRefused
     */
    public function open(LegalEntity $company, ImprovementDraft $draft, ?User $by): EnterpriseImprovement
    {
        in_array($draft->cause, Causes::ALL, true) && in_array($draft->area, Causes::AREAS, true) && Causes::about($draft->about) !== '' || throw new DecisionRefused('no_such_cause');

        return DB::transaction(function () use ($company, $draft, $by): EnterpriseImprovement {
            // Two that see the same at one moment wait for each other here.
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ["enterprise-improvement-{$company->id}-{$draft->causeKey()}"]);
            $needs = array_merge($draft->needs, ...array_map(fn (array $one): array => $by === null ? [] : Links::needs($one['kind'], $this->links->record((int) $company->id, $one['kind'], $one['id'], $by)), $draft->links));
            $stands = EnterpriseImprovement::query()->whateverItNeeds()->where(['legal_entity_id' => $company->id, 'cause_key' => $draft->causeKey()])->whereNull('ended_at')->lockForUpdate()->first();
            // That there is one somebody may not read is not told to them, and it is not opened a second time either.
            $stands !== null && $by !== null && ! $stands->mayBeReadBy($by) && throw new DecisionRefused('is_followed_already', 409);
            $isNew = $stands === null;
            $its = $stands ?? EnterpriseImprovement::query()->create([
                'legal_entity_id' => $company->id, 'kind' => $draft->kind, 'cause' => $draft->cause, 'about' => Causes::about($draft->about), 'cause_key' => $draft->causeKey(), 'from_day' => $draft->from, 'until_day' => $draft->until, 'areas' => [$draft->area],
                'titled' => $draft->title instanceof Said ? $draft->title->toKept() : null, 'title' => $draft->title instanceof Said ? null : $draft->title, 'needs' => array_values(array_unique($needs)), 'opened_by' => $by?->id, 'owner_id' => $by?->id,
            ])->refresh();

            // Whoever holds less than the new record asks keeps what they could read; the record itself is shown to those who may.
            $isNew || $its->forceFill(['areas' => array_values(array_unique([...$its->areas, $draft->area])), 'from_day' => min($its->from_day->toDateString(), $draft->from), 'until_day' => max($its->until_day->toDateString(), $draft->until), 'needs' => array_values(array_unique([...$its->needs, ...$needs])), 'lock_version' => $its->lock_version + 1])->save();

            foreach ($draft->links as $one) {
                $this->links->hang($its, $one['kind'], $one['id'], $draft->area, $by);
            }

            if ($draft->estimated !== null) {
                $this->values->standing($its, EnterpriseValue::ESTIMATED) === null ? $this->values->write($its, EnterpriseValue::ESTIMATED, $draft->estimated, $by) : null;
            }

            Steps::write($its, $isNew ? 'opened' : 'seen_again', $by, with: ['area' => $draft->area] + ($isNew || $draft->estimated === null ? [] : ['from' => $draft->estimated->from, 'to' => $draft->estimated->to, 'currency' => $draft->estimated->currency]));
            $this->audit->log($isNew ? 'enterprise.improvement.opened' : 'enterprise.improvement.seen_again', $its, [], ['cause' => $draft->cause, 'area' => $draft->area], $by);

            return $its->refresh();
        });
    }

    /** What was found out about it, by whoever looked. */
    public function found(EnterpriseImprovement $one, int $seen, string $found, User $by): EnterpriseImprovement
    {
        return $this->move($one, $seen, 'investigated', $by, static fn (): array => ['found' => $found], self::OPEN_WORK, EnterpriseImprovement::INVESTIGATED);
    }

    public function owner(EnterpriseImprovement $one, int $seen, User $owner, User $by): EnterpriseImprovement
    {
        return $this->move($one, $seen, 'handed', $by, function (EnterpriseImprovement $its) use ($owner): array {
            $this->mayWorkOn($owner, $its);

            return ['owner_id' => $owner->id];
        }, self::NOT_OVER, with: ['from' => $one->owner_id, 'to' => (int) $owner->id]);
    }

    /** One more record it hangs on. A scenario makes it simulated: what would come of it was worked out before anybody did it. */
    public function link(EnterpriseImprovement $one, int $seen, string $kind, int $id, User $by): EnterpriseImprovement
    {
        return $this->move($one, $seen, 'linked', $by, function (EnterpriseImprovement $its) use ($kind, $id, $by): array {
            $needs = Links::needs($kind, $this->links->record((int) $its->legal_entity_id, $kind, $id, $by));
            $this->links->hang($its, $kind, $id, null, $by);

            return ['needs' => array_values(array_unique([...$its->needs, ...$needs]))];
        }, self::NOT_OVER, $kind === EnterpriseImprovementLink::SCENARIO ? EnterpriseImprovement::SIMULATED : null, ['kind' => $kind]);
    }

    /**
     * What could be done, which of it is recommended and what that is thought to be worth.
     *
     * @param  list<array{name: string, says: string}>  $options  the first one is number 0
     */
    public function recommend(EnterpriseImprovement $one, int $seen, array $options, int $which, Amount $estimated, User $by): EnterpriseImprovement
    {
        isset($options[$which]) || throw new DecisionRefused('no_such_option');

        return $this->move($one, $seen, 'recommended', $by, function (EnterpriseImprovement $its) use ($options, $which, $estimated, $by): array {
            $this->values->write($its, EnterpriseValue::ESTIMATED, $estimated, $by);

            return ['options' => $options, 'recommended' => $which];
        }, self::OPEN_WORK, EnterpriseImprovement::RECOMMENDED);
    }

    /** Asks for a yes in the approval center. Somebody else gives it, to exactly this. */
    public function ask(EnterpriseImprovement $one, int $seen, User $by): EnterpriseImprovement
    {
        return $this->move($one, $seen, 'asked', $by, function (EnterpriseImprovement $its) use ($by): array {
            [$request, $problems] = $this->gate->request(ApprovalOperation::ENTERPRISE_IMPROVEMENT_APPROVE, $by, $this->asked($its), legalEntityId: (int) $its->legal_entity_id, subjectType: EnterpriseImprovement::class, subjectId: (int) $its->id, subjectVersion: (string) $its->lock_version);

            return ['asked_by' => $by->id, 'approval_id' => $request?->id ?? throw new DecisionRefused($problems[0] ?? 'not_asked')];
        }, [EnterpriseImprovement::RECOMMENDED], mayBeAsked: false);
    }

    /** Takes it to the decision board, where its yes counts here as well. Asked twice, it is the same question. */
    public function bringToTheBoard(EnterpriseImprovement $one, int $seen, User $by): EnterpriseImprovement
    {
        $company = $one->legalEntity()->firstOrFail();
        $this->strategy->isOnFor($company) && CompanyAuthority::holdsForEntity($by, P::STRATEGY_VIEW, (int) $company->id) || throw new DecisionRefused('strategy_is_closed');

        return $this->move($one, $seen, 'brought_to_the_board', $by, function (EnterpriseImprovement $its) use ($company, $by): array {
            $decision = $this->board->propose($this->knowledge->of($company), new Proposal('other', self::question($its), Severity::MEDIUM, self::ORIGIN.$its->id, self::page($its), options: array_map(static fn (array $one): array => ['name' => $one['name'], 'what' => $one['says']], $its->options), needs: array_values(array_unique([P::ENTERPRISE_VIEW_OPERATIONS, ...$its->needs]))), $by);
            // One that is answered already would answer this as well.
            in_array(StrategyDecision::query()->whateverItNeeds()->whereKey($decision)->value('state'), self::ANSWERED, true) && throw new DecisionRefused('board_has_decided', 409);
            $this->links->hang($its, EnterpriseImprovementLink::DECISION, $decision, null, $by);

            return ['asked_by' => $by->id, 'asked_digest' => ApprovalDigest::of($this->asked($its))];
        }, [EnterpriseImprovement::RECOMMENDED], mayBeAsked: false);
    }

    /** What the board is asked: with what it is thought to be worth and what it costs, for the yes is to that as well. */
    private function question(EnterpriseImprovement $its): Said
    {
        $worth = $this->values->standing($its, EnterpriseValue::ESTIMATED) ?? throw new DecisionRefused('no_estimate');
        $plain = static fn (string $amount): string => BigDecimal::of($amount)->toScale(3, RoundingMode::HalfUp)->strippedOfTrailingZeros()->__toString();
        [$from, $to] = [$plain($worth->amount_from), $plain($worth->amount_to)];

        return Said::of('enterprise_assure.board.asked', [
            'title' => ImprovementTold::title($its), 'currency' => $worth->money(), 'worth' => $from === $to ? $from : Said::of('enterprise_assure.board.between', ['from' => $from, 'to' => $to]),
            'cost' => $worth->cost === null ? Said::of('enterprise_assure.board.cost_unknown') : Said::of('enterprise_assure.board.costs', ['cost' => $plain($worth->cost), 'currency' => $worth->money()]),
        ]);
    }

    /** What was asked is asked no more, so that it can be written otherwise. The question goes from the board as well, unless the board has answered it. */
    public function askNoMore(EnterpriseImprovement $one, int $seen, User $by): EnterpriseImprovement
    {
        $one->approval_id === null || $this->gate->withdraw((int) $one->approval_id, $by, null);

        return $one->approval_id !== null ? $one->refresh() : $this->move($one, $seen, 'asked_no_more', $by, function (EnterpriseImprovement $its) use ($by): array {
            $its->approval_id === null || throw new DecisionRefused('changed_meanwhile', 409);
            $this->takeFromTheBoard($its, $by);

            return ['asked_by' => null, 'asked_digest' => null];
        }, [EnterpriseImprovement::RECOMMENDED], mayBeAsked: true);
    }

    /** @throws DecisionRefused where the board has answered: that is heard and not taken back */
    private function takeFromTheBoard(EnterpriseImprovement $its, User $by): void
    {
        $asked = self::broughtTo($its);
        $isOver = static fn (?StrategyDecision $one): bool => $one === null || in_array($one->state, [StrategyDecision::CLOSED, StrategyDecision::OUTCOME_MEASURED], true);

        if ($isOver($asked)) {
            return;
        }

        in_array($asked->state, self::ANSWERED, true) && throw new DecisionRefused('board_has_decided', 409);
        $this->board->takeBack((int) $asked->id, $by);
        $isOver(self::broughtTo($its)) || throw new DecisionRefused('stays_on_the_board', 409);
    }

    /** The question that was brought to the board for it, and none that somebody hung on it by hand. */
    public static function broughtTo(EnterpriseImprovement $its): ?StrategyDecision
    {
        return StrategyDecision::query()->whateverItNeeds()->where('legal_entity_id', $its->legal_entity_id)->where('origin_key', hash('sha256', self::ORIGIN.$its->id))->orderByDesc('id')->first();
    }

    /** Somebody is asked to look into it, by a task on the one board. */
    public function lookInto(EnterpriseImprovement $one, int $seen, User $who, string $what, ?string $until, User $by): EnterpriseImprovement
    {
        return $this->move($one, $seen, 'to_be_looked_into', $by, function (EnterpriseImprovement $its) use ($who, $what, $until, $by): array {
            $this->mayWorkOn($who, $its);
            $this->task($its, ImprovementWork::LOOK, $who, $what, $until, $by);

            return [];
        }, self::OPEN_WORK);
    }

    /** Who does it outside, by a task on the one board. The platform does nothing of it. */
    public function assign(EnterpriseImprovement $one, int $seen, User $to, ?string $until, User $by): EnterpriseImprovement
    {
        return $this->move($one, $seen, 'assigned', $by, function (EnterpriseImprovement $its) use ($to, $until, $by): array {
            $this->mayWorkOn($to, $its);
            $this->task($its, ImprovementWork::DO, $to, (string) ($its->options[$its->recommended]['says'] ?? ''), $until, $by);

            return ['assigned_to' => $to->id];
        }, [EnterpriseImprovement::APPROVED, EnterpriseImprovement::ASSIGNED], EnterpriseImprovement::ASSIGNED, ['to' => (int) $to->id]);
    }

    /**
     * That it was done, by whoever did it or saw it done, what it cost to do and how much of what was approved it is.
     *
     * @throws DecisionRefused
     */
    public function carriedOut(EnterpriseImprovement $one, int $seen, string $on, string $note, Amount $worth, string $lookOn, User $by): EnterpriseImprovement
    {
        $on <= $this->clock->today($one->legalEntity()->firstOrFail())->toDateString() || throw new DecisionRefused('not_done_yet');
        $lookOn > $on || throw new DecisionRefused('looked_at_too_early');

        return $this->move($one, $seen, 'carried_out', $by, function (EnterpriseImprovement $its) use ($on, $note, $worth, $lookOn, $by): array {
            $this->values->write($its, EnterpriseValue::CARRIED_OUT, $worth, $by);

            return ['done_on' => $on, 'done_by' => $by->id, 'done_note' => $note, 'look_on' => $lookOn];
        }, [EnterpriseImprovement::APPROVED, EnterpriseImprovement::ASSIGNED], EnterpriseImprovement::CARRIED_OUT);
    }

    /** It is not gone on with. What it holds may be followed by another one, and that it was there stays to be read. */
    public function drop(EnterpriseImprovement $one, int $seen, string $why, User $by): EnterpriseImprovement
    {
        return $this->move($one, $seen, 'dropped', $by, function (EnterpriseImprovement $its) use ($why, $by): array {
            $its->isPast(EnterpriseImprovement::VERIFIED) && throw new DecisionRefused('not_in_this_state', 409);

            return $this->end($its, $why, $by);
        }, self::NOT_OVER, EnterpriseImprovement::DROPPED, note: $why);
    }

    /** Two that are one: what this one hangs on goes to the other, and its amounts are counted no more. */
    public function joinTo(EnterpriseImprovement $one, int $seen, EnterpriseImprovement $other, User $by): EnterpriseImprovement
    {
        $one->id !== $other->id && $one->legal_entity_id === $other->legal_entity_id || throw new DecisionRefused('not_with_itself');

        return DB::transaction(function () use ($one, $seen, $other, $by): EnterpriseImprovement {
            // Always the older one first, so that two people who join them the other way round wait and do not lock each other out.
            $held = EnterpriseImprovement::query()->whereKey([$one->id, $other->id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $into = $held[$other->id] ?? throw new DecisionRefused('not_here', 404);
            $into->isOver() && throw new DecisionRefused('not_in_this_state', 409);
            $links = $one->links()->where('holds', true)->get();
            $gone = $this->move($one, $seen, 'joined', $by, function (EnterpriseImprovement $its) use ($into, $by): array {
                $its->isPast(EnterpriseImprovement::CARRIED_OUT) && throw new DecisionRefused('done_already', 409);

                return ['joined_to_id' => $into->id] + $this->end($its, 'joined', $by);
            }, self::NOT_OVER, EnterpriseImprovement::DROPPED, ['to' => (int) $into->id]);

            foreach ($links as $link) {
                $this->links->hang($into, $link->kind, (int) $link->record_id, $link->area, $by, $link->came_before);
            }

            $into->forceFill(['areas' => array_values(array_unique([...$into->areas, ...$one->areas])), 'needs' => array_values(array_unique([...$into->needs, ...$one->needs])), 'lock_version' => $into->lock_version + 1])->save();
            Steps::write($into, 'took_in', $by, with: ['from' => (int) $one->id]);

            return $gone;
        });
    }

    /** A yes given elsewhere: in the approval center, or on the board. What is approved is the amount as it was asked. */
    public function isApproved(EnterpriseImprovement $its, User $by, string $where): void
    {
        $stands = $this->values->standing($its, EnterpriseValue::ESTIMATED);
        $stands === null || $this->values->again($its, EnterpriseValue::APPROVED, $stands, $by);
        $its->forceFill(['stage' => EnterpriseImprovement::APPROVED, 'approved_by' => $by->id, 'approved_at' => now(), 'lock_version' => $its->lock_version + 1])->save();
        Steps::write($its, 'approved', $by, with: ['where' => $where]);
        $this->audit->log('enterprise.improvement.approved', $its, [], ['where' => $where], $by);
    }

    /** A no, or a question that was taken back. It can be written otherwise and asked again. */
    public function isNotApproved(EnterpriseImprovement $its, ?User $by, string $where): void
    {
        $its->forceFill(['asked_by' => null, 'approval_id' => null, 'asked_digest' => null, 'lock_version' => $its->lock_version + 1])->save();
        Steps::write($its, 'not_approved', $by, with: ['where' => $where]);
        $this->audit->log('enterprise.improvement.not_approved', $its, [], ['where' => $where], $by);
    }

    /** Hears what the board has said of those that were brought there. */
    public function hearTheBoard(LegalEntity $company): int
    {
        $asked = EnterpriseImprovement::query()->whateverItNeeds()->where('legal_entity_id', $company->id)->where('stage', EnterpriseImprovement::RECOMMENDED)->whereNotNull('asked_by')->whereNull('approval_id')->get();
        $heard = 0;

        foreach ($asked as $one) {
            $heard += (int) DB::transaction(function () use ($one): bool {
                $its = EnterpriseImprovement::query()->whateverItNeeds()->lockForUpdate()->findOrFail($one->id);
                $decision = self::broughtTo($its);
                $version = $decision?->versions()->whereIn('state', ['approved', 'refused'])->orderByDesc('version')->first();

                if (! $its->isAsked() || $decision === null || ! in_array($decision->state, self::ANSWERED, true)) {
                    return false;
                }

                $who = User::query()->withTrashed()->find($version?->decided_by);
                // Whoever had a hand in the question cannot be the one who said yes, and a yes to anything else than was asked approves nothing here.
                $isYes = $decision->state !== StrategyDecision::REJECTED && $who !== null && ! in_array((int) $who->id, Hands::inTheQuestion($its), true)
                    && $its->asked_digest !== null && ApprovalDigest::matches($this->asked($its), $its->asked_digest) && self::isWhatWasRecommended($its, $version);
                $isYes ? $this->isApproved($its, $who, 'board') : $this->isNotApproved($its, $who, 'board');

                return true;
            });
        }

        return $heard;
    }

    /** The board may choose another way than the one it was asked about. That is no yes to this one. */
    private static function isWhatWasRecommended(EnterpriseImprovement $its, StrategyDecisionVersion $version): bool
    {
        return $version->chosen === null || (array_find($version->options, static fn (array $one): bool => ($one['key'] ?? null) === $version->chosen)['name'] ?? null) === ($its->options[$its->recommended]['name'] ?? null);
    }

    /** @return array<string, mixed> everything somebody says yes to */
    public function asked(EnterpriseImprovement $its): array
    {
        $worth = $this->values->standing($its, EnterpriseValue::ESTIMATED) ?? throw new DecisionRefused('no_estimate');

        return [
            'improvement' => (int) $its->id, 'title' => $its->title, 'titled' => $its->titled, 'kind' => $its->kind, 'cause' => $its->cause, 'found' => $its->found, 'option' => $its->options[$its->recommended] ?? null, 'others' => array_values(array_diff_key($its->options, [$its->recommended => 1])),
            'from' => $worth->amount_from, 'to' => $worth->amount_to, 'currency' => $worth->money(), 'cost' => $worth->cost, 'from_day' => $worth->from_day->toDateString(), 'until_day' => $worth->until_day->toDateString(), 'measure' => $its->measure === null ? null : ['metric' => $its->measure['metric'], 'from' => $its->measure['from'], 'to' => $its->measure['to']],
        ];
    }

    public static function page(EnterpriseImprovement $its): string
    {
        return '/enterprise/excellence/improvements/'.$its->id.'?entity='.$its->legal_entity_id;
    }

    /** Before it is approved. */
    public const array OPEN_WORK = [EnterpriseImprovement::DISCOVERED, EnterpriseImprovement::INVESTIGATED, EnterpriseImprovement::MEASURED, EnterpriseImprovement::SIMULATED, EnterpriseImprovement::RECOMMENDED];

    public const array NOT_OVER = [...self::OPEN_WORK, EnterpriseImprovement::APPROVED, EnterpriseImprovement::ASSIGNED, EnterpriseImprovement::CARRIED_OUT, EnterpriseImprovement::VERIFIED];

    /**
     * @param  Closure(EnterpriseImprovement): array<string, mixed>  $does
     * @param  list<string>  $from  the stages it can be done in
     * @param  string|null  $to  the stage it leads to, where it is not further already
     * @param  array<string, mixed>  $with
     * @param  bool|null  $mayBeAsked  whether a yes is waited for: what is asked is not changed meanwhile
     *
     * @throws DecisionRefused
     */
    public function move(EnterpriseImprovement $one, int $seen, string $word, ?User $by, Closure $does, array $from, ?string $to = null, array $with = [], ?string $note = null, ?bool $mayBeAsked = null): EnterpriseImprovement
    {
        return DB::transaction(function () use ($one, $seen, $word, $by, $does, $from, $to, $with, $note, $mayBeAsked): EnterpriseImprovement {
            $its = EnterpriseImprovement::query()->lockForUpdate()->find($one->id) ?? throw new DecisionRefused('not_here', 404);
            $its->lock_version === $seen || throw new DecisionRefused('changed_meanwhile', 409);
            in_array($its->stage, $from, true) || throw new DecisionRefused('not_in_this_state', 409);
            $isFree = $mayBeAsked ?? in_array($word, ['handed', 'linked'], true);
            ($isFree || ! $its->isAsked()) && ($mayBeAsked !== true || $its->isAsked()) || throw new DecisionRefused('waits_for_a_yes', 409);
            $before = $its->stage;
            $new = $does($its);
            $to === null || ($to !== EnterpriseImprovement::DROPPED && $its->isPast($to)) || $new['stage'] = $to;
            $its->forceFill($new + ['lock_version' => $seen + 1])->save();
            Steps::write($its, $word, $by, $note, $with);
            $this->audit->log('enterprise.improvement.'.$word, $its, $before === $its->stage ? [] : ['stage' => ['from' => $before, 'to' => $its->stage]], $with, $by);

            return $its->refresh();
        });
    }

    /** @return array<string, mixed> */
    private function end(EnterpriseImprovement $its, string $why, User $by): array
    {
        $this->links->letGo($its);

        return ['ended_at' => now('UTC'), 'ended_by' => $by->id, 'ended_why' => $why];
    }

    /** One live task of a kind: given to somebody else, it is the same task. */
    private function task(EnterpriseImprovement $its, string $kind, User $who, string $what, ?string $until, User $by): void
    {
        $title = (new ImprovementWork)->title($its);
        $open = Task::query()->where(['subject_type' => $its->getMorphClass(), 'subject_id' => $its->id, 'kind' => $kind])->live()->first();
        [$task, $problems] = $open !== null ? $this->tasks->assign($open, $who, $by) : $this->tasks->openFor($its, $kind, ['title' => $title[app()->getLocale() === 'ar' ? 'ar' : 'en'], 'detail' => $what === '' ? null : $what, 'target_on' => $until], $by, $who);
        $task ?? throw new DecisionRefused($problems === [] ? 'no_task' : 'may_not_open_it');
        $this->links->hang($its, EnterpriseImprovementLink::TASK, (int) $task->id, null, $by);
    }

    private function mayWorkOn(User $who, EnterpriseImprovement $its): void
    {
        $who->is_active && CompanyAuthority::holdsForEntity($who, P::ENTERPRISE_VIEW_OPERATIONS, (int) $its->legal_entity_id) && $its->mayBeReadBy($who) || throw new DecisionRefused('may_not_open_it');
    }
}
