<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Reorder;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use JsonSerializable;

/**
 * What a company can actually count on having, for one product.
 *
 * V3 §34 asks for *"a documented inventory position definition"* and names the mistake it is
 * guarding against in the same breath: *"Avoid subtracting reservations and open demand twice."*
 * This class is that definition, and the arithmetic is one line:
 *
 * ```
 * position  =  on hand  −  outstanding demand  +  incoming
 * ```
 *
 * One company's position, and never a scope's. V3 §34 asks for recommendations *"per company,
 * product, and warehouse"* and §58 forbids combining companies by default, and the reason is the
 * same one that makes this a position rather than a stock figure: two companies selling the same
 * product, one holding five hundred units and one holding none, have a combined position that says
 * do nothing and a real answer that says one of them is out of stock today. A measurement may be
 * added across the companies in view; the buying is done by one company.
 *
 * **On hand** is every unit in an internal location, reserved or not. **Outstanding demand** is
 * every unit promised to a customer on a confirmed order and not yet delivered. **Incoming** is
 * every unit ordered from a supplier on a confirmed order and not yet received.
 *
 * ## Why `available_quantity` is reported and never used
 *
 * Odoo's own available quantity is `quantity − reserved_quantity`, and a reservation exists
 * *because of* an open sales order: it is where a commitment is being held, not a second
 * commitment. Computing `available − outstanding demand` subtracts the reserved part of that
 * promise twice, and the position comes out short by exactly the quantity the warehouse has been
 * most careful about. On a line with 100 on hand, 40 reserved against a 40-unit order and nothing
 * else outstanding, the right answer is 60 and the double-subtracted one is 20 — a shortfall that
 * looks like a reason to buy 40 more of something the business already has.
 *
 * It is reported all the same, because a reader comparing this screen with Odoo's will see
 * Odoo's number and is owed the reconciliation rather than left to assume one of the two is
 * wrong.
 *
 * ## When the reservation says something the demand does not
 *
 * A reservation can also be held by a manufacturing order, an internal transfer or a scrap, none
 * of which this mirror holds. Where `reserved` exceeds `outstanding demand`, the excess is stock
 * that is spoken for by something the position cannot see, so the position is optimistic by that
 * much — reported as `reserved_beyond_demand` rather than silently netted, because netting it
 * would be the double subtraction above wearing a different hat.
 */
final class InventoryPosition implements JsonSerializable
{
    private function __construct(
        public readonly int $productId,
        public readonly int $companyId,
        public readonly string $productName,
        public readonly BigDecimal $onHand,
        public readonly BigDecimal $reserved,
        public readonly BigDecimal $odooAvailable,
        public readonly BigDecimal $outstandingDemand,
        public readonly BigDecimal $incoming,
        public readonly ?string $unit,
        public readonly ?string $nextIncomingDate = null,
        public readonly bool $convertible = true,
        public readonly ?string $reason = null,
        public readonly ?string $reasonAr = null,
        /** False for what Odoo keeps no stock of. What was ordered of it is known all the same. */
        public readonly bool $counted = true,
    ) {}

    public static function of(
        int $productId,
        int $companyId,
        string $productName,
        BigDecimal $onHand,
        BigDecimal $reserved,
        BigDecimal $odooAvailable,
        BigDecimal $outstandingDemand,
        BigDecimal $incoming,
        ?string $unit,
        ?string $nextIncomingDate,
    ): self {
        return new self(
            $productId, $companyId, $productName, $onHand, $reserved, $odooAvailable,
            $outstandingDemand, $incoming, $unit, $nextIncomingDate,
        );
    }

    /** A product whose quantities are written in units that do not convert into one another. */
    public static function unreadable(int $productId, int $companyId, string $productName, string $reason, string $reasonAr): self
    {
        return new self(
            $productId,
            $companyId,
            $productName,
            BigDecimal::zero(),
            BigDecimal::zero(),
            BigDecimal::zero(),
            BigDecimal::zero(),
            BigDecimal::zero(),
            null,
            null,
            convertible: false,
            reason: $reason,
            reasonAr: $reasonAr,
        );
    }

    /**
     * Of a service there is no shelf. What customers were promised and what a supplier owes stand in the orders
     * and stay; how much is on hand is nobody's to say, and nought would be a reason to buy.
     */
    public function withoutAShelf(string $reason, string $reasonAr): self
    {
        return new self(
            $this->productId, $this->companyId, $this->productName, $this->onHand, $this->reserved, $this->odooAvailable,
            $this->outstandingDemand, $this->incoming, $this->unit, $this->nextIncomingDate, $this->convertible,
            $this->reason ?? $reason, $this->reasonAr ?? $reasonAr, counted: false,
        );
    }

    /** Whether it says how much there is. Where it does not, {@see $reason} says why and nothing can be recommended. */
    public function isReadable(): bool
    {
        return $this->convertible && $this->counted;
    }

    /** On hand, less what is promised, plus what is on its way. */
    public function position(): BigDecimal
    {
        return $this->onHand->minus($this->outstandingDemand)->plus($this->incoming);
    }

    /** What is here now and not already promised: the position without the incoming. */
    public function free(): BigDecimal
    {
        return $this->onHand->minus($this->outstandingDemand);
    }

    /**
     * Stock held by something this mirror cannot see, which makes the position optimistic.
     *
     * Never subtracted. A manufacturing reservation really does take the stock, but netting it
     * here would also net every ordinary sales reservation, which `outstandingDemand` has already
     * counted in full.
     */
    public function reservedBeyondDemand(): BigDecimal
    {
        $excess = $this->reserved->minus($this->outstandingDemand);

        return $excess->isPositive() ? $excess : BigDecimal::zero();
    }

    public function jsonSerialize(): array
    {
        if (! $this->isReadable()) {
            return [
                'product_id' => $this->productId,
                'company_id' => $this->companyId,
                'product' => $this->productName,
                'readable' => false,
                'reason' => $this->reason,
                'reason_ar' => $this->reasonAr,
            ];
        }

        return [
            'product_id' => $this->productId,
            'company_id' => $this->companyId,
            'product' => $this->productName,
            'readable' => true,
            'on_hand' => self::scaled($this->onHand),
            'reserved' => self::scaled($this->reserved),
            // Odoo's own figure, carried so the two screens can be reconciled, and named for
            // where it comes from so nobody reads it as this engine's answer.
            'odoo_available' => self::scaled($this->odooAvailable),
            'outstanding_demand' => self::scaled($this->outstandingDemand),
            'incoming' => self::scaled($this->incoming),
            'next_incoming_date' => $this->nextIncomingDate,
            'free' => self::scaled($this->free()),
            'position' => self::scaled($this->position()),
            'reserved_beyond_demand' => self::scaled($this->reservedBeyondDemand()),
            'unit' => $this->unit,
            ...self::definition(),
        ];
    }

    /** @return array{definition: string, definition_ar: string} */
    public static function definition(): array
    {
        return [
            'definition' => 'Position is stock on hand, less every unit promised to a customer on '
                .'a confirmed order and not yet delivered, plus every unit ordered from a supplier '
                .'on a confirmed order and not yet received. Reserved stock is counted once, as '
                .'part of the promise it is held against, so Odoo\'s available quantity — which '
                .'has already taken the reservation off — is shown beside this figure and not '
                .'used in it.',
            'definition_ar' => 'المركز هو المخزون المتوفر، ناقص كل وحدة موعودة لعميل على طلب '
                .'مؤكَّد ولم تُسلَّم بعد، زائد كل وحدة مطلوبة من مورِّد على طلب مؤكَّد ولم '
                .'تُستلَم بعد. والمخزون المحجوز يُحتسب مرة واحدة، بوصفه جزءاً من الوعد المحجوز '
                .'له، ولذلك تُعرض كمية أودو المتاحة — التي خصمت الحجز أصلاً — بجانب هذا الرقم '
                .'لا داخله.',
        ];
    }

    private static function scaled(BigDecimal $value): string
    {
        return (string) $value->toScale(3, RoundingMode::HalfUp);
    }
}
