<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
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
        return DB::table('invoice_taxes as t')
            ->whereIn('t.company_id', $companies)
            ->whereNull('t.removed_at')
            ->whereIn('t.move_type', $moveTypes)
            ->where('t.move_state', 'posted')
            ->whereNotNull('t.invoice_date')
            ->whereBetween('t.invoice_date', [$from, $to])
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
}
