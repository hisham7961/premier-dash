<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit;

/**
 * Which screen of this platform shows the record a finding is about.
 *
 * Only the kinds that have a screen. A journal entry has none, and a link that opened something
 * close to it would send the reader to the wrong record.
 */
final class Link
{
    public const INVOICE = 'invoice';

    public const PAYMENT = 'payment';

    public const ORDER = 'order';

    public const PURCHASE_ORDER = 'purchase_order';

    /** The product with the files kept of it, in the legal centre. */
    public const PRODUCT = 'product';

    /** @return array{type: string, id: int}|null */
    public static function invoice(mixed $id): ?array
    {
        return self::to(self::INVOICE, $id);
    }

    /** @return array{type: string, id: int}|null */
    public static function payment(mixed $id): ?array
    {
        return self::to(self::PAYMENT, $id);
    }

    /** @return array{type: string, id: int}|null */
    public static function order(mixed $id): ?array
    {
        return self::to(self::ORDER, $id);
    }

    /** @return array{type: string, id: int}|null */
    public static function purchaseOrder(mixed $id): ?array
    {
        return self::to(self::PURCHASE_ORDER, $id);
    }

    /** @return array{type: string, id: int}|null */
    public static function product(mixed $id): ?array
    {
        return self::to(self::PRODUCT, $id);
    }

    /** @return array{type: string, id: int}|null */
    private static function to(string $type, mixed $id): ?array
    {
        return $id === null ? null : ['type' => $type, 'id' => (int) $id];
    }
}
