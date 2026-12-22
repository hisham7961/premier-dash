<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Access\AuditLogger;
use App\Domain\Legal\CrossBorder\ReadableBooks;
use App\Models\AccountingEntryLine;
use App\Models\LegalEntity;
use App\Models\LegalTaxBookEntry;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Which taxes the books already carry as something to be paid.
 *
 * It says that two records are of one thing. No amount is kept with it: what the books owe is read
 * from the books and what the return says from the return.
 */
final readonly class TaxBookEntries
{
    public const NAMED = 'legal.tax_book_entry_named';

    public const TAKEN_OFF = 'legal.tax_book_entry_withdrawn';

    public function __construct(private AuditLogger $audit, private ReadableBooks $books) {}

    /** @return Collection<int, LegalTaxBookEntry> */
    public function of(LegalEntity $entity, int $companyId, string $from, string $to): Collection
    {
        return $this->books->opened([$companyId], static fn (): Collection => LegalTaxBookEntry::query()
            ->with('recorder')
            ->where('legal_entity_id', $entity->id)->where('company_id', $companyId)
            ->whereDate('period_from', '<=', $to)->whereDate('period_to', '>=', $from)
            ->standing()
            ->orderBy('id')
            ->get());
    }

    /**
     * @param  array{company_id: int, jurisdiction_id: int, tax: string, period_from: string, period_to: string, number: string}  $input
     * @return array{0: ?LegalTaxBookEntry, 1: list<string>}
     */
    public function name(LegalEntity $entity, array $input, User $by): array
    {
        $company = (int) $input['company_id'];

        if (! in_array($company, $this->books->of($entity), true)) {
            return [null, ['not_these_books']];
        }

        $number = trim($input['number']);
        $entries = $this->payableEntries($company, $number);

        if (count($entries) !== 1) {
            return [null, [$entries === [] ? 'no_such_entry' : 'several_entries_of_that_number']];
        }

        return $this->books->opened([$company], fn (): array => DB::transaction(function () use ($entity, $company, $input, $number, $entries, $by): array {
            LegalEntity::query()->whereKey($entity->id)->lockForUpdate()->first(['id']);

            $about = [
                'company_id' => $company,
                'jurisdiction_id' => (int) $input['jurisdiction_id'],
                'tax_domain' => $input['tax'],
                'period_from' => $input['period_from'],
                'period_to' => $input['period_to'],
            ];

            if (LegalTaxBookEntry::query()->standing()->where($about)->exists()) {
                return [null, ['already_named']];
            }

            $row = LegalTaxBookEntry::query()->create([
                ...$about,
                'legal_entity_id' => $entity->id,
                'odoo_connection_id' => $entries[0]->connection,
                'move_odoo_id' => $entries[0]->entry,
                'number' => $number,
                'recorded_by' => $by->id,
                'recorded_at' => now(),
            ]);

            $this->audit->log(self::NAMED, $row, [
                'legal_entity_id' => (int) $entity->id, 'tax' => $input['tax'],
                'period_from' => $input['period_from'], 'period_to' => $input['period_to'],
            ], actor: $by, companyId: $company);

            return [$row, []];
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

            $held->forceFill(['withdrawn_at' => now(), 'withdrawn_by' => $by->id, 'withdrawal_reason' => trim($reason)])->save();
            $this->audit->log(self::TAKEN_OFF, $held, [
                'legal_entity_id' => (int) $held->legal_entity_id, 'tax' => $held->tax_domain,
                'period_from' => $held->period_from->toDateString(), 'period_to' => $held->period_to->toDateString(),
            ], actor: $by, companyId: (int) $held->company_id);

            return true;
        }));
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
