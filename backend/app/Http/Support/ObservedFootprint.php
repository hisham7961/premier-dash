<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\InvalidAnalyticsQuery;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Intelligence\ResultRow;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Profile\EntityOnADay;
use App\Models\Company;
use App\Models\LegalEntityFact;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Where the ERP saw an entity trade, beside where somebody says it trades.
 *
 * The two are shown together and neither is written into the other. An order from a country is not a
 * decision to sell there, and a market the owner names may have no order in it yet.
 *
 * Asked of the ordinary analytics engine, company by company, under the reader's own permissions
 * and companies. Two companies are never added: each may live in a different ERP account, where the
 * same customer is two records.
 */
final readonly class ObservedFootprint
{
    /** A year, so that a season is not taken for a market lost. */
    private const MONTHS = 12;

    /** What is counted, by which grouping, and the kind of fact it is laid beside. */
    private const SIDES = [
        LegalFactKey::CUSTOMER_COUNTRY => ['metrics' => ['invoice_count', 'customer_count'], 'by' => 'country'],
        LegalFactKey::SUPPLIER_COUNTRY => ['metrics' => ['purchase_order_count', 'supplier_count'], 'by' => 'supplier_country'],
    ];

    public function __construct(private QueryEngine $engine, private CompanyContext $companies) {}

    /**
     * @return array<string, mixed>
     */
    public function of(EntityOnADay $day, User $reader): array
    {
        $to = CarbonImmutable::parse($day->date);
        $from = $to->subMonthsNoOverflow(self::MONTHS)->addDay();
        $books = EntityBooks::verifiedCompanies($day->entity);
        $reached = array_values(array_intersect($books, $this->companies->ids()));

        return [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'books' => [
                'linked' => count($books),
                'to_confirm' => $day->companiesToConfirm,
                // Held by somebody else. What they show is not shown, and that it is not is said.
                'out_of_reach' => count($books) - count($reached),
            ],
            'sides' => array_map(
                fn (string $kind): array => $this->side($day, $kind, $reached, $from, $to, $reader),
                array_keys(self::SIDES),
            ),
        ];
    }

    /**
     * @param  list<int>  $companies
     * @return array<string, mixed>
     */
    private function side(EntityOnADay $day, string $kind, array $companies, CarbonImmutable $from, CarbonImmutable $to, User $reader): array
    {
        $stated = $day->ofKind($kind);
        $seen = [];
        $refused = null;

        foreach ($companies as $company) {
            $rows = $this->rows($kind, $company, $from, $to, $reader);

            if (is_string($rows)) {
                $refused = $rows;

                break;
            }

            foreach ($rows as $row) {
                $seen[] = ['company_id' => $company] + $row;
            }
        }

        $countries = collect($seen)->pluck('country')->filter()->unique();
        $said = $stated->map(static fn (LegalEntityFact $fact): string => strtoupper((string) ($fact->value['country'] ?? '')))->filter()->unique();
        $known = $refused === null && $companies !== [];

        return [
            'about' => $kind,
            ...Words::name('legal_entities.asked.'.$kind),
            'stated' => [
                'provenance' => $stated->pluck('provenance')->unique()->values()->all(),
                'countries' => $said->sort()->values()->all(),
            ],
            'observed' => [
                'provenance' => LegalFactKey::OBSERVED,
                // Not permitted, nobody linked, or read. An empty list means it was read and is empty.
                'state' => match (true) {
                    $refused !== null => 'withheld',
                    $companies === [] => 'unknown',
                    default => 'read',
                },
                'metrics' => self::SIDES[$kind]['metrics'],
                'rows' => $seen,
                'companies' => self::namesOf($companies),
            ],
            // Both only where the books were read. Without them the difference is not known.
            'seen_and_not_stated' => $known ? $countries->diff($said)->sort()->values()->all() : null,
            'stated_and_not_seen' => $known ? $said->diff($countries)->sort()->values()->all() : null,
        ];
    }

    /**
     * @return list<array{country: ?string, country_name: ?string, figures: array<string, Metric>}>|string
     *                                                                                                     the rows, or the reason they were not given
     */
    private function rows(string $kind, int $company, CarbonImmutable $from, CarbonImmutable $to, User $reader): array|string
    {
        ['metrics' => $metrics, 'by' => $by] = self::SIDES[$kind];
        $range = DateRange::of($from, $to);
        $allowed = array_values(array_filter($metrics, fn (string $metric): bool => $this->asks($metric, $by, $range, $reader) !== null));

        if ($allowed === []) {
            return 'not_permitted';
        }

        $query = AnalyticsQuery::fromArray([
            'metrics' => $allowed, 'dimensions' => [$by], 'limit' => AnalyticsQuery::MAX_LIMIT, 'totals' => false,
        ], $reader, $range);
        $context = MetricContext::from($this->companies, $range)->withCompanies([$company]);

        return array_map(static fn (ResultRow $row): array => [
            // A record with no country is a row of its own: it is where nobody knows.
            'country' => is_string($row->keys[$by] ?? null) ? strtoupper((string) $row->keys[$by]) : null,
            'country_name' => $row->labels[$by] ?? null,
            'figures' => $row->metrics,
        ], $this->engine->run($query, $context)->rows);
    }

    /** The question, or null where this reader may not ask it. */
    private function asks(string $metric, string $by, DateRange $range, User $reader): ?AnalyticsQuery
    {
        try {
            return AnalyticsQuery::fromArray(['metrics' => [$metric], 'dimensions' => [$by]], $reader, $range);
        } catch (InvalidAnalyticsQuery $refusal) {
            if ($refusal->status === 403) {
                return null;
            }

            throw $refusal;
        }
    }

    /**
     * @param  list<int>  $companies
     * @return list<array{id: int, name: string, connection_id: int}>
     */
    private static function namesOf(array $companies): array
    {
        return Company::query()->whereIn('id', $companies)->orderBy('id')->get()
            ->map(static fn (Company $company): array => [
                'id' => (int) $company->id,
                'name' => $company->displayName(),
                'connection_id' => (int) $company->odoo_connection_id,
            ])->all();
    }
}
