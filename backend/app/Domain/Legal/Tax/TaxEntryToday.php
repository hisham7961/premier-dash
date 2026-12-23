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

    /** Named for the tax, and nothing shows yet that it is. */
    public const WAITING = 'waiting';

    /** It carries several taxes, and what each of them is of it is not known. */
    public const UNDIVIDED = 'undivided';

    /** @param  bool  $partly  something of the whole entry is paid, and the books do not say which of its taxes it was for */
    private function __construct(public string $stands, public ?Money $whole = null, public ?Money $open = null, public bool $partly = false) {}

    public static function found(Money $whole, Money $open): self
    {
        return new self($open->isPositive() ? self::OPEN : self::PAID, $whole, $open);
    }

    /**
     * The part of it one tax is, where it carries more than that. The books say what is left of the
     * entry and not of which tax, so none is paid until nothing of the entry is open.
     */
    public function shareOf(Money $share): self
    {
        if ($this->whole === null || $this->open === null || $share->compareTo($this->whole) >= 0) {
            return $this;
        }

        return $this->stands === self::PAID
            ? new self(self::PAID, $share, Money::zero($share->currency))
            : new self(self::OPEN, $share, $share, partly: $this->open->compareTo($this->whole) < 0);
    }

    public static function waiting(): self
    {
        return new self(self::WAITING);
    }

    public static function undivided(): self
    {
        return new self(self::UNDIVIDED);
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
            self::OPEN => ! $this->partly ? null : [
                'Part of this entry is paid, and the books do not say for which of its taxes. None of them counts as paid until all of it is.',
                'سُدِّد جزء من هذا القيد، ولا تذكر الدفاتر لأي من ضرائبه كان. فلا تُعدّ أي منها مسددة حتى يُسدَّد كله.',
            ],
            self::WAITING => [
                'Nothing shows yet that this entry is the tax. It waits for a document or a second person, and until then the tax is counted from its own record.',
                'لا شيء يثبت بعد أن هذا القيد هو الضريبة. وهو ينتظر مستنداً أو شخصاً ثانياً، وإلى ذلك الحين تُحتسب الضريبة من سجلها.',
            ],
            self::UNDIVIDED => [
                'This entry carries several taxes and their parts of it are not known, or come to more than it holds. The tax is counted from its own record.',
                'يحمل هذا القيد عدة ضرائب ولا يُعرف نصيب كل منها، أو يزيد مجموع أنصبتها على ما فيه. فتُحتسب الضريبة من سجلها.',
            ],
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
