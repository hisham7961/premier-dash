<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Process;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Money\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * What one outcome costs: what each one costs by itself, and its part of what is paid whatever is done. The two are told
 * apart, because twice as many halve only the second.
 *
 * Everything is in one currency. A cost of which nobody said which of the two it is stands in neither and leaves the
 * whole open; a cost that is not known is no nought.
 */
final readonly class CostPerOutcome
{
    public const FIXED = 'fixed';

    public const VARIABLE = 'variable';

    /**
     * @param  Metric  $each  what one costs by itself
     * @param  Metric  $fixedEach  its part of what is paid anyway, at this number
     * @param  Metric  $whole  both
     * @param  Metric  $fixed  what is paid anyway in the span
     */
    private function __construct(public int $outcomes, public Metric $each, public Metric $fixedEach, public Metric $whole, public Metric $fixed) {}

    /**
     * @param  list<array{kind: self::FIXED|self::VARIABLE|null, amount: Metric}>  $costs
     */
    public static function of(array $costs, int $outcomes): self
    {
        $sum = static function (string $kind) use ($costs): Metric {
            $its = array_values(array_filter($costs, static fn (array $one): bool => $one['kind'] === $kind));

            if ($its === []) {
                return Metric::missing(Unavailable::NOBODY_RECORDED_IT, $kind === self::FIXED ? 'What this process costs whatever is done is not on record.' : 'No source tells what one costs.', $kind === self::FIXED ? 'كلفة هذه العملية الثابتة غير مسجّلة.' : 'لا يوضح أي مصدر كلفة الواحدة.');
            }

            $unknown = array_find($its, static fn (array $one): bool => $one['amount']->money() === null);

            return $unknown !== null
                ? Metric::missingAs($unknown['amount'])
                : Metric::ok(array_reduce(array_slice($its, 1), static fn (Money $sum, array $one): Money => $sum->plus($one['amount']->money()), $its[0]['amount']->money()))->asSureAs(...array_column($its, 'amount'));
        };
        [$variable, $fixed] = [$sum(self::VARIABLE), $sum(self::FIXED)];
        [$each, $fixedEach] = [self::divided($variable, $outcomes), self::divided($fixed, $outcomes)];
        $isSplit = ! array_any($costs, static fn (array $one): bool => $one['kind'] === null);

        return new self($outcomes, $each, $fixedEach, match (true) {
            ! $isSplit => Metric::missing(Unavailable::NOBODY_RECORDED_IT, 'Of a part of the cost nobody has said whether it is paid for each one or anyway.', 'لم يحدد أحد إن كان جزء من الكلفة يُدفع عن كل واحدة أم يُدفع في كل الأحوال.'),
            ! $each->isAvailable() => Metric::missingAs($each),
            ! $fixedEach->isAvailable() => Metric::missingAs($fixedEach),
            default => self::divided(Metric::ok($variable->money()->plus($fixed->money())), $outcomes)->asSureAs($variable, $fixed),
        }, $fixed);
    }

    /** What one would cost at another number, if each goes on to cost what it does and nothing new is paid anyway. */
    public function at(int $outcomes): Metric
    {
        if (! $this->each->isAvailable() || $this->fixed->money() === null) {
            return Metric::missingAs($this->each->isAvailable() ? $this->fixed : $this->each);
        }

        $sum = $this->each->money()->plus(self::divided($this->fixed, $outcomes)->money() ?? Money::zero($this->fixed->money()->currency));

        return Metric::estimated($sum, 'If each goes on to cost what it does now and nothing new is paid besides.', [], 'إذا بقيت كلفة كل واحدة كما هي الآن ولم تُضف كلفة ثابتة جديدة.');
    }

    private static function divided(Metric $amount, int $by): Metric
    {
        if ($amount->money() === null) {
            return Metric::missingAs($amount);
        }

        if ($by === 0) {
            return Metric::unavailable(Unavailable::NO_ACTIVITY);
        }

        $money = $amount->money();

        return Metric::ok(Money::fromDatabase((string) BigDecimal::of((string) $money->amount)->dividedBy($by, 6, RoundingMode::HalfUp), $money->currency))->asSureAs($amount);
    }
}
