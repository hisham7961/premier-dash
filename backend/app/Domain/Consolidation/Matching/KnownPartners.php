<?php

declare(strict_types=1);

namespace App\Domain\Consolidation\Matching;

use App\Domain\Consolidation\Ports\CompanyRegisters;
use Illuminate\Support\Facades\DB;

/**
 * Which partner in the books of one company is another company of the group.
 *
 * By what somebody recorded about the partner, by its tax number, or by its name being the company's
 * own. A document of such a partner is a dealing inside the group. Whether the other company holds the
 * other side of it is another question.
 */
final class KnownPartners
{
    /** @var array<string, array<int, array<int, int>>> */
    private array $read = [];

    public function __construct(private readonly CompanyRegisters $registers) {}

    /**
     * @param  list<int>  $companyIds
     * @return array<int, array<int, int>> company => the number Odoo gives a partner there => the company it is
     */
    public function among(array $companyIds): array
    {
        sort($companyIds);

        return $this->read[implode(',', $companyIds)] ??= $this->read($companyIds);
    }

    /**
     * @param  list<int>  $companyIds
     * @return array<int, array<int, int>>
     */
    private function read(array $companyIds): array
    {
        $companies = DB::table('companies')->whereIn('id', $companyIds)->get(['id', 'odoo_connection_id', 'name', 'legal_name', 'vat'])->keyBy('id');
        $numbers = $names = [];

        foreach ($companies as $company) {
            $number = Duplicates::number($company->vat);

            if ($number !== '') {
                $numbers[$number][] = (int) $company->id;
            }

            foreach (array_filter([Duplicates::name($company->name), Duplicates::name($company->legal_name)]) as $name) {
                $names[$name][] = (int) $company->id;
            }
        }

        $known = array_fill_keys($companyIds, []);

        foreach ($this->partners($companies->pluck('odoo_connection_id')->unique()->map(intval(...))->values()->all(), array_keys($numbers), $companies->all()) as $partner) {
            $is = array_values(array_unique([...$numbers[Duplicates::number($partner->vat)] ?? [], ...$names[Duplicates::name($partner->name)] ?? []]));

            foreach ($companies as $company) {
                // The one that is not itself: a company is a partner of its own in its own books.
                $other = array_values(array_diff($is, [(int) $company->id]));

                if ((int) $company->odoo_connection_id === (int) $partner->odoo_connection_id && count($other) === 1
                    && ($partner->company_id === null || (int) $partner->company_id === (int) $company->id)) {
                    $known[(int) $company->id][(int) $partner->odoo_id] = $other[0];
                }
            }
        }

        // What a person recorded goes before what a number or a name suggests.
        $said = $this->registers->relatedPartners($companyIds);
        $odooIds = DB::table('partners')->whereIn('odoo_connection_id', $companies->pluck('odoo_connection_id')->unique())
            ->whereIn('id', array_column($said, 'partner'))->pluck('odoo_id', 'id');

        foreach ($said as $one) {
            if (isset($known[$one['company']], $odooIds[$one['partner']])) {
                $known[$one['company']][(int) $odooIds[$one['partner']]] = $one['is'];
            }
        }

        return $known;
    }

    /**
     * Partners that could be one of these companies. The names are compared again afterwards, letter
     * for letter and nothing else.
     *
     * @param  list<int>  $connections
     * @param  list<string>  $numbers
     * @param  array<int, object>  $companies
     * @return iterable<object>
     */
    private function partners(array $connections, array $numbers, array $companies): iterable
    {
        $names = array_values(array_unique(array_filter(array_merge(...array_map(
            static fn (object $one): array => [mb_strtolower(trim((string) $one->name)), mb_strtolower(trim((string) $one->legal_name))],
            array_values($companies),
        )))));

        return DB::table('partners')
            ->whereIn('odoo_connection_id', $connections)
            ->whereNull('removed_at')
            ->where(static function ($partner) use ($numbers, $names): void {
                $partner->whereIn(DB::raw('lower(btrim(name))'), $names);

                if ($numbers !== []) {
                    $partner->orWhereIn(DB::raw("upper(regexp_replace(coalesce(vat, ''), '[^A-Za-z0-9]', '', 'g'))"), $numbers);
                }
            })
            ->get(['odoo_id', 'odoo_connection_id', 'company_id', 'name', 'vat']);
    }
}
