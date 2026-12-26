<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Reconcile;

use App\Domain\Access\AuditLogger;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Fabric\Contracts\Reference;
use App\Domain\Fabric\Contracts\Span;
use App\Domain\Fabric\Identity\Decision;
use App\Domain\Fabric\Identity\DecisionRefused;
use App\Models\Approval;
use App\Models\FabricCase;
use App\Models\FabricCaseStep;
use App\Models\FabricTie;
use App\Models\LegalEntity;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * What a person decides: that two facts belong together or do not, or that a difference is let stand. It changes what
 * stands here and nothing else: no source is written to, nobody is told, nothing is paid.
 *
 * Above what the company lets one person decide alone, and where it never said, the decision is only asked for, and a
 * second person gives it over the one gate of approvals. {@see SaidByASecond} then does the same as here.
 */
final readonly class ByHand
{
    public const TIES = 'fabric_ties';

    public const CASES = 'fabric_cases';

    /** What can follow from what. Anything else is no way money or goods go. */
    public const PAIRS = [
        'order' => ['charge', 'invoice', 'payout', 'refund'], 'invoice' => ['charge'], 'charge' => ['payout', 'refund'], 'refund' => ['payout'], 'dispute' => ['payout'], 'parcel' => ['payout'], 'payout' => ['movement'], 'supply' => ['freight', 'invoice'],
    ];

    public function __construct(private AuditLogger $trail, private ApprovalGate $gate, private Cases $cases) {}

    /** These two belong together, though nothing says so but the person. Given back is the tie, tied or waiting for the second person. */
    public function tie(int $company, Reference $from, Reference $to, Decision $by): FabricTie
    {
        in_array($to->kind, self::PAIRS[$from->kind] ?? [], true) || throw new DecisionRefused('no_such_way');

        return $this->alone($company, function () use ($company, $from, $to, $by): FabricTie {
            $sides = Sides::read($company, [$from, $to]);
            $one = $sides["{$from->kind}|{$from->origin}|{$from->key}"] ?? throw new DecisionRefused('one_side_is_not_there', 404);
            $other = $sides["{$to->kind}|{$to->origin}|{$to->key}"] ?? throw new DecisionRefused('one_side_is_not_there', 404);
            $stands = FabricTie::query()->where('legal_entity_id', $company)->whereNull('valid_to')->where(['from_kind' => $from->kind, 'from_origin' => $from->origin, 'from_key' => $from->key, 'to_kind' => $to->kind, 'to_origin' => $to->origin, 'to_key' => $to->key])->lockForUpdate()->first();

            if ($stands?->state === FabricTie::TIED) {
                throw new DecisionRefused('tied_already', 409);
            }

            if ($stands?->state === FabricTie::PROPOSED) {
                return $this->say($stands, true, $by);
            }

            // What was said before, that they are not one, stays readable as the decision it was.
            $stands === null || self::end($stands, $stands->state);
            // Over what came, and not over what should have come: the difference is what the case is about.
            $share = in_array($to->kind, ['charge', 'invoice', 'refund', 'movement'], true) && $one->currency === $other->currency ? ($other->amount ?? $one->amount) : $one->amount;
            $tie = FabricTie::query()->create([
                'legal_entity_id' => $company, 'from_kind' => $from->kind, 'from_origin' => $from->origin, 'from_source_id' => $from->source(), 'from_key' => $from->key, 'from_day' => $one->day,
                'to_kind' => $to->kind, 'to_origin' => $to->origin, 'to_source_id' => $to->source(), 'to_key' => $to->key, 'to_day' => $other->day,
                'how' => FabricTie::PERSON, 'rule' => 'by_hand', 'rule_version' => WhatFollows::VERSIONS['by_hand'], 'amount' => self::signed($from->kind, $share), 'currency' => $one->currency ?? $other->currency,
                'to_amount' => $to->kind === 'payout' ? self::signed($from->kind, $one->net ?? ($from->kind === 'charge' ? null : $one->amount)) : $other->amount, 'to_currency' => $other->currency ?? $one->currency,
                'state' => FabricTie::PROPOSED, 'evidence' => [], 'against' => self::against($one, $other), 'decided_by' => $by->by->id, 'decided_at' => now(), 'why' => $by->why,
            ])->refresh();

            return $this->say($tie, true, $by);
        });
    }

    /** What a rule asked, or what somebody tied before: yes, or no and not again. */
    public function decide(FabricTie $tie, bool $isSo, Decision $by): FabricTie
    {
        return $this->alone((int) $tie->legal_entity_id, function () use ($tie, $isSo, $by): FabricTie {
            $tie = FabricTie::query()->lockForUpdate()->findOrFail($tie->id);
            $tie->valid_to === null && $tie->state !== FabricTie::REFUSED && ! ($isSo && $tie->state === FabricTie::TIED) || throw new DecisionRefused('decided_since', 409);

            return $this->say($tie, $isSo, $by);
        });
    }

    /** The difference is let stand, for a reason. The case stays as it is and opens again once its amounts are others. */
    public function accept(FabricCase $case, Decision $by): FabricCase
    {
        return $this->alone((int) $case->legal_entity_id, function () use ($case, $by): FabricCase {
            $case = FabricCase::query()->lockForUpdate()->findOrFail($case->id);
            (int) $case->lock_version === $by->lock || throw new DecisionRefused('changed_since', 409);
            in_array($case->state, FabricCase::UNSETTLED, true) || throw new DecisionRefused('closed_already', 409);
            $this->notAskedTwice(ApprovalOperation::ENTERPRISE_CASE_ACCEPT, self::CASES, (int) $case->id);

            if ($this->mayAlone((int) $case->legal_entity_id, $case->difference, trim($case->currency))) {
                return $this->accepted($case, $by->by, $by->why, null);
            }

            $this->ask(ApprovalOperation::ENTERPRISE_CASE_ACCEPT, self::CASES, $case, self::ofACase($case, $by->why), $by);
            $this->step($case, 'asked', $by->by, $by->why);

            return $case->refresh();
        });
    }

    /** @internal for {@see SaidByASecond}, inside its transaction */
    public function accepted(FabricCase $case, User $by, string $why, ?Approval $approval): FabricCase
    {
        $case->update(['state' => FabricCase::ACCEPTED, 'accepted_by' => $by->id, 'approval_id' => $approval?->id, 'why' => $why, 'closed_at' => now(), 'moved_at' => now(), 'lock_version' => $case->lock_version + 1]);
        $this->step($case, 'accepted', $by, $why);
        $this->trail->log('enterprise.case.accepted', $case, ['state' => ['from' => $case->getPrevious()['state'] ?? null, 'to' => FabricCase::ACCEPTED]], ['legal_entity_id' => (int) $case->legal_entity_id, 'kind' => $case->kind, 'difference' => $case->difference, 'currency' => trim($case->currency), 'approval' => $approval?->id], $by);
        CaseMoved::dispatch((int) $case->legal_entity_id, CaseMoved::SETTLED, [(int) $case->id]);

        return $case->refresh();
    }

    /** @internal for {@see SaidByASecond}, inside its transaction */
    public function said(FabricTie $tie, bool $isSo, User $by, string $why, ?Approval $approval): FabricTie
    {
        $was = $tie->state;
        $isAsked = $was === FabricTie::PROPOSED && ! $isSo && $tie->how === FabricTie::PERSON;
        $tie->update(['state' => $isSo ? FabricTie::TIED : FabricTie::REFUSED, 'decided_by' => $by->id, 'decided_at' => now(), 'why' => $why]);
        $isAsked && self::end($tie, $tie->state);
        $this->trail->log($isSo ? 'enterprise.tie.tied' : 'enterprise.tie.untied', $tie, ['state' => ['from' => $was, 'to' => $tie->state]], ['legal_entity_id' => (int) $tie->legal_entity_id, 'from' => $tie->from_kind, 'to' => $tie->to_kind, 'rule' => $tie->rule, 'approval' => $approval?->id], $by);

        foreach ($this->casesOf($tie) as $case) {
            $this->step($case, $isSo ? 'tied' : 'untied', $by, $why, $tie);
        }

        $days = array_unique([substr((string) $tie->getRawOriginal('from_day'), 0, 10), substr((string) $tie->getRawOriginal('to_day'), 0, 10)]);

        foreach (array_filter($days) as $day) {
            $this->cases->look((int) $tie->legal_entity_id, new Span(CarbonImmutable::parse($day), CarbonImmutable::parse($day)));
        }

        return $tie->refresh();
    }

    /** @internal for {@see SaidByASecond}: the second person said no, and the case waits as before */
    public function notGiven(FabricCase $case, User $by, ?string $note): void
    {
        $this->step($case, 'refused', $by, (string) $note);
    }

    /** @internal for {@see SaidByASecond}: what was only proposed by a person is no question any more; one of a rule stays one */
    public function letGo(FabricTie $tie): void
    {
        if ($tie->how === FabricTie::PERSON && $tie->state === FabricTie::PROPOSED) {
            self::end($tie, FabricTie::UNDONE);
        }
    }

    /** @return array<string, mixed> what a yes to it is given to: a case that moved since is another one */
    public static function ofACase(FabricCase $case, string $why): array
    {
        return ['title' => $case->kind, 'case' => (int) $case->id, 'about' => $case->about_key, 'expected' => $case->expected, 'observed' => $case->observed, 'difference' => $case->difference, 'currency' => trim($case->currency), 'mark' => $case->mark, 'why' => $why];
    }

    /** @return array<string, mixed> */
    public static function ofATie(FabricTie $tie, bool $isSo, string $why): array
    {
        return ['title' => $tie->from_kind.'_'.$tie->to_kind, 'tie' => (int) $tie->id, 'from' => $tie->from_key, 'to' => $tie->to_key, 'amount' => $tie->amount, 'currency' => $tie->currency === null ? null : trim($tie->currency), 'state' => $tie->state, 'is_so' => $isSo, 'why' => $why];
    }

    private function say(FabricTie $tie, bool $isSo, Decision $by): FabricTie
    {
        $this->notAskedTwice(ApprovalOperation::ENTERPRISE_TIE_DECIDE, self::TIES, (int) $tie->id);

        if ($this->mayAlone((int) $tie->legal_entity_id, $tie->amount, $tie->currency === null ? null : trim($tie->currency))) {
            return $this->said($tie, $isSo, $by->by, $by->why, null);
        }

        $this->ask(ApprovalOperation::ENTERPRISE_TIE_DECIDE, self::TIES, $tie, self::ofATie($tie, $isSo, $by->why), $by);

        foreach ($this->casesOf($tie) as $case) {
            $this->step($case, 'asked', $by->by, $by->why, $tie);
        }

        return $tie->refresh();
    }

    private function mayAlone(int $company, ?string $amount, ?string $currency): bool
    {
        $upTo = $currency === null ? null : (new Tolerances($company))->byOne($currency);

        return $upTo !== null && $amount !== null && BigDecimal::of($amount)->abs()->isLessThanOrEqualTo($upTo);
    }

    /** @param  array<string, mixed>  $payload */
    private function ask(string $operation, string $table, FabricCase|FabricTie $of, array $payload, Decision $by): void
    {
        [$request, $problems] = $this->gate->request($operation, $by->by, $payload, legalEntityId: (int) $of->legal_entity_id, subjectType: $table, subjectId: (int) $of->id, note: $by->why);
        $request !== null || throw new DecisionRefused($problems[0] ?? 'not_asked');
    }

    private function notAskedTwice(string $operation, string $table, int $id): void
    {
        Approval::query()->pending()->where('operation', $operation)->where('subject_type', $table)->where('subject_id', $id)->doesntExist() || throw new DecisionRefused('waits_for_a_second_person', 409);
    }

    /** @return list<FabricCase> the cases one of its two sides stands in */
    private function casesOf(FabricTie $tie): array
    {
        return FabricCase::query()->where('legal_entity_id', $tie->legal_entity_id)->where(static function ($either) use ($tie): void {
            foreach (['from', 'to'] as $side) {
                $either->orWhere(static fn ($one) => $one->where('about_kind', $tie->{$side.'_kind'})->where('about_origin', $tie->{$side.'_origin'})->whereIn('about_key', [$tie->{$side.'_key'}, FabricCase::OF_A_DAY.substr((string) $tie->getRawOriginal($side.'_day'), 0, 10)]));
            }
        })->orderBy('id')->get()->all();
    }

    private function step(FabricCase $case, string $what, User $by, string $why, ?FabricTie $tie = null): void
    {
        FabricCaseStep::query()->create(['legal_entity_id' => $case->legal_entity_id, 'fabric_case_id' => $case->id, 'what' => $what, 'state' => $case->state, 'reason' => $case->reason, 'expected' => $case->expected, 'observed' => $case->observed, 'made_by' => $by->id, 'why' => $why, 'fabric_tie_id' => $tie?->id, 'made_at' => now()]);
    }

    /** @return list<string> what speaks against the two, to be read later beside who said so */
    private static function against(Side $one, Side $other): array
    {
        return array_values(array_filter([
            $one->currency !== null && $other->currency !== null && $one->currency !== $other->currency ? 'another_currency' : null,
            $one->currency === $other->currency && $one->amount !== null && $other->amount !== null && BigDecimal::of($one->net ?? $one->amount)->compareTo(BigDecimal::of($other->net ?? $other->amount)) !== 0 && $other->of->kind !== 'payout' ? 'another_amount' : null,
            $other->day < $one->day ? 'earlier_than_it' : null,
        ]));
    }

    /** By the clock of the database, which is also the one it began by. */
    private static function end(FabricTie $tie, string $as): bool
    {
        return FabricTie::query()->whereKey($tie->id)->update(['state' => $as, 'valid_to' => DB::raw('clock_timestamp()')]) === 1;
    }

    private static function signed(string $kind, ?string $amount): ?string
    {
        return $amount !== null && in_array($kind, ['refund', 'dispute'], true) ? (string) BigDecimal::of($amount)->abs()->negated() : $amount;
    }

    /**
     * @template T
     *
     * @param  \Closure(): T  $does
     * @return T
     */
    private function alone(int $company, \Closure $does): mixed
    {
        return DB::transaction(static function () use ($company, $does): mixed {
            OneAtATime::forAPerson($company);
            LegalEntity::query()->findOrFail($company);

            return $does();
        });
    }
}
