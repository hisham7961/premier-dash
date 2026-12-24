<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Feasibility;

use Brick\Math\BigDecimal;
use JsonSerializable;

/**
 * How a plan goes when it goes better or worse: what somebody supposed, by kind of line.
 *
 * There is no usual "ten per cent worse". A case nobody described is not worked out.
 */
final class PlanCase implements JsonSerializable
{
    public const BEST = 'best';

    public const BASE = 'base';

    public const WORST = 'worst';

    /**
     * @param  array<string, string>  $changes  Kind of line to change in per cent.
     */
    private function __construct(
        public readonly array $changes,
        /** How many months later the sales, and what each sale costs, begin. */
        public readonly int $salesLater,
        public readonly ?string $why,
    ) {}

    public static function asPlanned(): self
    {
        return new self([], 0, null);
    }

    /** @param array<string, mixed> $given */
    public static function of(array $given, string $field = 'case'): self
    {
        PlanLine::onlyNames($given, ['changes', 'sales_later_months', 'why'], $field);
        $changes = [];

        foreach ((array) ($given['changes'] ?? []) as $kind => $percent) {
            if (! in_array($kind, LineKind::ALL, true)) {
                throw new InvalidProjectPlan(
                    "{$field}.changes.{$kind}", 'This is no kind of line a plan has.', 'هذا ليس من أنواع بنود الخطة.',
                );
            }

            $change = PlanLine::number($percent, "{$field}.changes.{$kind}");

            if ($change->isLessThan(-100) || $change->isGreaterThan(1000)) {
                throw new InvalidProjectPlan(
                    "{$field}.changes.{$kind}", 'A change lies between -100 and 1000 per cent.', 'يكون التغير بين -100 و1000 بالمئة.',
                );
            }

            $changes[$kind] = (string) $change;
        }

        ksort($changes);

        $later = PlanLine::whole($given['sales_later_months'] ?? 0, "{$field}.sales_later_months", 0, 60);

        if ($changes === [] && $later === 0) {
            throw new InvalidProjectPlan(
                $field, 'Say what goes differently in this case.', 'اذكر ما الذي يختلف في هذه الحالة.',
            );
        }

        $why = trim((string) ($given['why'] ?? ''));

        return new self($changes, $later, $why === '' ? null : $why);
    }

    /** What an amount of this kind is multiplied by. */
    public function factor(string $kind): BigDecimal
    {
        return self::factorOf($this->changes[$kind] ?? '0');
    }

    public static function factorOf(string $percent): BigDecimal
    {
        return BigDecimal::one()->plus(BigDecimal::of($percent)->dividedByExact(100));
    }

    /** @return array{changes: object, sales_later_months: int, why: ?string} */
    public function jsonSerialize(): array
    {
        return ['changes' => (object) $this->changes, 'sales_later_months' => $this->salesLater, 'why' => $this->why];
    }
}
