<?php

declare(strict_types=1);

namespace App\Domain\Legal\Exchange;

use App\Domain\Money\ExchangeRates;
use App\Domain\Money\MissingExchangeRateException;
use App\Domain\Money\Money;
use App\Domain\Support\ReadOnce;
use App\Models\Jurisdiction;
use App\Models\LegalExchangeRate;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Collection;

/**
 * The exchange rates an authority publishes for one place, as somebody recorded and approved them.
 *
 * A place that has none of its own for a pair and a day takes those of the place it belongs to. A
 * rate answers for the days it was published for and no others, and only for the two currencies it
 * was published between: nothing is carried forward to a later day, and nothing is worked out through
 * a third currency, because the authority said neither.
 */
final readonly class PublishedRates implements ExchangeRates
{
    /** @param  list<int>  $places  the place itself first, then what it belongs to */
    private function __construct(private array $places) {}

    public static function of(?Jurisdiction $place): self
    {
        return new self($place === null ? [] : array_map(static fn (Jurisdiction $one): int => (int) $one->id, $place->lineage()));
    }

    public function convertRaw(string $amount, string $fromCurrency, string $toCurrency, DateTimeInterface $onDate, ?int $companyId = null, ?int $connectionId = null): Money
    {
        $money = Money::of($amount, $fromCurrency);
        $to = strtoupper(trim($toCurrency));

        if ($money->currency === $to || $money->isZero()) {
            return Money::of($money->amount, $to);
        }

        $day = CarbonImmutable::parse($onDate)->toDateString();
        $rate = $this->rate($money->currency, $to, $day)
            ?? throw new MissingExchangeRateException($money->currency, $to, $day, $companyId);
        [$times, $over] = $rate->of_currency === $money->currency ? [$rate->in_amount, $rate->of_amount] : [$rate->of_amount, $rate->in_amount];

        return Money::of($money->amount->multipliedBy((string) $times)->dividedBy(BigDecimal::of((string) $over), Money::SCALE, RoundingMode::HalfUp), $to);
    }

    /** Whether any rate between the two is on record and in use, whatever its days. */
    public function knows(string $one, string $other): bool
    {
        return $this->standing()->has(LegalExchangeRate::pairOf($one, $other));
    }

    /** Whether one published rate holds from one day to the other, as a rate for a whole year does. */
    public function holdsOver(string $one, string $other, string $from, string $to): bool
    {
        $first = $this->rate($one, $other, $from);

        return $first !== null && $first->is($this->rate($one, $other, $to));
    }

    /** Never old: it is used on the days it was published for, or it is missing. */
    public function conversionAgeDays(string $from, string $to, DateTimeInterface $onDate, ?int $companyId = null, ?string $baseCurrency = null, ?int $connectionId = null): ?int
    {
        return strtoupper($from) === strtoupper($to) || $this->rate($from, $to, CarbonImmutable::parse($onDate)->toDateString()) !== null ? 0 : null;
    }

    public function legs(string $from, string $to, DateTimeInterface $onDate, ?int $companyId = null, ?string $baseCurrency = null, ?int $connectionId = null): ?array
    {
        if (strtoupper($from) === strtoupper($to)) {
            return [];
        }

        $rate = $this->rate($from, $to, CarbonImmutable::parse($onDate)->toDateString());

        return $rate === null ? null : [[
            'does' => $rate->of_currency === strtoupper($from) ? 'multiplies' : 'divides',
            'currency' => (string) $rate->in_currency,
            'per' => (string) $rate->of_currency,
            'units' => LegalExchangeRate::plain((string) $rate->of_amount),
            'rate' => LegalExchangeRate::plain((string) $rate->in_amount),
            'published_on' => $rate->holds_from->toDateString(),
            'list_id' => (int) $rate->legal_exchange_rate_list_id,
            'source_id' => (int) $rate->list->sourceVersion->legal_source_id,
        ]];
    }

    public function whereTheyAreFrom(): ?array
    {
        return ['en' => (string) __('legal_exchange.whose', locale: 'en'), 'ar' => (string) __('legal_exchange.whose', locale: 'ar')];
    }

    private function rate(string $one, string $other, string $day): ?LegalExchangeRate
    {
        $ofThePair = $this->standing()->get(LegalExchangeRate::pairOf($one, $other));

        foreach ($ofThePair === null ? [] : $this->places as $place) {
            $found = $ofThePair->first(static fn (LegalExchangeRate $rate): bool => (int) $rate->jurisdiction_id === $place
                && $rate->holds_from->toDateString() <= $day && $rate->holds_to->toDateString() >= $day);

            if ($found instanceof LegalExchangeRate) {
                return $found;
            }
        }

        return null;
    }

    /** @return Collection<string, Collection<int, LegalExchangeRate>> by pair */
    private function standing(): Collection
    {
        return ReadOnce::of('published exchange rates of '.implode(',', $this->places), fn (): Collection => LegalExchangeRate::query()
            ->whereIn('jurisdiction_id', $this->places)->where('stands', true)
            ->with('list.sourceVersion:id,legal_source_id')
            ->orderBy('holds_from')->get()
            ->groupBy(static fn (LegalExchangeRate $rate): string => LegalExchangeRate::pairOf((string) $rate->of_currency, (string) $rate->in_currency)));
    }
}
