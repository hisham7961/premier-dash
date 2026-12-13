<?php

declare(strict_types=1);

namespace App\Domain\Sync\Mappers;

use App\Domain\Sync\Support\OdooValue;
use App\Domain\Sync\Support\ReferenceResolver;
use App\Models\Company;
use App\Models\OdooConnection;
use Illuminate\Support\Facades\DB;

final class PaymentMapper extends BaseMapper
{
    /** @var array<int, string> */
    private array $companyCurrency = [];

    /** @var array<int, string> */
    private array $journalTypes = [];

    public function model(): string
    {
        return 'account.payment';
    }

    public function table(): string
    {
        return 'payments';
    }

    public function preload(array $records, ReferenceResolver $resolver): void
    {
        $resolver->preload('companies', $this->idsOf($records, 'company_id'));
        $resolver->preload('partners', $this->idsOf($records, 'partner_id'));

        $journalIds = $this->idsOf($records, 'journal_id');

        if ($journalIds !== []) {
            foreach (DB::table('journals')->whereIn('odoo_id', $journalIds)->get(['odoo_id', 'type']) as $row) {
                $this->journalTypes[(int) $row->odoo_id] = (string) $row->type;
            }
        }
    }

    public function map(array $record, OdooConnection $connection, ReferenceResolver $resolver): ?array
    {
        $companyId = $resolver->resolve('companies', OdooValue::id($record['company_id'] ?? null));
        $currency = OdooValue::currencyCode($record['currency_id'] ?? null);
        $date = OdooValue::date($record['date'] ?? null);

        if ($companyId === null || $currency === null || $date === null) {
            return null;
        }

        $journalOdooId = OdooValue::id($record['journal_id'] ?? null);

        return [
            ...$this->envelope($record, $connection),
            'company_id' => $companyId,
            'name' => OdooValue::string($record['name'] ?? null),
            'payment_type' => OdooValue::string($record['payment_type'] ?? null, 'inbound'),
            'partner_type' => OdooValue::string($record['partner_type'] ?? null),
            'partner_id' => $resolver->resolve('partners', OdooValue::id($record['partner_id'] ?? null)),
            'partner_odoo_id' => OdooValue::id($record['partner_id'] ?? null),
            'partner_name' => OdooValue::label($record['partner_id'] ?? null),
            'state' => OdooValue::string($record['state'] ?? null, 'draft'),
            'date' => $date,
            'amount' => OdooValue::decimal($record['amount'] ?? null),
            'currency_code' => $currency,
            'company_currency_code' => $this->currencyFor($companyId),
            'journal_odoo_id' => $journalOdooId,
            'journal_type' => $journalOdooId !== null ? ($this->journalTypes[$journalOdooId] ?? null) : null,
            'move_odoo_id' => OdooValue::id($record['move_id'] ?? null),
            // Internal transfers move money between the company's own accounts. Counting
            // one as a collection or an expense is the classic double-count error.
            'is_internal_transfer' => OdooValue::bool($record['is_internal_transfer'] ?? false),
            'is_reconciled' => OdooValue::bool($record['is_reconciled'] ?? false),
            'memo' => OdooValue::string($record['memo'] ?? $record['ref'] ?? null),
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
