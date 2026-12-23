<?php

declare(strict_types=1);

namespace App\Domain\Legal\Simulation;

use App\Domain\Legal\EntityBooks;
use App\Domain\Money\CurrencyConverter;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * What one currency comes to in another, and where that is stated.
 *
 * Typed by the author, or kept in Odoo for a day and shown with that day. There is no third kind:
 * amounts in two currencies with no rate stated between them are not added.
 */
final readonly class StatedRate
{
    /** Typed into the scenario, and so an assumption like everything else in it. */
    public const TYPED = 'typed';

    /** Kept in Odoo by the business itself. */
    public const ON_FILE = 'on_file';

    private const MULTIPLIES = 'multiplies';

    private const DIVIDES = 'divides';

    /**
     * @param  list<array{does: string, rate: string, published_on: string|null}>  $steps
     * @param  self|null  $asStated  the rate as it was typed or kept, where this is that one read the other way
     */
    private function __construct(
        public string $from,
        public string $to,
        public string $source,
        private array $steps,
        private ?self $asStated = null,
    ) {}

    /** What one unit of the first currency comes to in the second. */
    public static function typed(string $from, string $to, string $rate): self
    {
        return new self(strtoupper($from), strtoupper($to), self::TYPED, [['does' => self::MULTIPLIES, 'rate' => $rate, 'published_on' => null]]);
    }

    /**
     * The rate kept for a day by the company whose rates govern these books, or null where none is.
     *
     * Of two companies with different currencies often only one keeps the other's, so it is looked
     * for both ways round.
     *
     * @param  list<int>  $companies
     */
    public static function onFile(ScenarioRecord $record, string $from, string $to, CarbonImmutable $day, array $companies): ?self
    {
        [$from, $to] = [strtoupper($from), strtoupper($to)];

        return $companies === [] ? null : self::kept($record, $from, $to, $day, $companies) ?? self::kept($record, $to, $from, $day, $companies)?->reversed();
    }

    /** @param  list<int>  $companies */
    private static function kept(ScenarioRecord $record, string $from, string $to, CarbonImmutable $day, array $companies): ?self
    {

        /** @var list<array{does: string, rate: string, published_on: string|null}>|null $steps */
        $steps = $record->remember(
            implode('|', ['rate', $from, $to, $day->toDateString(), implode(',', $companies)]),
            static fn (): ?array => CurrencyConverter::make()->legs($from, $to, $day, EntityBooks::ratesOf($companies, $to)),
        );

        return $steps === null || $steps === [] ? null : new self($from, $to, self::ON_FILE, $steps);
    }

    /** Multiplied first and divided once, so one rounding stands at the end and not one for each step. */
    public function convert(SupposedAmount $amount): SupposedAmount
    {
        return $amount->isKnown() ? SupposedAmount::between($this->of($amount->low), $this->of($amount->high), $this->to) : $amount;
    }

    /** The same rate read the other way, so an amount taken there and back is the amount it was. */
    public function reversed(): self
    {
        return new self($this->to, $this->from, $this->source, array_map(static fn (array $step): array => [
            ...$step, 'does' => $step['does'] === self::MULTIPLIES ? self::DIVIDES : self::MULTIPLIES,
        ], $this->steps), $this->asStated ?? $this);
    }

    /**
     * As somebody stated it, whichever way it is used: twelve to one, and never one twelfth.
     *
     * @return array{from: string, to: string, rate: string, source: string, published_on: string|null}
     */
    public function shown(): array
    {
        if ($this->asStated !== null) {
            return $this->asStated->shown();
        }

        $published = array_filter(array_column($this->steps, 'published_on'));

        return [
            'from' => $this->from,
            'to' => $this->to,
            'rate' => (string) $this->of(BigDecimal::one(), 8)->strippedOfTrailingZeros(),
            'source' => $this->source,
            'published_on' => $published === [] ? null : min($published),
        ];
    }

    private function of(BigDecimal $amount, int $scale = 6): BigDecimal
    {
        $by = BigDecimal::one();

        foreach ($this->steps as $step) {
            if ($step['does'] === self::MULTIPLIES) {
                $amount = $amount->multipliedBy($step['rate']);
            } else {
                $by = $by->multipliedBy($step['rate']);
            }
        }

        return $amount->dividedBy($by, $scale, RoundingMode::HalfUp);
    }
}
