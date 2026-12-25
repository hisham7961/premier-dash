<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Skills;

use App\Domain\Access\EntityClock;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\FactSource;
use App\Domain\Intelligence\Insights\Watch\SourcesStand;
use App\Domain\Intelligence\Insights\Watch\SourceStanding;
use App\Domain\Reporting\Definition\ReportDefinition;
use App\Domain\Strategy\Figures\CompanyFigures;
use App\Domain\Strategy\Ports\BooksOfACompany;
use Carbon\CarbonImmutable;

/**
 * How far the books behind an answer were read from Odoo. Of days after the last reading nothing is known, and a nought
 * for them would say that nothing happened. Made anew for each use of a skill, and looks each source up once.
 */
final class HowFarRead
{
    public const NOT_SINCE = 'books_not_read_since';

    public const NEVER = 'never_synced';

    public const NOT_YET = 'not_yet_measured';

    private const BOOKS = [FactSource::INVOICES, FactSource::RESULT_LINES];

    /** What the reports are read from that name no source of facts themselves. */
    private const OF_A_REPORT = [
        'accounting_entry_lines' => [FactSource::RESULT_LINES], 'ledger' => [FactSource::RESULT_LINES], 'budget_variance' => [FactSource::RESULT_LINES], 'kpi' => self::BOOKS,
        'cash_flow_forecast' => self::BOOKS, 'scenario_comparison' => self::BOOKS, 'related_parties' => [FactSource::INVOICES],
        'invoice_items' => [FactSource::INVOICE_LINES], 'invoice_taxes' => [FactSource::TAX_LINES], 'approved_rules' => [FactSource::TAX_LINES], 'shipments' => [FactSource::DELIVERIES],
        'inventory_balances' => [FactSource::INVENTORY], 'inventory_lots' => [FactSource::INVENTORY], 'smart_reorder' => [FactSource::INVENTORY, FactSource::SALES_LINES],
        'abc_analysis' => [FactSource::SALES_LINES], 'demand_forecast' => [FactSource::SALES_LINES],
        'subscription_renewals' => [FactSource::SUBSCRIPTIONS], 'subscription_movement' => [FactSource::SUBSCRIPTIONS], 'subscription_retention' => [FactSource::SUBSCRIPTIONS],
        // Kept here, or about the reading itself: how old the books are says nothing of them.
        'products' => [], 'company_tax_settings' => [], 'legal_obligations' => [], 'legal_entity_facts' => [], 'legal_filings' => [], 'legal_cases' => [], 'legal_rule_versions' => [],
        'data_quality' => [], 'sync_completeness' => [], 'odoo_reconciliation' => [], 'ai_benchmark' => [],
    ];

    private const OF_A_TOOL = [
        'financial_audit' => self::BOOKS, 'cash_flow_plan' => self::BOOKS, 'simulate_scenario' => [FactSource::SALES_LINES, ...self::BOOKS], 'business_insights' => [FactSource::SALES_ORDERS, ...self::BOOKS],
        'forecast' => [FactSource::SALES_LINES], 'concentration_analysis' => [FactSource::SALES_LINES], 'reorder_suggestions' => [FactSource::INVENTORY, FactSource::SALES_LINES],
        'subscription_intelligence' => [FactSource::SUBSCRIPTIONS], 'legal_tax_due' => [FactSource::TAX_LINES], 'legal_workpaper_pack' => [FactSource::TAX_LINES],
    ];

    /** @var array<string, array{0: CarbonImmutable|null, 1: bool}> by sources and books, {@see self::lastReading()} */
    private array $known = [];

    public function __construct(private readonly BooksOfACompany $books, private readonly SourcesStand $sources, private readonly EntityClock $clock) {}

    public function ofFigure(Part $part, string $id, DateRange $days): ReadSoFar
    {
        $source = CompanyFigures::restsOn($id);

        // How something stands on a day is still known as of the last reading.
        return $this->of($part, $source === null ? [] : [$source], CompanyFigures::standsOnOneDay($id) ? null : $days->startDate(), $days->endDate());
    }

    /** @return list<string>|null null for a report nobody named the source of */
    public static function sourcesOf(ReportDefinition $report): ?array
    {
        return self::OF_A_REPORT[$report->source] ?? (FactSource::valid($report->source) ? [$report->source] : null);
    }

    /** @return list<string> none for a tool that reads no books, or says itself how old they are */
    public static function sourcesOfATool(string $tool): array
    {
        return self::OF_A_TOOL[$tool] ?? [];
    }

    /**
     * @param  list<string>  $sources  as `FactSource` names them; none for what is not read from Odoo
     * @param  string|null  $from  the first day, or null for what says how something stands on the last
     * @param  string|null  $to  the last day, or null for today
     */
    public function of(Part $part, array $sources, ?string $from, ?string $to): ReadSoFar
    {
        $zone = $this->clock->zoneOf($part->company)['zone'];
        $today = $this->clock->today($part->company)->toDateString();
        $until = min($to ?? $today, $today);

        if ($from !== null && $from > $today) {
            return new ReadSoFar($today, self::NOT_YET, isNothing: true);
        }

        $books = match (true) {
            $sources === [] => [],
            $part->book === null => $this->books->of($part->company)->companyIds(),
            default => [$part->book['company_id']],
        };

        if ($books === []) {
            return new ReadSoFar($until);
        }

        [$last, $isWhole] = $this->lastReading($sources, $books);

        if ($last === null) {
            return new ReadSoFar($until, self::NEVER, isNothing: true, days: $from === null ? null : [0, self::between($from, $until) + 1]);
        }

        // A day that is over was read once its end was, and today as far as it has come.
        $enough = CarbonImmutable::parse($until, $zone)->startOfDay();
        $enough = $until < $today ? $enough->addDay() : $enough;

        if ($last->greaterThanOrEqualTo($enough)) {
            return new ReadSoFar($until, $isWhole ? null : self::NEVER);
        }

        $day = $last->setTimezone($zone)->toDateString();

        return new ReadSoFar(min($day, $until), self::NOT_SINCE.':'.$day, isNothing: $from !== null && $from > $day, days: $from === null ? null : [max(0, self::between($from, $day)), self::between($from, $until) + 1]);
    }

    /**
     * @param  list<string>  $sources
     * @param  list<int>  $books
     * @return array{0: CarbonImmutable|null, 1: bool} the oldest of the last readings, and whether each part was read at all
     */
    private function lastReading(array $sources, array $books): array
    {
        return $this->known[implode(',', $sources).' '.implode(',', $books)] ??= (function () use ($sources, $books): array {
            $stands = $this->sources->of($sources, $books);
            $last = array_filter(array_map(static fn (SourceStanding $one): ?CarbonImmutable => $one->lastRead, $stands));

            return [$last === [] ? null : min($last), array_all($stands, static fn (SourceStanding $one): bool => ! in_array($one->state, [SourceStanding::NEVER, SourceStanding::ARRIVING], true))];
        })();
    }

    private static function between(string $from, string $to): int
    {
        return (int) CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($to));
    }
}
