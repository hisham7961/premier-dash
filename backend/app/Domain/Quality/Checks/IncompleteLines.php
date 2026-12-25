<?php

declare(strict_types=1);

namespace App\Domain\Quality\Checks;

use App\Domain\Quality\Finding;
use App\Domain\Quality\KeptForItsAccount;
use App\Domain\Quality\MirrorCheck;
use App\Domain\Quality\QualityScope;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Documents whose lines do not add up to the document — asked the same way of invoices and orders.
 *
 * A document and its lines come from two different Odoo models read in two different passes, so the
 * mirror can hold one without the other, or hold a page of one and not the rest. The document's own
 * total is the figure the owner sees on a revenue card; the lines are what every product, brand,
 * category and margin figure is built from. When they disagree, both numbers are still reported —
 * neither is corrected to match the other — and this check is how the owner learns which is short.
 *
 * ## Why the comparison is made on absolute values
 *
 * Odoo signs credit notes and refunds on the document, on the line, or on both, depending on the
 * model and the version. Comparing signed sums would report every credit note on some versions and
 * none on others. Comparing magnitudes answers the question actually being asked — *is a line
 * missing* — without depending on where this particular Odoo puts the minus.
 *
 * ## Why the tolerance is the currency's own smallest unit
 *
 * A line total and a document total are both rounded by Odoo at their own decimal places, so a
 * hundred-line invoice can legitimately differ from the sum of its lines by a few thousandths. The
 * tolerance is one smallest unit of the document's currency per line, plus one — large enough to
 * absorb that, far smaller than any real missing line. It is computed in exact decimals, never in
 * floating point, like every other money comparison in this platform.
 */
abstract class IncompleteLines extends MirrorCheck implements KeptForItsAccount
{
    /** Name at most this many documents of a company. All of them are counted. */
    private const EXAMPLES = 10;

    /** Below this the gap is not worth reading at all, in any currency. */
    private const NOISE = '0.005';

    /** The document table, its line table, and the key the line points back with. */
    abstract protected function documentTable(): string;

    abstract protected function lineTable(): string;

    abstract protected function lineKey(): string;

    /** The document's own untaxed total, which the lines should add up to. */
    abstract protected function totalColumn(): string;

    /** What this kind of document is called, for the sentences. */
    abstract protected function noun(): string;

    abstract protected function nounAr(): string;

    /** Documents in a state worth comparing — a draft order has no lines yet and that is not a defect. */
    abstract protected function states(): array;

    abstract protected function stateColumn(): string;

    abstract protected function dateColumn(): string;

    public function run(QualityScope $scope): array
    {
        if ($scope->isEmpty()) {
            return [];
        }

        $verifiedAt = $this->mirrorWrittenAt($scope->connectionIds());
        $rows = $this->gaps($scope);

        $empty = $rows->where('is_empty', true)->all();
        $short = $rows->where('is_empty', false)->all();

        $findings = [];

        foreach ($this->byCompany($empty) as $companyId => $documents) {
            $findings[] = $this->report(
                $scope, $companyId, $documents, $verifiedAt, true,
            );
        }

        foreach ($this->byCompany($short) as $companyId => $documents) {
            $findings[] = $this->report(
                $scope, $companyId, $documents, $verifiedAt, false,
            );
        }

        if ($findings === []) {
            $findings[] = $this->clean(
                [
                    'en' => 'Every '.$this->noun().' in scope is matched by lines that add up to it, '
                        .'within the rounding its own currency allows.',
                    'ar' => 'كل '.$this->nounAr().' ضمن النطاق تقابله سطور تجمع إليه، ضمن التقريب '
                        .'الذي تسمح به عملته.',
                ],
                ['document' => $this->documentTable(), 'lines' => $this->lineTable()],
                $verifiedAt,
            );
        }

        return $findings;
    }

    /**
     * The documents whose lines differ from them by more than rounding: the largest gaps of each company
     * by name, and on each of those how many there are in all.
     *
     * The sums are taken in Postgres `numeric`, which is exact, and compared against a noise floor
     * written as a decimal literal rather than a float, so nothing in this query rounds money. They are
     * counted there too, because a mirror that was cut off can hold a hundred thousand of them.
     */
    private function gaps(QualityScope $scope): Collection
    {
        $gap = 'abs(abs(t.'.$this->totalColumn().') - abs(coalesce(sum(l.price_subtotal), 0)))';
        // One smallest unit of the document's currency for each line, and one more.
        $rounding = 'round(power(10::numeric, -greatest(0, least(6, coalesce(cur.decimal_places, 2)))), 6) * (count(l.id) + 1)';

        $documents = $this->documents($scope)
            ->leftJoin($this->lineTable().' as l', function (JoinClause $join): void {
                $join->on('l.'.$this->lineKey(), '=', 't.id')
                    ->whereNull('l.removed_at');

                $this->narrowLines($join);
            })
            ->leftJoin('companies as own', 'own.id', '=', 't.company_id')
            // One currency for a document: as this company's own database has it, or as it was before there were several.
            ->leftJoin('currencies as cur', static fn (JoinClause $join): JoinClause => $join->whereRaw('cur.id = (select c.id from currencies c
                where c.code = t.currency_code and (c.odoo_connection_id = own.odoo_connection_id or c.odoo_connection_id is null)
                order by c.odoo_connection_id nulls last limit 1)'))
            ->whereNull('t.removed_at')
            ->whereIn('t.'.$this->stateColumn(), $this->states())
            ->selectRaw('t.id, t.company_id, t.name, t.currency_code, t.'.$this->dateColumn().' as happened_on,
                t.'.$this->totalColumn().' as document_total,
                count(l.id) as lines, count(l.id) = 0 as is_empty,
                coalesce(sum(l.price_subtotal), 0) as line_total, '.$gap.' as gap')
            ->groupBy('t.id', 't.company_id', 't.name', 't.currency_code', 't.'.$this->dateColumn(),
                't.'.$this->totalColumn())
            ->groupByRaw('coalesce(cur.decimal_places, 2)')
            ->havingRaw($gap.' >= '.self::NOISE.' and '.$gap.' > '.$rounding);

        $ranked = DB::query()->fromSub($documents, 'd')->selectRaw('d.*,
            count(*) over (partition by d.company_id, d.is_empty) as in_all,
            row_number() over (partition by d.company_id, d.is_empty order by d.gap desc, d.id) as place');

        return DB::query()->fromSub($ranked, 'r')
            ->where('r.place', '<=', self::EXAMPLES)
            ->orderByDesc('r.gap')->orderBy('r.id')
            ->get();
    }

    /**
     * A further condition on which rows of the line table belong to the document.
     *
     * Most line tables hold the document's own lines and nothing else, so this does nothing by
     * default. One does not: `invoice_items` mirrors `account.move.line`, which carries the
     * ledger's half of the invoice beside the customer's.
     */
    protected function narrowLines(JoinClause $join): void
    {
        //
    }

    private function documents(QualityScope $scope): Builder
    {
        return $scope->table($this->documentTable());
    }

    /**
     * @param  array<array-key, object>  $rows
     * @return array<int, non-empty-list<object>>
     */
    private function byCompany(array $rows): array
    {
        $grouped = [];

        foreach ($rows as $row) {
            $grouped[(int) $row->company_id][] = $row;
        }

        return $grouped;
    }

    /** @param  non-empty-list<object>  $documents  the largest of them */
    private function report(
        QualityScope $scope,
        int $companyId,
        array $documents,
        ?string $verifiedAt,
        bool $empty,
    ): Finding {
        $examples = [];

        foreach ($documents as $row) {
            $examples[] = [
                'document' => (string) $row->name,
                'happened_on' => $row->happened_on === null ? null : (string) $row->happened_on,
                'currency' => (string) $row->currency_code,
                'document_total' => (string) $row->document_total,
                'line_total' => (string) $row->line_total,
                'lines' => (int) $row->lines,
            ];
        }

        $connectionId = $scope->connectionOf($companyId);
        $count = (int) $documents[0]->in_all;

        $title = $empty
            ? [
                'en' => $count.' '.$this->noun().($count === 1 ? '' : 's').' have no lines at all',
                'ar' => $count.' '.$this->nounAr().' بلا سطور إطلاقاً',
            ]
            : [
                'en' => 'The lines of '.$count.' '.$this->noun().($count === 1 ? '' : 's')
                    .' do not add up to the '.$this->noun(),
                'ar' => 'سطور '.$count.' '.$this->nounAr().' لا تجمع إلى المستند',
            ];

        $detail = $empty
            ? [
                'en' => 'The '.$this->noun().' carries a total and the mirror holds none of its '
                    .'lines, so every product, brand, category and margin figure is short by the '
                    .'whole document while the total itself still reads correctly. This is normally '
                    .'a line pass that has not caught up.',
                'ar' => 'يحمل المستند إجمالياً ولا تحوي المرآة أياً من سطوره، فكل رقم للمنتج '
                    .'والعلامة والفئة والهامش ناقصٌ بالمستند كله بينما يظل الإجمالي نفسه صحيحاً. '
                    .'وهذا عادةً تمريرةُ سطورٍ لم تلحق بعد.',
            ]
            : [
                'en' => 'Both numbers are reported as they stand — neither is corrected to match '
                    .'the other. A figure read from the document is right; a figure read from the '
                    .'lines is short, or long, by the gap shown.',
                'ar' => 'يُعرض الرقمان كما هما — ولا يُصحَّح أحدهما ليطابق الآخر. فالرقم المقروء من '
                    .'المستند صحيح؛ أما المقروء من السطور فناقص أو زائد بمقدار الفرق المعروض.',
            ];

        return $this->confirmed(
            $count > 20 ? Finding::HIGH : Finding::MEDIUM,
            $title,
            $detail,
            [
                'documents' => $count,
                'shape' => $empty ? 'no_lines' : 'lines_do_not_sum',
                'examples' => $examples,
            ],
            $connectionId, $connectionId === null ? null : $scope->connectionName($connectionId),
            $companyId, $scope->companyName($companyId), $verifiedAt,
        );
    }

    protected function retryAction(): ?string
    {
        return 'api.v1.admin.sync.run';
    }
}
