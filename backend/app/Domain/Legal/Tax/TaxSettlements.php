<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Book;
use App\Domain\Access\EntityClock;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\CrossBorder\ReadableBooks;
use App\Domain\Money\CurrencyPrecision;
use App\Models\LegalAuthority;
use App\Models\LegalCorrespondence;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\LegalTaxPayment;
use App\Models\LegalTaxRefundClaim;
use App\Models\LegalTaxRefundStep;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The register of what was paid to an authority and what was asked back from it.
 *
 * A person records what happened. Nothing here pays, asks or receives: there is no step in this class
 * that anything outside this database could notice.
 */
final readonly class TaxSettlements
{
    public const PAID = 'legal.tax_payment_recorded';

    public const TAKEN_OFF = 'legal.tax_payment_withdrawn';

    public const PAPER_ADDED = 'legal.tax_payment_paper_added';

    public const CLAIM_OPENED = 'legal.tax_refund_opened';

    public const CLAIM_MOVED = 'legal.tax_refund_step_recorded';

    public function __construct(
        private AuditLogger $audit,
        private ReadableBooks $books,
        private EntityClock $clock = new EntityClock,
    ) {}

    /** @return Collection<int, LegalTaxPayment> */
    public function payments(LegalEntity $entity, Book|int $book, string $from, string $to): Collection
    {
        $book = Book::of($book);

        return $this->books->opened($book->companyIds(), static fn (): Collection => $book->narrow(LegalTaxPayment::query())
            ->with(['recorder', 'document'])
            ->where('legal_entity_id', $entity->id)
            ->whereDate('period_from', '<=', $to)->whereDate('period_to', '>=', $from)
            ->standing()
            ->orderBy('paid_on')->orderBy('id')
            ->get());
    }

    /** @return Collection<int, LegalTaxRefundClaim> */
    public function claims(LegalEntity $entity, Book|int $book, string $from, string $to): Collection
    {
        $book = Book::of($book);

        return $this->books->opened($book->companyIds(), static fn (): Collection => $book->narrow(LegalTaxRefundClaim::query())
            ->with(['recorder', 'steps.recorder', 'steps.document', 'correspondence'])
            ->where('legal_entity_id', $entity->id)
            ->whereDate('period_from', '<=', $to)->whereDate('period_to', '>=', $from)
            ->orderBy('id')
            ->get());
    }

    /**
     * Write down that a payment was made.
     *
     * @param  array{company_id?: ?int, jurisdiction_id: int, authority_id?: ?int, tax: string, period_from: string, period_to: string, amount: string, currency: string, paid_on: string, reference: string, document_id?: ?int, note?: ?string}  $input
     * @return array{0: ?LegalTaxPayment, 1: list<string>}
     */
    public function recordPayment(LegalEntity $entity, array $input, User $by): array
    {
        $paidOn = CarbonImmutable::parse($input['paid_on']);
        $problems = [
            ...$this->aboutTheLiability($entity, $input),
            ...($this->clock->isYetToCome($entity, $paidOn->toDateString()) ? ['in_the_future'] : []),
            ...$this->aboutThePaper($entity, $input['document_id'] ?? null),
        ];

        if ($problems !== []) {
            return [null, $problems];
        }

        $about = $this->liability($entity, $input);
        $book = $about['company_id'] === null ? Book::ofEntity($entity) : Book::ofCompany($about['company_id']);

        // Whoever may not see how much is owed takes nothing off it. Asked for here, because the balances
        // are themselves read from this register.
        if (app(OutstandingTax::class)->left(
            $entity, $book, (int) $about['jurisdiction_id'], (string) $about['tax_domain'], (string) $about['period_from'], (string) $about['period_to'], $by,
        )->reason === Unavailable::NOT_PERMITTED) {
            return [null, ['may_not_see_what_is_owed']];
        }

        $reference = trim($input['reference']);

        return $this->books->opened($book->companyIds(), fn (): array => DB::transaction(function () use ($entity, $book, $about, $input, $paidOn, $reference, $by): array {
            // Two people writing one payment down at once wait for each other here.
            LegalEntity::query()->whereKey($entity->id)->lockForUpdate()->first(['id']);

            $twice = $book->narrow(LegalTaxPayment::query())->standing()
                ->where('jurisdiction_id', $about['jurisdiction_id'])
                ->where('tax_domain', $about['tax_domain'])
                ->whereDate('period_from', $about['period_from'])->whereDate('period_to', $about['period_to'])
                ->whereDate('paid_on', $paidOn->toDateString())
                ->where('amount', $about['amount'])->where('currency_code', $about['currency_code'])
                ->whereRaw('lower(btrim(reference)) = ?', [mb_strtolower($reference)])
                ->exists();

            if ($twice) {
                return [null, ['already_recorded']];
            }

            $row = LegalTaxPayment::query()->create([
                ...$about,
                'paid_on' => $paidOn->toDateString(),
                'reference' => $reference,
                'document_id' => $input['document_id'] ?? null,
                'note' => self::textOrNull($input['note'] ?? null),
                'recorded_by' => $by->id,
                'recorded_at' => now(),
            ]);

            $this->audit->log(self::PAID, $row, [
                'legal_entity_id' => (int) $entity->id, 'tax' => $row->tax_domain,
                'period_from' => $about['period_from'], 'period_to' => $about['period_to'],
                'has_a_paper' => $row->document_id !== null,
            ], actor: $by, companyId: $row->book()->companyId);

            return [$row, []];
        }));
    }

    /** Taken off because it was recorded wrongly. The row stays, with who took it off and why. */
    public function withdrawPayment(LegalTaxPayment $payment, string $reason, User $by): bool
    {
        return $this->books->opened($payment->book()->companyIds(), fn (): bool => DB::transaction(function () use ($payment, $reason, $by): bool {
            $held = LegalTaxPayment::query()->whereKey($payment->id)->lockForUpdate()->first();

            if ($held === null || $held->withdrawn_at !== null) {
                return false;
            }

            $held->forceFill(['withdrawn_at' => now(), 'withdrawn_by' => $by->id, 'withdrawal_reason' => trim($reason)])->save();
            $this->audit->log(self::TAKEN_OFF, $held, [
                'legal_entity_id' => (int) $held->legal_entity_id, 'tax' => $held->tax_domain,
            ], actor: $by, companyId: $held->book()->companyId);

            return true;
        }));
    }

    /**
     * The paper that proves it, where it came after the payment was written down.
     *
     * @return list<string>
     */
    public function addPaper(LegalTaxPayment $payment, int $documentId, User $by): array
    {
        /** @var LegalEntity $entity */
        $entity = LegalEntity::query()->findOrFail($payment->legal_entity_id);

        $problems = [
            ...($payment->withdrawn_at !== null ? ['taken_off'] : []),
            ...($payment->document_id !== null ? ['has_a_paper'] : []),
            ...$this->aboutThePaper($entity, $documentId),
        ];

        if ($problems !== []) {
            return $problems;
        }

        $payment->forceFill(['document_id' => $documentId])->save();
        $this->audit->log(self::PAPER_ADDED, $payment, ['document_id' => $documentId], actor: $by, companyId: $payment->book()->companyId);

        return [];
    }

    /**
     * Open a claim. It is being prepared until somebody records that the authority was asked.
     *
     * @param  array{company_id?: ?int, jurisdiction_id: int, authority_id?: ?int, tax: string, period_from: string, period_to: string, amount: string, currency: string, basis: string, correspondence_id?: ?int}  $input
     * @return array{0: ?LegalTaxRefundClaim, 1: list<string>}
     */
    public function openClaim(LegalEntity $entity, array $input, User $by): array
    {
        $problems = [...$this->aboutTheLiability($entity, $input), ...$this->aboutTheLetters($entity, $input['correspondence_id'] ?? null)];

        if ($problems !== []) {
            return [null, $problems];
        }

        $about = $this->liability($entity, $input);

        return [$this->books->opened(array_values(array_filter([$about['company_id']])), fn (): LegalTaxRefundClaim => DB::transaction(function () use ($entity, $about, $input, $by): LegalTaxRefundClaim {
            $claim = LegalTaxRefundClaim::query()->create([
                ...$about,
                'basis' => trim($input['basis']),
                'correspondence_id' => $input['correspondence_id'] ?? null,
                'recorded_by' => $by->id,
                'recorded_at' => now(),
            ]);

            $this->write($claim, LegalTaxRefundStep::PREPARED, $this->clock->today($entity)->toDateString(), [], $by);
            $this->audit->log(self::CLAIM_OPENED, $claim, [
                'legal_entity_id' => (int) $entity->id, 'tax' => $claim->tax_domain,
                'period_from' => $claim->period_from->toDateString(), 'period_to' => $claim->period_to->toDateString(),
            ], actor: $by, companyId: $claim->book()->companyId);

            return $claim->load('steps');
        })), []];
    }

    /**
     * Record what happened next to a claim.
     *
     * @param  array{state: string, happened_on: string, amount?: ?string, reference?: ?string, document_id?: ?int, correspondence_id?: ?int, note?: ?string}  $input
     * @return list<string>
     */
    public function recordStep(LegalTaxRefundClaim $claim, array $input, User $by): array
    {
        return $this->books->opened($claim->book()->companyIds(), fn (): array => DB::transaction(function () use ($claim, $input, $by): array {
            // Locked, so two steps recorded at once are judged one after the other.
            $claim = LegalTaxRefundClaim::query()->whereKey($claim->id)->lockForUpdate()->firstOrFail()->load('steps');
            /** @var LegalEntity $entity */
            $entity = LegalEntity::query()->findOrFail($claim->legal_entity_id);

            $state = $input['state'];
            $on = CarbonImmutable::parse($input['happened_on']);
            $amount = $input['amount'] ?? null;
            $letters = $input['correspondence_id'] ?? null;
            $mayHoldAmount = in_array($state, LegalTaxRefundStep::STATES_AN_AMOUNT, true);

            // Before it was put to the authority there is only the day somebody opened it here.
            $before = $claim->steps->last(static fn (LegalTaxRefundStep $step): bool => $step->state !== LegalTaxRefundStep::PREPARED);

            $problems = [
                ...(in_array($state, LegalTaxRefundStep::TRANSITIONS[$claim->state()] ?? [], true) ? [] : ['not_a_step_from_here']),
                ...($this->clock->isYetToCome($entity, $on->toDateString()) ? ['in_the_future'] : []),
                ...($before !== null && $on->toDateString() < $before->happened_on->toDateString() ? ['before_the_last_step'] : []),
                ...($mayHoldAmount && $amount === null ? ['no_amount'] : []),
                ...(! $mayHoldAmount && $amount !== null ? ['no_amount_belongs_here'] : []),
                ...($mayHoldAmount && $amount !== null ? $this->aboutTheAmount($amount, (string) $claim->currency_code) : []),
                ...($mayHoldAmount && $amount !== null && $this->wouldPassTheClaim($claim, $state, $amount) ? ['more_than_was_claimed'] : []),
                ...(in_array($state, [LegalTaxRefundStep::REFUSED, LegalTaxRefundStep::DROPPED], true) && self::textOrNull($input['note'] ?? null) === null ? ['no_reason'] : []),
                ...$this->aboutThePaper($entity, $input['document_id'] ?? null),
                ...$this->aboutTheLetters($entity, $letters, $claim->correspondence_id),
                ...($letters !== null && $claim->correspondence_id !== null && (int) $letters !== (int) $claim->correspondence_id ? ['has_its_letters'] : []),
            ];

            if ($problems !== []) {
                return $problems;
            }

            if ($letters !== null && $claim->correspondence_id === null) {
                $claim->forceFill(['correspondence_id' => $letters])->save();
            }

            $step = $this->write($claim, $state, $on->toDateString(), [
                'amount' => $amount,
                'reference' => self::textOrNull($input['reference'] ?? null),
                'document_id' => $input['document_id'] ?? null,
                'note' => self::textOrNull($input['note'] ?? null),
            ], $by);

            $this->audit->log(self::CLAIM_MOVED, $claim, [
                'legal_entity_id' => (int) $claim->legal_entity_id, 'state' => $step->state,
                'has_a_paper' => $step->document_id !== null,
            ], actor: $by, companyId: $claim->book()->companyId);

            return [];
        }));
    }

    /** @param  array<string, mixed>  $more */
    private function write(LegalTaxRefundClaim $claim, string $state, string $on, array $more, User $by): LegalTaxRefundStep
    {
        return LegalTaxRefundStep::query()->create([
            'claim_id' => $claim->id,
            'legal_entity_id' => $claim->legal_entity_id,
            'company_id' => $claim->company_id,
            'state' => $state,
            'happened_on' => $on,
            'recorded_by' => $by->id,
            'recorded_at' => now(),
            ...$more,
        ]);
    }

    /** Whether what came back would, with this, be more than was asked for. */
    private function wouldPassTheClaim(LegalTaxRefundClaim $claim, string $state, string $amount): bool
    {
        $total = BigDecimal::of($amount);

        if ($state === LegalTaxRefundStep::RECEIVED) {
            foreach ($claim->steps->where('state', LegalTaxRefundStep::RECEIVED) as $earlier) {
                $total = $total->plus((string) $earlier->amount);
            }
        }

        return $total->isGreaterThan((string) $claim->amount);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function liability(LegalEntity $entity, array $input): array
    {
        return [
            'legal_entity_id' => $entity->id,
            // Of a company on Odoo, or of the books this entity keeps itself.
            'company_id' => isset($input['company_id']) ? (int) $input['company_id'] : null,
            'jurisdiction_id' => (int) $input['jurisdiction_id'],
            'authority_id' => $input['authority_id'] ?? null,
            'tax_domain' => $input['tax'],
            'period_from' => $input['period_from'],
            'period_to' => $input['period_to'],
            'amount' => $input['amount'],
            'currency_code' => strtoupper($input['currency']),
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return list<string>
     */
    private function aboutTheLiability(LegalEntity $entity, array $input): array
    {
        $authority = $input['authority_id'] ?? null;

        return [
            ...($this->books->chosen($entity, $input['company_id'] ?? null) !== null ? [] : ['not_these_books']),
            ...(in_array($input['tax'], TaxDomain::CHARGED, true) ? [] : ['not_a_tax']),
            ...($input['period_to'] < $input['period_from'] ? ['period_runs_backwards'] : []),
            ...($authority !== null && ! LegalAuthority::query()->whereKey($authority)->where('jurisdiction_id', $input['jurisdiction_id'])->exists()
                ? ['authority_of_another_place'] : []),
            ...$this->aboutTheAmount((string) $input['amount'], strtoupper($input['currency'])),
        ];
    }

    /** @return list<string> */
    private function aboutTheAmount(string $amount, string $currency): array
    {
        $amount = BigDecimal::of($amount);

        return [
            ...($amount->isPositive() ? [] : ['not_an_amount']),
            ...($amount->strippedOfTrailingZeros()->getScale() > CurrencyPrecision::for($currency) ? ['more_decimals_than_the_currency_has'] : []),
        ];
    }

    /** @return list<string> */
    private function aboutThePaper(LegalEntity $entity, ?int $documentId): array
    {
        return $documentId === null || LegalDocument::query()->openToWhoeverAsks()->whereKey($documentId)->where('legal_entity_id', $entity->id)->exists()
            ? [] : ['unknown_paper'];
    }

    /**
     * @param  ?int  $before  the letters the claim has already
     * @return list<string>
     */
    private function aboutTheLetters(LegalEntity $entity, ?int $correspondenceId, ?int $before = null): array
    {
        return $correspondenceId === null || LegalCorrespondence::query()->openToWhoeverAsks([$before])->whereKey($correspondenceId)->where('legal_entity_id', $entity->id)->exists()
            ? [] : ['unknown_letters'];
    }

    private static function textOrNull(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
