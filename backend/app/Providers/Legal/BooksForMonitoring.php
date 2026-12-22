<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Kpi\SalesMetrics;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Freshness;
use App\Domain\Intelligence\Audit\AuditScope;
use App\Domain\Intelligence\Audit\BooksAudit;
use App\Domain\Intelligence\Audit\CheckResult;
use App\Domain\Legal\Monitoring\Watch\ReadsTheBooks;
use App\Models\Company;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * The sales figures and the ledger checks, for a scheduled look that runs on nobody's behalf.
 *
 * It answers only for a company the look was already held to: asked about any other, it says the
 * books could not be read. What is found names what it costs to be told, and the notices ask that of
 * everybody they might tell.
 */
final class BooksForMonitoring implements ReadsTheBooks
{
    public const SALES_NEVER_READ = 'orders_were_never_read';

    public const RATE_MISSING = 'the_sales_could_not_be_stated_in_one_currency';

    public const NOTHING_BEFORE = 'there_were_no_sales_to_compare_with';

    /** @var array<string, array{found: list<array{check: string, needs: ?string}>, not_run: list<string>}> */
    private array $ledgers = [];

    public function __construct(
        private readonly SalesMetrics $sales,
        private readonly BooksAudit $audit,
        private readonly CompanyContext $companies,
    ) {}

    public function salesMovement(int $companyId, string $from, string $to): array
    {
        if (! $this->mayRead($companyId)) {
            return ['percent' => null, 'why' => self::COULD_NOT];
        }

        if (! Freshness::hasEverSynced(['sales_orders'], [$companyId])) {
            return ['percent' => null, 'why' => self::SALES_NEVER_READ];
        }

        $days = (int) CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($to)) + 1;
        $stretch = MetricContext::from(
            $this->companies,
            DateRange::of($from, $to),
            (string) Company::query()->whereKey($companyId)->value('currency_code'),
        )->withCompanies([$companyId]);

        $now = $this->sales->confirmedOrderValue($stretch);
        $then = $this->sales->confirmedOrderValue($stretch->withRange(DateRange::of(
            CarbonImmutable::parse($from)->subDays($days)->toDateString(),
            CarbonImmutable::parse($from)->subDay()->toDateString(),
        )));

        if (! $now->isAvailable() || ! $then->isAvailable()) {
            return ['percent' => null, 'why' => self::RATE_MISSING];
        }

        $earlier = BigDecimal::of($then->decimal());

        if (! $earlier->isPositive()) {
            return ['percent' => null, 'why' => self::NOTHING_BEFORE];
        }

        return [
            'percent' => (string) BigDecimal::of($now->decimal())
                ->minus($earlier)
                ->multipliedBy(100)
                ->dividedBy($earlier, 2, RoundingMode::HalfUp),
            'why' => null,
        ];
    }

    public function ledger(int $companyId, string $from, string $to): array
    {
        if (! $this->mayRead($companyId)) {
            return ['found' => [], 'not_run' => [self::COULD_NOT]];
        }

        // One company at a time: the tax check among these reads the companies in scope, and a scope
        // of two would lay one's disagreement at the other's door.
        return $this->ledgers["{$companyId}:{$from}:{$to}"] ??= $this->companies->runOver(
            [$companyId],
            fn (): array => $this->examined($companyId, $from, $to),
        );
    }

    private function mayRead(int $companyId): bool
    {
        return $this->companies->answersOnNobodysBehalf() && $this->companies->allows($companyId);
    }

    /** @return array{found: list<array{check: string, needs: ?string}>, not_run: list<string>} */
    private function examined(int $companyId, string $from, string $to): array
    {
        $scope = new AuditScope([$companyId], DateRange::of($from, $to), 1);
        $found = [];
        $notRun = [];

        foreach ($this->audit->checks() as $check) {
            $result = $check->examine($scope);

            if (! $result->ran()) {
                $notRun[] = $check->key();
            } elseif ($result->status === CheckResult::FOUND) {
                $found[] = ['check' => $check->key(), 'needs' => $check->permission()];
            }
        }

        return ['found' => $found, 'not_run' => $notRun];
    }
}
