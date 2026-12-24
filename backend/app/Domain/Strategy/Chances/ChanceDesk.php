<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Chances;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Strategy\Confidence;
use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Evidence\EvidenceDraft;
use App\Domain\Strategy\Evidence\EvidenceKind;
use App\Domain\Strategy\Ports\StrategyTasks;
use App\Domain\Strategy\Ports\TaskAsk;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Standing;
use App\Domain\Strategy\Watching\WhoCanOwn;
use App\Models\StrategyEvidence;
use App\Models\StrategyOpportunity as One;
use App\Models\StrategyOpportunityLook as Look;
use App\Models\StrategyOpportunityMove as Move;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * What people do with an opportunity: begin one, say what they know of it, take it a step on, turn it down.
 *
 * Every change names the state it was made on. Somebody who was slower is told so and nothing of the other is lost.
 */
final readonly class ChanceDesk
{
    public const TASK = 'strategy.chances.opportunity';

    /** What §17 asks of every opportunity that a person answers, and which of it is about money. */
    public const FIELDS = ['fit', 'demand', 'competition', 'capability', 'effort', 'value', 'cost', 'financing', 'constraints', 'risks', 'timing', 'alternatives'];

    public const OF_MONEY = ['value', 'cost', 'financing'];

    /** Bases that rest on something to show. */
    private const SHOWN = ['verified', 'quoted', 'observed'];

    public function __construct(
        private StagesOfAnOpportunity $stages, private StageApproval $approval, private ChanceBook $book, private ChanceScore $score, private EvidenceDesk $evidence, private StrategyTasks $tasks, private EntityClock $clock, private AuditLogger $audit,
    ) {}

    /**
     * That it is looked at again with the next turn.
     *
     * @return Look|list<string>
     */
    public function askForALook(Knowledge $who, User $by): Look|array
    {
        $today = $this->clock->today($who->company)->toDateString();

        // A look of an earlier day that never came to its end is not taken up any more, and holds nobody up.
        if (Look::query()->where('legal_entity_id', $who->company->id)->where('state', '!=', Look::DONE)->where(static fn ($its) => $its->where('slot', $today)->orWhere('slot', 'like', 'asked.%'))->exists()) {
            return ['look_is_under_way'];
        }

        $look = Look::query()->createOrFirst(['legal_entity_id' => $who->company->id, 'slot' => 'asked.'.$today.'.'.now()->format('Hi')], [
            'state' => Look::PARTLY, 'started_at' => now(), 'asked_by' => $by->id, 'profile_version_id' => $who->versionId,
        ]);
        $this->audit->log('strategy.opportunity.look_asked', $look, [], actor: $by);

        return $look;
    }

    /**
     * @param  array{type: string, scope: string, title: string, title_ar: string|null, country: string|null, offer_keys: list<string>, because: string, owner_id: int|null}  $says
     * @return One|list<string>
     */
    public function begin(Knowledge $who, array $says, string $language, User $by): One|array
    {
        $title = ['en' => $says['title'] ?? $says['title_ar'], 'ar' => $says['title_ar'] ?? $says['title']];
        $problems = [
            ...(WhyUs::leftOutBy($who, $says['country'] ?? null, ...array_values($title)) !== null ? ['left_out_by_the_profile'] : []),
            ...(array_diff($says['offer_keys'] ?? [], array_map(static fn ($one): string => $one->key, $who->offers())) !== [] ? ['offer_not_found'] : []),
            ...$this->notHere($who, $says['owner_id'] ?? null),
        ];

        if ($problems !== []) {
            return $problems;
        }

        $today = $this->clock->today($who->company);
        $one = DB::transaction(function () use ($who, $says, $title, $language, $by, $today): One {
            $one = One::query()->create([
                'legal_entity_id' => $who->company->id, 'key' => hash('sha256', $who->company->id.'|person|'.Str::uuid()), 'type' => $says['type'], 'scope' => $says['scope'], 'titled' => $title,
                'country' => $says['country'] ?? null, 'offer_keys' => array_values($says['offer_keys'] ?? []), 'owner_id' => $says['owner_id'] ?? null, 'started_by' => $by->id, 'found_on' => $today->toDateString(),
                'last_seen_on' => $today->toDateString(), 'confidence' => Confidence::of(Confidence::UNKNOWN, Said::of('strategy_chances.confidence.no_sign'))->toKept(), 'profile_version_id' => $who->versionId,
            ]);
            $this->evidence->attach($one, $this->stated($who, $says['because'], $language, $by, []), EvidenceKind::SUPPORTS);
            $this->audit->log('strategy.opportunity.begun', $one, ['type' => $one->type], actor: $by);

            return $one;
        });
        $this->score->assess($one, $who, $today);

        return $one->refresh();
    }

    /**
     * Who holds it, what is done next, and when somebody looks at it again.
     *
     * @param  array<string, mixed>  $says  only what was sent is changed
     * @return list<string>
     */
    public function change(Knowledge $who, One $one, array $says, int $revision, User $by): array
    {
        $problems = [
            ...$this->notHere($who, $says['owner_id'] ?? null, $one),
            ...(isset($says['next_review_on']) && $says['next_review_on'] < $this->clock->today($who->company)->toDateString() ? ['day_is_over'] : []),
        ];

        return $problems !== [] ? $problems : $this->hold($one, $revision, function (One $held) use ($says, $by): array {
            $held->forceFill([...$says, 'revision' => $held->revision + 1])->save();
            // Which of them, and not what somebody wrote: the trail has other readers than the opportunity.
            $this->audit->log('strategy.opportunity.changed', $held, ['fields' => array_keys($says)], actor: $by);

            return [];
        });
    }

    /**
     * What somebody knows of one side of it, or that nobody knows and why.
     *
     * @param  array<string, mixed>  $says
     * @return list<string>
     */
    public function say(Knowledge $who, One $one, string $field, array $says, string $language, int $revision, User $by): array
    {
        $ids = array_values(array_unique(array_map(intval(...), $says['evidence_ids'] ?? [])));
        $evidence = $this->evidence->among($who->company, $ids, $by)->rows;
        $needs = array_values(array_unique([...(in_array($field, self::OF_MONEY, true) ? [Permissions::STRATEGY_VIEW_FINANCE] : []), ...$evidence->flatMap(static fn (StrategyEvidence $kept): array => $kept->needs)->all()]));
        $problems = [
            ...($evidence->count() !== count($ids) ? ['evidence_not_found'] : []),
            ...($this->score->mayRead($by, (int) $who->company->id, $needs) ? [] : ['money_not_yours']),
            ...($ids === [] && in_array($says['basis'] ?? null, self::SHOWN, true) ? ['basis_needs_evidence'] : []),
            ...(isset($says['low'], $says['high']) && bccomp($says['low'], $says['high'], 3) > 0 ? ['low_above_high'] : []),
        ];

        if ($problems !== []) {
            return $problems;
        }

        $kept = [...array_diff_key($says, ['revision' => 1]), 'evidence_ids' => $ids, 'language' => $language, 'by' => (int) $by->id, 'on' => $this->clock->today($who->company)->toDateString(), 'needs' => $needs];
        $problems = $this->hold($one, $revision, function (One $held) use ($field, $kept, $evidence, $by): array {
            $held->forceFill(['says' => [...$held->says, $field => $kept], 'revision' => $held->revision + 1])->save();

            foreach ($evidence as $row) {
                $this->evidence->attach($held, $row, EvidenceKind::SUPPORTS);
            }

            $this->audit->log('strategy.opportunity.said', $held, ['field' => $field, 'state' => $kept['state']], actor: $by);

            return [];
        });
        $problems === [] && $this->score->assess($one->refresh(), $who, $this->clock->today($who->company));

        return $problems;
    }

    /**
     * Something a person knows, with what shows it, kept as evidence of the opportunity.
     *
     * @return list<string>
     */
    public function addEvidence(Knowledge $who, One $one, string $text, string $role, string $language, User $by): array
    {
        $problems = $this->hold($one, null, function (One $held) use ($who, $text, $role, $language, $by): array {
            $this->evidence->attach($held, $this->stated($who, $text, $language, $by, $held->needs), $role);
            $this->audit->log('strategy.opportunity.evidence', $held, ['role' => $role], actor: $by);

            return [];
        });
        $problems === [] && $this->score->assess($one->refresh(), $who, $this->clock->today($who->company));

        return $problems;
    }

    /**
     * Two that are one: what is found of the first from now on is told of the second.
     *
     * @return list<string>
     */
    public function join(One $one, One $into, string $because, int $revision, User $by): array
    {
        if ((int) $one->id === (int) $into->id || $into->joined_to_id !== null) {
            return ['not_into_this_one'];
        }

        return $this->hold($one, $revision, function (One $held) use ($into, $because, $by): array {
            if (in_array($held->stage, [One::APPROVED, One::IN_PROGRESS], true)) {
                return ['is_under_way'];
            }

            // What was closed before keeps how it was closed.
            $isOver = in_array($held->stage, One::SETTLED, true);
            $held->moves()->create([
                'legal_entity_id' => $held->legal_entity_id, 'round' => $held->round, 'kind' => Move::STEP, 'from_stage' => $held->stage, 'to_stage' => $isOver ? $held->stage : One::REJECTED, 'state' => Move::MADE,
                'said' => Said::of('strategy_chances.joined', ['title' => $into->titled])->toKept(), 'because' => $because, 'made_by' => $by->id, 'needs' => $into->needs,
            ]);
            $held->forceFill([...$isOver ? [] : ['stage' => One::REJECTED, 'closed_at' => now()], 'joined_to_id' => $into->id, 'revision' => $held->revision + 1])->save();
            // Whatever was joined to this one before goes along.
            One::query()->whateverItNeeds()->where('legal_entity_id', $held->legal_entity_id)->where('joined_to_id', $held->id)->update(['joined_to_id' => $into->id]);
            $this->audit->log('strategy.opportunity.joined', $held, ['into' => (int) $into->id], actor: $by);

            return [];
        });
    }

    /**
     * Take it to another stage, or have a sum or an outside step agreed to where it stands.
     *
     * @param  array{to: string, because: string|null, person_id: int|null, due_on: string|null, budget: array{amount: string, currency: string}|null, is_outside: bool, deferred_until: string|null, evidence: string|null}  $asked
     * @return Move|list<string>
     */
    public function move(Knowledge $who, One $one, array $asked, string $language, int $revision, User $by): Move|array
    {
        $to = $asked['to'];
        $today = $this->clock->today($who->company)->toDateString();
        $sum = $asked['budget'] ?? null;
        $isMandate = $to === $one->stage;
        $takesAYes = $to === One::AWAITING || ($asked['is_outside'] ?? false) || ($sum !== null && bccomp($sum['amount'], '0', 3) > 0);
        // Whatever is asked for beside a paper is asked for on it, before the work begins and while it goes on.
        $paper = $isMandate ? $this->stages->version($one) : null;
        $isPaperOver = $paper !== null && WhatAPaperShows::isOver($paper, $today);
        $mayReadIt = $paper === null || $this->score->mayRead($by, (int) $who->company->id, $paper->needs);
        $problems = array_keys(array_filter([
            'no_such_step' => $isMandate ? ! $takesAYes || ! in_array($one->stage, [...One::IN_PREPARATION, One::APPROVED, One::IN_PROGRESS], true) : ! in_array($to, StagesOfAnOpportunity::from($one->stage), true),
            'reason_missing' => ($isMandate || $takesAYes && $to !== One::AWAITING || StagesOfAnOpportunity::takesAReason($one->stage, $to)) && trim((string) ($asked['because'] ?? '')) === '',
            'day_missing' => $to === One::DEFERRED && ($asked['deferred_until'] ?? null) === null,
            'day_is_over' => array_filter([$asked['deferred_until'] ?? null, $asked['due_on'] ?? null], static fn (?string $day): bool => $day !== null && $day < $today) !== [],
            'evidence_missing' => $to === One::COMPLETED && trim((string) ($asked['evidence'] ?? '')) === '',
            'nobody_answers' => $takesAYes && $to !== One::AWAITING && ($asked['person_id'] ?? null) === null,
            'paper_is_out_of_date' => $isPaperOver && $mayReadIt,
            'lacks_something_not_shown' => $isPaperOver && ! $mayReadIt,
            // Turning something down costs nothing and asks nobody.
            'left_out_by_the_profile' => StagesOfAnOpportunity::isTakenUpAgain($one->stage, $to) && WhyUs::leftOutBy($who, $one->country, $one->titled['en'] ?? '', $one->titled['ar'] ?? '') !== null,
            'no_yes_for_this' => $takesAYes && in_array($to, [One::REJECTED, One::DEFERRED, One::ABANDONED], true),
            'money_not_yours' => ($sum !== null || $to === One::AWAITING) && ! $this->score->mayRead($by, (int) $who->company->id, [Permissions::STRATEGY_VIEW_FINANCE]),
        ]));
        $problems = in_array('no_such_step', $problems, true) ? ['no_such_step'] : [...$problems, ...$this->notHere($who, $asked['person_id'] ?? null, $one)];

        if ($problems !== []) {
            return $problems;
        }

        $move = null;
        $problems = $this->hold($one, $revision, function (One $held) use ($who, $asked, $to, $language, $by, $today, $takesAYes, $isMandate, $sum, &$move): array {
            $lacking = array_filter($this->stages->conditions($held, $to, $who, $by), static fn (array $one): bool => $one['is_met'] !== true);
            // How a condition somebody may not see stands is asked without them, and told without its name.
            $lacking = array_filter($lacking, fn (array $one): bool => ! $one['withheld'] || (array_column($this->stages->conditions($held, $to, $who), 'is_met', 'key')[$one['key']] ?? false) !== true);

            if ($lacking !== []) {
                return array_values(array_unique(array_map(static fn (array $one): string => $one['withheld'] ? 'lacks_something_not_shown' : 'lacks_'.$one['key'], $lacking)));
            }

            if (StagesOfAnOpportunity::isTakenUpAgain($held->stage, $to)) {
                $move = $this->book->open($held, Move::REOPENED, $to, Said::of('strategy_chances.taken_up_again'), null, $asked['because'], (int) $by->id);
                $this->audit->log('strategy.opportunity.moved', $held, ['from' => $move->from_stage, 'to' => $move->to_stage, 'state' => $move->state], actor: $by);

                return [];
            }

            $evidence = trim((string) ($asked['evidence'] ?? '')) === '' ? null : $this->stated($who, $asked['evidence'], $language, $by, $held->needs);
            $evidence !== null && $this->evidence->attach($held, $evidence, EvidenceKind::SUPPORTS);
            $version = $to === One::AWAITING ? $this->stages->version($held) : null;

            if ($version !== null && ! $this->score->mayRead($by, (int) $who->company->id, $version->needs)) {
                return ['part_not_shown'];
            }

            $sum = $version === null ? $sum : $version->content['budget'];
            $move = $held->moves()->create([
                'legal_entity_id' => $held->legal_entity_id, 'round' => $held->round, 'kind' => $isMandate ? Move::MANDATE : Move::STEP, 'from_stage' => $held->stage, 'to_stage' => $to === One::AWAITING ? One::APPROVED : $to,
                'state' => $takesAYes ? Move::WAITING : Move::MADE, 'because' => $asked['because'] ?? null, 'person_id' => $version === null ? ($asked['person_id'] ?? null) : $version->content['responsible_id'],
                'due_on' => $version === null ? ($asked['due_on'] ?? null) : $version->content['until'], 'budget' => $sum['amount'] ?? null, 'currency' => $sum['currency'] ?? null, 'is_outside' => $asked['is_outside'] ?? false,
                'paper_version_id' => $version?->id, 'evidence_id' => $evidence?->id, 'made_by' => $by->id, 'asked' => $takesAYes ? StageApproval::asked($held, $version?->paper()->first(), $version, $language) : null,
                'needs' => array_values(array_unique([...($sum === null ? [] : [Permissions::STRATEGY_VIEW_FINANCE]), ...$version?->needs ?? []])),
            ]);

            if ($takesAYes) {
                $problems = $this->approval->ask($move->refresh(), $by);

                if ($problems !== []) {
                    return $problems;
                }

                $held->forceFill(['stage' => $to === One::AWAITING ? One::AWAITING : $held->stage, 'revision' => $held->revision + 1])->save();
            } else {
                $held->forceFill([
                    'stage' => $to, 'revision' => $held->revision + 1, 'closed_at' => in_array($to, One::SETTLED, true) ? now() : null, 'deferred_until' => $to === One::DEFERRED ? $asked['deferred_until'] : null,
                    'started_on' => $to === One::IN_PROGRESS ? $today : $held->started_on, ...(($asked['person_id'] ?? null) === null ? [] : ['owner_id' => $asked['person_id']]),
                ])->save();
            }

            $this->audit->log('strategy.opportunity.moved', $held, ['from' => $move->from_stage, 'to' => $move->to_stage, 'state' => $move->state], actor: $by);

            return [];
        });

        return $problems !== [] ? $problems : $move->refresh();
    }

    /** @return list<string> */
    public function giveTask(Knowledge $who, One $one, string $title, ?string $detail, ?string $on, ?User $for, User $by): array
    {
        $problems = $this->notHere($who, $for?->id, $one);

        if ($problems !== [] || ! in_array($one->stage, One::OPEN, true)) {
            return $problems !== [] ? $problems : ['it_is_settled'];
        }

        return $this->tasks->open($one, self::TASK, new TaskAsk($title, $detail, $on), $by, $for)[1];
    }

    public function stated(Knowledge $who, string $text, string $language, User $by, array $needs): StrategyEvidence
    {
        return $this->evidence->keep($who->company, new EvidenceDraft(
            EvidenceKind::STATEMENT, ['text' => $text, 'by' => $by->name, 'language' => $language], Standing::OWNER_STATED, happenedTo: $this->clock->today($who->company)->toDateString(), needs: $needs,
        ));
    }

    /**
     * Holds the opportunity, if it is as whoever changes it saw it and nobody is asked about it. Whatever a refused
     * change wrote is taken back.
     *
     * @param  Closure(One): list<string>  $do
     * @return list<string>
     */
    private function hold(One $one, ?int $revision, Closure $do): array
    {
        DB::beginTransaction();

        try {
            $held = One::query()->lockForUpdate()->findOrFail($one->id);
            $problems = match (true) {
                $revision !== null && (int) $held->revision !== $revision => ['somebody_was_faster'],
                $held->joined_to_id !== null => ['is_joined_to_another'],
                $held->moves()->whateverItNeeds()->where('state', Move::WAITING)->exists() => ['waits_for_an_answer'],
                default => $do($held),
            };
            $problems === [] ? DB::commit() : DB::rollBack();
        } catch (\Throwable $e) {
            DB::rollBack();

            throw $e;
        }

        $problems === [] && $one->setRawAttributes($held->refresh()->getAttributes(), true);

        return $problems;
    }

    /** @return list<string> */
    private function notHere(Knowledge $who, ?int $person, ?One $of = null): array
    {
        $one = $person === null ? null : User::query()->find($person);

        return match (true) {
            $person === null => [],
            $one === null || ! WhoCanOwn::isOne($one, $who) => ['person_not_here'],
            $of !== null && ! $this->score->mayRead($one, (int) $who->company->id, $of->needs) => ['person_may_not_see_it'],
            default => [],
        };
    }
}
