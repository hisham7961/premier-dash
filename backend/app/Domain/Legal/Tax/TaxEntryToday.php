<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Money\Money;

/** What the entry a tax was tied to is in the books on one day. */
final readonly class TaxEntryToday
{
    /** On the payables, whole or in part. */
    public const OPEN = 'open';

    /** Nothing of it is left to pay. */
    public const PAID = 'paid';

    /** Posted, and dated after the day that is asked about. */
    public const LATER = 'later';

    /** Cancelled, set back to a draft or deleted, so the payables carry it no longer. */
    public const GONE = 'gone';

    private function __construct(public string $stands, public ?Money $whole = null, public ?Money $open = null) {}

    public static function found(Money $whole, Money $open): self
    {
        return new self($open->isPositive() ? self::OPEN : self::PAID, $whole, $open);
    }

    public static function later(): self
    {
        return new self(self::LATER);
    }

    public static function gone(): self
    {
        return new self(self::GONE);
    }

    /** Whether the books speak for the tax on that day. */
    public function carriesIt(): bool
    {
        return $this->stands === self::OPEN || $this->stands === self::PAID;
    }

    /** What the books show as paid of it. */
    public function paid(): ?Money
    {
        return $this->whole === null || $this->open === null ? null : $this->whole->minus($this->open);
    }

    /** @return array{0: string, 1: string}|null what a reader is told of one that no longer stands for the tax, or stands for it paid */
    public function said(): ?array
    {
        return match ($this->stands) {
            self::PAID => ['The books show this entry as paid.', 'تُظهر الدفاتر أن هذا القيد مسدَّد.'],
            self::LATER => [
                'The entry is dated after this day, so the books do not carry the tax yet and it is counted from its own record.',
                'تاريخ القيد بعد هذا اليوم، فلا تحمل الدفاتر الضريبة بعد وتُحتسب من سجلها.',
            ],
            self::GONE => [
                'The entry is no longer posted in the books, so the tax is counted from its own record again.',
                'لم يعد القيد مرحَّلاً في الدفاتر، فعادت الضريبة تُحتسب من سجلها.',
            ],
            default => null,
        };
    }
}
