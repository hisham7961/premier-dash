<?php

declare(strict_types=1);

namespace App\Domain\Legal\Risk;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\EntityClock;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Documents\DocumentRegister;
use App\Domain\Money\CurrencyPrecision;
use App\Models\Approval;
use App\Models\LegalCaseRisk;
use App\Models\LegalCorrespondence;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\LegalRisk;
use App\Models\LegalRiskFine;
use App\Models\LegalTaxLiabilityEvent;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * What authorities decided about the fine of a risk, and what is asked for now.
 *
 * One decision stands at a time and it is all of what is asked for. The risk carries its amount, so
 * the exposure, the control tower and every report read one figure. What the risk said before is kept
 * on the decision that replaced it.
 *
 * A decision that asks for less than what already counted as imposed waits for a second person. A
 * fine on a tax is owed on the register of that tax and follows what is decided there.
 */
final readonly class RiskFines
{
    public function __construct(
        private AuditLogger $audit,
        private RiskRegister $register,
        private RiskPapers $papers,
        private DocumentRegister $documents,
        private ApprovalGate $approvals,
        private EntityClock $clock = new EntityClock,
    ) {}

    /**
     * Put what was decided on the risk, with its amount, its day and its paper.
     *
     * @param  array{amount: string, currency: string, decided_on: string, due_on?: ?string, reference?: ?string, reason: string, document_id?: ?int, correspondence_id?: ?int, paper?: ?string, legal_case_id?: ?int}  $given
     * @param  (callable(LegalRiskFine): array{0: ?LegalTaxLiabilityEvent, 1: list<string>})|null  $onTheRegister  puts it on the register of its tax, where it is a fine on one
     * @return array{0: ?LegalRiskFine, 1: list<string>}
     */
    public function decide(LegalRisk $risk, array $given, User $by, ?callable $onTheRegister = null): array
    {
        return DB::transaction(function () use ($risk, $given, $by, $onTheRegister): array {
            // Two decisions about one fine are judged one after the other, each on what it then says.
            $held = LegalRisk::query()->whereKey($risk->getKey())->lockForUpdate()->firstOrFail();
            $problems = $this->problemsWith($held, $given);

            if ($problems !== []) {
                return [null, $problems];
            }

            $row = $this->written($held, $given, $by, $onTheRegister !== null);
            [$event, $problems] = $onTheRegister === null ? [null, []] : $onTheRegister($row);

            if ($problems !== []) {
                return [null, $problems];
            }

            $row->forceFill(['legal_tax_liability_event_id' => $event?->id]);

            if ($row->lowers && $event?->state !== LegalTaxLiabilityEvent::STANDS) {
                $row->forceFill(['state' => LegalRiskFine::WAITING])->save();
                $request = $event === null ? $this->ask($row, $by) : null;
                $row->forceFill(['approval_id' => $request->id ?? $event?->approval_id])->save();
                $this->say(RiskRegister::FINE_LOWERING_ASKED, $row, $held, $by);

                return [$row, []];
            }

            $this->takeOver($held);
            $row->forceFill(['state' => LegalRiskFine::STANDS])->save();
            $this->putOnTheRisk($row, $held, $by);
            $this->say(RiskRegister::FINE_RECORDED, $row, $held, $by);

            return [$row, []];
        });
    }

    /** The decision that is asked for now. */
    public function standing(LegalRisk $risk): ?LegalRiskFine
    {
        return LegalRiskFine::query()->where('legal_risk_id', $risk->id)->where('state', LegalRiskFine::STANDS)->first();
    }

    /** A decision that asks for less, and that nobody else has agreed to yet. */
    public function waiting(LegalRisk $risk): ?LegalRiskFine
    {
        return LegalRiskFine::query()->where('legal_risk_id', $risk->id)->where('state', LegalRiskFine::WAITING)->first();
    }

    /** The decision a request is about. */
    public static function behind(Approval $request): ?LegalRiskFine
    {
        return $request->subject_type === LegalRiskFine::class && $request->subject_id !== null
            ? LegalRiskFine::query()->find($request->subject_id)
            : null;
    }

    /** What the second person said, written in the same breath as their decision. */
    public function answered(LegalRiskFine $row, Approval $decision, User $by): void
    {
        if ($decision->isApproved()) {
            // Spent on this one decision, so that no other can be rested on it.
            $this->approvals->consume(
                ApprovalOperation::RISK_FINE_LOWER, (int) $decision->id, $by, (array) $decision->payload, 'legal_risk_fine:'.$row->id,
            );
        }

        $this->settle($row, $decision->isApproved(), $by);
    }

    /** Whoever asked took it back, so what stood goes on standing. */
    public function dropped(LegalRiskFine $row, ?User $by): void
    {
        if ($row->state === LegalRiskFine::WAITING) {
            $row->forceFill(['state' => LegalRiskFine::TAKEN_BACK, 'decided_at' => CarbonImmutable::now()])->save();
            $this->say(RiskRegister::FINE_TAKEN_BACK, $row, $row->risk()->firstOrFail(), $by);
        }
    }

    /**
     * Follow what became of the event a fine is owed by on the register of its tax.
     *
     * One that turns out not to have happened leaves the risk as it was before: the estimate, or the
     * decision before it.
     */
    public function follow(LegalTaxLiabilityEvent $event, User $by): void
    {
        $row = LegalRiskFine::query()->where('legal_tax_liability_event_id', $event->id)->first();

        match (true) {
            $row === null => null,
            $row->state === LegalRiskFine::WAITING && in_array($event->state, [LegalTaxLiabilityEvent::STANDS, LegalTaxLiabilityEvent::REFUSED], true) => $this->settle($row, $event->state === LegalTaxLiabilityEvent::STANDS, $by),
            $row->state === LegalRiskFine::WAITING => $this->dropped($row, $by),
            $row->state === LegalRiskFine::STANDS && $event->state === LegalTaxLiabilityEvent::TAKEN_BACK => $this->asItWas($row, $by),
            default => null,
        };
    }

    /**
     * Whether a fine that is owed on a risk is this same penalty: the same amount on the same day, and no
     * reference of its own to tell them apart.
     *
     * @param  array<string, mixed>  $penalty  as the register of a tax takes it
     */
    public function isOwedOnARisk(int $entityId, array $penalty): bool
    {
        $reference = self::textOrNull($penalty['reference'] ?? null);

        return LegalRiskFine::query()->standing()
            ->where('legal_entity_id', $entityId)->where('on_tax_register', false)
            ->where('currency', strtoupper((string) $penalty['currency']))->where('amount', (string) $penalty['amount'])
            ->whereDate('decided_on', (string) $penalty['happened_on'])
            ->when($reference !== null, static fn ($query) => $query->whereRaw("lower(btrim(coalesce(reference, ''))) = ?", [mb_strtolower((string) $reference)]))
            ->exists();
    }

    /** Whether an event on the register of a tax is what a decision about the fine of a risk put there. */
    public function areAbout(LegalTaxLiabilityEvent $event): bool
    {
        return LegalRiskFine::query()->where('legal_tax_liability_event_id', $event->id)->exists();
    }

    /** Whether a later decision took over from the one this event is about, so that it cannot be taken back alone. */
    public function restsOn(LegalTaxLiabilityEvent $event): bool
    {
        return LegalRiskFine::query()->where('legal_tax_liability_event_id', $event->id)->where('state', LegalRiskFine::REPLACED)->exists();
    }

    private function settle(LegalRiskFine $row, bool $agreed, User $by): void
    {
        $risk = LegalRisk::query()->whereKey($row->legal_risk_id)->lockForUpdate()->firstOrFail();

        if (! $agreed) {
            $row->forceFill(['state' => LegalRiskFine::REFUSED, 'decided_at' => CarbonImmutable::now()])->save();
            $this->say(RiskRegister::FINE_LOWERING_REFUSED, $row, $risk, $by);

            return;
        }

        $this->takeOver($risk);
        $row->forceFill(['state' => LegalRiskFine::STANDS, 'decided_at' => CarbonImmutable::now()])->save();
        $this->putOnTheRisk($row, $risk, $row->recorder ?? $by);
        $this->say(RiskRegister::FINE_LOWERED, $row, $risk, $by);
    }

    private function asItWas(LegalRiskFine $row, User $by): void
    {
        $risk = LegalRisk::query()->whereKey($row->legal_risk_id)->lockForUpdate()->firstOrFail();

        $row->forceFill(['state' => LegalRiskFine::TAKEN_BACK, 'decided_at' => $row->decided_at ?? CarbonImmutable::now()])->save();
        $row->replaces?->forceFill(['state' => LegalRiskFine::STANDS])->save();
        $this->register->putBack($risk, $row->was);
        $this->say(RiskRegister::FINE_TAKEN_BACK, $row, $risk, $by);
    }

    private function takeOver(LegalRisk $risk): void
    {
        $this->standing($risk)?->forceFill(['state' => LegalRiskFine::REPLACED])->save();
    }

    /**
     * The amount goes on the risk, and the risk is decided by that paper where nobody had decided it yet.
     * One that is closed keeps the evidence it was closed on. The paper is on the decision either way.
     */
    private function putOnTheRisk(LegalRiskFine $row, LegalRisk $risk, User $by): void
    {
        $this->register->impose($risk, $row);

        if ($risk->isClosed()) {
            return;
        }

        $this->papers->decides($risk, $row, $by);

        foreach ([RiskVocabulary::ESTABLISHED, RiskVocabulary::DETERMINED] as $next) {
            if (! RiskVocabulary::mayPromoteTo((string) $risk->determination, $next)) {
                continue;
            }

            [$promoted, $problems] = $this->register->promote($risk, $next, $by, $this->papers->called($row));

            // Everything a promotion asks for was put there above, so a refusal here is a fault and nothing is kept.
            $risk = $promoted ?? throw new LogicException('The risk could not be decided: '.implode(', ', $problems));
        }
    }

    /** @param  array<string, mixed>  $given */
    private function written(LegalRisk $risk, array $given, User $by, bool $onTaxRegister): LegalRiskFine
    {
        return new LegalRiskFine([
            'legal_risk_id' => (int) $risk->id,
            'legal_entity_id' => (int) $risk->legal_entity_id,
            'legal_case_id' => $given['legal_case_id'] ?? null,
            'amount' => (string) $given['amount'],
            'currency' => strtoupper((string) $given['currency']),
            'decided_on' => $given['decided_on'],
            'due_on' => $given['due_on'] ?? null,
            'reference' => self::textOrNull($given['reference'] ?? null),
            'reason' => trim((string) $given['reason']),
            'document_id' => $given['document_id'] ?? null,
            'correspondence_id' => $given['correspondence_id'] ?? null,
            'paper' => self::textOrNull($given['paper'] ?? null),
            'was' => RiskRegister::priced($risk),
            'replaces_id' => $this->standing($risk)?->id,
            'lowers' => self::asksForLess($risk, $given),
            'on_tax_register' => $onTaxRegister,
            'recorded_by' => $by->id,
            'recorded_at' => CarbonImmutable::now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $given
     * @return list<string>
     */
    private function problemsWith(LegalRisk $risk, array $given): array
    {
        $stops = match (true) {
            // An appeal can end after the risk was closed, and what is owed follows it.
            $risk->isClosed() && $this->standing($risk) === null => 'a_closed_risk_takes_no_fine',
            $risk->isProposal() => 'a_proposal_is_never_promoted',
            $this->waiting($risk) !== null => 'a_change_of_the_fine_is_waiting',
            default => null,
        };

        if ($stops !== null) {
            return [$stops];
        }

        /** @var LegalEntity $entity */
        $entity = LegalEntity::query()->findOrFail($risk->legal_entity_id);
        $amount = BigDecimal::of((string) $given['amount']);
        $currency = strtoupper((string) $given['currency']);
        [$decided, $due] = [(string) $given['decided_on'], $given['due_on'] ?? null];
        [$paper, $letter, $case] = [$given['document_id'] ?? null, $given['correspondence_id'] ?? null, $given['legal_case_id'] ?? null];
        $document = $paper === null ? null : LegalDocument::query()->with('attachment')->whereKey($paper)->where('legal_entity_id', $entity->id)->first();

        return [
            ...($amount->isNegative() ? ['a_fine_is_not_negative'] : []),
            ...($amount->isZero() && ! self::countsAsImposed($risk) ? ['nothing_is_asked_for_yet'] : []),
            ...($amount->strippedOfTrailingZeros()->getScale() > CurrencyPrecision::for($currency) ? ['more_decimals_than_the_currency_has'] : []),
            ...($this->clock->isYetToCome($entity, $decided) ? ['in_the_future:decided_on'] : []),
            ...($due !== null && $due < $decided ? ['due_before_it_was_decided'] : []),
            ...($paper === null && $letter === null && blank($given['paper'] ?? null) ? ['missing:paper'] : []),
            ...($paper !== null && $document === null ? ['unknown:document_id'] : []),
            ...($document === null ? [] : $this->documents->verifyBytes($document)[1]),
            ...($letter === null || LegalCorrespondence::query()->whereKey($letter)->where('legal_entity_id', $entity->id)->exists() ? [] : ['unknown:correspondence_id']),
            ...($case === null || LegalCaseRisk::query()->where('legal_case_id', $case)->where('legal_risk_id', $risk->id)->exists() ? [] : ['unknown:legal_case_id']),
            ...($this->standsAlready($risk, $given) ? ['nothing_was_changed'] : []),
        ];
    }

    /** @param  array<string, mixed>  $given */
    private function standsAlready(LegalRisk $risk, array $given): bool
    {
        $now = $this->standing($risk);

        return $now !== null
            && strtoupper((string) $given['currency']) === (string) $now->currency
            && BigDecimal::of((string) $given['amount'])->isEqualTo((string) $now->amount)
            && (string) $given['decided_on'] === $now->decided_on->toDateString()
            && ($given['due_on'] ?? null) === $now->due_on?->toDateString()
            && (int) ($given['document_id'] ?? 0) === (int) $now->document_id
            && (int) ($given['correspondence_id'] ?? 0) === (int) $now->correspondence_id
            && self::textOrNull($given['paper'] ?? null) === $now->paper;
    }

    /**
     * Whether this asks for less than what already counts as imposed. In another currency it cannot
     * be told from here, so somebody else looks at it.
     *
     * @param  array<string, mixed>  $given
     */
    private static function asksForLess(LegalRisk $risk, array $given): bool
    {
        return self::countsAsImposed($risk) && (
            strtoupper((string) $given['currency']) !== (string) $risk->penalty_currency
            || BigDecimal::of((string) $given['amount'])->isLessThan((string) $risk->penalty_amount)
        );
    }

    /** What an authority set and what the business agreed to are both counted as imposed. */
    private static function countsAsImposed(LegalRisk $risk): bool
    {
        return $risk->penalty_amount !== null
            && in_array((string) $risk->penalty_basis, [RiskVocabulary::IMPOSED, RiskVocabulary::AGREED], true);
    }

    /**
     * No amount is in what the second person signs: the list of requests has other readers. The
     * decision it names cannot be rewritten, so its number stands for the amount.
     */
    private function ask(LegalRiskFine $row, User $by): Approval
    {
        [$asked, $problems] = $this->approvals->request(
            ApprovalOperation::RISK_FINE_LOWER,
            $by,
            [
                'fine_id' => (int) $row->id,
                'legal_risk_id' => (int) $row->legal_risk_id,
                'legal_entity_id' => (int) $row->legal_entity_id,
                'does' => match (true) {
                    BigDecimal::of((string) $row->amount)->isZero() => 'cancels',
                    $row->currency !== ($row->was['currency'] ?? null) => 'another_currency',
                    default => 'lowers',
                },
                'decided_on' => $row->decided_on->toDateString(),
                'due_on' => $row->due_on?->toDateString(),
                'document_id' => $row->document_id === null ? null : (int) $row->document_id,
                'correspondence_id' => $row->correspondence_id === null ? null : (int) $row->correspondence_id,
            ],
            legalEntityId: (int) $row->legal_entity_id,
            subjectType: LegalRiskFine::class,
            subjectId: (int) $row->id,
        );

        // Everything the gate asks was asked above, so a refusal here is a fault and nothing is kept.
        return $asked ?? throw new LogicException('The approval could not be asked for: '.implode(', ', $problems));
    }

    /** The trail names the day and the paper. The amount and what a person wrote stay on the decision. */
    private function say(string $action, LegalRiskFine $row, LegalRisk $risk, ?User $by): void
    {
        $this->audit->log($action, $risk, [], [
            'legal_entity_id' => (int) $row->legal_entity_id,
            'legal_risk_fine_id' => (int) $row->id,
            'decided_on' => $row->decided_on->toDateString(),
            'due_on' => $row->due_on?->toDateString(),
            'document_id' => $row->document_id === null ? null : (int) $row->document_id,
            'correspondence_id' => $row->correspondence_id === null ? null : (int) $row->correspondence_id,
            'legal_case_id' => $row->legal_case_id === null ? null : (int) $row->legal_case_id,
            'approval_id' => $row->approval_id === null ? null : (int) $row->approval_id,
            'on_the_register_of_its_tax' => (bool) $row->on_tax_register,
        ], $by);
    }

    private static function textOrNull(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
