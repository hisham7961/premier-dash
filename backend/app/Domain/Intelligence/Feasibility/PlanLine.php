<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Feasibility;

use App\Domain\Intelligence\ExactNumber;
use App\Domain\Money\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use JsonSerializable;

/**
 * One line of a project's plan: what it is, in which currency, how it is known, and its amount month by month.
 *
 * Month 0 is the day the project starts; month n is the n-th month after it. Between the first and the last
 * month of a line every month has an amount or is unknown: a month nobody filled in is not nought.
 */
final class PlanLine implements JsonSerializable
{
    private const NAMES = [
        'key', 'name', 'kind', 'currency', 'basis', 'source', 'amounts', 'amount', 'from', 'to', 'change_percent', 'change_every',
        'cash_after_months', 'useful_life_months', 'sells',
    ];

    /**
     * @param  array<int, ?string>  $amounts  Month to exact decimal, null where nobody knows it.
     */
    private function __construct(
        public readonly string $key,
        public readonly string $kind,
        public readonly string $currency,
        public readonly string $basis,
        public readonly array $amounts,
        public readonly ?string $name,
        public readonly ?string $source,
        /** How many months after it is earned or owed the money moves. */
        public readonly int $cashAfterMonths,
        /** Over how many months an outlay wears out; null where nobody said. */
        public readonly ?int $usefulLifeMonths,
        /** The key of the outlay that a residual value is the sale of; null where nobody named it. */
        public readonly ?string $sells = null,
    ) {}

    /**
     * A line as it is stored or sent.
     *
     * Either `amounts` (month to amount), or one `amount` with `from` and `to`, which may change by
     * `change_percent` every `change_every` months.
     *
     * @param  array<string, mixed>  $given
     */
    public static function of(array $given, string $field = 'line'): self
    {
        self::onlyNames($given, self::NAMES, $field);
        $key = trim((string) ($given['key'] ?? ''));
        $kind = (string) ($given['kind'] ?? '');
        $basis = (string) ($given['basis'] ?? '');
        $currency = strtoupper(trim((string) ($given['currency'] ?? '')));
        $life = $given['useful_life_months'] ?? null;
        $sells = self::text($given['sells'] ?? null);
        $later = self::whole($given['cash_after_months'] ?? 0, "{$field}.cash_after_months", 0, 36);

        match (true) {
            $key === '' || mb_strlen($key) > 80 => throw new InvalidProjectPlan(
                "{$field}.key", 'A line of the plan needs a short key of its own.', 'يحتاج كل بند في الخطة إلى رمز قصير خاص به.',
            ),
            ! in_array($kind, LineKind::ALL, true) => throw new InvalidProjectPlan(
                "{$field}.kind", 'This is no kind of line a plan has.', 'هذا ليس من أنواع بنود الخطة.',
            ),
            ! in_array($basis, AmountBasis::ALL, true) => throw new InvalidProjectPlan(
                "{$field}.basis",
                'Say how the amount is known: verified, quoted, observed or assumed.',
                'اذكر كيف عُرف المبلغ: مؤكد أو بعرض سعر أو مرصود أو مفترض.',
            ),
            preg_match('/^[A-Z]{3}$/', $currency) !== 1 => throw new InvalidProjectPlan(
                "{$field}.currency", 'A line of the plan needs its currency.', 'يحتاج البند إلى عملته.',
            ),
            $life !== null && $kind !== LineKind::OUTLAY => throw new InvalidProjectPlan(
                "{$field}.useful_life_months", 'Only an outlay wears out over months.', 'الإنفاق الاستثماري وحده يُوزَّع على أشهر.',
            ),
            $sells !== null && $kind !== LineKind::RESIDUAL => throw new InvalidProjectPlan(
                "{$field}.sells", 'Only a residual value is the sale of an outlay.', 'القيمة المتبقية وحدها هي بيع لإنفاق استثماري.',
            ),
            default => null,
        };

        return new self(
            $key, $kind, $currency, $basis,
            self::amounts($given, $kind, $field),
            self::text($given['name'] ?? null), self::text($given['source'] ?? null),
            $later,
            $life === null ? null : self::whole($life, "{$field}.useful_life_months", 1, 1200),
            $sells,
        );
    }

    /**
     * Refuse what was sent under a name nobody reads, before it is left out without a word.
     *
     * @param  array<int|string, mixed>  $given
     * @param  list<string>  $names
     */
    public static function onlyNames(array $given, array $names, string $field = ''): void
    {
        foreach (array_keys($given) as $name) {
            if (! in_array($name, $names, true)) {
                throw new InvalidProjectPlan(
                    ltrim("{$field}.{$name}", '.'), 'A plan has nothing by this name.', 'لا يوجد في الخطة شيء بهذا الاسم.',
                );
            }
        }
    }

    /**
     * The month in which an outlay is sold: the first that brings something for it, or the last there is
     * where it brings nothing.
     */
    public function soldIn(): int
    {
        foreach ($this->amounts as $month => $amount) {
            if ($amount === null || ! BigDecimal::of($amount)->isZero()) {
                return $month;
            }
        }

        return $this->lastMonth();
    }

    /**
     * The months of a plan this line does not speak of, before its first amount and after its last. They
     * count as nought. The day of the start is none of them.
     *
     * @return list<array{0: int, 1: int}> from and to
     */
    public function silentIn(int $months): array
    {
        $first = min(array_keys($this->amounts));

        return array_values(array_filter(
            [[1, min($first - 1, $months)], [max(1, $this->lastMonth() + 1), $months]],
            static fn (array $span): bool => $span[0] <= $span[1],
        ));
    }

    /** The first and the last month this line speaks of. */
    public function lastMonth(): int
    {
        return max(array_keys($this->amounts));
    }

    /** An exact decimal from what was sent, which is never a float. */
    public static function number(mixed $value, string $field): BigDecimal
    {
        $number = ExactNumber::of($value);

        if ($number !== null && $number->abs()->isLessThan(Money::TOO_LARGE) && $number->getScale() <= 12) {
            return $number;
        }

        throw new InvalidProjectPlan($field, 'This is no number a plan can be worked out with.', 'هذا ليس رقماً يمكن احتساب الخطة به.');
    }

    public static function whole(mixed $value, string $field, int $least, int $most): int
    {
        if ((is_int($value) || (is_string($value) && preg_match('/^\d{1,5}$/', $value) === 1))
            && (int) $value >= $least && (int) $value <= $most) {
            return (int) $value;
        }

        throw new InvalidProjectPlan(
            $field, "Give a whole number between {$least} and {$most}.", "أدخل عدداً صحيحاً بين {$least} و{$most}.",
        );
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'key' => $this->key, 'kind' => $this->kind, 'name' => $this->name, 'currency' => $this->currency,
            'basis' => $this->basis, 'source' => $this->source,
            // An object, or the months of a line that begins at nought would come back as a list.
            'amounts' => (object) $this->amounts,
            'cash_after_months' => $this->cashAfterMonths, 'useful_life_months' => $this->usefulLifeMonths,
            // Only where it is said, so that a plan without it keeps its digest.
            ...($this->sells === null ? [] : ['sells' => $this->sells]),
        ];
    }

    /**
     * @param  array<string, mixed>  $given
     * @return array<int, ?string>
     */
    private static function amounts(array $given, string $kind, string $field): array
    {
        $named = $given['amounts'] ?? null;
        $months = [];

        if (is_object($named)) {
            $named = get_object_vars($named);
        }

        if (is_array($named) && $named !== []) {
            foreach ($named as $month => $amount) {
                $month = self::whole($month, "{$field}.amounts", 0, ProjectPlan::LONGEST);
                $months[$month] = $amount === null || $amount === '' ? null : self::number($amount, "{$field}.amounts.{$month}");
            }

            // A month left out in the middle is one nobody filled in, and stays unknown.
            foreach (range(min(array_keys($months)), max(array_keys($months))) as $month) {
                $months[$month] ??= null;
            }

            ksort($months);
        } elseif (array_key_exists('from', $given)) {
            $months = self::even($given, $field);
        } else {
            throw new InvalidProjectPlan(
                "{$field}.amounts", 'A line of the plan needs its amounts, month by month.', 'يحتاج البند إلى مبالغه شهراً بشهر.',
            );
        }

        foreach ($months as $month => $amount) {
            if ($amount !== null && $amount->isNegative() && $kind !== LineKind::WORKING_CAPITAL) {
                throw new InvalidProjectPlan(
                    "{$field}.amounts.{$month}",
                    'Only working capital goes below nought, in the month it comes back.',
                    'رأس المال العامل وحده يكون دون الصفر، في الشهر الذي يعود فيه.',
                );
            }
        }

        return array_map(static fn (?BigDecimal $amount): ?string => $amount === null ? null : (string) $amount, $months);
    }

    /**
     * @param  array<string, mixed>  $given
     * @return array<int, ?BigDecimal>
     */
    private static function even(array $given, string $field): array
    {
        $from = self::whole($given['from'], "{$field}.from", 0, ProjectPlan::LONGEST);
        $to = self::whole($given['to'] ?? $from, "{$field}.to", $from, ProjectPlan::LONGEST);

        if (($given['amount'] ?? null) === null) {
            return array_fill($from, $to - $from + 1, null);
        }

        $amount = self::number($given['amount'], "{$field}.amount");
        $change = BigDecimal::one()->plus(
            self::number($given['change_percent'] ?? 0, "{$field}.change_percent")->dividedByExact(100),
        );
        $every = self::whole($given['change_every'] ?? 1, "{$field}.change_every", 1, 12);

        if ($change->isNegative() || $change->isGreaterThan(11)) {
            throw new InvalidProjectPlan(
                "{$field}.change_percent",
                'A change lies between -100 and 1000 per cent.',
                'يكون التغير بين -100 و1000 بالمئة.',
            );
        }

        $months = [];

        for ($month = $from; $month <= $to; $month++) {
            if ($month > $from && ($month - $from) % $every === 0) {
                $amount = $amount->multipliedBy($change)->toScale(12, RoundingMode::HalfUp);
            }

            if ($amount->abs()->isGreaterThanOrEqualTo(Money::TOO_LARGE)) {
                throw new InvalidProjectPlan(
                    "{$field}.change_percent",
                    'With this change the amount grows beyond what can be worked out.',
                    'بهذا التغير يتجاوز المبلغ ما يمكن احتسابه.',
                );
            }

            $months[$month] = $amount->toScale(Money::SCALE, RoundingMode::HalfUp)->strippedOfTrailingZeros();
        }

        return $months;
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
