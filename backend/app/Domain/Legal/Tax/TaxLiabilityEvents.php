<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Book;
use App\Domain\Access\EntityClock;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\CrossBorder\ReadableBooks;
use App\Domain\Legal\Risk\RiskFines;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\CurrencyPrecision;
use App\Domain\Money\MissingExchangeRateException;
use App\Models\Approval;
use App\Models\LegalAuthority;
use App\Models\LegalCorrespondence;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\LegalRiskFine;
use App\Models\LegalTaxLiabilityEvent;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * The register of what changed a tax liability without being a payment.
 *
 * A liability is shown until it is paid or until a row here says how else it ended. There is no switch,
 * no deletion and no edit that does the same.
 *
 * A row that sets or lowers what is owed names its paper and waits for a second person. One that took
 * something off can be taken back by one person, because the liability is only owed again. One that
 * added to it cannot: saying it was a mistake lowers what is owed, and waits as the others do.
 *
 * A penalty can be the fine of a risk. Whatever becomes of it here, the risk follows.
 */
final readonly class TaxLiabilityEvents
{
    public const RECORDED = 'legal.tax_liability_event_recorded';

    public const APPROVED = 'legal.tax_liability_event_approved';

    public const REFUSED = 'legal.tax_liability_event_refused';

    public const TAKEN_BACK = 'legal.tax_liability_event_taken_back';

    public const TAKE_BACK_ASKED = 'legal.tax_liability_event_take_back_asked';

    /** What a request asks: that the event counts, or that one which counts stops doing so. */
    public const RECORD = 'record';

    public const TAKE_BACK = 'take_back';

    public function __construct(
        private AuditLogger $audit,
        private ReadableBooks $books,
        private ApprovalGate $approvals,
        private OutstandingTax $owed,
        private RiskFines $fines,
        private EntityClock $clock = new EntityClock,
    ) {}

    /**
     * Write down what happened. A penalty counts at once. The rest is asked of somebody else.
     *
     * @param  array{company_id?: ?int, jurisdiction_id: int, authority_id?: ?int, tax: string, period_from: string, period_to: string, kind: string, amount: string, currency: string, happened_on: string, due_on?: ?string, reference?: ?string, reason: string, document_id?: ?int, correspondence_id?: ?int}  $input
     * @param  LegalRiskFine|null  $for  the fine of a risk, where that is what is put here
     * @return array{0: ?LegalTaxLiabilityEvent, 1: list<string>}
     */
    public function record(LegalEntity $entity, array $input, User $by, ?LegalRiskFine $for = null): array
    {
        $problems = [
            ...$this->about($entity, $input, $for),
            ...($for === null && $input['kind'] === LegalTaxLiabilityEvent::PENALTY && $this->fines->isOwedOnARisk((int) $entity->id, $input) ? ['a_risk_has_this_fine'] : []),
        ];

        if ($problems !== []) {
            return [null, $problems];
        }

        $book = isset($input['company_id']) ? Book::ofCompany((int) $input['company_id']) : Book::ofEntity($entity);
        $kind = (string) $input['kind'];

        return $this->books->opened($book->companyIds(), fn (): array => DB::transaction(function () use ($entity, $input, $book, $kind, $by, $for): array {
            // Two people taking one liability off at once are judged one after the other.
            LegalEntity::query()->whereKey($entity->id)->lockForUpdate()->first(['id']);

            $row = new LegalTaxLiabilityEvent([
                'legal_entity_id' => (int) $entity->id,
                'company_id' => $book->companyId,
                'jurisdiction_id' => (int) $input['jurisdiction_id'],
                'authority_id' => $input['authority_id'] ?? null,
                'tax_domain' => $input['tax'],
                'period_from' => $input['period_from'],
                'period_to' => $input['period_to'],
                'kind' => $kind,
                'amount' => $input['amount'],
                'currency_code' => strtoupper($input['currency']),
                'happened_on' => $input['happened_on'],
                'due_on' => in_array($kind, LegalTaxLiabilityEvent::EXITS, true) ? null : ($input['due_on'] ?? null),
                'reference' => self::textOrNull($input['reference'] ?? null),
                'reason' => trim($input['reason']),
                'document_id' => $input['document_id'] ?? null,
                'correspondence_id' => $input['correspondence_id'] ?? null,
                'state' => $kind === LegalTaxLiabilityEvent::PENALTY ? LegalTaxLiabilityEvent::STANDS : LegalTaxLiabilityEvent::WAITING,
                'recorded_by' => $by->id,
                'recorded_at' => now(),
            ]);

            $problems = [
                ...($this->isThereAlready($row) ? ['already_recorded:event'] : []),
                ...$this->aboutWhatIsLeft($entity, $row, $by, waitingToo: true, ofAFine: $for !== null),
            ];

            if ($problems !== []) {
                return [null, $problems];
            }

            $row->save();

            if ($row->needsApproval()) {
                $row->forceFill(['approval_id' => $this->ask($row, self::RECORD, (string) $row->reason, $by)->id])->save();
            }

            $this->say(self::RECORDED, $row, $by);

            return [$row, []];
        }));
    }

    /**
     * It did not happen, or not like that. The row stays, whichever way this goes.
     *
     * @return array{0: ?LegalTaxLiabilityEvent, 1: list<string>} the event as it stands now: taken back, or still counted and waiting for the second person
     */
    public function takeBack(LegalTaxLiabilityEvent $event, string $reason, User $by): array
    {
        return $this->books->opened($event->book()->companyIds(), fn (): array => DB::transaction(function () use ($event, $reason, $by): array {
            $held = LegalTaxLiabilityEvent::query()->whereKey($event->id)->lockForUpdate()->first();

            if ($held === null || ! in_array($held->state, [LegalTaxLiabilityEvent::WAITING, LegalTaxLiabilityEvent::STANDS], true)) {
                return [null, ['already_over']];
            }

            if ($this->fines->restsOn($held)) {
                return [null, ['a_later_decision_rests_on_it']];
            }

            if ($held->state === LegalTaxLiabilityEvent::STANDS && $held->addsToWhatIsOwed()) {
                if ($held->takeBackIsWaiting()) {
                    return [null, ['already_asked']];
                }

                $held->forceFill(['take_back_approval_id' => $this->ask($held, self::TAKE_BACK, trim($reason), $by)->id])->save();
                $this->say(self::TAKE_BACK_ASKED, $held, $by);

                return [$held, []];
            }

            if ($held->state === LegalTaxLiabilityEvent::WAITING && $held->approval_id !== null) {
                // Whoever would have decided is not left with a question about nothing.
                $this->approvals->supersede((int) $held->approval_id, $by);
            }

            $this->off($held, trim($reason), $by);

            return [$held, []];
        }));
    }

    /**
     * Why a request about an event cannot be granted as things are now, or nothing.
     *
     * @return list<string>
     */
    public function objections(LegalTaxLiabilityEvent $event, Approval $request, User $by): array
    {
        /** @var LegalEntity $entity */
        $entity = LegalEntity::query()->findOrFail($event->legal_entity_id);

        return match (true) {
            self::asksToTakeBack($request) && $this->fines->restsOn($event) => ['a_later_decision_rests_on_it'],
            self::asksToTakeBack($request) => $event->state === LegalTaxLiabilityEvent::STANDS && (int) $event->take_back_approval_id === (int) $request->id
                ? [] : ['already_over'],
            $event->state !== LegalTaxLiabilityEvent::WAITING => ['already_over'],
            default => $this->aboutWhatIsLeft($entity, $event, $by, waitingToo: false, ofAFine: $this->fines->areAbout($event)),
        };
    }

    /** What the second person said, written on the event in the same breath as their decision. */
    public function decided(LegalTaxLiabilityEvent $event, Approval $decision, User $by): void
    {
        if ($decision->isApproved()) {
            // Spent on this one event, so that no other can be rested on it.
            $this->approvals->consume(ApprovalOperation::TAX_LIABILITY_RESOLVE, (int) $decision->id, $by, (array) $decision->payload, 'tax_liability_event:'.$event->id);
        }

        if (self::asksToTakeBack($decision)) {
            // Refused, it goes on being counted, and the request that was refused says so.
            if ($decision->isApproved()) {
                $this->off($event, (string) $decision->payload['reason'], $decision->requester ?? $by);
            }

            return;
        }

        $event->forceFill([
            'state' => $decision->isApproved() ? LegalTaxLiabilityEvent::STANDS : LegalTaxLiabilityEvent::REFUSED, 'decided_at' => now(),
        ])->save();
        $this->say($decision->isApproved() ? self::APPROVED : self::REFUSED, $event, $by);
        $this->fines->follow($event, $by);
    }

    /**
     * Whoever asked took the request back on the page of approvals, so what it would have recorded goes with
     * it. One that was replaced is being taken back here already.
     */
    public function dropped(LegalTaxLiabilityEvent $event, Approval $request, User $by): void
    {
        if ($request->status === Approval::WITHDRAWN && ! self::asksToTakeBack($request) && $event->state === LegalTaxLiabilityEvent::WAITING) {
            $this->off($event, 'The request to approve it was taken back. / سُحب طلب اعتماده.', $by);
        }
    }

    private static function asksToTakeBack(Approval $request): bool
    {
        return ($request->payload['act'] ?? null) === self::TAKE_BACK;
    }

    private function off(LegalTaxLiabilityEvent $event, string $reason, User $by): void
    {
        $event->forceFill([
            'state' => LegalTaxLiabilityEvent::TAKEN_BACK, 'withdrawn_at' => now(), 'withdrawn_by' => $by->id, 'withdrawal_reason' => $reason,
        ])->save();
        $this->say(self::TAKEN_BACK, $event, $by);
        $this->fines->follow($event, $by);
    }

    /** The event a request is about, for a reader who reaches the company it is in. */
    public static function behind(Approval $request): ?LegalTaxLiabilityEvent
    {
        return $request->subject_type === LegalTaxLiabilityEvent::class && $request->subject_id !== null
            ? LegalTaxLiabilityEvent::query()->find($request->subject_id)
            : null;
    }

    private function ask(LegalTaxLiabilityEvent $row, string $act, string $reason, User $by): Approval
    {
        [$asked, $problems] = $this->approvals->request(
            ApprovalOperation::TAX_LIABILITY_RESOLVE,
            $by,
            [
                'act' => $act,
                'event_id' => (int) $row->id,
                'legal_entity_id' => (int) $row->legal_entity_id,
                'company_id' => $row->book()->companyId,
                'jurisdiction_id' => (int) $row->jurisdiction_id,
                'tax_type' => (string) $row->tax_domain,
                'period_from' => $row->period_from->toDateString(),
                'period_to' => $row->period_to->toDateString(),
                'kind' => (string) $row->kind,
                'amount' => (string) $row->amount,
                'currency' => (string) $row->currency_code,
                'happened_on' => $row->happened_on->toDateString(),
                'due_on' => $row->due_on?->toDateString(),
                'reference' => $row->reference,
                'reason' => $reason,
                'document_id' => $row->document_id === null ? null : (int) $row->document_id,
                'correspondence_id' => $row->correspondence_id === null ? null : (int) $row->correspondence_id,
            ],
            companyId: $row->book()->companyId,
            legalEntityId: $row->book()->entityId,
            jurisdictionId: (int) $row->jurisdiction_id,
            subjectType: LegalTaxLiabilityEvent::class,
            subjectId: (int) $row->id,
        );

        // Everything the gate asks was asked above, so a refusal here is a fault and nothing is kept.
        return $asked ?? throw new LogicException('The approval could not be asked for: '.implode(', ', $problems));
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  LegalRiskFine|null  $for  whoever puts a fine here has named none of its papers. The fine had.
     * @return list<string>
     */
    private function about(LegalEntity $entity, array $input, ?LegalRiskFine $for): array
    {
        $kind = (string) $input['kind'];
        $authority = $input['authority_id'] ?? null;
        $happened = CarbonImmutable::parse($input['happened_on'])->toDateString();
        $amount = BigDecimal::of((string) $input['amount']);
        [$paper, $letters] = [$input['document_id'] ?? null, $input['correspondence_id'] ?? null];

        return [
            ...($this->books->chosen($entity, $input['company_id'] ?? null) !== null ? [] : ['not_these_books']),
            ...(in_array($kind, LegalTaxLiabilityEvent::KINDS, true) ? [] : ['not_a_kind']),
            ...(in_array($input['tax'], TaxDomain::CHARGED, true) ? [] : ['not_a_tax']),
            ...($input['period_to'] < $input['period_from'] ? ['period_runs_backwards'] : []),
            ...($authority !== null && ! LegalAuthority::query()->whereKey($authority)->where('jurisdiction_id', $input['jurisdiction_id'])->exists()
                ? ['authority_of_another_place'] : []),
            ...($amount->isPositive() ? [] : ['not_an_amount']),
            ...($amount->strippedOfTrailingZeros()->getScale() > CurrencyPrecision::for(strtoupper((string) $input['currency'])) ? ['more_decimals_than_the_currency_has'] : []),
            ...($this->clock->isYetToCome($entity, $happened) ? ['in_the_future'] : []),
            ...($kind !== LegalTaxLiabilityEvent::PENALTY && $paper === null && $letters === null ? ['no_paper'] : []),
            ...($paper === null || LegalDocument::query()->openToWhoeverAsks([$for?->document_id])->whereKey($paper)->where('legal_entity_id', $entity->id)->exists() ? [] : ['unknown_paper']),
            ...($letters === null || LegalCorrespondence::query()->openToWhoeverAsks([$for?->correspondence_id])->whereKey($letters)->where('legal_entity_id', $entity->id)->exists() ? [] : ['unknown_letters']),
        ];
    }

    /**
     * Nothing is taken off that is not there: neither from a tax with nothing on record to take off,
     * nor more of one than is left. Whoever may not see how much that is takes nothing off it, and
     * agrees to nothing being taken off.
     *
     * The fine of a risk is on record by itself. It can be lowered while the rest of the tax is not known,
     * as the fine for a return nobody handed in is, and never by more than it comes to.
     *
     * @return list<string>
     */
    private function aboutWhatIsLeft(LegalEntity $entity, LegalTaxLiabilityEvent $row, User $by, bool $waitingToo, bool $ofAFine): array
    {
        if (! in_array($row->kind, LegalTaxLiabilityEvent::EXITS, true)) {
            return [];
        }

        $left = $this->owed->left(
            $entity, $row->book(), (int) $row->jurisdiction_id, (string) $row->tax_domain, $row->period_from->toDateString(), $row->period_to->toDateString(), $by,
        );

        if ($left->reason === Unavailable::NOT_PERMITTED) {
            return ['may_not_see_what_is_owed'];
        }

        $taken = self::in($left, $row);

        if ($taken === null) {
            return $ofAFine ? [] : ['nothing_known_to_be_owed'];
        }

        // What somebody else asked to take off and nobody has decided is spoken for already.
        foreach ($waitingToo ? $this->waitingBeside($row) : [] as $other) {
            $also = self::in($left, $other);
            $taken = $also === null ? $taken : $taken->plus($also);
        }

        return $taken->isGreaterThan((string) $left->money()?->toDecimalString()) ? ['more_than_is_owed'] : [];
    }

    /** An event's amount in the currency of what is owed, at the rate of the day it happened, or null where either is not known. */
    private static function in(Metric $left, LegalTaxLiabilityEvent $row): ?BigDecimal
    {
        $owed = $left->money();

        if ($owed === null) {
            return null;
        }

        try {
            return BigDecimal::of(CurrencyConverter::make()->convert($row->money(), $owed->currency, $row->happened_on, $row->book()->companyId)->toDecimalString());
        } catch (MissingExchangeRateException) {
            return null;
        }
    }

    /** @return Collection<int, LegalTaxLiabilityEvent> */
    private function waitingBeside(LegalTaxLiabilityEvent $row): Collection
    {
        return $row->book()->narrow(LegalTaxLiabilityEvent::query())
            ->where('legal_entity_id', $row->legal_entity_id)
            ->where('jurisdiction_id', $row->jurisdiction_id)->where('tax_domain', $row->tax_domain)
            ->whereDate('period_from', $row->period_from->toDateString())->whereDate('period_to', $row->period_to->toDateString())
            ->where('state', LegalTaxLiabilityEvent::WAITING)->whereIn('kind', LegalTaxLiabilityEvent::EXITS)
            ->get();
    }

    private function isThereAlready(LegalTaxLiabilityEvent $row): bool
    {
        return $row->book()->narrow(LegalTaxLiabilityEvent::query())
            ->where('jurisdiction_id', $row->jurisdiction_id)
            ->where('tax_domain', $row->tax_domain)->where('kind', $row->kind)
            ->whereDate('period_from', $row->period_from->toDateString())->whereDate('period_to', $row->period_to->toDateString())
            ->whereDate('happened_on', $row->happened_on->toDateString())
            ->where('amount', $row->amount)->where('currency_code', $row->currency_code)
            ->whereRaw('coalesce(document_id, 0) = ?', [(int) $row->document_id])
            ->whereRaw('coalesce(correspondence_id, 0) = ?', [(int) $row->correspondence_id])
            ->whereRaw("lower(btrim(coalesce(reference, ''))) = ?", [mb_strtolower((string) $row->reference)])
            ->whereIn('state', [LegalTaxLiabilityEvent::WAITING, LegalTaxLiabilityEvent::STANDS])
            ->exists();
    }

    /** The trail names the tax, the period, the kind and the paper. What a person wrote stays on the row. */
    private function say(string $action, LegalTaxLiabilityEvent $row, User $by): void
    {
        $this->audit->log($action, $row, [], [
            'legal_entity_id' => (int) $row->legal_entity_id,
            'tax' => (string) $row->tax_domain,
            'kind' => (string) $row->kind,
            'period_from' => $row->period_from->toDateString(),
            'period_to' => $row->period_to->toDateString(),
            'happened_on' => $row->happened_on->toDateString(),
            'document_id' => $row->document_id === null ? null : (int) $row->document_id,
            'correspondence_id' => $row->correspondence_id === null ? null : (int) $row->correspondence_id,
            'approval_id' => $row->approval_id === null ? null : (int) $row->approval_id,
        ], actor: $by, companyId: $row->book()->companyId);
    }

    private static function textOrNull(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
