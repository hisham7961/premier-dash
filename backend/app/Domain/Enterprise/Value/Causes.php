<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Value;

/**
 * Why something could be better, in a closed list: whoever finds the same for the same thing says the same word, and so
 * marketing, operations and treasury come to one improvement and not to three.
 */
final class Causes
{
    public const string PAID_WITHOUT_USE = 'paid_without_use';

    public const string THERE_TWICE = 'there_twice';

    /** It waits, or it is done again. */
    public const string SLOW = 'slow';

    public const string SPENT_WITHOUT_RESULT = 'spent_without_result';

    public const string PRICE_TOO_LOW = 'price_too_low';

    public const string FEE_TOO_HIGH = 'fee_too_high';

    public const string BOUGHT_TOO_DEAR = 'bought_too_dear';

    public const string STOCK = 'stock';

    public const string DELIVERY = 'delivery';

    /** What was earned and did not come in. */
    public const string MONEY_MISSING = 'money_missing';

    public const string OTHER = 'other';

    public const array ALL = [self::PAID_WITHOUT_USE, self::THERE_TWICE, self::SLOW, self::SPENT_WITHOUT_RESULT, self::PRICE_TOO_LOW, self::FEE_TOO_HIGH, self::BOUGHT_TOO_DEAR, self::STOCK, self::DELIVERY, self::MONEY_MISSING, self::OTHER];

    public const array AREAS = ['marketing', 'commerce', 'treasury', 'supply', 'technology', 'excellence'];

    /** What a person typed, so that the same words come to the same thing whoever wrote them. */
    public static function about(string $typed): string
    {
        return mb_substr(mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $typed))), 0, 200);
    }
}
