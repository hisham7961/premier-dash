<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit\Checks;

use App\Domain\Access\Permissions;
use App\Domain\Intelligence\Audit\CheckResult;
use App\Domain\Intelligence\Audit\CompanyBooks;
use App\Domain\Intelligence\Audit\CompanyCheck;
use App\Domain\Intelligence\Audit\Fact;
use App\Domain\Intelligence\Audit\FigureTable;
use App\Domain\Intelligence\Audit\Link;
use App\Domain\Intelligence\Audit\Suspects;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Quality\Finding;
use App\Models\Invoice;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Sales and purchases that cross a border, and whether they were taxed as if they had.
 *
 * Three recorded facts are compared and nothing is inferred: the country on the customer's or
 * supplier's card, the fiscal position on the document, and the country each tax belongs to. What
 * the right treatment was is for an approved rule and an adviser. This says only that the record
 * says two different things.
 */
final class CrossBorderTreatment extends CompanyCheck
{
    public function key(): string
    {
        return 'cross_border_treatment';
    }

    public function title(): array
    {
        return self::said('Tax on sales and purchases abroad', 'الضريبة على المبيعات والمشتريات الخارجية');
    }

    public function method(): array
    {
        return self::said(
            'Each posted document is placed by the country on its customer\'s or supplier\'s card: a sale goes from the company\'s country to theirs, a purchase the other way. The fiscal position and the country of each tax on it are then compared with those two. A document whose party has no country recorded is not judged. Which tax was due is not decided here.',
            'يُحدَّد موضع كل مستند مُرحَّل من البلد المسجَّل على بطاقة عميله أو مورّده: فالبيع يخرج من بلد الشركة إلى بلده، والشراء بالعكس. ثم يُقارَن الوضع الضريبي وبلد كل ضريبة عليه بهذين البلدين. ولا يُحكَم على مستند لا بلد مسجَّلاً لطرفه. ولا يتقرر هنا أي ضريبة كانت مستحقة.',
        );
    }

    public function severity(): string
    {
        return Insight::NOTABLE;
    }

    public function confidence(): string
    {
        return Finding::WARNING;
    }

    public function remediation(): array
    {
        return self::said(
            'Check the country on the customer\'s or supplier\'s card first. If it is right, choose the fiscal position that fits the document in Odoo, and ask your tax adviser where the treatment itself is in doubt.',
            'تحقق أولاً من البلد على بطاقة العميل أو المورّد. فإن كان صحيحاً فاختر في أودو الوضع الضريبي المناسب للمستند، واسأل مستشارك الضريبي حيث تكون المعاملة نفسها موضع شك.',
        );
    }

    public function permission(): ?string
    {
        return Permissions::FINANCE_VIEW_TAX;
    }

    protected function examineBooks(CompanyBooks $books): CheckResult
    {
        if (! $books->hasRead('invoices', 'partners', 'invoice_taxes', 'taxes', 'fiscal_positions')) {
            return self::unread(
                'Documents, customers and suppliers, taxes and fiscal positions are all needed here, and one of them has never been synchronised.',
                'يحتاج هذا الفحص إلى المستندات والعملاء والمورّدين والضرائب والأوضاع الضريبية معاً، ولم يُزامَن أحدها قط.',
            );
        }

        if ($books->country === null) {
            return CheckResult::notChecked(self::said(
                'Odoo holds no country for this company, so no document can be said to cross a border.',
                'لا يحمل أودو بلداً لهذه الشركة، فلا يمكن القول إن مستنداً عبر حدوداً.',
            ), CheckResult::SOURCE_NOT_HELD);
        }

        $documents = self::documents($books);
        $counted = (clone $documents)->selectRaw('count(*) as documents, count(party_country) as placed, count(*) filter (where party_country <> ?) as abroad', [$books->country])->first();

        if ((int) $counted->documents === 0) {
            return self::nothing('No document was posted in this period.', 'لم يُرحَّل أي مستند في هذه الفترة.');
        }

        if ((int) $counted->placed === 0) {
            return CheckResult::notChecked(self::said(
                'None of the customers and suppliers on this period\'s documents has a country recorded, so none can be placed.',
                'لا بلد مسجَّلاً لأي من عملاء مستندات هذه الفترة ومورّديها، فلا يمكن تحديد موضع أي منها.',
            ), CheckResult::SOURCE_NOT_HELD, ['documents_without_a_country' => (int) $counted->documents]);
        }

        $home = $books->country;
        $abroad = (clone $documents)->where('party_country', '<>', $home);

        return (new Suspects($books))
            ->add('home_tax_on_a_party_abroad', 'invoice', self::said(
                'The customer or supplier is abroad, and the company\'s own country\'s tax was recorded with no fiscal position to explain it.',
                'العميل أو المورّد في الخارج، وسُجِّلت ضريبة بلد الشركة دون وضع ضريبي يفسرها.',
            ), (clone $abroad)->whereNull('position_id')->whereRaw('? = any(tax_countries)', [$home]), self::describe())
            ->add('foreign_treatment_at_home', 'invoice', self::said(
                'The customer or supplier is in the company\'s own country, and the document carries another country\'s treatment.',
                'العميل أو المورّد في بلد الشركة نفسه، والمستند يحمل معاملة بلد آخر.',
            ), (clone $documents)->where('party_country', $home)->where(static fn (Builder $query): Builder => $query
                ->where('position_country', '<>', $home)
                ->orWhereRaw('exists (select 1 from unnest(tax_countries) as c(code) where c.code <> ?)', [$home])), self::describe())
            ->add('treatment_of_a_third_country', 'invoice', self::said(
                'The document carries the treatment of a country that is neither the company\'s nor the customer\'s or supplier\'s.',
                'يحمل المستند معاملة بلد ليس بلد الشركة ولا بلد العميل أو المورّد.',
            ), (clone $abroad)->where(static fn (Builder $query): Builder => $query
                ->where(static fn (Builder $position): Builder => $position
                    ->where('position_country', '<>', $home)->whereColumn('position_country', '<>', 'party_country'))
                ->orWhereRaw('exists (select 1 from unnest(tax_countries) as c(code) where c.code <> ? and c.code <> party_country)', [$home])), self::describe())
            ->result((int) $counted->documents, [
                'documents_examined' => (int) $counted->documents,
                'documents_abroad' => (int) $counted->abroad,
                ...$this->routes($books, $abroad),
            ], [self::unjudged(
                (int) $counted->documents - (int) $counted->placed,
                'Documents whose customer or supplier has no country recorded.',
                'مستندات لا بلد مسجَّلاً لعميلها أو مورّدها.',
            )]);
    }

    /**
     * Every posted document of the period with the three facts beside it.
     *
     * The card on the document first, and the company it belongs to where that card has no country:
     * a delivery address abroad under a head office at home is a sale abroad.
     */
    private static function documents(CompanyBooks $books): Builder
    {
        $sales = "'".implode("', '", Invoice::CUSTOMER_TYPES)."'";
        $card = static fn (string $as, string $column): \Closure => static fn ($join) => $join
            ->on($as.'.odoo_connection_id', '=', 'i.odoo_connection_id')->on($as.'.odoo_id', '=', $column);
        $country = "upper(coalesce(nullif(p.country_code, ''), nullif(h.country_code, '')))";
        // What faces the document: a credit note takes back what its invoice said.
        $turn = "case when i.move_type like '%\\_refund' then -1 else 1 end";
        $taxes = $books->table('invoice_taxes', 'x')
            ->join('taxes as t', 't.id', '=', 'x.tax_id')
            ->whereColumn('x.move_odoo_id', 'i.odoo_id')
            ->whereRaw("x.tax_amount::numeric <> 0 and nullif(t.country_code, '') is not null");

        $rows = $books->during($books->table('invoices', 'i'), 'i.invoice_date')
            ->where('i.state', 'posted')
            ->whereIn('i.move_type', [...Invoice::CUSTOMER_TYPES, ...Invoice::SUPPLIER_TYPES])
            ->leftJoin('partners as p', $card('p', 'i.partner_odoo_id'))
            ->leftJoin('partners as h', $card('h', 'i.commercial_partner_odoo_id'))
            ->leftJoin('fiscal_positions as f', $card('f', 'i.fiscal_position_odoo_id'))
            ->selectRaw('i.id as record_id, i.odoo_id, coalesce(i.name, i.ref) as reference, i.invoice_date as on_date')
            ->selectRaw("i.currency_code as currency, i.amount_total::numeric as amount, i.partner_odoo_id as party_odoo_id, {$country} as party_country")
            ->selectRaw("abs(i.amount_untaxed_signed::numeric) * {$turn} as untaxed, i.amount_tax::numeric * {$turn} as tax")
            ->selectRaw("i.fiscal_position_odoo_id as position_id, f.name as position_name, upper(nullif(f.country_code, '')) as position_country")
            ->selectRaw("case when i.move_type in ({$sales}) then ? else {$country} end as source", [$books->country])
            ->selectRaw("case when i.move_type in ({$sales}) then {$country} else ? end as destination", [$books->country])
            ->selectSub((clone $taxes)->selectRaw("coalesce(array_agg(distinct upper(t.country_code)), '{}')"), 'tax_countries')
            ->selectSub((clone $taxes)->selectRaw("string_agg(distinct upper(t.country_code), ', ')"), 'tax_country_list');

        return DB::query()->fromSub($rows, 'd');
    }

    /** @return array<string, mixed> */
    private function routes(CompanyBooks $books, Builder $abroad): array
    {
        return FigureTable::of('Where documents went and came from', 'من أين جاءت المستندات وإلى أين', $books->currency, [
            ['source', 'From', 'من', Fact::TEXT],
            ['destination', 'To', 'إلى', Fact::TEXT],
            ['documents', 'Documents', 'المستندات', Fact::COUNT],
            ['value', 'Value before tax', 'القيمة قبل الضريبة'],
            ['tax', 'Tax recorded', 'الضريبة المسجَّلة'],
        ], (clone $abroad)
            ->groupBy('source', 'destination')
            ->orderByRaw('count(*) desc')->orderBy('source')->orderBy('destination')
            ->selectRaw('source, destination, count(*) as documents, sum(untaxed) as value, sum(tax) as tax')
            ->get()->map(static fn (object $row): array => (array) $row)->all());
    }

    private static function describe(): \Closure
    {
        return static fn (object $row): array => [
            'values' => Fact::held([
                Fact::text('From', 'من', $row->source),
                Fact::text('To', 'إلى', $row->destination),
                Fact::text('Fiscal position', 'الوضع الضريبي', $row->position_name),
                Fact::text('Taxes belong to', 'الضرائب تعود إلى', $row->tax_country_list),
                Fact::money('Tax recorded', 'الضريبة المسجَّلة', $row->tax, $row->currency),
            ]),
            'link' => Link::invoice($row->record_id),
        ];
    }
}
