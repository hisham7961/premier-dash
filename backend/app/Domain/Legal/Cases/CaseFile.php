<?php

declare(strict_types=1);

namespace App\Domain\Legal\Cases;

use App\Domain\Access\AuditLogger;
use App\Domain\Legal\Risk\RiskMoney;
use App\Models\LegalCase;
use App\Models\LegalCaseRisk;
use App\Models\LegalRisk;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The only writer of the case file — V4 §21 R21.18.
 *
 * Every method answers `[$thing, $problems]`, like the rest of this module: a caller checks the
 * problems rather than catching an exception, and a refusal names itself. Each refusal is also a
 * CHECK, so this is the sentence in front of the floor rather than the floor itself.
 *
 * ## Walking the chain, and why a cycle needs code
 *
 * R21.18's acceptance asks that the chain *violation → penalty → objection → appeal* render
 * *"without losing the link at any step"*. {@see self::chainFor()} walks it: up through
 * `contests_case_id` to whatever this case contests, down through the cases contesting it, and
 * sideways through `legal_case_risks` to the risks and their penalties.
 *
 * A row-level CHECK stops a case contesting itself, and that is all one can see from inside a row.
 * A contests B contests C contests A is invisible to every one of them, so {@see self::contests()}
 * walks the chain before writing the link. Without that, the chain renderer would loop for ever on
 * a file somebody had tangled by hand.
 *
 * ## What a model may write here
 *
 * The same line as on a risk, for the same reason (§33): a model may propose a case and may not
 * record a decision. A proposal with a decision on it would be this platform asserting what an
 * authority held, from a document a model read.
 */
final class CaseFile
{
    /** The acts this file writes to the audit log — R21.14's shape, applied to cases. */
    public const OPENED = 'legal.case_opened';

    public const STAGE_MOVED = 'legal.case_stage_moved';

    public const RISK_LINKED = 'legal.case_risk_linked';

    public const DECIDED = 'legal.case_decided';

    public const REVISED = 'legal.case_revised';

    public const CONTESTED = 'legal.case_contested';

    /** @var list<string> */
    public const ACTIONS = [
        self::OPENED, self::STAGE_MOVED, self::RISK_LINKED, self::DECIDED, self::REVISED, self::CONTESTED,
    ];

    /** How far to walk looking for a cycle. A chain longer than this is already a mistake. */
    private const MAX_CHAIN = 24;

    public function __construct(private readonly AuditLogger $audit = new AuditLogger) {}

    /**
     * What is wrong with a case, before the database says so.
     *
     * @param  array<string, mixed>  $attributes
     * @return list<string>
     */
    public function problemsWith(array $attributes, ?LegalCase $existing = null): array
    {
        $problems = [];

        foreach (['title', 'title_ar', 'description', 'description_ar'] as $field) {
            $value = $attributes[$field] ?? $existing?->{$field};

            if (! is_string($value) || trim($value) === '') {
                $problems[] = 'missing:'.$field;
            }
        }

        $type = (string) ($attributes['type'] ?? $existing?->type);

        if (! in_array($type, CaseVocabulary::TYPES, true)) {
            $problems[] = 'unknown:type';
        }

        $forum = (string) ($attributes['forum'] ?? $existing?->forum);

        if (! in_array($forum, CaseVocabulary::FORUMS, true)) {
            $problems[] = 'unknown:forum';
        }

        if (! in_array((string) ($attributes['posture'] ?? $existing?->posture), CaseVocabulary::POSTURES, true)) {
            $problems[] = 'unknown:posture';
        }

        /*
         * A forum that is not this platform's own record names itself. Without this, a case "before
         * a court" is a case nobody can find the file of — and the authority column is nullable on
         * purpose, because most courts are not in this database.
         */
        if ($forum !== CaseVocabulary::BETWEEN_THE_PARTIES
            && blank(self::settling($attributes, $existing, 'authority_id'))
            && blank(self::settling($attributes, $existing, 'forum_name'))) {
            $problems[] = 'a_forum_is_named';
        }

        /*
         * R21.18's own sentence: *"an objection records the penalty it contests."* A contesting
         * case that names nothing is a record that the business disagreed, with no record of what
         * with — the one thing a case file exists to hold.
         */
        if (in_array($type, CaseVocabulary::CONTESTS_SOMETHING, true)
            && blank(self::settling($attributes, $existing, 'contests_case_id'))
            && ($attributes['contests_risk_id'] ?? null) === null
            && ! $this->alreadyContestsARisk($existing)) {
            $problems[] = 'a_contest_names_what_it_contests';
        }

        /*
         * ── Dates in order, before the database says so (the guard that was missing) ──
         *
         * `legal_cases_dates_are_ordered` refuses a hearing before the filing and a decision before
         * the filing, and nothing in front of it said the same thing — so a writer who typed the
         * dates out of sequence met a `check_violation` and a 500 instead of a named problem. A
         * guard narrower than its constraint is how a refusal becomes a crash.
         */
        $filed = self::settling($attributes, $existing, 'filed_on');

        foreach (['hearing_on', 'decision_on'] as $field) {
            $later = self::settling($attributes, $existing, $field);

            if (filled($filed) && filled($later) && self::asDate($later) < self::asDate($filed)) {
                $problems[] = 'dates_are_ordered:'.$field;
            }
        }

        /*
         * A decision is recorded by moving the stage to `decided`, and nowhere else. That path
         * insists on the date and on what the decision held in both languages; a decision written
         * straight onto the case would get past all of it, leaving an outcome on a draft with no
         * stage saying so. Refused rather than dropped, so a writer learns where it belongs.
         */
        foreach (['decision_summary', 'decision_summary_ar', 'decision_document', 'decision_on'] as $field) {
            if (filled($attributes[$field] ?? null)) {
                $problems[] = 'a_decision_is_recorded_by_the_stage';
            }
        }

        return array_values(array_unique($problems));
    }

    /**
     * Open a case. It starts `draft`, whatever the body says.
     *
     * The stage is not settable by a writer, for the reason the risk register's determination is
     * not: a case that could be opened `decided` is a case whose outcome is whatever somebody
     * typed. It moves through {@see self::moveStage()}, which the type's own stage list governs.
     *
     * `contests_risk_id` is accepted here and written as a `contests_penalty` link in the same
     * transaction, because an objection that exists for a moment without the penalty it contests
     * is a row the constraint would refuse anyway.
     *
     * @param  array<string, mixed>  $attributes
     * @return array{0: LegalCase|null, 1: list<string>}
     */
    public function open(array $attributes, ?User $by): array
    {
        $problems = $this->problemsWith($attributes);

        if ($problems !== []) {
            return [null, $problems];
        }

        $contestedRiskId = $attributes['contests_risk_id'] ?? null;
        $contestedCaseId = $attributes['contests_case_id'] ?? null;

        if ($contestedCaseId !== null) {
            $contested = LegalCase::query()->whereKey((int) $contestedCaseId)->first();

            if (! $contested instanceof LegalCase) {
                // Out of scope or absent: the same answer either way, because saying which would
                // tell a reader that a case they may not see exists.
                return [null, ['contested_case_not_found']];
            }
        }

        if ($contestedRiskId !== null && ! $this->riskIsReachable((int) $contestedRiskId, null)) {
            return [null, ['contested_risk_not_found']];
        }

        return DB::transaction(function () use ($attributes, $by, $contestedRiskId): array {
            /** @var LegalCase $case */
            $case = LegalCase::query()->create([
                ...$this->writable($attributes),
                'stage' => CaseVocabulary::DRAFT,
                'recorded_at' => CarbonImmutable::now(),
                'recorded_by' => $by?->id,
            ]);

            if ($contestedRiskId !== null) {
                $this->writeLink($case, (int) $contestedRiskId, CaseVocabulary::CONTESTS_PENALTY, null, $by);
            }

            /*
             * The trail records the shape of the matter and not its words. The title names the
             * counterparty and the description holds the facts of a dispute; `audit_logs` has no
             * notion of `legal.view_sensitive_parties`, so recording either would make the history
             * a side door around the masking — the same rule the risk register's trail follows.
             */
            $this->audit->log(self::OPENED, $case, [
                'type' => ['from' => null, 'to' => (string) $case->type],
                'stage' => ['from' => null, 'to' => (string) $case->stage],
                'forum' => ['from' => null, 'to' => (string) $case->forum],
                'posture' => ['from' => null, 'to' => (string) $case->posture],
            ], [
                'legal_entity_id' => (int) $case->legal_entity_id,
                'jurisdiction_id' => $case->jurisdiction_id === null ? null : (int) $case->jurisdiction_id,
                'contests_case_id' => $case->contests_case_id === null ? null : (int) $case->contests_case_id,
                'names_a_counterparty' => filled($case->counterparty),
            ], $by);

            return [$case->fresh(), []];
        });
    }

    /**
     * Revise a case that is still a draft.
     *
     * A draft authorises nothing and is freely editable; once it is lodged the file is what was
     * filed, and a correction is a stage note rather than a rewrite. The same line the governance
     * register draws between a draft act and a recorded one.
     *
     * @param  array<string, mixed>  $attributes
     * @return array{0: LegalCase|null, 1: list<string>}
     */
    public function reviseDraft(LegalCase $case, array $attributes, ?User $by): array
    {
        if ((string) $case->stage !== CaseVocabulary::DRAFT) {
            return [null, ['only_a_draft_is_revisable:'.$case->stage]];
        }

        $problems = $this->problemsWith($attributes, $case);

        if ($problems !== []) {
            return [null, $problems];
        }

        /*
         * The same two checks `open()` makes on a contested case, which this did not: it wrote
         * `contests_case_id` straight from the request through `writable()`, so a revision could
         * point a draft at a case id the reader's scope does not reach, or close a loop that
         * `contests()` refuses by name.
         */
        if (array_key_exists('contests_case_id', $attributes) && filled($attributes['contests_case_id'])) {
            $contested = LegalCase::query()->whereKey((int) $attributes['contests_case_id'])->first();

            if (! $contested instanceof LegalCase) {
                return [null, ['contested_case_not_found']];
            }

            if ((int) $contested->id === (int) $case->id) {
                return [null, ['a_case_does_not_contest_itself']];
            }

            if ($this->wouldCycle($case, $contested)) {
                return [null, ['a_contest_chain_does_not_loop']];
            }
        }

        return DB::transaction(function () use ($case, $attributes, $by): array {
            $case->forceFill($this->writable($attributes));
            $changed = array_keys($case->getDirty());
            $case->save();

            // Which parts were rewritten, and never the words: they name the other side.
            if ($changed !== []) {
                $this->audit->log(self::REVISED, $case, [], [
                    'legal_entity_id' => (int) $case->legal_entity_id,
                    'fields' => $changed,
                ], $by);
            }

            return [$case->fresh(), []];
        });
    }

    /**
     * Move a case along its type's own stage list.
     *
     * @param  array<string, mixed>  $attributes  the dates and the decision a stage insists on
     * @return array{0: LegalCase|null, 1: list<string>}
     */
    public function moveStage(LegalCase $case, string $to, User $by, array $attributes = []): array
    {
        $from = (string) $case->stage;

        if (! CaseVocabulary::mayMoveTo((string) $case->type, $from, $to)) {
            // Named at both ends and with the type, because what is open depends on all three: an
            // objection has no pleadings and a dispute has no hearing.
            return [null, ['cannot_move:'.$case->type.':'.$from.':'.$to]];
        }

        if ($to === CaseVocabulary::HEARING_SET && blank($attributes['hearing_on'] ?? $case->hearing_on)) {
            return [null, ['missing:hearing_on']];
        }

        if ($to === CaseVocabulary::DECIDED && $case->isProposal()) {
            /*
             * §33, one step further on than the risk register's version. A model may put a matter
             * forward; recording what an authority held from a document a model read would be this
             * platform asserting the decision itself. The way past it is for a person to record the
             * case, which changes the provenance because it changes who is saying it.
             */
            return [null, ['a_proposal_records_no_decision']];
        }

        if ($to === CaseVocabulary::DECIDED
            && in_array(CaseVocabulary::LODGED, CaseVocabulary::STAGES_BY_TYPE[(string) $case->type] ?? [], true)
            && blank($attributes['filed_on'] ?? $case->filed_on)) {
            /*
             * A decision on a matter that was filed needs the filing on the record. Stated as a
             * requirement rather than as a path, because stages are legitimately skipped — an
             * authority may decide without a visible review — and what a decision actually needs is
             * not to have passed through `lodged` but for something to have been put to the forum.
             *
             * Only for the types that HAVE a lodged stage. A violation has none: it is something
             * the business is said to have done, and nobody files it, so demanding a filing date
             * for its determination would be demanding a date that does not exist.
             */
            return [null, ['missing:filed_on']];
        }

        if ($to === CaseVocabulary::DECIDED) {
            /*
             * A decision names the day it was made and says what it held, in both languages. A
             * stage of `decided` with no date is an outcome nobody can place in time, and every
             * deadline that runs from a decision would run from nothing.
             */
            if (blank($attributes['decision_on'] ?? $case->decision_on)) {
                return [null, ['missing:decision_on']];
            }

            foreach (['decision_summary', 'decision_summary_ar'] as $field) {
                if (blank($attributes[$field] ?? $case->{$field})) {
                    return [null, ['missing:'.$field]];
                }
            }
        }

        if ($to === CaseVocabulary::LODGED && blank($attributes['filed_on'] ?? $case->filed_on)) {
            return [null, ['missing:filed_on']];
        }

        return DB::transaction(function () use ($case, $to, $by, $attributes, $from): array {
            /*
             * The decision's own four columns are written ONLY by the move that records a decision.
             * Written on every move they slipped past both guards above — the §33 proposal check
             * and the "a decision names its date and what it held" check each fire for `decided`
             * alone — so a move to `under_review` could carry a decision summary and a decision
             * date onto a case whose stage says nothing has been decided.
             */
            $dates = ['filed_on', 'hearing_on', 'action_deadline', 'reference'];
            $decision = ['decision_on', 'decision_summary', 'decision_summary_ar', 'decision_document'];

            $case->forceFill([
                ...array_intersect_key($attributes, array_flip(
                    $to === CaseVocabulary::DECIDED ? [...$dates, ...$decision] : $dates,
                )),
                'stage' => $to,
            ])->save();

            $this->audit->log(
                $to === CaseVocabulary::DECIDED ? self::DECIDED : self::STAGE_MOVED,
                $case,
                ['stage' => ['from' => $from, 'to' => $to]],
                [
                    'legal_entity_id' => (int) $case->legal_entity_id,
                    'type' => (string) $case->type,

                    // The dates, which name nobody. Never the decision's words, which do.
                    'decision_on' => $case->decision_on?->toDateString(),
                    'hearing_on' => $case->hearing_on?->toDateString(),
                    'cites_a_decision_document' => filled($case->decision_document),
                ],
                $by,
            );

            return [$case->fresh(), []];
        });
    }

    /**
     * Link a case to a risk it concerns, contests the penalty of, or arose from.
     *
     * @return array{0: LegalCaseRisk|null, 1: list<string>}
     */
    public function link(LegalCase $case, int $riskId, string $link, ?string $note, ?User $by): array
    {
        if (! in_array($link, CaseVocabulary::RISK_LINKS, true)) {
            return [null, ['unknown:link']];
        }

        if (! $this->riskIsReachable($riskId, $case)) {
            return [null, ['risk_not_found']];
        }

        $already = LegalCaseRisk::query()
            ->where('legal_case_id', $case->id)
            ->where('legal_risk_id', $riskId)
            ->where('link', $link)
            ->first();

        if ($already instanceof LegalCaseRisk) {
            // Idempotent rather than a refusal: a second identical link is a repeated click, and
            // the first one already says the thing the second was trying to say.
            return [$already, []];
        }

        return [$this->writeLink($case, $riskId, $link, $note, $by), []];
    }

    /**
     * Record that this case contests another's decision — the objection-to-appeal step.
     *
     * @return array{0: LegalCase|null, 1: list<string>}
     */
    public function contests(LegalCase $case, int $contestedId, ?User $by): array
    {
        if ((int) $case->id === $contestedId) {
            return [null, ['a_case_does_not_contest_itself']];
        }

        $contested = LegalCase::query()->whereKey($contestedId)->first();

        if (! $contested instanceof LegalCase) {
            return [null, ['contested_case_not_found']];
        }

        if ($this->wouldCycle($case, $contested)) {
            /*
             * A row-level CHECK sees one hop. A contests B contests C contests A is invisible to
             * every one of them, and the chain renderer would walk it for ever — so the walk
             * happens here, before the link is written.
             */
            return [null, ['a_contest_chain_does_not_loop']];
        }

        return DB::transaction(function () use ($case, $contestedId, $by): array {
            $before = $case->contests_case_id === null ? null : (int) $case->contests_case_id;
            $case->forceFill(['contests_case_id' => $contestedId])->save();

            $this->audit->log(self::CONTESTED, $case, [
                'contests_case_id' => ['from' => $before, 'to' => $contestedId],
            ], ['legal_entity_id' => (int) $case->legal_entity_id], $by);

            return [$case->fresh(), []];
        });
    }

    /**
     * The chain this case sits in — R21.18's *"without losing the link at any step"*.
     *
     * Up through what it contests, down through what contests it, and sideways to the risks and the
     * penalties each step concerns. Returned as ids and links rather than as models, because the
     * caller is a presenter that has to apply two permission gates to whatever it draws, and a
     * method that handed back loaded models would invite it to publish them whole.
     *
     * @return array{contests: list<array<string, mixed>>, contested_by: list<array<string, mixed>>, risks: list<array<string, mixed>>}
     */
    public function chainFor(LegalCase $case): array
    {
        return [
            'contests' => $this->walkUp($case),
            'contested_by' => $this->walkDown($case),
            'risks' => $this->risksOn($case),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function walkUp(LegalCase $case): array
    {
        $chain = [];
        $current = $case;
        $seen = [(int) $case->id => true];

        for ($step = 0; $step < self::MAX_CHAIN; $step++) {
            $nextId = $current->contests_case_id;

            if ($nextId === null) {
                break;
            }

            $next = LegalCase::query()->whereKey((int) $nextId)->first();

            if (! $next instanceof LegalCase || isset($seen[(int) $next->id])) {
                /*
                 * Absent means out of scope, which is a real and ordinary answer: an appeal may
                 * contest a case of an entity this reader cannot see. The chain stops there rather
                 * than pretending it ended, and the presenter says so.
                 */
                break;
            }

            $seen[(int) $next->id] = true;
            $chain[] = $this->step($next);
            $current = $next;
        }

        return $chain;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function walkDown(LegalCase $case): array
    {
        return LegalCase::query()
            ->where('contests_case_id', $case->id)
            ->orderBy('id')
            ->get()
            ->map(fn (LegalCase $child): array => $this->step($child))
            ->all();
    }

    /**
     * The risks this case names, with the penalty each one carries.
     *
     * The penalty is read off the risk rather than copied onto the link, which is the whole reason
     * the chain holds: one figure, in one place, with §35's basis beside it saying what it rests on.
     *
     * @return list<array<string, mixed>>
     */
    private function risksOn(LegalCase $case): array
    {
        return LegalCaseRisk::query()
            ->where('legal_case_id', $case->id)
            ->with(['risk:id,title,title_ar,severity,determination,penalty_amount,penalty_low,penalty_high,penalty_currency,penalty_basis,amount_unavailable_reason,provenance'])
            ->orderBy('id')
            ->get()
            ->map(static fn (LegalCaseRisk $row): array => [
                'link' => (string) $row->link,
                'risk_id' => (int) $row->legal_risk_id,
                'note' => $row->note,
                'risk' => $row->risk === null ? null : [
                    'id' => (int) $row->risk->id,
                    'title' => $row->risk->title,
                    'title_ar' => $row->risk->title_ar,
                    'severity' => (string) $row->risk->severity,
                    'determination' => (string) $row->risk->determination,
                    'is_proposal' => $row->risk->isProposal(),
                    'penalty_figure' => RiskMoney::penalty($row->risk),
                    'penalty_amount' => $row->risk->penalty_amount === null ? null : (string) $row->risk->penalty_amount,
                    'penalty_low' => $row->risk->penalty_low === null ? null : (string) $row->risk->penalty_low,
                    'penalty_high' => $row->risk->penalty_high === null ? null : (string) $row->risk->penalty_high,
                    'penalty_currency' => $row->risk->penalty_currency,
                    'penalty_basis' => $row->risk->penalty_basis,
                ],
            ])
            ->all();
    }

    /**
     * The cases that concern one risk, and how: the way back along the same links.
     *
     * @return list<array<string, mixed>>
     */
    public function casesAbout(LegalRisk $risk): array
    {
        return LegalCaseRisk::query()
            ->where('legal_risk_id', $risk->id)
            ->with('legalCase')
            ->orderBy('id')
            ->get()
            ->filter(static fn (LegalCaseRisk $row): bool => $row->legalCase instanceof LegalCase)
            ->map(fn (LegalCaseRisk $row): array => ['link' => (string) $row->link, ...$this->step($row->legalCase)])
            ->values()
            ->all();
    }

    /**
     * One step of the chain, as a presenter needs it.
     *
     * @return array<string, mixed>
     */
    private function step(LegalCase $case): array
    {
        return [
            'id' => (int) $case->id,
            'type' => (string) $case->type,
            'stage' => (string) $case->stage,
            'title' => $case->title,
            'title_ar' => $case->title_ar,
            'forum' => (string) $case->forum,
            'decision_on' => $case->decision_on?->toDateString(),
            'is_closed' => $case->isClosed(),
        ];
    }

    private function writeLink(LegalCase $case, int $riskId, string $link, ?string $note, ?User $by): LegalCaseRisk
    {
        /** @var LegalCaseRisk $row */
        $row = LegalCaseRisk::query()->create([
            'legal_case_id' => $case->id,

            // From the case, not from the caller: the composite foreign keys refuse a mismatched
            // trio, and a caller that passed it separately would be the first thing to work around
            // the protection it exists to give.
            'legal_entity_id' => $case->legal_entity_id,
            'legal_risk_id' => $riskId,
            'link' => $link,
            'note' => $note,
            'recorded_at' => CarbonImmutable::now(),
            'recorded_by' => $by?->id,
        ]);

        $this->audit->log(self::RISK_LINKED, $case, [
            'link' => ['from' => null, 'to' => $link],
        ], [
            'legal_entity_id' => (int) $case->legal_entity_id,
            'legal_risk_id' => $riskId,
        ], $by);

        return $row;
    }

    /** Whether writing this link would close a loop. */
    private function wouldCycle(LegalCase $case, LegalCase $contested): bool
    {
        $current = $contested;

        for ($step = 0; $step < self::MAX_CHAIN; $step++) {
            if ((int) $current->id === (int) $case->id) {
                return true;
            }

            $nextId = $current->contests_case_id;

            if ($nextId === null) {
                return false;
            }

            $next = LegalCase::query()->whereKey((int) $nextId)->first();

            if (! $next instanceof LegalCase) {
                return false;
            }

            $current = $next;
        }

        // Longer than the walk: treated as a cycle, because a chain of twenty-four contests is
        // already a file nobody can read and letting it grow helps nobody.
        return true;
    }

    /**
     * Whether a risk id names a risk this caller's scope reaches.
     *
     * Through the scoped model, so "absent" and "not yours" are the same answer — saying which
     * would tell a reader that a risk they may not see exists.
     */
    private function riskIsReachable(int $riskId, ?LegalCase $case = null): bool
    {
        $query = LegalRisk::query()->whereKey($riskId);

        if ($case instanceof LegalCase) {
            /*
             * And belongs to the case's OWN entity, which the scope alone does not say: the scope is
             * a `whereIn` over every entity the reader holds, so a reader with two of them passed it
             * for both — and the link's composite foreign key then refused the insert with a
             * `foreign_key_violation` and a 500, where a named problem belonged.
             */
            $query->where('legal_entity_id', $case->legal_entity_id);
        }

        return $query->exists();
    }

    /**
     * The value a write would leave in a field: the request's where it says, the stored one where
     * it is silent.
     *
     * `$attributes[$field] ?? $existing?->$field` is the shape this replaced, and it is wrong in one
     * case that matters: a request sending the field EXPLICITLY as null falls through to the stored
     * value, so the guard reads the old value while `writable()` writes the new null. An objection
     * revised to contest nothing passed its own check by reading what it was about to erase.
     *
     * @param  array<string, mixed>  $attributes
     */
    private static function settling(array $attributes, ?LegalCase $existing, string $field): mixed
    {
        if (array_key_exists($field, $attributes)) {
            return $attributes[$field];
        }

        return $existing?->{$field};
    }

    /** A date as a comparable string, whatever shape it arrived in. */
    private static function asDate(mixed $value): string
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        return CarbonImmutable::parse((string) $value)->toDateString();
    }

    private function alreadyContestsARisk(?LegalCase $existing): bool
    {
        if (! $existing instanceof LegalCase) {
            return false;
        }

        return LegalCaseRisk::query()
            ->where('legal_case_id', $existing->id)
            ->where('link', CaseVocabulary::CONTESTS_PENALTY)
            ->exists();
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function writable(array $attributes): array
    {
        $allowed = [
            'legal_entity_id', 'jurisdiction_id', 'authority_id',
            'type', 'forum', 'forum_name', 'posture',
            'title', 'title_ar', 'description', 'description_ar',
            'counterparty', 'reference',
            'filed_on', 'hearing_on', 'action_deadline',

            // No decision fields and no stage: both are written by `moveStage()`, which is where
            // what a decision insists on is enforced.
            'contests_case_id', 'responsible_user_id', 'provenance',
        ];

        return array_intersect_key($attributes, array_flip($allowed));
    }
}
