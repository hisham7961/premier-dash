<?php

declare(strict_types=1);

namespace App\Domain\Legal\Derived;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Exchange\PublishedRates;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Tax\RateTerms;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\ExchangeRates;
use App\Domain\Money\Money;
use App\Domain\Money\MoneySum;
use App\Domain\Support\PeriodName;
use App\Models\LegalRuleVersion;
use Carbon\CarbonImmutable;

/**
 * How a figure of the books is brought into the currency of a limit: at whose exchange rate, and at
 * the rate of which day.
 *
 * The rule says it. One that says nothing is not compared with books kept in another currency,
 * because two days give two answers and one of them may be past the limit where the other is not.
 *
 * A law takes either the rate of each amount's own day, and the amounts are then added up in the
 * currency of the limit, or the rate of one day for all of it, and what the books come to is then
 * brought in once.
 */
final readonly class LimitCurrency
{
    /** The rate of a day the law names, whatever the period: as the books have it. */
    public const NAMED_DAY = 'named_day';

    /** The rate the authority published for a day the law names. */
    public const PUBLISHED_ON_A_NAMED_DAY = 'authority_named_day';

    /** Those that need the day beside them. @var list<string> */
    public const OF_A_NAMED_DAY = [self::NAMED_DAY, self::PUBLISHED_ON_A_NAMED_DAY];

    /** @var list<string> */
    public const CONVERSIONS = [...RateTerms::CONVERSIONS, ...self::OF_A_NAMED_DAY];

    private const BY_THE_AUTHORITY = [...RateTerms::BY_THE_AUTHORITY, self::PUBLISHED_ON_A_NAMED_DAY];

    /** What a reader is told of each. */
    private const WORDS = [
        RateTerms::ON_THE_DAY => 'on_the_day',
        RateTerms::AT_PERIOD_END => 'period_end',
        RateTerms::PUBLISHED => 'authority_on_the_day',
        RateTerms::PUBLISHED_AT_PERIOD_END => 'authority_period_end',
        self::NAMED_DAY => 'named_day',
        self::PUBLISHED_ON_A_NAMED_DAY => 'authority_named_day',
    ];

    /**
     * @param  CarbonImmutable|null  $day  the one day whose rate is used, or null where each amount has its own
     * @param  int|null  $publishedFor  the place whose authority publishes the rates, or null where they are those of the books
     */
    private function __construct(
        public string $code,
        public string $conversion,
        public ?CarbonImmutable $day,
        private ExchangeRates $rates,
        private ?int $publishedFor,
    ) {}

    /** What a rule says of it, or null where it is no limit in money or says nothing of the rate. */
    public static function of(?LegalRuleVersion $version, CarbonImmutable $asOf): ?self
    {
        $outcome = (array) ($version?->outcome ?? []);
        $conversion = $outcome['conversion_basis'] ?? null;
        $unit = (string) ($outcome['unit'] ?? '');

        if ($version === null || ! in_array($conversion, self::CONVERSIONS, true) || ! str_starts_with($unit, 'currency:')
            || $version->loadMissing('rule')->rule?->kind !== RuleOutcome::REGISTRATION_THRESHOLD) {
            return null;
        }

        $day = match (true) {
            in_array($conversion, RateTerms::ON_THE_LAST_DAY, true) => $asOf,
            in_array($conversion, self::OF_A_NAMED_DAY, true) => CarbonImmutable::parse((string) $outcome['conversion_day']),
            default => null,
        };
        $place = in_array($conversion, self::BY_THE_AUTHORITY, true)
            ? $version->loadMissing('packVersion.pack.jurisdiction')->packVersion?->pack?->jurisdiction : null;
        $rates = in_array($conversion, self::BY_THE_AUTHORITY, true) ? PublishedRates::of($place) : CurrencyConverter::make();

        return new self(strtoupper(substr($unit, 9)), $conversion, $day, $rates, $place?->id);
    }

    /** What the rule says of a period that ends on another day: a rate of its last day is then another one. */
    public function endingOn(CarbonImmutable $day): self
    {
        return in_array($this->conversion, RateTerms::ON_THE_LAST_DAY, true)
            ? new self($this->code, $this->conversion, $day, $this->rates, $this->publishedFor) : $this;
    }

    /** One name for every rule that says the same of it, for whoever keeps what was read. */
    public function key(): string
    {
        return implode(' ', array_filter([$this->code, $this->conversion, $this->day?->toDateString(), $this->publishedFor], static fn (mixed $part): bool => $part !== null));
    }

    /** Whether each amount is brought in at the rate of its own day, so that they are added up in this currency. */
    public function isOfEachDay(): bool
    {
        return $this->day === null;
    }

    /** The rates to add up with, where those of the books are not the ones the rule means. */
    public function publishedEachDay(): ?ExchangeRates
    {
        return $this->conversion === RateTerms::PUBLISHED ? $this->rates : null;
    }

    /**
     * An answer of {@see DerivedFigures::for()} in the currency of the limit, where one rate brings all
     * of it in. A rate nobody has leaves it without a figure, and it says which.
     *
     * @param  array<string, mixed>  $answer
     * @return array<string, mixed>
     */
    public function ofTheWhole(array $answer): array
    {
        if ($this->day === null || ! $answer['metric']->isAvailable() || $answer['metric']->money() === null || $answer['currency'] === $this->code) {
            return $answer;
        }

        $amount = $this->broughtIn($answer['metric'], $this->day);
        $known = $answer['known'] ?? null;
        $answer = [...$answer, 'currency' => $this->code, 'metric' => $amount];

        if (! $amount->isAvailable()) {
            unset($answer['known']);

            return [...$answer, 'gap' => 'the_figures_could_not_be_stated_in_one_currency'];
        }

        if (! $known instanceof KnownAmount) {
            return $answer;
        }

        // One rate for both ends of it, so the second is there whenever the first is.
        $most = $known->upTo instanceof Money ? $this->broughtIn(Metric::ok($known->upTo), $this->day)->money() : $known->upTo;

        return [...$answer, 'known' => $known->as($amount, $most)];
    }

    /**
     * A run of months of {@see DerivedFigures::seriesFor()} in the currency of the limit, on the same terms.
     *
     * @param  array<string, mixed>  $series
     * @return array<string, mixed>
     */
    public function ofEveryMonth(array $series): array
    {
        if ($this->day === null || $series['buckets'] === [] || $series['currency'] === null || $series['currency'] === $this->code) {
            return $series;
        }

        $buckets = [];

        foreach ($series['buckets'] as $month => $amount) {
            $money = $this->broughtIn(Metric::ok(Money::of((string) $amount, (string) $series['currency'])), $this->day)->money();

            if ($money === null) {
                return [...$series, 'buckets' => [], 'months_measured' => 0, 'unavailable_reason' => Unavailable::MISSING_EXCHANGE_RATE];
            }

            $buckets[$month] = (string) $money->amount;
        }

        return [...$series, 'buckets' => $buckets, 'currency' => $this->code];
    }

    /** One amount in it: at the rate of the one day the rule means, or else at the rate of the day it is given for. */
    public function broughtIn(Metric $figure, CarbonImmutable $on): Metric
    {
        $money = $figure->money();

        if ($money === null || $money->currency === $this->code) {
            return $figure;
        }

        $brought = Metric::summed((new MoneySum($this->code, $this->rates))->addMoney($money, $this->day ?? $on));

        // What it says of itself stays with it: whether it is an estimate, and whether anything was added up at all.
        return match (true) {
            ! $brought->isAvailable() => $brought,
            $figure->state === Metric::ESTIMATED => Metric::estimated($brought->money(), (string) $figure->basis, $figure->meta, $figure->basisAr),
            default => Metric::ok($brought->money(), $figure->meta),
        };
    }

    /**
     * How a figure was brought in, for whoever reads it beside the limit.
     *
     * @param  string|null  $from  the currency the books are kept in
     * @return array{conversion: string, day: ?string, en: string, ar: string, rates: list<array<string, mixed>>|null}
     */
    public function shown(?string $from): array
    {
        return [
            'conversion' => $this->conversion,
            'day' => $this->day?->toDateString(),
            'en' => $this->say('en'),
            'ar' => $this->say('ar'),
            // The rate itself, where there is one for all of it and somebody has it.
            'rates' => $this->day === null || $from === null ? null : $this->rates->legs($from, $this->code, $this->day),
        ];
    }

    private function say(string $locale): string
    {
        return (string) __('legal_exchange.converted.'.self::WORDS[$this->conversion], [
            'day' => $this->day === null ? '' : PeriodName::day($this->day->toDateString(), $locale),
        ], $locale);
    }
}
