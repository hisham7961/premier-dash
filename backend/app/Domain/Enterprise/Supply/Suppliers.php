<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Supply;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\Reorder\LeadTime;
use App\Domain\Intelligence\Supply\SupplierScore;
use App\Domain\Money\Money;
use App\Domain\Strategy\Said;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Suppliers as their orders show them: days, prices, what was missing and refused, and a score that says what it is made of. */
final readonly class Suppliers
{
    /** Days back that count for a supplier. */
    public const BACK = 365;

    /** A price that moved by no more than this, of a hundred, has not moved. */
    private const AS_BEFORE = 1;

    public function __construct(private Rates $rates, private SupplyRules $rules) {}

    /** @return array{0: string, 1: string} */
    public static function year(): array
    {
        $today = BusinessTime::today();

        return [$today->subDays(self::BACK)->toDateString(), $today->toDateString()];
    }

    /**
     * @param  non-empty-list<int>  $companies
     * @param  list<Purchase>  $purchases
     * @return list<Supplier> the one from whom most was ordered first
     */
    public function of(array $companies, array $purchases, ?string $currency): array
    {
        $by = [];

        foreach ($purchases as $one) {
            if ($one->state !== 'cancelled' && $one->state !== 'asked') {
                $by[$one->company.'|'.$one->supplier][] = $one;
            }
        }

        [$bad, $found] = [self::defects($companies), []];

        foreach ($by as $key => $its) {
            $found[] = $this->one($its, $currency ?? $this->rates->ownOf($its[0]->company), $bad[$key] ?? null);
        }

        usort($found, static fn (Supplier $one, Supplier $other): int => BigDecimal::of($other->worth->decimal() ?? '-1')->compareTo($one->worth->decimal() ?? '-1') ?: $other->orders <=> $one->orders);

        return $found;
    }

    /** @param  non-empty-list<Purchase>  $its  the last first */
    private function one(array $its, string $currency, ?string $bad): Supplier
    {
        $today = BusinessTime::today()->toDateString();
        $weights = $this->rules->weights($its[0]->company);
        [$inTime, $days, $worth, $none] = [[], [], Money::zero($currency), 0];
        [$ordered, $came, $settled, $received, $refused, $isAsked] = [BigDecimal::zero(), BigDecimal::zero(), 0, BigDecimal::zero(), BigDecimal::zero(), 0];

        foreach (array_reverse($its) as $one) {
            $in = $one->cameInTime($today);
            $inTime[] = $in;

            if ($one->receivedOn !== null && $one->receivedOn >= $one->orderedOn) {
                $days[] = (int) CarbonImmutable::parse($one->orderedOn)->diffInDays(CarbonImmutable::parse($one->receivedOn));
            }

            $paid = $one->worth();
            $money = $paid === null ? null : $this->rates->turned($one->company, (string) $paid, $one->currency, $currency, $one->orderedOn);
            $money === null ? $none++ : $worth = $worth->plus($money);

            // What is still on its way and not late is neither kept nor missed yet.
            if (! $one->isOpen() || $in === false) {
                $lines = array_filter($one->lines, static fn (array $line): bool => $line['received'] !== null);
                $settled += $lines === [] ? 0 : 1;

                foreach ($lines as $line) {
                    $ordered = $ordered->plus($line['ordered']);
                    $came = $came->plus(BigDecimal::min($line['received'], $line['ordered']));
                }
            }

            foreach ($one->lines as $line) {
                if ($line['refused'] !== null || $bad !== null) {
                    $received = $received->plus($line['received'] ?? '0');
                    $refused = $refused->plus($line['refused'] ?? '0');
                    $isAsked += BigDecimal::of($line['received'] ?? '0')->isPositive() ? 1 : 0;
                }
            }
        }

        $refused = BigDecimal::min($received, $refused->plus($bad ?? '0'));
        [$moves, $again, $kept] = self::prices($its);
        $timed = array_filter($inTime, static fn (?bool $one): bool => $one !== null);
        $told = array_filter([
            'quality' => ['cases' => $isAsked, 'good' => (string) $received->minus($refused), 'all' => (string) $received], 'price' => ['cases' => $again, 'good' => (string) $kept, 'all' => (string) $again],
            'fulfilment' => ['cases' => $settled, 'good' => (string) $came, 'all' => (string) $ordered], 'reliability' => ['cases' => count($timed), 'good' => (string) count(array_filter($timed)), 'all' => (string) count($timed)],
        ], static fn (array $one): bool => $one['cases'] > 0 && BigDecimal::of($one['all'])->isPositive());
        $ofAll = Metric::ok($worth);

        return new Supplier(
            $its[0]->company, $its[0]->supplier, $its[0]->supplierName, str_starts_with($its[0]->supplier, 'thing:') ? (int) substr($its[0]->supplier, 6) : null, count($its), count(array_filter($its, static fn (Purchase $one): bool => $one->isOpen())),
            count(array_filter($its, static fn (Purchase $one): bool => $one->isOpen() && $one->cameInTime($today) === false)),
            match (true) {
                $none === count($its) => Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE), $none > 0 => $ofAll->doubted(self::without($none)->in('en'), self::without($none)->in('ar')), default => $ofAll
            },
            $told, $weights === null ? SupplierScore::of($told) : SupplierScore::of($told, $weights['weights']), $weights['version'] ?? null,
            $days, $days === [] ? null : LeadTime::from($days, LeadTime::MEASURED_SUPPLIER, null, $its[0]->supplierName), array_find(array_map(static fn (Purchase $one): ?int => $one->termsDays, $its), static fn (?int $one): bool => $one !== null),
            (string) $ordered->minus($came), (string) $refused, $moves,
        );
    }

    private static function without(int $n): Said
    {
        return Said::of('enterprise_supply.sum_without', ['n' => $n]);
    }

    /**
     * Each article beside the time before it, in one currency.
     *
     * @param  non-empty-list<Purchase>  $its  the last first
     * @return array{0: list<array{article: string, name: string, was: string, is: string, currency: string, percent: string, on: string}>, 1: int, 2: int} what the last time changed, how often something was bought again, and how often of that it was not dearer
     */
    private static function prices(array $its): array
    {
        [$last, $moves, $again, $kept] = [[], [], 0, 0];

        foreach (array_reverse($its) as $one) {
            foreach ($one->lines as $line) {
                if ($line['price'] === null || $one->currency === null || BigDecimal::of($line['price'])->isZero()) {
                    continue;
                }

                $key = $line['article'].'|'.$one->currency;

                if (isset($last[$key])) {
                    $percent = BigDecimal::of($line['price'])->minus($last[$key])->multipliedBy(100)->dividedBy($last[$key], 1, RoundingMode::HalfUp);
                    $again++;
                    $kept += $percent->isGreaterThan(self::AS_BEFORE) ? 0 : 1;
                    $moves[$key] = $percent->abs()->isGreaterThan(self::AS_BEFORE)
                        ? ['article' => $line['article'], 'name' => $line['name'], 'was' => $last[$key], 'is' => $line['price'], 'currency' => $one->currency, 'percent' => (string) $percent, 'on' => $one->orderedOn] : null;
                }

                $last[$key] = $line['price'];
            }
        }

        return [array_values(array_filter($moves)), $again, $kept];
    }

    /**
     * Pieces found bad by somebody and laid to a supplier.
     *
     * @param  non-empty-list<int>  $companies
     * @return array<string, string> by company and supplier
     */
    private static function defects(array $companies): array
    {
        return DB::table('fabric_defects as d')->whereIn('d.legal_entity_id', $companies)->whereNull('d.gone_at')->whereNotNull('d.supplier_key')->whereIn('d.kind', ['damaged', 'faulty', 'wrong', 'expired'])->whereIn('d.stage', ['inbound', 'storage', 'customer'])
            ->where('d.on_day', '>=', self::year()[0])
            ->leftJoin('fabric_entity_links as l', static fn (object $on): object => $on->on('l.legal_entity_id', '=', 'd.legal_entity_id')->where('l.kind', 'supplier')->on('l.connect_source_id', '=', 'd.connect_source_id')->on('l.key', '=', 'd.supplier_key')->where('l.state', 'linked')->whereNull('l.valid_to'))
            ->groupByRaw("d.legal_entity_id, coalesce('thing:' || l.fabric_entity_id, d.connect_source_id || ':' || d.supplier_key)")->selectRaw("d.legal_entity_id || '|' || coalesce('thing:' || l.fabric_entity_id, d.connect_source_id || ':' || d.supplier_key) as at, sum(d.quantity) as pieces")
            ->pluck('pieces', 'at')->map(strval(...))->all();
    }
}
