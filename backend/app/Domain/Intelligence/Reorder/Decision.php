<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Reorder;

use App\Models\ReorderDecision;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use JsonSerializable;

/**
 * One decision an owner took about one recommendation, and whether it still fits the figures.
 *
 * V3 §34 asks for local approval, rejection and notes. What it does not ask for, and what a
 * decision stored as a flag cannot give, is the answer to the question that actually matters a week
 * later: *is this still the thing I approved?* A decision is taken against a quantity, and the
 * quantity moves as the forecast and the shelf move. Two hundred approved on Monday is not the two
 * hundred and forty Thursday asks for, and an interface that shows a green tick beside the new
 * figure has silently signed an owner's name to a number they never saw.
 *
 * So each decision keeps what it was taken against, and {@see movedSince()} compares that to what
 * the recommendation says now, in both languages, with the difference named.
 */
final class Decision implements JsonSerializable
{
    /**
     * Decimal places a quantity is published at, here and on a recommendation.
     *
     * The one number both sides of a comparison are reduced to before they are called equal or
     * different. See {@see movedSince()}.
     */
    public const SHOWN = 3;

    private function __construct(
        public readonly int $id,
        public readonly int $companyId,
        public readonly int $productId,
        public readonly string $status,
        public readonly ?string $note,
        public readonly ?string $reference,
        public readonly ?BigDecimal $quantity,
        public readonly ?BigDecimal $reorderPoint,
        public readonly ?BigDecimal $cost,
        public readonly ?string $costCurrency,
        public readonly ?string $risk,
        public readonly ?int $decidedBy,
        public readonly ?string $decidedByName,
        public readonly CarbonImmutable $decidedAt,
    ) {}

    public static function fromRow(object $row): self
    {
        return new self(
            id: (int) $row->id,
            companyId: (int) $row->company_id,
            productId: (int) $row->product_id,
            status: (string) $row->status,
            note: $row->note === null ? null : (string) $row->note,
            reference: $row->reference === null ? null : (string) $row->reference,
            quantity: self::decimal($row->quantity ?? null),
            reorderPoint: self::decimal($row->reorder_point ?? null),
            cost: self::decimal($row->cost ?? null),
            costCurrency: $row->cost_currency === null ? null : (string) $row->cost_currency,
            risk: $row->risk === null ? null : (string) $row->risk,
            decidedBy: $row->decided_by === null ? null : (int) $row->decided_by,
            decidedByName: ($row->decided_by_name ?? null) === null ? null : (string) $row->decided_by_name,
            decidedAt: CarbonImmutable::parse((string) $row->decided_at),
        );
    }

    /** Whether anything is still expected to be bought on the strength of this. */
    public function isOpen(): bool
    {
        return in_array($this->status, ReorderDecision::OPEN, true);
    }

    /**
     * What has changed since this was decided, if anything.
     *
     * Null where the two agree, or where there is nothing to compare: a decision taken against a
     * recommendation that published no quantity has no figure to have moved, and saying "the
     * quantity has changed" about a quantity that never existed would be its own small lie.
     *
     * The two are compared at the scale the figure is *published* at, not at the scale either
     * happens to be carried at. A decision stores six decimal places and the engine recomputes to
     * eight, so an untruncated comparison finds a difference in the seventh decimal of a figure
     * nobody has moved and reports "an increase of 0.000" — a warning about nothing, on every row,
     * which is the fastest way to teach a reader to ignore the warning that matters. Three places
     * is what the reader was shown and therefore what they can be said to have agreed to.
     *
     * @return array{en: string, ar: string, was: string, now: string, difference: string}|null
     */
    public function movedSince(?BigDecimal $suggested): ?array
    {
        if ($this->quantity === null || $suggested === null) {
            return null;
        }

        $decided = $this->quantity->toScale(self::SHOWN, RoundingMode::HalfUp);
        $asks = $suggested->toScale(self::SHOWN, RoundingMode::HalfUp);

        if ($decided->isEqualTo($asks)) {
            return null;
        }

        $was = (string) $decided;
        $now = (string) $asks;
        $difference = (string) $asks->minus($decided);
        $up = $asks->isGreaterThan($decided);

        return [
            'en' => 'This was '.$this->readableStatus().' against '.$was.' units. The recommendation '
                .'now asks for '.$now.' — '.($up ? 'an increase' : 'a decrease').' of '
                .ltrim($difference, '-').'. The decision stands for the figure it was taken against, '
                .'not for this one.',
            'ar' => 'اتُّخِذ هذا القرار ('.$this->readableStatusAr().') مقابل '.$was.' وحدة. والتوصية '
                .'الآن تطلب '.$now.' — '.($up ? 'بزيادة' : 'بنقصان').' قدره '.ltrim($difference, '-')
                .'. والقرار قائم على الرقم الذي اتُّخِذ مقابله لا على هذا.',
            'was' => $was,
            'now' => $now,
            'difference' => $difference,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return [
            'id' => $this->id,
            'company_id' => $this->companyId,
            'product_id' => $this->productId,
            'status' => $this->status,
            'status_label' => $this->readableStatus(),
            'status_label_ar' => $this->readableStatusAr(),
            'open' => $this->isOpen(),
            'note' => $this->note,
            'reference' => $this->reference,
            'decided_against' => [
                'quantity' => $this->quantity === null
                    ? null
                    : (string) $this->quantity->toScale(self::SHOWN, RoundingMode::HalfUp),
                'reorder_point' => $this->reorderPoint === null
                    ? null
                    : (string) $this->reorderPoint->toScale(self::SHOWN, RoundingMode::HalfUp),
                'cost' => $this->cost === null
                    ? null
                    : (string) $this->cost->toScale(self::SHOWN, RoundingMode::HalfUp),
                'cost_currency' => $this->costCurrency,
                'risk' => $this->risk,
            ],
            'decided_by' => $this->decidedBy,
            'decided_by_name' => $this->decidedByName,
            'decided_at' => $this->decidedAt->toIso8601String(),
            // Said on every decision, because this is the field a reader is most likely to take
            // for a fact about Odoo. It is a fact about this platform and about one person.
            'source' => 'local',
            'source_note' => 'Recorded in this platform by the person named. Nothing was written to '
                .'Odoo, and no status here was inferred from a purchase order found there.',
            'source_note_ar' => 'سُجِّل في هذه المنصّة باسم الشخص المذكور. لم يُكتب شيء في أودو، '
                .'ولم تُستنتج أي حالة هنا من طلب شراء موجود هناك.',
        ];
    }

    private function readableStatus(): string
    {
        return match ($this->status) {
            ReorderDecision::APPROVED => 'approved',
            ReorderDecision::REJECTED => 'rejected',
            ReorderDecision::ORDERED => 'marked as ordered',
            default => 'cleared',
        };
    }

    private function readableStatusAr(): string
    {
        return match ($this->status) {
            ReorderDecision::APPROVED => 'موافَق عليه',
            ReorderDecision::REJECTED => 'مرفوض',
            ReorderDecision::ORDERED => 'مُعلَّم كمطلوب',
            default => 'مُلغى',
        };
    }

    private static function decimal(mixed $value): ?BigDecimal
    {
        return $value === null ? null : BigDecimal::of((string) $value);
    }
}
