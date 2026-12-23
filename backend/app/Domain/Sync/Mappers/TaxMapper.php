<?php

declare(strict_types=1);

namespace App\Domain\Sync\Mappers;

use App\Domain\Sync\Support\OdooValue;
use App\Domain\Sync\Support\ReferenceResolver;
use App\Domain\Tax\TaxClassification;
use App\Models\OdooConnection;

/**
 * `account.tax` — the rates a business actually has, rather than the rate somebody assumed.
 *
 * Everything here is copied, not computed, with one exception: `classification`, which says
 * only what the recorded attributes can prove. See `TaxClassification` for why that stops
 * well short of the owner's reporting categories.
 *
 * Two fields earn their complexity. `amount` is stored at Odoo's own four decimals and is
 * never money — it is never converted and never summed, only grouped by. `price_include` is
 * tri-state: Odoo 19 computes it from the tax's override and the company default, and an
 * instance that does not serve it leaves null, which means *not known*, not *excluded*.
 */
final class TaxMapper extends BaseMapper
{
    public function model(): string
    {
        return 'account.tax';
    }

    public function table(): string
    {
        return 'taxes';
    }

    public function preload(array $records, ReferenceResolver $resolver): void
    {
        $resolver->preload('companies', $this->idsOf($records, 'company_id'));
        $resolver->preload('tax_groups', $this->idsOf($records, 'tax_group_id'));
    }

    public function map(array $record, OdooConnection $connection, ReferenceResolver $resolver): ?array
    {
        $companyId = $resolver->resolve('companies', OdooValue::id($record['company_id'] ?? null));

        if ($companyId === null) {
            return null;
        }

        $groupOdooId = OdooValue::id($record['tax_group_id'] ?? null);

        return [
            ...$this->envelope($record, $connection),
            'company_id' => $companyId,
            'name' => OdooValue::string($record['name'] ?? null, 'Tax '.$record['id']),
            // Up to 16.0 the label is called `description`, a name that has meant a longer text since.
            // It is only asked for where there is no `invoice_label`.
            'invoice_label' => array_key_exists('invoice_label', $record)
                ? OdooValue::string($record['invoice_label'])
                : OdooValue::string($record['description'] ?? null),
            'type_tax_use' => OdooValue::string($record['type_tax_use'] ?? null, 'none'),
            'amount_type' => OdooValue::string($record['amount_type'] ?? null, 'percent'),
            'tax_scope' => OdooValue::string($record['tax_scope'] ?? null),
            // Null, not zero, when the instance said nothing. `OdooValue::decimal()` answers
            // '0' for a missing key and for Odoo's `false`, and `account.tax.amount` is
            // optional in `ModelRegistry` — so a tax from an instance that does not expose it
            // used to record a rate of zero, which the register prints as `0%`: a statutory
            // statement about a zero-rated supply rather than an absence. A genuine 0.0000
            // still stores as a rate, and `TaxRate` tells the two apart from here on.
            'amount' => isset($record['amount']) && $record['amount'] !== false
                ? OdooValue::decimal($record['amount'])
                : null,
            'price_include' => self::priceInclude($record),
            'price_include_override' => OdooValue::string($record['price_include_override'] ?? null),
            'include_base_amount' => OdooValue::bool($record['include_base_amount'] ?? false, false),
            'tax_group_id' => $resolver->resolve('tax_groups', $groupOdooId),
            'tax_group_odoo_id' => $groupOdooId,
            'country_code' => TaxGroupMapper::country($record),
            'sequence' => OdooValue::int($record['sequence'] ?? null),
            'active' => OdooValue::bool($record['active'] ?? true, true),
            'classification' => TaxClassification::forRecord($record),
        ];
    }

    /**
     * Null means the instance did not say. Odoo's own `price_include` is authoritative when
     * served; the stored override answers for it when it is not, and an override of neither
     * value leaves the question open rather than defaulting to "excluded".
     *
     * @param  array<string, mixed>  $record
     */
    private static function priceInclude(array $record): ?bool
    {
        if (array_key_exists('price_include', $record) && is_bool($record['price_include'])) {
            return $record['price_include'];
        }

        return match (OdooValue::string($record['price_include_override'] ?? null)) {
            'tax_included' => true,
            'tax_excluded' => false,
            default => null,
        };
    }
}
