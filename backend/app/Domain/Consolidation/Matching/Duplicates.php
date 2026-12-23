<?php

declare(strict_types=1);

namespace App\Domain\Consolidation\Matching;

use App\Domain\Consolidation\Ports\CompanyRegisters;
use Illuminate\Support\Facades\DB;

/**
 * Companies of two Odoo accounts that look like one business kept twice.
 *
 * Adding both would count everything it has twice over. So nothing is added while a pair stands here
 * and nobody has said whether the two are one, and it takes a person to say it: a shared tax number or
 * a shared name is a sign and no proof.
 */
final readonly class Duplicates
{
    public const SAME_TAX_NUMBER = 'same_tax_number';

    public const SAME_NAME = 'same_name';

    public const ONE_LEGAL_PERSON = 'one_legal_person';

    /** A shorter one is a placeholder such as "0" or "N/A", which any two companies may carry. */
    private const SHORTEST_TAX_NUMBER = 5;

    public function __construct(private CompanyRegisters $registers) {}

    /**
     * @param  list<int>  $companyIds
     * @return list<array{company: int, other: int, signs: list<string>}> lower number first
     */
    public function among(array $companyIds): array
    {
        $companies = DB::table('companies')->whereIn('id', $companyIds)->orderBy('id')
            ->get(['id', 'odoo_connection_id', 'name', 'legal_name', 'vat'])->values()->all();
        $persons = array_map(static fn (array $pair): string => $pair[0].':'.$pair[1], $this->registers->oneLegalPerson($companyIds));
        $found = [];

        foreach ($companies as $position => $one) {
            foreach (array_slice($companies, $position + 1) as $other) {
                if ((int) $one->odoo_connection_id === (int) $other->odoo_connection_id) {
                    continue;
                }

                $signs = array_keys(array_filter([
                    self::SAME_TAX_NUMBER => ($number = self::number($one->vat)) !== '' && $number === self::number($other->vat),
                    self::SAME_NAME => array_intersect(self::names($one), self::names($other)) !== [],
                    self::ONE_LEGAL_PERSON => in_array($one->id.':'.$other->id, $persons, true),
                ]));

                if ($signs !== []) {
                    $found[] = ['company' => (int) $one->id, 'other' => (int) $other->id, 'signs' => $signs];
                }
            }
        }

        return $found;
    }

    public static function number(?string $vat): string
    {
        $plain = strtoupper((string) preg_replace('/[^a-z0-9]/i', '', (string) $vat));

        return strlen($plain) >= self::SHORTEST_TAX_NUMBER ? $plain : '';
    }

    public static function name(?string $name): string
    {
        return mb_strtolower((string) preg_replace('/[^\p{L}\p{N}]+/u', '', (string) $name));
    }

    /** @return list<string> */
    private static function names(object $company): array
    {
        return array_values(array_filter([self::name($company->name), self::name($company->legal_name)]));
    }
}
