<?php

declare(strict_types=1);

namespace App\Domain\Sync\Mappers;

use App\Domain\Sync\Support\OdooValue;
use App\Domain\Sync\Support\ReferenceResolver;
use App\Models\OdooConnection;

/**
 * `account.tax.group` — how a business files its taxes, in its own words.
 *
 * The group is where the jurisdiction lives. Two taxes at the same rate can belong to
 * different groups and appear on different lines of a return, so a report that groups by
 * rate alone is not a return.
 */
final class TaxGroupMapper extends BaseMapper
{
    public function model(): string
    {
        return 'account.tax.group';
    }

    public function table(): string
    {
        return 'tax_groups';
    }

    public function preload(array $records, ReferenceResolver $resolver): void
    {
        $resolver->preload('companies', $this->idsOf($records, 'company_id'));
    }

    public function map(array $record, OdooConnection $connection, ReferenceResolver $resolver): ?array
    {
        $companyId = $resolver->resolve('companies', OdooValue::id($record['company_id'] ?? null));

        // Up to 16.0 Odoo has no company here: the group serves all of them. One that names a company
        // which is not copied is somebody else's.
        if ($companyId === null && array_key_exists('company_id', $record)) {
            return null;
        }

        return [
            ...$this->envelope($record, $connection),
            'company_id' => $companyId,
            'name' => OdooValue::string($record['name'] ?? null, 'Tax group '.$record['id']),
            'country_code' => self::country($record),
            'sequence' => OdooValue::int($record['sequence'] ?? null),
        ];
    }

    /**
     * Odoo exposes the code directly as a related field. Where an instance does not serve
     * it, the country's display name is mapped instead, and an unmapped name stores null
     * rather than a guess at the jurisdiction.
     *
     * @param  array<string, mixed>  $record
     */
    public static function country(array $record): ?string
    {
        $code = OdooValue::string($record['country_code'] ?? null);

        if ($code !== null && strlen($code) === 2) {
            return strtoupper($code);
        }

        return OdooValue::countryCode($record['country_id'] ?? null);
    }
}
