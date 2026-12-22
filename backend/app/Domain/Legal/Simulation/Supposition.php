<?php

declare(strict_types=1);

namespace App\Domain\Legal\Simulation;

use Closure;

/**
 * What a scenario supposes about one situation, in the terms a rule reads.
 *
 * One situation, not one scenario: comparing a branch with a separate company, or a business before
 * a change with the same business after it, is two of these put to the same rules.
 *
 * Kept by where a rule looks for it. `named` answers an input the rule expects its caller to supply;
 * `sets` and `counts` answer one that reads a recorded fact, by the fact's own key; `figures` one
 * that reads a computed figure; `sale` one that reads a property of a sale. A value the author never
 * stated is simply not here, and the rule that wanted it answers *unknown*.
 */
final readonly class Supposition
{
    /** What the scenario changes and cannot say the amount of. The record's own figure is not it. */
    public const NOT_KNOWN = 'not_known';

    /**
     * @param  array<string, bool|int|string|list<string>|array{value: string, unit: string}>  $named  by {@see SuppositionName}
     * @param  array<string, list<string>>  $sets  fact key => what the author says it includes
     * @param  array<string, string>  $singles  fact key => the one value a rule reading a single one is asked about
     * @param  array<string, int>  $counts  fact key => how many
     * @param  array<string, array{value: string, unit: string}>  $figures  computed-figure key => amount
     * @param  array<string, bool|string>  $sale  sale-attribute key => value
     * @param  (Closure(string, string): (array{value: string, unit: string}|'not_known'|null))|null  $figureOver  a computed figure over a window, where one amount does not serve every window a rule may measure
     */
    public function __construct(
        public array $named = [],
        public array $sets = [],
        public array $singles = [],
        public array $counts = [],
        public array $figures = [],
        public array $sale = [],
        public ?Closure $figureOver = null,
    ) {}

    /** The same situation with more said about it. What is said later wins. */
    public function with(self $more): self
    {
        return new self(
            [...$this->named, ...$more->named],
            [...$this->sets, ...$more->sets],
            [...$this->singles, ...$more->singles],
            [...$this->counts, ...$more->counts],
            [...$this->figures, ...$more->figures],
            [...$this->sale, ...$more->sale],
            $more->figureOver ?? $this->figureOver,
        );
    }

    /** @return array{value: string, unit: string}|'not_known'|null */
    public function figure(string $key, string $window): array|string|null
    {
        return $this->figures[$key] ?? ($this->figureOver === null ? null : ($this->figureOver)($key, $window));
    }

    /**
     * An amount of money as a rule reads one: the number, and the currency it is in.
     *
     * @return array{value: string, unit: string}
     */
    public static function money(string $amount, string $currency): array
    {
        return ['value' => $amount, 'unit' => 'currency:'.mb_strtoupper($currency)];
    }
}
