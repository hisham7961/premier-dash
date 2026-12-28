<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Terms;

use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Enterprise\Commerce\SellingAudit;
use App\Domain\Enterprise\Supply\Purchase;
use App\Domain\Enterprise\Supply\Stock;
use App\Domain\Enterprise\Technology\HowItHeld;
use App\Domain\Enterprise\Technology\SubscribedFigures;
use App\Domain\Enterprise\Technology\Watched;
use App\Domain\Fabric\Contracts\Span;
use App\Domain\Fabric\Identity\Keys;
use App\Domain\Intelligence\Agreements\Bargain;
use App\Domain\Intelligence\Agreements\HowLate;
use App\Domain\Intelligence\Agreements\Period;
use App\Domain\Intelligence\Commerce\Charged;
use App\Domain\Intelligence\Commerce\CommercialAudit;
use App\Domain\Intelligence\FactSource;
use App\Domain\Intelligence\Technology\ServiceLevel;
use App\Domain\Intelligence\Told\ToldSources;
use App\Domain\Money\Money;
use App\Domain\Support\ReadOnce;
use App\Models\EnterpriseTerm;
use App\Models\LegalEntity;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * What happened in some days, against what the verified terms of those days say. It is looked for each time it is asked and
 * kept nowhere: what somebody corrected since is not found again. What cannot be told is a gap with its reason, and no
 * finding: that nobody says when goods came is not that they came in time.
 */
final readonly class WhatStandsOut
{
    /** A service is promised by the month, and of many months the last ones are looked at. */
    private const int MONTHS = 3;

    public function __construct(private Reckoning $reckoning, private EntityClock $clock, private Watched $watched, private SubscribedFigures $hours) {}

    /**
     * @param  ?User  $reader  null only for unattended work, which hands nothing over without asking whoever is told
     * @param  list<string>  $kinds  of `Aside::KINDS`
     */
    public function in(LegalEntity $company, MetricContext $context, ?User $reader, array $kinds = Aside::KINDS): Comparison
    {
        [$from, $to] = [$context->range->startDate(), $context->range->endDate()];

        return ReadOnce::of("beside the terms of {$company->id} for {$reader?->id} ".$context->range->key().implode(',', $kinds), function () use ($company, $context, $reader, $kinds, $from, $to): Comparison {
            [$found, $gaps] = [[], []];

            foreach (Terms::speaking([(int) $company->id], $reader, $from, $to) as $term) {
                foreach (self::asked($term) as $kind) {
                    if (! in_array($kind, $kinds, true)) {
                        continue;
                    }

                    $its = match ($kind) {
                        Aside::PAID_ABOVE => $this->prices($term, $reader, $from, $to), Aside::NOT_CREDITED, Aside::BELOW_LEAST => $this->counted($term, $reader, $from, $to), Aside::CAME_LATE => $this->deliveries($term, $reader, $from, $to),
                        Aside::DUE_EARLIER => $this->bills($term, $reader, $from, $to), Aside::TOOK_MORE => $this->fees($term, $context, $reader), Aside::DOWN_LONGER => $this->services($term, $company, $reader, $from, $to), Aside::SOLD_WHERE_ANOTHER_DOES => $this->countries($term, $context, $reader),
                    };

                    foreach (is_string($its) ? [['why' => $its]] : $its as $one) {
                        $one instanceof Aside ? $found[] = $one : $gaps[] = ['term' => $term, 'why' => $one['why'], 'number' => $one['number'] ?? null];
                    }
                }
            }

            usort($found, static fn (Aside $a, Aside $b): int => [$b->on, $a->key] <=> [$a->on, $b->key]);

            return new Comparison($found, $gaps);
        });
    }

    /** @return list<string> what a term can be held against */
    private static function asked(EnterpriseTerm $term): array
    {
        return match ($term->kind) {
            EnterpriseTerm::PRICE_LIST => [Aside::PAID_ABOVE], EnterpriseTerm::REBATE, EnterpriseTerm::BONUS => [Aside::NOT_CREDITED], EnterpriseTerm::LEAST => [Aside::BELOW_LEAST], EnterpriseTerm::DELIVERY => [Aside::CAME_LATE],
            EnterpriseTerm::PAYMENT => [Aside::DUE_EARLIER], EnterpriseTerm::COMMISSION, EnterpriseTerm::FEE => [Aside::TOOK_MORE], EnterpriseTerm::SERVICE => [Aside::DOWN_LONGER], EnterpriseTerm::EXCLUSIVE => [Aside::SOLD_WHERE_ANOTHER_DOES], default => [],
        };
    }

    /**
     * An order has the prices of the day it was placed. One that names an article the list does not have is no finding.
     *
     * @return list<Aside|array{why: string, number?: int}>|string
     */
    private function prices(EnterpriseTerm $term, ?User $reader, string $from, string $to): array|string
    {
        $why = Bought::whyNot($term, $reader) ?? ($term->body['tax'] === Bargain::GROSS ? 'prices_with_tax' : null);

        if ($why !== null) {
            return $why;
        }

        [$found, $apart] = [[], ['not_on_the_list' => 0, 'price_unknown' => 0, 'pieces_unknown' => 0, 'order_without_lines' => 0, 'another_currency' => 0]];

        foreach (self::orders($term, $from, $to) as $order) {
            if ($order->currency !== $term->body['currency']) {
                $apart['another_currency']++;

                continue;
            }

            [$more, $lines] = [BigDecimal::zero(), 0];
            $apart['pieces_unknown'] += count($order->uncounted);
            $apart['order_without_lines'] += $order->lines === [] && $order->uncounted === [] ? 1 : 0;

            foreach ($order->lines as $line) {
                $agreed = PriceTable::priceOf($term, $line['article'], $line['ordered']);
                $over = $agreed === null || $line['price'] === null ? null : BigDecimal::of($line['price'])->minus($agreed);
                $over === null && $apart[$agreed === null ? 'not_on_the_list' : 'price_unknown']++;

                if ($over?->isPositive() === true) {
                    [$more, $lines] = [$more->plus($over->multipliedBy($line['ordered'])), $lines + 1];
                }
            }

            $worth = Money::of($more, (string) $order->currency)->rounded();
            $lines > 0 && $worth->isPositive() && $found[] = new Aside(Aside::PAID_ABOVE, "{$term->id}-{$order->origin}-{$order->key}", $term, $order->orderedOn, $order->number, ['lines' => $lines, 'of' => count($order->lines) + count($order->uncounted)], $worth, $order->link);
        }

        return [...$found, ...self::gapsOf($apart)];
    }

    /** @return list<Aside|array{why: string, number?: int}>|string */
    private function counted(EnterpriseTerm $term, ?User $reader, string $from, string $to): array|string
    {
        $its = $this->reckoning->of($term, new Span(CarbonImmutable::parse($from), CarbonImmutable::parse($to)), $reader);

        if ($its->why !== null) {
            return $its->why === 'not_of_these_days' ? [] : $its->why;
        }

        [$found, $untold] = [[], 0];

        foreach ($its->periods() as $one) {
            // Nobody can ask for what the days that still run may bring.
            if (in_array(Period::STILL_RUNS, $one->because, true)) {
                continue;
            }

            $days = ['from' => $one->stretch->from, 'to' => $one->stretch->to, 'sure' => $one->because === [] ? 1 : 0];

            if ($term->kind !== EnterpriseTerm::LEAST) {
                $one->open?->isPositive() === true && $found[] = new Aside(Aside::NOT_CREDITED, "{$term->id}-{$one->stretch->from}", $term, $one->stretch->to, null, $days, $one->open);
            } elseif (in_array(Period::NOT_TOLD, $one->because, true)) {
                // That nobody told of these days is not that too little was bought on them.
                $untold += $one->short?->isPositive() === true ? 1 : 0;
            } elseif ($one->short?->isPositive() === true) {
                $found[] = new Aside(Aside::BELOW_LEAST, "{$term->id}-{$one->stretch->from}", $term, $one->stretch->to, null, $days, $term->body['measure'] === Bargain::PIECES ? null : Money::of($one->short, $term->body['currency'])->rounded());
            }
        }

        return [...$found, ...self::gapsOf(['days_not_told' => $untold])];
    }

    /**
     * Days of work leave out the two days of a weekend; where the clause does not say which days it means they are taken for
     * that, for they are the longer. An order that never came is late as well.
     *
     * @return list<Aside|array{why: string, number?: int}>|string
     */
    private function deliveries(EnterpriseTerm $term, ?User $reader, string $from, string $to): array|string
    {
        $why = Bought::whyNot($term, $reader);

        if ($why !== null) {
            return $why;
        }

        [$found, $untold, $today] = [[], 0, $this->clock->today($term->legalEntity)->toDateString()];

        foreach (self::orders($term, $from, $to) as $order) {
            if ($order->state === 'received' && $order->receivedOn === null) {
                $untold++;

                continue;
            }

            $lastDay = HowLate::lastDay($order->orderedOn, $term->body['days'], $term->body['of_work'] ?? true);
            $late = HowLate::days($lastDay, $order->receivedOn, $today) ?? 0;

            if ($late > 0) {
                $credit = self::creditFor('late_delivery', $term, $reader, $order->orderedOn);
                $worth = $order->worth();
                $found[] = new Aside(
                    Aside::CAME_LATE, "{$term->id}-{$order->origin}-{$order->key}", $term, $order->receivedOn ?? $today, $order->number, ['days' => $late, 'last' => $lastDay, 'here' => $order->receivedOn === null ? 0 : 1],
                    $credit === null || $worth === null || $order->currency === null ? null : HowLate::credit(Money::of($worth, $order->currency), $credit->body['percent'], $credit->body['per'], $late, $credit->body['is_begun'] ?? false, $credit->body['most_percent'] ?? null), $order->link, $credit,
                );
            }
        }

        return [...$found, ...self::gapsOf(['no_day_it_came' => $untold])];
    }

    /** @return list<Aside|array{why: string, number?: int}>|string */
    private function bills(EnterpriseTerm $term, ?User $reader, string $from, string $to): array|string
    {
        $why = match (true) {
            Bought::supplierOf($term) === null => 'no_supplier', Stock::booksOf((int) $term->legal_entity_id) === [] => 'no_bills', $reader?->hasPermission(P::FINANCE_VIEW_PAYABLES) === false => 'without_bills',
            $term->body['from'] === 'delivery' => 'counts_from_delivery', default => null,
        };

        if ($why !== null) {
            return $why;
        }

        $found = [];

        foreach (Bought::bills((int) $term->legal_entity_id, (string) Bought::supplierOf($term), ...self::within($term, $from, $to)) as $bill) {
            $start = CarbonImmutable::parse($bill->on_day);
            $agreed = ($term->body['from'] === 'month_end' ? $start->endOfMonth() : $start)->addDays($term->body['days'])->toDateString();
            $days = $bill->due === null ? 0 : (int) CarbonImmutable::parse($bill->due)->diffInDays(CarbonImmutable::parse($agreed), false);
            $days > 0 && $found[] = new Aside(Aside::DUE_EARLIER, "{$term->id}-{$bill->id}", $term, $bill->on_day, (string) $bill->number, ['days' => $days, 'agreed' => $agreed, 'due' => $bill->due], link: '/invoices/'.$bill->id);
        }

        return $found;
    }

    /** @return list<Aside|array{why: string, number?: int}>|string */
    private function fees(EnterpriseTerm $term, MetricContext $context, ?User $reader): array|string
    {
        $rate = array_find((new Agreed)->rates([(int) $term->legal_entity_id], $reader, $context->range->startDate(), $context->range->endDate()), static fn (object $one): bool => $one->term === (int) $term->id);

        if ($rate === null) {
            return $term->owes === EnterpriseTerm::WE ? 'no_source' : 'taken_by_nobody';
        }

        if ($reader !== null && ! in_array(CommercialAudit::FEE_ROSE, SellingAudit::shownTo($reader), true)) {
            return 'without_fees';
        }

        [$from, $to] = self::within($term, $context->range->startDate(), $context->range->endDate());
        $charges = Charged::of($context->withRange(DateRange::of($from, $to)), $rate);

        if ($charges === null) {
            return 'fee_by_month';
        }

        $taken = $rate->tariff->against($charges);
        $more = $taken->more();
        $apart = array_count_values(array_column($taken->out, 'why'));

        return [
            ...($more === null ? [] : [new Aside(Aside::TOOK_MORE, "{$term->id}-{$from}", $term, $to, $term->connectSource?->name, ['number' => count($taken->apart), 'of' => $taken->number, 'from' => $from, 'to' => $to], $more)]),
            ...self::gapsOf(['fee_unknown' => $apart['fee_unknown'] ?? 0, 'another_currency' => $apart['another_currency'] ?? 0]),
        ];
    }

    /** @return list<Aside|array{why: string, number?: int}>|string */
    private function services(EnterpriseTerm $term, LegalEntity $company, ?User $reader, string $from, string $to): array|string
    {
        if ($term->connect_source_id === null || $term->service_key === null) {
            return 'not_watched';
        }

        if ($reader?->hasPermission(P::ENTERPRISE_VIEW_TECHNOLOGY) === false) {
            return 'without_services';
        }

        [$found, $unseen, $today, $promise] = [[], 0, $this->clock->today($company)->toDateString(), Agreed::promise($term)];
        $lastDay = Terms::lastDay($term);
        $month = CarbonImmutable::parse($to)->startOfMonth();

        for ($left = self::MONTHS; $left > 0 && $month->endOfMonth()->toDateString() >= $from; $month = $month->subMonth()) {
            [$first, $last] = [$month->toDateString(), $month->endOfMonth()->toDateString()];

            if ($last >= $today || $first < $term->holds_from->toDateString() || ($lastDay !== null && $last > $lastDay)) {
                continue;
            }

            $left--;
            $service = array_find($this->watched->of($company, DateRange::of($first, $last)) ?? [], static fn (object $one): bool => $one->source === $term->connect_source_id && $one->key === $term->service_key);

            if ($service === null) {
                $unseen++;

                continue;
            }

            $level = HowItHeld::of((int) $company->id, $promise, $service, $this->hours->dawn($company, $first), $this->hours->close($company, $last), $this->hours->zone($company))->level;

            if ($level->state === ServiceLevel::BROKEN) {
                // The lowest step it fell under is the one that counts.
                $steps = array_filter($term->body['levels'] ?? [], static fn (array $one): bool => $level->seen !== null && $level->seen->isLessThan($one['below']));
                usort($steps, static fn (array $a, array $b): int => BigDecimal::of($a['below'])->compareTo($b['below']));
                $found[] = new Aside(Aside::DOWN_LONGER, "{$term->id}-{$first}", $term, $last, $service->name, ['minutes' => intdiv($level->down + 59, 60), 'allowed' => intdiv($level->allowed ?? 0, 60), 'month' => $first, 'percent' => $steps[0]['percent'] ?? '']);
            } else {
                $unseen += $level->state === ServiceLevel::NOT_KNOWN ? 1 : 0;
            }
        }

        return [...$found, ...self::gapsOf(['months_not_watched' => $unseen])];
    }

    /**
     * Where we left a country to somebody, our own orders into it are told by our stores. What the other side sells where it
     * left a country to us is told by nobody.
     *
     * @return list<Aside|array{why: string, number?: int}>|string
     */
    private function countries(EnterpriseTerm $term, MetricContext $context, ?User $reader): array|string
    {
        if ($term->owes !== EnterpriseTerm::WE || $reader?->hasPermission(P::ENTERPRISE_VIEW_COMMERCE) === false) {
            return $term->owes === EnterpriseTerm::WE ? 'without_orders' : 'their_sales_unknown';
        }

        [$from, $to] = self::within($term, $context->range->startDate(), $context->range->endDate());
        $orders = static fn (): object => FactSource::query(ToldSources::STORE_ORDERS, $context->withRange(DateRange::of($from, $to)))->where('f.legal_entity_id', $term->legal_entity_id)->whereNotIn('f.state', ['cancelled', 'failed'])
            // A marketplace the exclusive partner sells on is his own channel, and it is not one of ours then.
            ->when($term->connect_source_id !== null, static fn (object $its): object => $its->where('f.connect_source_id', '<>', $term->connect_source_id));
        $articles = array_map(intval(...), $term->body['articles'] ?? []);
        $rows = $orders()->whereIn('f.country', $term->body['countries'])->when($articles !== [], static fn (object $its): object => $its->whereExists(static fn (object $line): object => $line->from('fabric_order_lines as i')
            ->join('fabric_entity_links as l', static fn (object $on): object => $on->on('l.legal_entity_id', '=', 'i.legal_entity_id')->on('l.connect_source_id', '=', 'i.connect_source_id')->whereRaw('l.key = '.Keys::sql('product', 'order_lines', 'i'))->where('l.kind', 'product')->where('l.state', 'linked')->whereNull('l.valid_to'))
            ->whereColumn('i.parent_id', 'f.id')->whereColumn('i.legal_entity_id', 'f.legal_entity_id')->whereIn('l.fabric_entity_id', DB::table('fabric_entities')->where('legal_entity_id', $term->legal_entity_id)->whereIn('id', $articles)->selectRaw('coalesce(joined_into_id, id)'))))
            ->join('connect_sources as s', 's.id', '=', 'f.connect_source_id')->groupBy('f.connect_source_id', 's.name', 'f.country', 'f.currency')->selectRaw('f.connect_source_id as store, s.name, f.country, f.currency, count(*) as number, sum(f.total) as worth, max(f.on_day)::text as last')->orderBy('f.connect_source_id')->get();

        return [
            ...$rows->map(static fn (object $one): Aside => new Aside(Aside::SOLD_WHERE_ANOTHER_DOES, "{$term->id}-{$one->store}-{$one->country}-{$one->currency}", $term, $one->last, $one->name, ['number' => (int) $one->number, 'country' => $one->country], $one->worth === null ? null : Money::of($one->worth, trim($one->currency))->rounded()))->all(),
            ...self::gapsOf(['country_unknown' => $orders()->whereNull('f.country')->count()]),
        ];
    }

    /** The term that says what follows, of the same supplier and the same day. */
    private static function creditFor(string $for, EnterpriseTerm $term, ?User $reader, string $day): ?EnterpriseTerm
    {
        return array_find(Terms::speaking([(int) $term->legal_entity_id], $reader, $day, $day, [EnterpriseTerm::CREDIT]), static fn (EnterpriseTerm $one): bool => $one->body['for'] === $for && Bought::supplierOf($one) !== null && Bought::supplierOf($one) === Bought::supplierOf($term));
    }

    /** @return list<Purchase> what was really ordered while the term spoke */
    private static function orders(EnterpriseTerm $term, string $from, string $to): array
    {
        [$first, $last] = self::within($term, $from, $to);

        return array_values(array_filter(Bought::orders((int) $term->legal_entity_id, (string) Bought::supplierOf($term), $first, $last), static fn (Purchase $one): bool => in_array($one->state, ['ordered', 'partly_received', 'received'], true)));
    }

    /** @return array{0: string, 1: string} */
    private static function within(EnterpriseTerm $term, string $from, string $to): array
    {
        return [max($from, $term->holds_from->toDateString()), min($to, Terms::lastDay($term) ?? $to)];
    }

    /**
     * @param  array<string, int>  $number
     * @return list<array{why: string, number: int}>
     */
    private static function gapsOf(array $number): array
    {
        return array_map(static fn (string $why, int $one): array => ['why' => $why, 'number' => $one], array_keys($its = array_filter($number)), $its);
    }
}
