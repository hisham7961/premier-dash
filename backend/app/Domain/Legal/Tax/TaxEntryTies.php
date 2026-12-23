<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Access\AuditLogger;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\CrossBorder\ReadableBooks;
use App\Domain\Money\CurrencyPrecision;
use App\Domain\Money\Money;
use App\Domain\Support\Figures;
use App\Models\AccountingEntryLine;
use App\Models\Approval;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\LegalTaxBookEntry;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Saying that an entry of the books is a tax, and what has to show it.
 *
 * Naming an entry takes the tax off what is counted beside the books, and paying the entry pays it. So
 * it stands at once only where the entry itself shows what it is: it comes to exactly this tax, or it is
 * posted on an account the taxes of these books go to. Any other waits for a paper or a second person
 * and counts for nothing until then.
 */
final readonly class TaxEntryTies
{
    public const NAMED = 'legal.tax_book_entry_named';

    public const SETTLED = 'legal.tax_book_entry_settled';

    public const TAKEN_OFF = 'legal.tax_book_entry_withdrawn';

    /** What a request about a tie asks, beside what one about an event may ask. */
    public const ACT = 'tie';

    public function __construct(
        private AuditLogger $audit,
        private ReadableBooks $books,
        private ApprovalGate $approvals,
        private OutstandingTax $owed,
    ) {}

    /**
     * @param  array{company_id: int, jurisdiction_id: int, tax: string, period_from: string, period_to: string, number: string, share?: ?string, document_id?: ?int}  $input
     * @return array{0: ?LegalTaxBookEntry, 1: list<string>, 2: array{amount: string, currency: string, said: string}|null} the tie, why there is none, and what of the entry is free where that is why
     */
    public function name(LegalEntity $entity, array $input, User $by): array
    {
        $company = (int) $input['company_id'];

        if (! in_array($company, $this->books->of($entity), true)) {
            return [null, ['not_these_books'], null];
        }

        if (($paper = self::aboutThePaper((int) $entity->id, $input['document_id'] ?? null)) !== []) {
            return [null, $paper, null];
        }

        $number = trim($input['number']);
        $entries = $this->payableEntries($company, $number);

        if (count($entries) !== 1) {
            return [null, [$entries === [] ? 'no_such_entry' : 'several_entries_of_that_number'], null];
        }

        return $this->books->opened([$company], fn (): array => DB::transaction(function () use ($entity, $company, $input, $number, $entries, $by): array {
            LegalEntity::query()->whereKey($entity->id)->lockForUpdate()->first(['id']);

            $row = new LegalTaxBookEntry([
                'legal_entity_id' => (int) $entity->id,
                'company_id' => $company,
                'jurisdiction_id' => (int) $input['jurisdiction_id'],
                'tax_domain' => $input['tax'],
                'period_from' => $input['period_from'],
                'period_to' => $input['period_to'],
                'odoo_connection_id' => $entries[0]->connection,
                'move_odoo_id' => $entries[0]->entry,
                'number' => $number,
                'share' => $input['share'] ?? null,
                'document_id' => $input['document_id'] ?? null,
                'recorded_by' => $by->id,
                'recorded_at' => now(),
            ]);

            if (LegalTaxBookEntry::query()->standing()->where($row->only(['company_id', 'jurisdiction_id', 'tax_domain']))
                ->whereDate('period_from', $input['period_from'])->whereDate('period_to', $input['period_to'])->exists()) {
                return [null, ['already_named'], null];
            }

            $whole = TaxEntriesToday::payable($company, (int) $row->odoo_connection_id, (int) $row->move_odoo_id);

            if ($whole === null || ! $whole->isPositive()) {
                return [null, ['no_such_entry'], null];
            }

            $inAll = $this->asked($row, $entity, $by);

            if ($inAll->reason === Unavailable::NOT_PERMITTED) {
                return [null, ['may_not_see_what_is_owed'], null];
            }

            $beside = $this->beside($row);
            [$problem, $free] = $this->aboutTheShare($row, $beside, $whole, $entity, $by);

            if ($problem !== null) {
                return [null, [$problem], [
                    'amount' => $free->toResponseString(), 'currency' => $free->currency,
                    'said' => (string) Figures::inline(Figures::money($free->toDecimalString(), $free->currency)),
                ]];
            }

            $row->state = $row->document_id !== null || $this->showsItself($row, $whole, $free, $inAll, $entity, $by, $beside->isNotEmpty())
                ? LegalTaxBookEntry::STANDS : LegalTaxBookEntry::WAITING;
            $row->save();

            if (! $row->counts()) {
                $row->forceFill(['approval_id' => $this->ask($row, $whole, $by)->id])->save();
            }

            $this->say(self::NAMED, $row, $by, ['state' => (string) $row->state]);

            return [$row, [], null];
        }));
    }

    /**
     * The paper that shows the entry is the tax, where nothing else did. The second person who was asked
     * is asked no longer.
     *
     * @return list<string>
     */
    public function addPaper(LegalTaxBookEntry $entry, int $documentId, User $by): array
    {
        $problems = self::aboutThePaper((int) $entry->legal_entity_id, $documentId);

        if ($problems !== []) {
            return $problems;
        }

        return $this->books->opened([(int) $entry->company_id], fn (): array => DB::transaction(function () use ($entry, $documentId, $by): array {
            $held = LegalTaxBookEntry::query()->whereKey($entry->id)->lockForUpdate()->first();

            if ($held === null || $held->withdrawn_at !== null || $held->counts()) {
                return ['not_waiting'];
            }

            if ($this->maySeeIt($held, $by) === false) {
                return ['may_not_see_what_is_owed'];
            }

            if ($held->approval_id !== null) {
                $this->approvals->supersede((int) $held->approval_id, $by);
            }

            $held->forceFill(['state' => LegalTaxBookEntry::STANDS, 'document_id' => $documentId, 'settled_at' => now()])->save();
            $this->say(self::SETTLED, $held, $by, ['document_id' => $documentId]);

            return [];
        }));
    }

    /** Taken off because it was the wrong entry. The row stays, with who took it off and why; the trail does not repeat the reason. */
    public function withdraw(LegalTaxBookEntry $entry, string $reason, User $by): bool
    {
        return $this->books->opened([(int) $entry->company_id], fn (): bool => DB::transaction(function () use ($entry, $reason, $by): bool {
            $held = LegalTaxBookEntry::query()->whereKey($entry->id)->lockForUpdate()->first();

            if ($held === null || $held->withdrawn_at !== null) {
                return false;
            }

            if (! $held->counts() && $held->approval_id !== null) {
                // Whoever would have decided is not left with a question about nothing.
                $this->approvals->supersede((int) $held->approval_id, $by);
            }

            $this->off($held, trim($reason), $by);

            return true;
        }));
    }

    /** The tie a request is about, for a reader who reaches the company it is in. */
    public static function behind(Approval $request): ?LegalTaxBookEntry
    {
        return $request->subject_type === LegalTaxBookEntry::class && $request->subject_id !== null
            ? LegalTaxBookEntry::query()->find($request->subject_id)
            : null;
    }

    /** @return list<string> why the second person cannot say yes as things are now */
    public function objections(LegalTaxBookEntry $entry, User $by): array
    {
        return match (true) {
            $entry->withdrawn_at !== null || $entry->counts() => ['already_over'],
            ! $this->maySeeIt($entry, $by) => ['may_not_see_what_is_owed'],
            default => [],
        };
    }

    public function decided(LegalTaxBookEntry $entry, Approval $decision, User $by): void
    {
        if (! $decision->isApproved()) {
            $this->off($entry, 'A second person did not agree that this entry is the tax. / لم يوافق شخص ثانٍ على أن هذا القيد هو الضريبة.', $by);

            return;
        }

        $this->approvals->consume(ApprovalOperation::TAX_LIABILITY_RESOLVE, (int) $decision->id, $by, (array) $decision->payload, 'tax_book_entry:'.$entry->id);
        $entry->forceFill(['state' => LegalTaxBookEntry::STANDS, 'settled_at' => now()])->save();
        $this->say(self::SETTLED, $entry, $by, ['approval_id' => (int) $decision->id]);
    }

    /** Whoever asked took the request back on the page of approvals, so the tie goes with it. */
    public function dropped(LegalTaxBookEntry $entry, Approval $request, User $by): void
    {
        if ($request->status === Approval::WITHDRAWN && $entry->withdrawn_at === null && ! $entry->counts()) {
            $this->off($entry, 'The request to agree to it was taken back. / سُحب طلب الموافقة عليه.', $by);
        }
    }

    /**
     * What is wrong with the part of the entry that is said to be this tax, and what of it is free.
     *
     * @param  Collection<int, LegalTaxBookEntry>  $beside
     * @return array{0: ?string, 1: Money}
     */
    private function aboutTheShare(LegalTaxBookEntry $row, Collection $beside, Money $whole, LegalEntity $entity, User $by): array
    {
        $free = $whole;

        foreach ($beside as $other) {
            $taken = $other->share === null
                ? $this->asked($other, $entity, $by)->money()
                : Money::of((string) $other->share, $whole->currency);

            if ($taken === null || $taken->currency !== $whole->currency) {
                return ['another_tax_without_its_share', $whole];
            }

            $free = $free->minus($taken->isNegative() ? Money::zero($whole->currency) : $taken);
        }

        $free = $free->isNegative() ? Money::zero($whole->currency) : $free;
        $share = $row->share === null ? null : BigDecimal::of((string) $row->share);

        return [match (true) {
            $share === null => $beside->isEmpty() ? null : 'share_not_said',
            ! $share->isPositive() => 'share_not_an_amount',
            $share->strippedOfTrailingZeros()->getScale() > CurrencyPrecision::for($whole->currency) => 'share_has_more_decimals',
            $share->isGreaterThan($free->toDecimalString()) => 'share_not_free',
            default => null,
        }, $free];
    }

    /**
     * Whether the entry shows by itself that it is this tax.
     *
     * By its amount only where it is accounted for in full: an entry that comes to more than its taxes is
     * something else as well, and what somebody says is the part of it shows nothing.
     */
    private function showsItself(LegalTaxBookEntry $row, Money $whole, Money $free, Metric $inAll, LegalEntity $entity, User $by, bool $isShared): bool
    {
        $part = $row->share === null ? $whole : Money::of((string) $row->share, $whole->currency);
        $isAllOfTheRest = $part->compareTo($isShared ? $free : $whole) === 0;
        $comesTo = static fn (Metric $owed): bool => $owed->money()?->currency === $part->currency && $owed->money()->compareTo($part) === 0;

        return ($isAllOfTheRest && ($comesTo($inAll) || $comesTo($this->left($row, $entity, $by))))
            || self::isPostedAsTax((int) $row->company_id, (int) $row->odoo_connection_id, (int) $row->move_odoo_id);
    }

    private static function isPostedAsTax(int $companyId, int $connection, int $entry): bool
    {
        return self::postedAsTax($companyId)->where('line.odoo_connection_id', $connection)->where('line.move_odoo_id', $entry)->exists();
    }

    /**
     * The lines somebody wrote on the accounts the taxes of these books go to: the ones that carry a tax
     * line of a document.
     *
     * A bill or an invoice has one too, for the tax of that one document, and is no answer: what it owes is
     * owed to whoever sent it.
     */
    public static function postedAsTax(int $companyId): Builder
    {
        return DB::table('accounting_entry_lines as line')
            ->where('line.company_id', $companyId)->where('line.move_type', 'entry')->whereNull('line.removed_at')
            ->whereExists(static fn (Builder $posted): Builder => $posted
                ->from('accounting_entry_lines as posted')
                ->join('invoice_taxes as tax', static fn (JoinClause $join) => $join
                    ->on('tax.odoo_connection_id', '=', 'posted.odoo_connection_id')->on('tax.odoo_id', '=', 'posted.odoo_id'))
                ->where('posted.company_id', $companyId)->whereNull('posted.removed_at')
                ->whereColumn('posted.odoo_connection_id', 'line.odoo_connection_id')
                ->whereColumn('posted.account_odoo_id', 'line.account_odoo_id'));
    }

    private function asked(LegalTaxBookEntry $row, LegalEntity $entity, User $by): Metric
    {
        return $this->owed->inAll($entity, (int) $row->company_id, (int) $row->jurisdiction_id, (string) $row->tax_domain, $row->period_from->toDateString(), $row->period_to->toDateString(), $by);
    }

    private function left(LegalTaxBookEntry $row, LegalEntity $entity, User $by): Metric
    {
        return $this->owed->left($entity, (int) $row->company_id, (int) $row->jurisdiction_id, (string) $row->tax_domain, $row->period_from->toDateString(), $row->period_to->toDateString(), $by);
    }

    private function maySeeIt(LegalTaxBookEntry $row, User $by): bool
    {
        return $this->asked($row, LegalEntity::query()->findOrFail($row->legal_entity_id), $by)->reason !== Unavailable::NOT_PERMITTED;
    }

    /** @return Collection<int, LegalTaxBookEntry> the other taxes on the same entry, those that still wait among them */
    private function beside(LegalTaxBookEntry $row): Collection
    {
        return LegalTaxBookEntry::query()->standing()
            ->where('company_id', $row->company_id)
            ->where('odoo_connection_id', $row->odoo_connection_id)->where('move_odoo_id', $row->move_odoo_id)
            ->orderBy('id')->get();
    }

    private function ask(LegalTaxBookEntry $row, Money $whole, User $by): Approval
    {
        [$asked, $problems] = $this->approvals->request(
            ApprovalOperation::TAX_LIABILITY_RESOLVE,
            $by,
            [
                'act' => self::ACT,
                'entry_id' => (int) $row->id,
                'legal_entity_id' => (int) $row->legal_entity_id,
                'company_id' => (int) $row->company_id,
                'jurisdiction_id' => (int) $row->jurisdiction_id,
                'tax_type' => (string) $row->tax_domain,
                'period_from' => $row->period_from->toDateString(),
                'period_to' => $row->period_to->toDateString(),
                'amount' => $row->share === null ? $whole->toDecimalString() : (string) $row->share,
                'currency' => $whole->currency,
                'reference' => (string) $row->number,
            ],
            companyId: (int) $row->company_id,
            jurisdictionId: (int) $row->jurisdiction_id,
            subjectType: LegalTaxBookEntry::class,
            subjectId: (int) $row->id,
        );

        // Everything the gate asks was asked above, so a refusal here is a fault and nothing is kept.
        return $asked ?? throw new LogicException('The approval could not be asked for: '.implode(', ', $problems));
    }

    private function off(LegalTaxBookEntry $entry, string $reason, User $by): void
    {
        $entry->forceFill(['withdrawn_at' => now(), 'withdrawn_by' => $by->id, 'withdrawal_reason' => $reason])->save();
        $this->say(self::TAKEN_OFF, $entry, $by);
    }

    /** @param  array<string, mixed>  $more */
    private function say(string $action, LegalTaxBookEntry $row, User $by, array $more = []): void
    {
        $this->audit->log($action, $row, [
            'legal_entity_id' => (int) $row->legal_entity_id, 'tax' => (string) $row->tax_domain,
            'period_from' => $row->period_from->toDateString(), 'period_to' => $row->period_to->toDateString(), ...$more,
        ], actor: $by, companyId: (int) $row->company_id);
    }

    /** @return list<string> */
    private static function aboutThePaper(int $entityId, ?int $documentId): array
    {
        return $documentId === null || LegalDocument::query()->openToWhoeverAsks()->whereKey($documentId)->where('legal_entity_id', $entityId)->exists()
            ? [] : ['unknown_paper'];
    }

    /**
     * The posted entries of a number that owe somebody something, which is what the payables read.
     *
     * An entry with nothing on a payable account is no answer: the payables do not carry it, so
     * naming it would take the tax out of both.
     *
     * @return list<object{connection: int, entry: int}>
     */
    private function payableEntries(int $company, string $number): array
    {
        return DB::table('accounting_entry_lines')
            ->where('company_id', $company)
            ->where('move_state', 'posted')
            ->where('account_type', AccountingEntryLine::PAYABLE_TYPE)
            ->where('move_name', $number)
            ->whereNull('removed_at')
            ->distinct()
            ->get(['odoo_connection_id as connection', 'move_odoo_id as entry'])
            ->all();
    }
}
