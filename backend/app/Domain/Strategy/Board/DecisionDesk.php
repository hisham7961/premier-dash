<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Board;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Strategy\Contracts\Proposal;
use App\Domain\Strategy\Contracts\TheBoard;
use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Evidence\EvidenceKind;
use App\Domain\Strategy\Planning\Needed;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Models\Approval;
use App\Models\StrategyBoardSession;
use App\Models\StrategyDecision;
use App\Models\StrategyDecisionVersion;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Everything a person does to a decision, from the question to its end. Each act is checked, locked and written down. */
final readonly class DecisionDesk implements TheBoard
{
    public function __construct(
        private DecisionWriting $writing,
        private DecisionApproval $approval,
        private ApprovalGate $gate,
        private WhatChanged $changed,
        private CompanyKnowledge $knowledge,
        private EvidenceDesk $evidence,
        private EntityClock $clock,
        private Lifecycle $lifecycle,
        private AuditLogger $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $given  kind, language, why, severity, decide_by, holder_id, and what a version holds; conversation_id of the asker's own
     * @return array{0: StrategyDecision|null, 1: list<string>}
     */
    public function open(Knowledge $who, array $given, User $by): array
    {
        $company = $who->company;
        [$content, $problems] = $this->writing->content($who, new StrategyDecisionVersion, ['options' => [], ...$given], $given['language'], $by);

        if ($problems !== []) {
            return [null, $problems];
        }

        return DB::transaction(function () use ($company, $given, $content, $by): array {
            $origin = $given['origin'] ?? null;
            $key = $origin === null ? null : hash('sha256', $origin['kind'].':'.$origin['record']);
            $open = $key === null ? null : self::openAbout((int) $company->id, $key);

            if ($open !== null) {
                return [$open, ['one_is_open_already']];
            }

            $decision = StrategyDecision::query()->create([
                'legal_entity_id' => $company->id, 'kind' => $given['kind'], 'question' => $given['question'], 'language' => $given['language'], 'why' => $given['why'] ?? null, 'severity' => $given['severity'] ?? 'medium',
                'state' => StrategyDecision::DRAFT, 'decide_by' => $given['decide_by'] ?? null, 'holder_id' => $given['holder_id'] ?? $by->id, 'asked_by' => $by->id, 'origin' => $origin, 'origin_key' => $key, 'needs' => $given['needs'] ?? [],
                'ai_conversation_id' => $given['conversation_id'] ?? null,
            ]);
            $this->newVersion($decision, null, $content, $by);
            Lifecycle::step($decision, 'opened', $by, 1, to: StrategyDecision::DRAFT);
            $this->audit->log('strategy.decision.opened', $decision, ['kind' => ['from' => null, 'to' => $decision->kind]], [], actor: $by);

            return [$decision->refresh(), []];
        });
    }

    public function propose(Knowledge $who, Proposal $proposal, ?User $by = null): int
    {
        $company = (int) $who->company->id;
        $key = hash('sha256', $proposal->origin);

        return DB::transaction(function () use ($company, $proposal, $key, $by): int {
            // Two that bring the same thing at once wait for each other here.
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ["strategy-board-{$company}-{$key}"]);
            $open = self::openAbout($company, $key);

            if ($open !== null) {
                return (int) $open->id;
            }

            $decision = StrategyDecision::query()->create([
                'legal_entity_id' => $company, 'kind' => $proposal->kind, 'asked' => $proposal->asked->toKept(), 'severity' => $proposal->severity, 'state' => StrategyDecision::OPEN,
                'decide_by' => $proposal->decideBy, 'asked_by' => $by?->id, 'origin' => ['kind' => explode(':', $proposal->origin)[0], 'record' => explode(':', $proposal->origin, 2)[1] ?? '', 'link' => $proposal->link, 'options' => $proposal->options],
                'origin_key' => $key, 'needs' => $proposal->needs,
            ]);
            Lifecycle::step($decision, 'proposed', $by, to: StrategyDecision::OPEN);
            $this->audit->log('strategy.decision.opened', $decision, ['kind' => ['from' => null, 'to' => $decision->kind]], ['origin' => $proposal->origin], actor: $by);

            return (int) $decision->id;
        });
    }

    public function takeBack(int $decision, ?User $by = null): void
    {
        $one = StrategyDecision::query()->withoutGlobalScopes()->find($decision);

        $one === null || $this->on($one, function (StrategyDecision $held) use ($by): array {
            $last = self::lastOf($held);

            if ($held->state === StrategyDecision::AWAITING_APPROVAL && $last?->approval_id !== null) {
                $this->gate->supersede((int) $last->approval_id, $by);
                $held = Lifecycle::hold($held);
            }

            if (in_array($held->state, [StrategyDecision::APPROVED, StrategyDecision::IN_PROGRESS, ...StrategyDecision::OVER], true) || ! Lifecycle::leadsTo($held, StrategyDecision::CLOSED)) {
                return ['not_in_this_state'];
            }

            $this->lifecycle->move($held, StrategyDecision::CLOSED, 'taken_back', $by, $last?->version, set: ['closed_on' => $this->clock->today($held->legalEntity()->firstOrFail())->toDateString(), 'look_again' => []]);

            return [];
        });
    }

    /**
     * The first version of a question another part brought with its options, so that the board can be heard
     * before anybody has written a word.
     *
     * @return list<string>
     */
    public function prepare(Knowledge $who, StrategyDecision $decision, string $language): array
    {
        return $this->on($decision, function (StrategyDecision $held) use ($who, $language): array {
            $options = $held->origin['options'] ?? [];

            if ($held->state !== StrategyDecision::OPEN || $options === [] || self::lastOf($held) !== null) {
                return ['not_in_this_state'];
            }

            [$content, $problems] = $this->writing->content($who, new StrategyDecisionVersion, ['question' => mb_substr(Said::fromKept($held->asked)->in($language), 0, 300), 'options' => $options], $language, null);

            if ($problems !== []) {
                return $problems;
            }

            $version = $this->newVersion($held, null, $content, null);
            $this->lifecycle->move($held, StrategyDecision::DRAFT, 'prepared', null, $version->version);

            return [];
        });
    }

    /**
     * Write on the version that is being written, or begin the next one where the last was handed in.
     *
     * @param  int  $revision  the one the writer read, 0 where there is no version yet
     * @param  array<string, mixed>  $given
     * @return list<string>
     */
    public function write(Knowledge $who, StrategyDecision $decision, int $revision, array $given, User $by): array
    {
        return $this->on($decision, function (StrategyDecision $held) use ($who, $revision, $given, $by): array {
            if (! in_array($held->state, [StrategyDecision::OPEN, StrategyDecision::DRAFT, StrategyDecision::UNDER_REVIEW, StrategyDecision::REOPENED], true)) {
                return ['not_in_this_state'];
            }

            $last = self::lastOf($held);

            if (($last->revision ?? 0) !== $revision) {
                return ['changed_meanwhile'];
            }

            if ($last !== null && self::sits($last)) {
                return ['the_board_is_sitting'];
            }

            $language = $held->language ?? app()->getLocale();
            $from = $last ?? new StrategyDecisionVersion;

            if ($last === null) {
                $given = ['question' => Said::fromKept($held->asked)->in($language), 'options' => $held->origin['options'] ?? [], ...$given];
            }

            [$content, $problems] = $this->writing->content($who, $from, $given, $language, $by);

            if ($problems !== []) {
                return $problems;
            }

            $was = $last === null ? null : DecisionDigest::ofTheQuestion($last);

            if ($last?->state === StrategyDecisionVersion::DRAFT) {
                $last->forceFill([...$content, 'revision' => $last->revision + 1, 'writers' => self::with($last->writers, $by)])->save();
                $version = $last;
            } else {
                $version = $this->newVersion($held, $last, $content, $by);
            }

            $this->layEvidence($version);
            $isAnother = $was !== DecisionDigest::ofTheQuestion($version->refresh());

            // The board was heard about another question than this one is now.
            if ($isAnother && $version->session_id !== null) {
                $version->forceFill(['session_id' => null])->save();
            }

            if ($held->question !== $version->question || $held->language === null) {
                $held->forceFill(['question' => $version->question, 'language' => $language])->save();
            }

            if ($held->state !== StrategyDecision::DRAFT && ($isAnother || $held->state !== StrategyDecision::UNDER_REVIEW)) {
                $this->lifecycle->move($held, StrategyDecision::DRAFT, 'written', $by, $version->version);
            } else {
                $held->touch();
            }

            $this->audit->log('strategy.decision.written', $version, ['revision' => ['from' => $revision, 'to' => $version->revision]], ['version' => $version->version], actor: $by);

            return [];
        });
    }

    /**
     * Ask for the yes. The board has to have been heard about exactly this question.
     *
     * @return list<string>
     */
    public function submit(StrategyDecision $decision, int $revision, User $by, ?string $note = null): array
    {
        return $this->on($decision, function (StrategyDecision $held) use ($revision, $by, $note): array {
            $version = self::lastOf($held);

            if ($held->state !== StrategyDecision::UNDER_REVIEW || $version?->state !== StrategyDecisionVersion::DRAFT) {
                return ['not_in_this_state'];
            }

            if ($version->revision !== $revision) {
                return ['changed_meanwhile'];
            }

            $company = $held->legalEntity()->firstOrFail();
            $session = $version->sessionHeard();
            $problems = DecisionWriting::notReadyForApproval($version, $this->clock->today($company)->toDateString());

            if ($problems !== []) {
                return $problems;
            }

            $version->forceFill(['session_id' => $session->id, 'profile_version_id' => $session->profile_version_id]);
            $result = $session->result()->whateverItNeeds()->first();

            // Whoever may not read the law is not told of it here. The gate asks it again of whoever says yes.
            if (DecisionApproval::isForbidden($version, $result) && Packet::mayRead($by, (int) $company->id, $result->needs ?? [])) {
                return ['law_stands_in_the_way'];
            }

            $told = $this->changed->since($this->knowledge->of($company), $version);

            if ($told['changed'] !== []) {
                return [WhatChanged::toldTo($by, (int) $company->id, $told)['changed'] === [] ? 'has_to_be_heard_again' : 'changed_since_the_board'];
            }

            $version->forceFill(['digest' => DecisionDigest::ofAll($version), 'submitted_by' => $by->id, 'submitted_at' => now(), 'state' => StrategyDecisionVersion::WAITING, 'writers' => self::with($version->writers, $by)])->save();
            [$request, $problems] = $this->gate->request(
                DecisionApproval::OPERATION, $by, $this->approval->whatIsApproved($version)->payload(),
                legalEntityId: (int) $held->legal_entity_id, subjectType: DecisionApproval::TABLE, subjectId: (int) $version->id, subjectVersion: (string) $version->version, note: $note,
            );

            if ($request === null) {
                return $problems;
            }

            $version->forceFill(['approval_id' => $request->id])->save();
            $this->lifecycle->move($held, StrategyDecision::AWAITING_APPROVAL, 'submitted', $by, $version->version, $note);

            return [];
        });
    }

    /** @return list<string> */
    public function withdraw(StrategyDecision $decision, User $by, ?string $note = null): array
    {
        return $this->on($decision, function (StrategyDecision $held) use ($by, $note): array {
            $version = self::lastOf($held);

            if ($version?->state !== StrategyDecisionVersion::WAITING || $version->approval_id === null) {
                return ['not_in_this_state'];
            }

            return $this->gate->withdraw((int) $version->approval_id, $by, $note)[1];
        });
    }

    /** @return list<string> */
    public function defer(StrategyDecision $decision, string $until, string $because, User $by): array
    {
        return $this->on($decision, function (StrategyDecision $held) use ($until, $because, $by): array {
            if (! Lifecycle::leadsTo($held, StrategyDecision::DEFERRED)) {
                return ['not_in_this_state'];
            }

            if ($until <= $this->clock->today($held->legalEntity()->firstOrFail())->toDateString()) {
                return ['the_day_has_gone'];
            }

            $this->lifecycle->move($held, StrategyDecision::DEFERRED, 'deferred', $by, note: $because, with: ['until' => $until], set: ['deferred_until' => $until]);

            return [];
        });
    }

    /** Back to where it was, by a person or because its day has come. @return list<string> */
    public function resume(StrategyDecision $decision, ?User $by): array
    {
        return $this->on($decision, function (StrategyDecision $held) use ($by): array {
            if ($held->state !== StrategyDecision::DEFERRED) {
                return ['not_in_this_state'];
            }

            $this->lifecycle->move($held, (string) $held->state_before, $by === null ? 'its_day_came' : 'resumed', $by);

            return [];
        });
    }

    /** @param  array{severity?: string, decide_by?: string|null, why?: string|null}  $given @return list<string> */
    public function assign(StrategyDecision $decision, ?User $holder, array $given, User $by): array
    {
        return $this->on($decision, function (StrategyDecision $held) use ($holder, $given, $by): array {
            if (in_array($held->state, StrategyDecision::OVER, true)) {
                return ['not_in_this_state'];
            }

            if ($holder !== null && ! Holder::may($holder, $held)) {
                return ['holder_may_not_see_it'];
            }

            $held->forceFill([...$given, ...($holder === null ? [] : ['holder_id' => $holder->id])]);

            if ($held->isDirty()) {
                $with = $holder === null ? [] : ['name' => $holder->name];
                $told = array_values(array_diff(array_keys($held->getDirty()), ['updated_at']));
                $held->save();
                $this->audit->log('strategy.decision.changed', $held, [], ['fields' => $told], actor: $by);
                Lifecycle::step($held, $holder === null ? 'changed' : 'given', $by, with: $with);
            }

            return [];
        });
    }

    /**
     * Carry it out. This uses the approval up, so it is asked once more whether everything still stands.
     *
     * @return list<string>
     */
    public function begin(StrategyDecision $decision, User $by): array
    {
        return $this->on($decision, function (StrategyDecision $held) use ($by): array {
            $version = self::approvedOf($held);

            if ($held->state !== StrategyDecision::APPROVED || $version === null) {
                return ['not_in_this_state'];
            }

            $company = $held->legalEntity()->firstOrFail();
            $given = Approval::query()->find($version->approval_id);

            if ($given === null || ! $this->gate->stillGivenBy($given)) {
                return ['nobody_stands_behind_it'];
            }

            $told = $this->changed->since($this->knowledge->of($company), $version);

            if ($told['changed'] !== [] || $told['unanswered'] !== []) {
                $known = WhatChanged::toldTo($by, (int) $company->id, $told);

                // To whoever may not read what has moved it is told that it does not go on, and not why.
                return [match (true) {
                    $known['changed'] !== [] => 'changed_since_it_was_approved',
                    $known['cannot_be_checked'] !== [] => 'cannot_be_checked_now',
                    default => 'has_to_be_looked_at_first',
                }];
            }

            [$used, $problems] = $this->gate->consume(ApprovalOperation::STRATEGY_DECISION_APPROVE, (int) $version->approval_id, $by, $this->approval->whatIsApproved($version)->payload(), 'strategy_decision:'.$held->id.':'.$version->version);

            if ($used === null) {
                return $problems;
            }

            $this->lifecycle->move($held, StrategyDecision::IN_PROGRESS, 'begun', $by, $version->version, set: ['began_on' => $this->clock->today($company)->toDateString()]);

            return [];
        });
    }

    /** It is done, or nobody wants it any more. A question that was never answered is closed with why. @return list<string> */
    public function close(StrategyDecision $decision, string $note, User $by): array
    {
        return $this->on($decision, function (StrategyDecision $held) use ($note, $by): array {
            if (! Lifecycle::leadsTo($held, StrategyDecision::CLOSED)) {
                return ['not_in_this_state'];
            }

            $last = self::lastOf($held);

            if ($last !== null && self::sits($last)) {
                return ['the_board_is_sitting'];
            }

            $this->lifecycle->move($held, StrategyDecision::CLOSED, $held->state === StrategyDecision::IN_PROGRESS ? 'done' : 'dropped', $by, $last?->version, $note, set: [
                'closed_on' => $this->clock->today($held->legalEntity()->firstOrFail())->toDateString(), 'closed_note' => $note, 'look_again' => [],
            ]);

            return [];
        });
    }

    /** @return list<string> */
    public function reopen(StrategyDecision $decision, string $because, User $by): array
    {
        return $this->on($decision, function (StrategyDecision $held) use ($because, $by): array {
            if (! Lifecycle::leadsTo($held, StrategyDecision::REOPENED) || in_array($held->state, [StrategyDecision::DEFERRED, StrategyDecision::AWAITING_APPROVAL], true)) {
                return ['not_in_this_state'];
            }

            $another = $held->origin_key === null ? null : self::openAbout((int) $held->legal_entity_id, $held->origin_key);

            if ($another !== null && $another->id !== $held->id) {
                return ['one_is_open_already'];
            }

            if ($held->state === StrategyDecision::APPROVED) {
                self::approvedOf($held)?->forceFill(['state' => StrategyDecisionVersion::VOID, 'voided_at' => now(), 'void_because' => Said::allToKept([Said::of('strategy_board.changed.reopened_by', ['name' => $by->name])])])->save();
            }

            // What was measured is over with its outcome, and is not measured a second time.
            $this->lifecycle->move($held, StrategyDecision::REOPENED, 'reopened', $by, note: $because, set: [
                'closed_on' => null, 'closed_note' => null, 'look_again' => [], 'waits' => null, ...($held->state === StrategyDecision::OUTCOME_MEASURED ? ['began_on' => null] : []),
            ]);

            return [];
        });
    }

    /**
     * Whether what somebody is asked for, or said yes to, still stands on the same facts. One that does not
     * is asked about again; one that is being carried out is marked to be looked at.
     *
     * @return bool whether something had changed
     */
    public function lookAgain(StrategyDecision $decision): bool
    {
        if (! in_array($decision->state, [StrategyDecision::AWAITING_APPROVAL, StrategyDecision::APPROVED, StrategyDecision::IN_PROGRESS], true)) {
            return false;
        }

        $company = $decision->legalEntity()->firstOrFail();
        $version = $decision->state === StrategyDecision::AWAITING_APPROVAL ? self::lastOf($decision) : self::approvedOf($decision);

        if ($version === null) {
            return false;
        }

        $told = $this->changed->since($this->knowledge->of($company), $version);

        // What is found is written for everybody, so nobody writes it who was not told all it rests on.
        if (! Needed::holds(null, [Permissions::STRATEGY_VIEW, ...$decision->needs ?? [], ...$told['needs']], (int) $company->id)) {
            return false;
        }

        $changed = $told['changed'];

        if ($decision->state === StrategyDecision::APPROVED && ($given = Approval::query()->find($version->approval_id)) !== null && ! $this->gate->stillGivenBy($given)) {
            $changed[] = Said::of('strategy_board.changed.nobody_stands_behind_it');
        }

        $was = $decision->state;
        $isNews = false;
        $this->on($decision, function (StrategyDecision $held) use ($version, $changed, $told, $was, &$isNews): array {
            // Somebody answered while the figures were being read.
            if ($held->state !== $was) {
                return [];
            }

            $kept = array_map(static fn (Said $one, int $at): array => [...$one->toKept(), 'needs' => $told['of_changed'][$at] ?? []], $changed, array_keys($changed));
            $held->forceFill(['looked_again_at' => now()]);

            // What could not be read now takes nothing back that was said before.
            if ($changed === [] && $told['unanswered'] !== []) {
                $held->save();

                return [];
            }

            if ($changed === [] || $held->state === StrategyDecision::IN_PROGRESS) {
                $isNews = $kept !== [] && $kept !== $held->look_again;
                $held->forceFill(['look_again' => $kept])->save();

                if ($isNews) {
                    Lifecycle::step($held, 'look_again', null, $version->version);
                }

                return [];
            }

            $isNews = true;
            $fresh = StrategyDecisionVersion::query()->whateverItNeeds()->lockForUpdate()->findOrFail($version->id);
            $fresh->forceFill(['state' => StrategyDecisionVersion::VOID, 'voided_at' => now(), 'void_because' => $kept])->save();

            if ($held->state === StrategyDecision::AWAITING_APPROVAL && $fresh->approval_id !== null) {
                $this->gate->supersede((int) $fresh->approval_id, null, Said::of('strategy_board.changed.why_not_asked_any_more')->in($held->language ?? 'en'));
            }

            $this->lifecycle->move($held, StrategyDecision::REOPENED, 'not_the_same_any_more', null, $fresh->version, set: ['look_again' => $kept]);

            return [];
        });

        return $isNews;
    }

    public static function lastOf(StrategyDecision $decision): ?StrategyDecisionVersion
    {
        return StrategyDecisionVersion::query()->whateverItNeeds()->where('decision_id', $decision->id)->orderByDesc('version')->first();
    }

    public static function approvedOf(StrategyDecision $decision): ?StrategyDecisionVersion
    {
        return StrategyDecisionVersion::query()->whateverItNeeds()->where('decision_id', $decision->id)->where('state', StrategyDecisionVersion::APPROVED)->first();
    }

    public static function sits(StrategyDecisionVersion $version): bool
    {
        return StrategyBoardSession::query()->whateverItNeeds()->where('decision_version_id', $version->id)->whereIn('state', [StrategyBoardSession::ASKED, StrategyBoardSession::SITTING])->exists();
    }

    private static function openAbout(int $company, string $key): ?StrategyDecision
    {
        return StrategyDecision::query()->whateverItNeeds()->where('legal_entity_id', $company)->where('origin_key', $key)->whereNotIn('state', StrategyDecision::OVER)->first();
    }

    /** @param  array<string, mixed>  $content */
    private function newVersion(StrategyDecision $decision, ?StrategyDecisionVersion $last, array $content, ?User $by): StrategyDecisionVersion
    {
        $from = $last === null ? [] : $last->only(['question', 'scope', 'baseline', 'options', 'weights', 'weights_because', 'assumptions', 'chosen', 'because', 'responsible_id', 'holds_until', 'measure']);
        $version = StrategyDecisionVersion::query()->create([
            ...$from, ...$content, 'legal_entity_id' => $decision->legal_entity_id, 'decision_id' => $decision->id, 'version' => ($last->version ?? 0) + 1, 'instead_of_id' => $last?->id,
            'revision' => ($last->revision ?? 0) + 1, 'state' => StrategyDecisionVersion::DRAFT, 'writers' => $by === null ? [] : [(int) $by->id],
        ]);
        $this->layEvidence($version);

        return $version;
    }

    private function layEvidence(StrategyDecisionVersion $version): void
    {
        foreach (DecisionWriting::evidenceOf($version) as $one) {
            $this->evidence->attach($version, $one, EvidenceKind::SUPPORTS);
        }
    }

    /**
     * @param  list<int>  $writers
     * @return list<int>
     */
    private static function with(array $writers, User $by): array
    {
        return array_values(array_unique([...array_map(intval(...), $writers), (int) $by->id]));
    }

    /**
     * Nothing of an act stays where any of it was refused.
     *
     * @param  Closure(StrategyDecision): list<string>  $act
     * @return list<string>
     */
    private function on(StrategyDecision $decision, Closure $act): array
    {
        DB::beginTransaction();

        try {
            $held = Lifecycle::hold($decision);
            $problems = $act($held);

            if ($problems !== []) {
                DB::rollBack();

                return array_values($problems);
            }

            DB::commit();
            $decision->setRawAttributes($held->refresh()->getAttributes(), true);

            return [];
        } catch (Throwable $e) {
            DB::rollBack();

            throw $e;
        }
    }
}
