<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Models\Invoice;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The tax Odoo posted on a set of documents, read from the tax lines the mirror keeps.
 *
 * A removed line is one Odoo no longer has and a draft is somebody's unfinished work, so neither
 * counts. The sign is the document's, so a credit note takes away what it credited.
 *
 * Tax lines arrive in a step of their own, and that step can fail while the documents land. What
 * did arrive is then short, and where nothing arrived it adds up to nought: a business told it
 * collected no tax. So ask {@see self::whyIncomplete()} before adding {@see self::rows()} up.
 */
final class PostedTax
{
    /*
     * What the tax on a purchase is, in the owner's own words for the tax it was posted under. The
     * first four are lines of the return as the tax settings name them.
     */
    public const RECOVERABLE = 'recoverable';

    public const NOT_RECOVERABLE = 'non_recoverable';

    public const REVERSE_CHARGE = 'reverse_charge';

    public const WITHHELD = 'withholding';

    /** Under a tax whose owner has not said which of them it belongs on. */
    public const UNDECLARED = 'undeclared';

    /** The same, where it was taken off the supplier's document and not added to it. */
    public const UNDECLARED_TAKEN_OFF = 'undeclared_taken_off';

    /** The other half of a reverse charge: what the buyer owes on the purchase. */
    public const REVERSE_CHARGE_DUE = 'reverse_charge_due';

    /**
     * By currency, date and set of books, so that each amount can be converted at its own rate.
     *
     * @param  list<int>  $companies
     * @param  list<string>  $moveTypes
     * @param  bool  $naming  whether each names the tax lines it adds up
     * @return Collection<int, \stdClass> each with `code`, `date`, `company_id`, `tax` and the `base` it was
     *                                    charged on
     */
    public static function rows(array $companies, string $from, string $to, array $moveTypes, bool $naming = false): Collection
    {
        return self::lines($companies, $from, $to, $moveTypes)
            ->selectRaw(
                'coalesce(t.company_currency_code, t.currency_code) as code, t.invoice_date as date, t.company_id, '
                .'sum(t.tax_amount_company * t.sign) as tax, sum(t.base_amount_company * t.sign) as base, count(*) as lines'
                .($naming ? ', json_agg(t.id order by t.id) as ids' : '')
            )
            ->groupBy('code', 't.invoice_date', 't.company_id')
            ->orderBy('t.invoice_date')
            ->get();
    }

    /**
     * The same for what suppliers' documents carry, apart by what the tax on each is.
     *
     * Under a reverse charge the supplier charges nothing and the buyer accounts for both sides, so
     * Odoo posts one line that may be recovered and one of the opposite sign that is owed. Added
     * together they are nought and both are lost, so the two are told apart by that sign: where the
     * tax is declared a reverse charge, and where one document carries it with both signs.
     *
     * @param  list<int>  $companies
     * @return Collection<int, \stdClass> as {@see self::rows()}, each with its `part`
     */
    public static function onPurchases(array $companies, string $from, string $to, bool $naming = false): Collection
    {
        $oneTax = '(partition by t.invoice_id, coalesce(t.tax_odoo_id, -t.id))';

        $lines = self::lines($companies, $from, $to, Invoice::SUPPLIER_TYPES)
            ->leftJoin('tax_category_assignments as d', 'd.tax_id', '=', 't.tax_id')
            ->selectRaw('coalesce(t.company_currency_code, t.currency_code) as code, t.invoice_date as date, t.company_id, t.id')
            ->selectRaw('t.tax_amount_company * t.sign as tax, t.base_amount_company * t.sign as base, d.category')
            ->selectRaw('t.tax_amount_company < 0 as is_the_opposite_sign')
            ->selectRaw("min(t.tax_amount_company) over {$oneTax} < 0 and max(t.tax_amount_company) over {$oneTax} > 0 as has_both_signs");

        return DB::query()->fromSub($lines, 'l')
            ->selectRaw(
                'case when l.category = ? then ? when l.category = ? or l.has_both_signs then case when l.is_the_opposite_sign then ? else ? end when l.category in (?, ?) then l.category when l.is_the_opposite_sign then ? else ? end as part',
                [
                    self::WITHHELD, self::WITHHELD, self::REVERSE_CHARGE, self::REVERSE_CHARGE_DUE, self::REVERSE_CHARGE,
                    self::RECOVERABLE, self::NOT_RECOVERABLE, self::UNDECLARED_TAKEN_OFF, self::UNDECLARED,
                ],
            )
            ->selectRaw('l.code, l.date, l.company_id, sum(l.tax) as tax, sum(l.base) as base, count(*) as lines'.($naming ? ', json_agg(l.id order by l.id) as ids' : ''))
            ->groupBy('part', 'l.code', 'l.date', 'l.company_id')
            ->orderBy('l.date')
            ->get();
    }

    /**
     * What was read, for a working: how many tax lines, and which where they were asked for.
     *
     * @param  Collection<int, \stdClass>  $rows
     * @return array{kind: string, count: int, ids?: list<int>}
     */
    public static function named(Collection $rows): array
    {
        $named = $rows->filter(static fn (\stdClass $row): bool => isset($row->ids));

        return [
            'kind' => 'posted_tax_lines',
            'count' => (int) $rows->sum('lines'),
            ...($named->isEmpty() ? [] : ['ids' => $named->flatMap(static fn (\stdClass $row): array => json_decode((string) $row->ids, true))->values()->all()]),
        ];
    }

    /**
     * The refusal, where a document says it charged tax and none of its tax lines is here.
     *
     * @param  list<int>  $companies
     * @param  list<string>  $moveTypes
     */
    public static function whyIncomplete(array $companies, string $from, string $to, array $moveTypes): ?Metric
    {
        $documents = DB::table('invoices as i')
            ->whereIn('i.company_id', $companies)
            ->whereNull('i.removed_at')
            ->where('i.state', 'posted')
            ->whereIn('i.move_type', $moveTypes)
            ->whereBetween('i.invoice_date', [$from, $to])
            ->where('i.amount_tax', '!=', 0)
            ->whereNotExists(static fn ($lines) => $lines
                ->from('invoice_taxes as t')
                ->whereColumn('t.invoice_id', 'i.id')
                ->whereNull('t.removed_at'))
            ->count();

        return $documents === 0 ? null : Metric::unavailable(
            Unavailable::TAX_LINES_NOT_MIRRORED,
            'Documents of this period that charged tax and whose tax lines are missing: '.$documents.'.',
            ['documents' => $documents],
            'مستندات هذه الفترة التي حُمِّلت ضريبة وسطورها الضريبية ناقصة: '.$documents.'.',
        );
    }

    /**
     * The posted tax lines of these books and days that Odoo still holds.
     *
     * @param  list<int>  $companies
     * @param  list<string>  $moveTypes
     */
    private static function lines(array $companies, string $from, string $to, array $moveTypes): Builder
    {
        return DB::table('invoice_taxes as t')
            ->whereIn('t.company_id', $companies)
            ->whereNull('t.removed_at')
            ->whereIn('t.move_type', $moveTypes)
            ->where('t.move_state', 'posted')
            ->whereNotNull('t.invoice_date')
            ->whereBetween('t.invoice_date', [$from, $to]);
    }
}
