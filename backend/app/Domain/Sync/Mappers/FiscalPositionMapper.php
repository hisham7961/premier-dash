<?php

declare(strict_types=1);

namespace App\Domain\Sync\Mappers;

use App\Domain\Sync\Support\OdooValue;
use App\Domain\Sync\Support\ReferenceResolver;
use App\Models\OdooConnection;

/**
 * `account.fiscal.position` — why a document was taxed the way it was.
 *
 * A tax figure without its fiscal position cannot be explained: the same product sold to the
 * same customer is taxed one way domestically and another on export, and it is the fiscal
 * position, not the tax, that records which happened. `foreign_vat` is also the only
 * evidence the mirror holds that a company is registered in a given jurisdiction, which is
 * what the tax settings screen checks the owner's own answer against.
 */
final class FiscalPositionMapper extends BaseMapper
{
    public function model(): string
    {
        return 'account.fiscal.position';
    }

    public function table(): string
    {
        return 'fiscal_positions';
    }

    public function preload(array $records, ReferenceResolver $resolver): void
    {
        $resolver->preload('companies', $this->idsOf($records, 'company_id'));
    }

    public function map(array $record, OdooConnection $connection, ReferenceResolver $resolver): ?array
    {
        $companyId = $resolver->resolve('companies', OdooValue::id($record['company_id'] ?? null));

        if ($companyId === null) {
            return null;
        }

        return [
            ...$this->envelope($record, $connection),
            'company_id' => $companyId,
            'name' => OdooValue::string($record['name'] ?? null, 'Fiscal position '.$record['id']),
            'country_code' => TaxGroupMapper::country($record),
            'foreign_vat' => OdooValue::string($record['foreign_vat'] ?? null),
            'auto_apply' => OdooValue::bool($record['auto_apply'] ?? false, false),
            'vat_required' => OdooValue::bool($record['vat_required'] ?? false, false),
            'active' => OdooValue::bool($record['active'] ?? true, true),
        ];
    }
}
