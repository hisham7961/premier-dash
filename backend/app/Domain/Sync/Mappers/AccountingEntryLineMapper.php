<?php

declare(strict_types=1);

namespace App\Domain\Sync\Mappers;

use App\Domain\Sync\Support\OdooValue;
use App\Domain\Sync\Support\ReferenceResolver;
use App\Models\Company;
use App\Models\OdooConnection;
use Illuminate\Support\Facades\DB;

/**
 * account.move.line — the ledger.
 *
 * account_type and internal_group are denormalised onto every line from the chart of
 * accounts. Without that, every P&L and balance aggregate would need a join to
 * accounting_accounts, which on a multi-million-row ledger is the difference between a
 * sub-second dashboard and a timeout.
 *
 * The denormalised values are refreshed whenever the account changes, so they cannot drift.
 */
final class AccountingEntryLineMapper extends BaseMapper
{
    /** Lines of an invoice that only hold words. The second came with 19.0. */
    private const HEADINGS = ['line_section', 'line_subsection', 'line_note'];

    /** @var array<int, array{id:int, code:?string, type:?string, group:?string}> */
    private array $accounts = [];

    /** @var array<int, array{id:int, type:?string}> */
    private array $journals = [];

    /** @var array<int, int> move odoo id => invoice local id */
    private array $invoices = [];

    /** @var array<int, int> move odoo id => accounting_entry local id */
    private array $entries = [];

    /** @var array<int, string> move odoo id => what kind of entry it is */
    private array $kinds = [];

    /** @var array<int, string> */
    private array $companyCurrency = [];

    public function model(): string
    {
        return 'account.move.line';
    }

    public function table(): string
    {
        return 'accounting_entry_lines';
    }

    public function preload(array $records, ReferenceResolver $resolver): void
    {
        $resolver->preload('companies', $this->idsOf($records, 'company_id'));
        $resolver->preload('partners', $this->idsOf($records, 'partner_id'));

        $accountIds = $this->idsOf($records, 'account_id');

        if ($accountIds !== []) {
            foreach (DB::table('accounting_accounts')
                ->where('odoo_connection_id', $resolver->connectionId())
                ->whereIn('odoo_id', $accountIds)
                ->get(['id', 'odoo_id', 'code', 'account_type', 'internal_group']) as $row) {
                $this->accounts[(int) $row->odoo_id] = [
                    'id' => (int) $row->id,
                    'code' => $row->code,
                    'type' => $row->account_type,
                    'group' => $row->internal_group,
                ];
            }
        }

        $journalIds = $this->idsOf($records, 'journal_id');

        if ($journalIds !== []) {
            foreach (DB::table('journals')
                ->where('odoo_connection_id', $resolver->connectionId())
                ->whereIn('odoo_id', $journalIds)
                ->get(['id', 'odoo_id', 'type']) as $row) {
                $this->journals[(int) $row->odoo_id] = ['id' => (int) $row->id, 'type' => $row->type];
            }
        }

        $moveIds = $this->idsOf($records, 'move_id');

        if ($moveIds !== []) {
            foreach (DB::table('invoices')
                ->where('odoo_connection_id', $resolver->connectionId())
                ->whereIn('odoo_id', $moveIds)
                ->get(['id', 'odoo_id', 'move_type']) as $row) {
                $this->invoices[(int) $row->odoo_id] = (int) $row->id;
                $this->kinds[(int) $row->odoo_id] = (string) $row->move_type;
            }

            foreach (DB::table('accounting_entries')
                ->where('odoo_connection_id', $resolver->connectionId())
                ->whereIn('odoo_id', $moveIds)
                ->get(['id', 'odoo_id', 'move_type']) as $row) {
                $this->entries[(int) $row->odoo_id] = (int) $row->id;
                $this->kinds[(int) $row->odoo_id] = (string) $row->move_type;
            }
        }
    }

    public function map(array $record, OdooConnection $connection, ReferenceResolver $resolver): ?array
    {
        $companyId = $resolver->resolve('companies', OdooValue::id($record['company_id'] ?? null));
        $date = OdooValue::date($record['date'] ?? null);
        $moveOdooId = OdooValue::id($record['move_id'] ?? null);

        if ($companyId === null || $date === null || $moveOdooId === null) {
            return null;
        }

        // Headings and notes are rows in Odoo and carry no amounts.
        if (in_array(OdooValue::string($record['display_type'] ?? null), self::HEADINGS, true)) {
            return null;
        }

        $accountOdooId = OdooValue::id($record['account_id'] ?? null);
        $account = $accountOdooId !== null ? ($this->accounts[$accountOdooId] ?? null) : null;
        $journalOdooId = OdooValue::id($record['journal_id'] ?? null);
        $journal = $journalOdooId !== null ? ($this->journals[$journalOdooId] ?? null) : null;

        $companyCurrency = $this->currencyFor($companyId);
        $lineCurrency = OdooValue::currencyCode($record['currency_id'] ?? null);

        return [
            ...$this->envelope($record, $connection),
            'company_id' => $companyId,
            'move_odoo_id' => $moveOdooId,
            'invoice_id' => $this->invoices[$moveOdooId] ?? null,
            'accounting_entry_id' => $this->entries[$moveOdooId] ?? null,
            'move_name' => OdooValue::string($record['move_name'] ?? null) ?? OdooValue::label($record['move_id'] ?? null),
            // Up to 15.0 the line does not say it, and the entry it belongs to does.
            'move_type' => OdooValue::string($record['move_type'] ?? null) ?? $this->kinds[$moveOdooId] ?? null,
            // parent_state is the MOVE's state. Only 'posted' lines are real.
            'move_state' => OdooValue::string($record['parent_state'] ?? null, 'draft'),
            'accounting_account_id' => $account['id'] ?? null,
            'account_odoo_id' => $accountOdooId,
            'account_code' => $account['code'] ?? null,
            'account_type' => $account['type'] ?? OdooValue::string($record['account_type'] ?? null),
            'internal_group' => $account['group'] ?? null,
            'partner_id' => $resolver->resolve('partners', OdooValue::id($record['partner_id'] ?? null)),
            'partner_odoo_id' => OdooValue::id($record['partner_id'] ?? null),
            'journal_odoo_id' => $journalOdooId,
            'journal_type' => $journal['type'] ?? null,
            'product_odoo_id' => OdooValue::id($record['product_id'] ?? null),
            'date' => $date,
            'date_maturity' => OdooValue::date($record['date_maturity'] ?? null),
            'name' => OdooValue::string($record['name'] ?? null),
            // debit/credit/balance are COMPANY currency in Odoo.
            'debit' => OdooValue::decimal($record['debit'] ?? null),
            'credit' => OdooValue::decimal($record['credit'] ?? null),
            'balance' => OdooValue::decimal($record['balance'] ?? null),
            'amount_currency' => OdooValue::nullableDecimal($record['amount_currency'] ?? null),
            'currency_code' => $lineCurrency ?? $companyCurrency,
            'company_currency_code' => $companyCurrency,
            'amount_residual' => OdooValue::decimal($record['amount_residual'] ?? null),
            'amount_residual_currency' => OdooValue::nullableDecimal($record['amount_residual_currency'] ?? null),
            'full_reconcile_odoo_id' => OdooValue::id($record['full_reconcile_id'] ?? null),
            'matching_number' => OdooValue::string($record['matching_number'] ?? null),
            'reconciled' => OdooValue::bool($record['reconciled'] ?? false),
        ];
    }

    private function currencyFor(int $companyId): string
    {
        return $this->companyCurrency[$companyId] ??= (string) (
            Company::query()->whereKey($companyId)->value('currency_code')
            ?: config('premier.default_reporting_currency', 'KWD')
        );
    }
}
