<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Intelligence\QueryResult;
use App\Domain\Intelligence\StatisticsPanel;
use App\Domain\Legal\CrossBorder\RelatedDealings;
use App\Domain\Legal\Derived\DealingFigure;
use App\Domain\Legal\Derived\DealingLine;
use App\Domain\Legal\Derived\DealingsInTheBooks;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\Money;
use App\Domain\Money\MoneySum;
use App\Models\Invoice;
use App\Models\LegalEntity;
use App\Models\Payment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Whom an entity dealt with, out of the mirrored books.
 *
 * Sales by country are the registered `invoiced_total` cut by the registered `country`, so that the
 * same question put to the Data Explorer gives the same answer. Payments have no such cut there,
 * because the engine's payments are what customers paid and nothing else, so they are added up here.
 *
 * What a rule asks is asked on nobody's behalf and over exactly the books behind the entity
 * ({@see RecordSets}). A reader's permission is settled first and the sum is the same one.
 */
final readonly class BooksOfDealings implements DealingsInTheBooks
{
    private const SOLD = 'invoiced_total';

    private const HOW_MANY = 'invoice_count';

    /** Whose country it is: the business's own, and its contact's where the business has none. */
    private const COUNTRY = "nullif(upper(trim(coalesce(nullif(business.country_code, ''), contact.country_code, ''))), '')";

    public function __construct(private QueryEngine $engine, private RecordSets $books) {}

    public function sales(array $companies, CarbonImmutable $from, CarbonImmutable $to, string $currency, ?User $reader): array|Metric
    {
        if ($reader !== null && MetricRegistry::readableBy($reader, [self::SOLD]) === []) {
            return Metric::unavailable(Unavailable::NOT_PERMITTED);
        }

        $result = $this->books->ask(
            $companies, $from, $to,
            fn (MetricContext $over): QueryResult => $this->engine->run(AnalyticsQuery::forTheBooks(self::panel(), $over), $over),
            $currency,
        );

        $refused = $result->totals[self::SOLD] ?? null;

        // The engine names one reason for the whole question where it could not answer it at all.
        if ($result->rows === [] && $refused !== null && ! $refused->isAvailable()) {
            return $refused;
        }

        if ($result->totalGroups > count($result->rows)) {
            return Metric::unavailable(Unavailable::RESULT_TOO_LARGE);
        }

        $byCountry = [];

        foreach ($result->rows as $row) {
            $code = strtoupper(trim((string) ($row->keys['country'] ?? '')));
            $line = &$byCountry[$code];
            $line ??= [
                'country' => $code === '' ? null : $code, 'invoices' => 0, 'credit_notes' => 0,
                'invoiced' => Metric::ok(Money::zero($currency)), 'credited' => Metric::ok(Money::zero($currency)),
            ];
            $isCredit = ($row->keys['document_type'] ?? null) === 'out_refund';
            $line[$isCredit ? 'credit_notes' : 'invoices'] += (int) $row->metrics[self::HOW_MANY]->decimal();
            $line[$isCredit ? 'credited' : 'invoiced'] = self::plus($line[$isCredit ? 'credited' : 'invoiced'], $row->metrics[self::SOLD]);
            unset($line);
        }

        return array_values($byCountry);
    }

    public function payments(array $companies, CarbonImmutable $from, CarbonImmutable $to, string $currency): array
    {
        $groups = self::settled($companies, $from, $to)
            ->where('moved.is_internal_transfer', false)
            ->selectRaw(self::side().' as side, '.self::COUNTRY.' as country, coalesce(moved.journal_type = ?, false) as in_cash', ['cash'])
            ->selectRaw('moved.company_id, moved.currency_code, moved.date as on_day')
            ->selectRaw('count(*) as payments, sum(moved.amount) as total, max(moved.amount) as largest')
            ->groupByRaw('1, 2, 3, 4, 5, 6')->orderByRaw('1, 2, 3, 6, 4, 5')
            ->get();

        $rows = [];

        foreach ($groups as $group) {
            $key = $group->side.'|'.$group->country.'|'.($group->in_cash ? 'cash' : '');
            $rows[$key] ??= [
                'side' => (string) $group->side,
                'country' => $group->country === null ? null : (string) $group->country,
                'in_cash' => (bool) $group->in_cash,
                'payments' => 0,
                'total' => self::sum($currency),
                'largest' => Metric::ok(Money::zero($currency)),
            ];
            $day = CarbonImmutable::parse((string) $group->on_day);
            $rows[$key]['payments'] += (int) $group->payments;
            $rows[$key]['total']->add((string) $group->total, (string) $group->currency_code, $day, (int) $group->company_id);

            // One day, one currency and one company share a rate, so the largest before it is the largest after.
            $one = Metric::summed(self::sum($currency)->add((string) $group->largest, (string) $group->currency_code, $day, (int) $group->company_id));
            $rows[$key]['largest'] = self::larger($rows[$key]['largest'], $one);
        }

        $unsorted = self::settled($companies, $from, $to)->whereNull('moved.is_internal_transfer')
            ->selectRaw(self::side().' as side, count(*) as payments')->groupByRaw('1')->pluck('payments', 'side');

        return [
            'rows' => array_map(static fn (array $row): array => [...$row, 'total' => Metric::summed($row['total'])], array_values($rows)),
            'unsorted' => ['paid' => (int) ($unsorted['paid'] ?? 0), 'received' => (int) ($unsorted['received'] ?? 0)],
        ];
    }

    public function ownEntities(LegalEntity $entity, array $companies, CarbonImmutable $from, CarbonImmutable $to, string $currency): array
    {
        $groups = $this->withOwn($entity, $companies, $from, $to)
            ->selectRaw('party.counterparty_legal_entity_id as entity_id, dealing.flow as side, dealing.company_id, dealing.currency_code, dealing.on_day')
            ->selectRaw('count(*) as documents, sum(CASE WHEN dealing.reverses THEN -dealing.untaxed ELSE dealing.untaxed END) as amount')
            ->groupByRaw('1, 2, 3, 4, 5')->orderByRaw('1, 2, 5, 3, 4')
            ->get();

        $rows = [];

        foreach ($groups as $group) {
            $key = $group->entity_id.'|'.$group->side;
            $rows[$key] ??= ['entity_id' => (int) $group->entity_id, 'side' => (string) $group->side, 'documents' => 0, 'amount' => self::sum($currency)];
            $rows[$key]['documents'] += (int) $group->documents;
            $rows[$key]['amount']->add((string) $group->amount, (string) $group->currency_code, CarbonImmutable::parse((string) $group->on_day), (int) $group->company_id);
        }

        return array_map(static fn (array $row): array => [...$row, 'amount' => Metric::summed($row['amount'])], array_values($rows));
    }

    public function withRelated(LegalEntity $entity, array $companies, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $totals = [];

        foreach (RelatedDealings::rows((int) $entity->id, $companies, $from, $to)
            ->where('state', RelatedDealings::POSTED)
            ->groupBy('party_id', 'flow', 'currency_code')
            ->orderBy('party_id')->orderBy('currency_code')
            ->selectRaw('party_id, flow, currency_code, count(*) as documents, sum(CASE WHEN reverses THEN -total ELSE total END) as amount')
            ->get() as $row) {
            $totals[(int) $row->party_id][] = [
                'flow' => (string) $row->flow,
                'currency' => (string) $row->currency_code,
                'count' => (int) $row->documents,
                'amount' => Money::fromDatabase($row->amount, (string) $row->currency_code),
            ];
        }

        return $totals;
    }

    public function behind(DealingLine $line, LegalEntity $entity, array $companies, CarbonImmutable $from, CarbonImmutable $to, int $perPage): LengthAwarePaginator
    {
        $query = match ($line->of) {
            DealingFigure::FROM_SALES => self::invoices($companies, $from, $to)
                ->selectRaw("'document' as what, moved.id, moved.name, moved.ref as reference, moved.invoice_date as on_day, 'sold' as side")
                ->selectRaw("moved.move_type = 'out_refund' as reverses, moved.company_id, moved.currency_code, moved.amount_untaxed as amount")
                ->selectRaw('moved.partner_name as party, null::bigint as party_id, upper(business.country_code) as country')
                ->when($line->country !== null, static fn (Builder $q) => self::in($q, "nullif(upper(trim(coalesce(business.country_code, ''))), '')", (string) $line->country)),
            DealingFigure::FROM_PAYMENTS => self::settled($companies, $from, $to)
                ->where('moved.is_internal_transfer', false)
                ->selectRaw("'payment' as what, moved.id, moved.name, moved.memo as reference, moved.date as on_day, ".self::side().' as side')
                ->selectRaw('false as reverses, moved.company_id, moved.currency_code, moved.amount')
                ->selectRaw('moved.partner_name as party, null::bigint as party_id, '.self::COUNTRY.' as country')
                ->when($line->side !== null, static fn (Builder $q) => $q->where('moved.payment_type', $line->side === 'paid' ? 'outbound' : 'inbound'))
                ->when($line->country !== null, static fn (Builder $q) => self::in($q, self::COUNTRY, (string) $line->country)),
            default => $this->withOwn($entity, $companies, $from, $to)
                ->selectRaw('dealing.what, dealing.id, dealing.name, dealing.reference, dealing.on_day, dealing.flow as side')
                ->selectRaw('dealing.reverses, dealing.company_id, dealing.currency_code, dealing.untaxed as amount')
                ->selectRaw('null::text as party, party.id as party_id, null::text as country')
                ->when($line->side !== null, static fn (Builder $q) => $q->where('dealing.flow', $line->side))
                ->when($line->entityId !== null, static fn (Builder $q) => $q->where('party.counterparty_legal_entity_id', $line->entityId)),
        };

        return DB::query()->fromSub($query, 'record')->orderByDesc('on_day')->orderByDesc('id')->paginate($perPage);
    }

    /** By country and by kind of document, because a credit note may have been for a sale of another period. */
    private static function panel(): StatisticsPanel
    {
        return new StatisticsPanel(
            id: 'legal_sales_by_country', section: 'legal', label: 'Sales by country', labelAr: 'المبيعات حسب الدولة',
            description: 'What customers in each country were invoiced.', descriptionAr: 'ما فُوتر على العملاء في كل دولة.',
            metrics: [self::SOLD, self::HOW_MANY], dimensions: ['country', 'document_type'], limit: AnalyticsQuery::MAX_LIMIT,
        );
    }

    /**
     * The documents that panel counts, on the same terms, for the list behind a line of it.
     *
     * @param  list<int>  $companies
     */
    private static function invoices(array $companies, CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return DB::table('invoices as moved')
            ->leftJoin('partners as business', static fn ($join) => $join
                ->whereRaw('business.odoo_id = coalesce(moved.commercial_partner_odoo_id, moved.partner_odoo_id)')
                ->on('business.odoo_connection_id', '=', 'moved.odoo_connection_id'))
            ->whereIn('moved.company_id', $companies)
            ->whereNull('moved.removed_at')
            ->where('moved.state', 'posted')
            ->whereIn('moved.move_type', Invoice::CUSTOMER_TYPES)
            ->whereBetween('moved.invoice_date', [$from->toDateString(), $to->toDateString()]);
    }

    /**
     * Money that moved, whoever it was with.
     *
     * @param  list<int>  $companies
     */
    private static function settled(array $companies, CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return DB::table('payments as moved')
            ->leftJoin('partners as contact', static fn ($join) => $join
                ->on('contact.odoo_id', '=', 'moved.partner_odoo_id')->on('contact.odoo_connection_id', '=', 'moved.odoo_connection_id'))
            ->leftJoin('partners as business', static fn ($join) => $join
                ->on('business.odoo_id', '=', 'contact.commercial_partner_odoo_id')->on('business.odoo_connection_id', '=', 'contact.odoo_connection_id'))
            ->whereIn('moved.company_id', $companies)
            ->whereNull('moved.removed_at')
            ->whereIn('moved.state', Payment::SETTLED_STATES)
            ->whereBetween('moved.date', [$from->toDateString(), $to->toDateString()]);
    }

    /**
     * Documents only: a payment for an invoice that is already counted would count it twice.
     *
     * @param  list<int>  $companies
     */
    private function withOwn(LegalEntity $entity, array $companies, CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return RelatedDealings::rows((int) $entity->id, $companies, $from, $to)
            ->join('related_parties as party', 'party.id', '=', 'dealing.party_id')
            ->where('party.legal_entity_id', $entity->id)
            ->whereNotNull('party.counterparty_legal_entity_id')
            ->where('dealing.what', 'document')
            ->where('dealing.state', RelatedDealings::POSTED);
    }

    private static function side(): string
    {
        return "CASE moved.payment_type WHEN 'inbound' THEN 'received' ELSE 'paid' END";
    }

    private static function in(Builder $query, string $column, string $country): Builder
    {
        return $country === DealingLine::NOWHERE
            ? $query->whereRaw('('.$column.') is null')
            : $query->whereRaw('('.$column.') = ?', [strtoupper($country)]);
    }

    private static function sum(string $currency): MoneySum
    {
        return new MoneySum($currency, CurrencyConverter::make());
    }

    private static function plus(Metric $one, Metric $other): Metric
    {
        return match (true) {
            ! $one->isAvailable() => $one,
            ! $other->isAvailable() => $other,
            default => Metric::ok($one->money()->plus($other->money())),
        };
    }

    private static function larger(Metric $one, Metric $other): Metric
    {
        return match (true) {
            ! $one->isAvailable() => $one,
            ! $other->isAvailable() => $other,
            default => $other->money()->compareTo($one->money()) > 0 ? $other : $one,
        };
    }
}
