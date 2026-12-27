<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Fabric\Contracts\Covered;
use App\Domain\Fabric\Contracts\TellsHowFarASourceGoes;
use App\Domain\Strategy\Center\InsideOneCompany;
use App\Domain\Strategy\Center\Turns;
use App\Domain\Strategy\Guard\GuardianDesk;
use App\Domain\Strategy\Guard\GuardLook;
use App\Domain\Strategy\Guard\Questions;
use App\Domain\Strategy\Profile\Knowledge;
use App\Models\ConnectSource;
use App\Models\LegalEntity;
use App\Models\StrategyGuardian;
use App\Models\StrategyGuardRun;
use App\Models\StrategyIncident;
use App\Models\WorkTurn;
use Carbon\CarbonImmutable;
use Closure;

/** A company of the invented world whose sources are connected and whose guardians look, day after day. */
trait WatchedByGuardians
{
    use AsksForFigures;
    use EnterpriseWorld;

    /** @var array<string, ConnectSource> */
    private array $of;

    /** What each source tells of, by its name in the world. */
    private const TELLS = [
        'store' => ['orders', 'returns', 'listings', 'promotions', 'stock'], 'storeTwo' => ['orders', 'returns'], 'ads' => ['campaigns', 'creatives', 'ad_days'], 'gateway' => ['charges', 'refunds', 'disputes', 'payouts', 'balances'], 'bank' => ['movements', 'balances'],
        'carrier' => ['parcels'], 'project' => ['cost_lines', 'resources', 'service_checks', 'incidents', 'work_items', 'usage_days', 'subscriptions'], 'table' => ['supplies', 'freights'],
    ];

    private const EVERYTHING = [
        P::STRATEGY_PREPARE, P::STRATEGY_VIEW_FINANCE, P::ENTERPRISE_VIEW_MARKETING, P::ENTERPRISE_VIEW_COMMERCE, P::ENTERPRISE_VIEW_TREASURY, P::ENTERPRISE_VIEW_BANK_DETAILS, P::ENTERPRISE_VIEW_SUPPLY, P::ENTERPRISE_VIEW_TECHNOLOGY,
        P::ENTERPRISE_VIEW_OPERATIONS, P::ENTERPRISE_VIEW_TRUST, P::FINANCE_VIEW, P::FINANCE_VIEW_PROFIT, P::SALES_VIEW, P::SALES_VIEW_CUSTOMERS, P::PURCHASES_VIEW, P::INVENTORY_VIEW,
    ];

    /** @param  list<string>|null  $permissions */
    private function watchFrom(string $morning = '2026-06-15 07:00:00', ?array $permissions = null): void
    {
        $this->travelTo(CarbonImmutable::parse($morning, 'Asia/Kuwait'));
        $this->openTheEnterprise($permissions ?? self::EVERYTHING);
        $this->of = $this->sources($this->ours);
        $this->everythingIsReadSince('2025-01-01');
        $this->reads();
    }

    /**
     * How far each source is read, with those that differ by its name.
     *
     * @param  array<string, Closure(string): Covered>  $otherwise  the name of a source in the world and what stands there for one of its datasets
     */
    private function reads(array $otherwise = []): void
    {
        $this->app->instance(TellsHowFarASourceGoes::class, new readonly class(self::TELLS, self::SOURCES, $otherwise) implements TellsHowFarASourceGoes
        {
            /**
             * @param  array<string, list<string>>  $tells
             * @param  array<string, array{0: string, 1: string, 2: string}>  $sources
             * @param  array<string, Closure>  $otherwise
             */
            public function __construct(private array $tells, private array $sources, private array $otherwise) {}

            public function of(int $source, string $dataset): Covered
            {
                $one = ConnectSource::query()->withoutLegalEntityScope()->with(['account' => static fn ($its) => $its->withoutLegalEntityScope()])->findOrFail($source);
                $name = array_find_key($this->sources, static fn (array $its): bool => $its[0] === $one->account->provider && $its[2] === $one->key);

                return isset($this->otherwise[$name]) ? ($this->otherwise[$name])($source, $dataset)
                    : new Covered($source, $dataset, Covered::WHOLE, CarbonImmutable::parse('2025-01-01'), CarbonImmutable::now(), wholeAt: CarbonImmutable::now());
            }

            public function among(array $companies, ?string $dataset = null): array
            {
                $found = [];

                foreach (ConnectSource::query()->withoutLegalEntityScope()->with(['account' => static fn ($its) => $its->withoutLegalEntityScope()])->whereIn('legal_entity_id', $companies)->orderBy('id')->get() as $one) {
                    $name = array_find_key($this->sources, static fn (array $its): bool => $its[0] === $one->account->provider && $its[2] === $one->key);

                    foreach ($this->tells[$name] ?? [] as $its) {
                        if ($dataset === null || $dataset === $its) {
                            $found[] = $this->of((int) $one->id, $its);
                        }
                    }
                }

                return $found;
            }
        });
    }

    /** Turns guardians on, as somebody would by hand. @param  array<string, mixed>  $as */
    private function turnOn(array|string $which, ?LegalEntity $company = null, array $as = []): void
    {
        $company ??= $this->ours;
        $this->unattended($company, function () use ($which, $company, $as): void {
            app(GuardianDesk::class)->of(Knowledge::none($company));
            StrategyGuardian::query()->whereIn('guardian', (array) $which)->get()->each(static fn (StrategyGuardian $one) => $one->forceFill(['is_on' => true, ...$as])->save());
        });
    }

    /** Only these look: what the books of the company say is asked elsewhere. */
    private function only(array|string $which, ?LegalEntity $company = null): void
    {
        $company ??= $this->ours;
        $this->turnOn($which, $company);
        $this->unattended($company, static fn () => StrategyGuardian::query()->whereNotIn('guardian', (array) $which)->update(['is_on' => false]));
    }

    private function look(?LegalEntity $company = null): ?WorkTurn
    {
        $company ??= $this->ours;

        foreach (app(Turns::class)->due($company) as $one) {
            if ($one['part']->name() === GuardLook::NAME) {
                return app(Turns::class)->take((int) $company->id, GuardLook::NAME, $one['slot']);
            }
        }

        return null;
    }

    /** @return array<string, string> what each question of the last look of a guardian came to */
    private function checks(string $which, ?LegalEntity $company = null): array
    {
        return array_column($this->lastRun($which, $company)->checks, 'state', 'question');
    }

    private function lastRun(string $which, ?LegalEntity $company = null): StrategyGuardRun
    {
        return $this->unattended($company ?? $this->ours, static fn (): StrategyGuardRun => StrategyGuardRun::query()->where('guardian', $which)->orderByDesc('id')->firstOrFail());
    }

    private function incident(string $cause, ?LegalEntity $company = null): ?StrategyIncident
    {
        return $this->unattended($company ?? $this->ours, static fn (): ?StrategyIncident => StrategyIncident::query()->where('cause', $cause)->orderBy('id')->first());
    }

    /** @return list<string> the causes of what is open, in the order they were found */
    private function open(?LegalEntity $company = null): array
    {
        return $this->unattended($company ?? $this->ours, static fn (): array => StrategyIncident::query()->whereIn('state', StrategyIncident::LIVE)->orderBy('id')->pluck('cause')->all());
    }

    /** What one question says now, without a guardian. @param  array<string, string>  $limits */
    private function ask(string $key, array $limits = [], ?LegalEntity $company = null, int $days = 28): mixed
    {
        $company ??= $this->ours;
        $today = CarbonImmutable::now('Asia/Kuwait');

        return app(InsideOneCompany::class)->run($company, static fn (): mixed => app(Questions::class)->detector($key)->tuned($limits)->detect(
            MetricContext::from(app(CompanyContext::class), DateRange::of($today->subDays($days)->toDateString(), $today->subDay()->toDateString()), 'KWD'), null,
        ));
    }

    /** Orders of one day, each with one article that cost something. */
    private function sells(string $day, int $orders, string $total = '10.000', ?string $cost = '4.000', array $as = [], array $line = [], string|ConnectSource $in = 'store'): void
    {
        $rows = [];

        for ($at = 1; $at <= $orders; $at++) {
            $rows[] = [
                'key' => "{$day}-{$at}", 'number' => str_replace('-', '', $day).$at, 'placed_at' => $day.'T09:00:00Z', 'state' => 'completed', 'payment_state' => 'paid', 'pay_way' => 'card', 'currency' => 'KWD', 'total' => $total, 'tax' => '0', 'is_tax_inside' => true, ...$as,
                'children' => ['order_lines' => [['key' => 'l1', 'product_key' => 'p1', 'sku' => 'SKU-1', 'name' => 'Article 1', 'quantity' => 1, 'unit_price' => $total, 'total' => $total, ...($cost === null ? [] : ['cost' => $cost]), ...$line]]],
            ];
        }

        $rows === [] || $this->takeIn($in instanceof ConnectSource ? $in : $this->of[$in], 'orders', $rows);
    }

    /** What one campaign spent, day after day. @param  array<string, mixed>  $as */
    private function spends(string $from, string $to, string $aDay, string $campaign = 'c-1', array $as = []): void
    {
        $this->everyDay($from, $to, fn (string $day) => $this->takeIn($this->of['ads'], 'ad_days', [['key' => "{$campaign}/{$day}", 'on_day' => $day, 'campaign_key' => $campaign, 'currency' => 'KWD', 'spend' => $aDay, 'shown' => 5000, 'clicks' => 100, 'is_final' => true, ...$as]]));
    }

    /** What the payment company kept of each order of a day. */
    private function keeps(string $day, int $orders, string $fee, string $total = '10.000'): void
    {
        $this->takeIn($this->of['gateway'], 'charges', array_map(static fn (int $at): array => [
            'key' => "ch-{$day}-{$at}", 'state' => 'captured', 'amount' => $total, 'captured' => $total, 'fee' => $fee, 'currency' => 'KWD', 'made_at' => $day.'T09:05:00Z', 'order_key' => "{$day}-{$at}", 'order_number' => str_replace('-', '', $day).$at,
        ], range(1, $orders)));
    }

    /** @param  Closure(string $day, int $at): void  $each */
    private function everyDay(string $from, string $until, Closure $each): void
    {
        for ($day = CarbonImmutable::parse($from), $at = 0; $day->toDateString() <= $until; $day = $day->addDay(), $at++) {
            $each($day->toDateString(), $at);
        }
    }

    private function guardAt(string $path = '', ?LegalEntity $company = null): string
    {
        return '/api/v1/strategy/companies/'.($company ?? $this->ours)->id.'/guard'.$path;
    }
}
