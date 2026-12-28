<?php

declare(strict_types=1);

namespace App\Domain\Connect\Adapters;

use App\Domain\Connect\Adapters\Shapes\Amounts;
use App\Domain\Connect\Contracts\ShapesARow;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;

/**
 * Amazon tells an amount as a list of what it is made of, and a movement of money as a tree of it. Here the parts of an
 * order are put under one name each, and a movement is taken apart into what was sold, what Amazon kept and what it
 * gave back. The parts are only used where they add up to what Amazon says of the whole.
 */
final readonly class AmazonSeller implements ShapesARow
{
    /** The words of a part, the first that is found in it. What none of them fits is `other`, and its own name stands beside it. */
    private const PARTS = [
        'tax|\\bvat\\b' => 'tax', 'advertis|\bads?\b|sponsored' => 'advertising', 'reserve' => 'reserve', 'storage' => 'storage', 'commission|referral' => 'commission',
        'fba|fulfil' => 'fulfilment', 'shipping|postage|label' => 'shipping', '\\bcod\\b|cash on delivery' => 'cod',
        'reimburse|adjustment|correction' => 'adjustment', 'principal|principle|product charge|sales?\b' => 'charge', 'fee' => 'fee',
    ];

    /** Held back once, and since then told a second time as what was let go. */
    private const LET_GO = 'DEFERRED_RELEASED';

    public function shape(string $dataset, array $told): array
    {
        // Until Amazon has the payment it tells no amount, and the seller has nothing to do. The order comes once it changes.
        if ($dataset === 'orders' && ! isset($told['proceeds']['grandTotal']) && str_starts_with((string) ($told['fulfillment']['fulfillmentStatus'] ?? ''), 'PENDING')) {
            return [];
        }

        // It was let go and stands in the same list again, as a movement of its own.
        if ($dataset === 'returns' && ($told['transactionStatus'] ?? null) === self::LET_GO) {
            return [];
        }

        return [match ($dataset) {
            'orders' => $this->order($told),
            'returns' => $this->refund($told),
            'payouts' => $this->payout($told),
            // For sale, only found, or neither: an empty list says something here.
            'listings' => is_array($is = $told['summaries'][0]['status'] ?? null) ? ['@state' => in_array('BUYABLE', $is, true) ? 'BUYABLE' : 'NOT_BUYABLE'] + $told : $told,
            default => $told,
        }];
    }

    /**
     * @param  array<string, mixed>  $told
     * @return array<string, mixed>
     */
    private function order(array $told): array
    {
        $currency = $told['orderItems'][0]['product']['price']['unitPrice']['currencyCode'] ?? null;

        // An order that was cancelled may lose its amounts. Nothing is owed for it.
        if (($told['fulfillment']['fulfillmentStatus'] ?? null) === 'CANCELLED' && ! isset($told['proceeds']['grandTotal']) && is_string($currency)) {
            $told['proceeds']['grandTotal'] = ['amount' => '0', 'currencyCode' => $currency];
        }

        $parts = $told['proceeds']['breakdowns'] ?? null;

        if (is_array($parts)) {
            $told['@charges'] = self::added($parts, ['GIFT_WRAP', 'COD_FEE', 'DELIVERY_TIP', 'OTHER']);
            $told['@off'] = self::positive(self::added($parts, ['DISCOUNT']));
        }

        foreach ((array) ($told['orderItems'] ?? []) as $nth => $item) {
            if (is_array($item['proceeds']['breakdowns'] ?? null)) {
                $told['orderItems'][$nth]['@off'] = self::positive(self::added($item['proceeds']['breakdowns'], ['DISCOUNT']));
            }
        }

        return $told;
    }

    /**
     * What the customer got back is what stands beside the fees; the movement itself is less, as Amazon gives back a part of its own.
     *
     * @param  array<string, mixed>  $told
     * @return array<string, mixed>
     */
    private function refund(array $told): array
    {
        $sum = BigDecimal::zero();
        $leaves = self::parts($told);

        if ($leaves === null) {
            return $told;
        }

        foreach ($leaves as [$path, $amount]) {
            $sum = in_array(self::kind($path), ['charge', 'tax', 'shipping'], true) && preg_match('/expense|fee/i', $path) !== 1 ? $sum->plus($amount) : $sum;
        }

        return ['@given_back' => (string) $sum->negated()] + $told;
    }

    /**
     * @param  array<string, mixed>  $told
     * @return array<string, mixed>
     */
    private function payout(array $told): array
    {
        $isOpen = ($told['ProcessingStatus'] ?? null) === 'Open';
        $told['@state'] = $isOpen ? 'Open' : ($told['FundTransferStatus'] ?? null);

        if (! is_array($told['@movements'] ?? null)) {
            return $told;
        }

        $told['@items'] = [];

        foreach ($told['@movements'] as $movement) {
            // What is held back is not in the money of a payout, and what was let go comes as another movement.
            if (in_array($movement['transactionStatus'] ?? null, ['DEFERRED', self::LET_GO], true)) {
                continue;
            }

            $leaves = is_array($movement) ? self::parts($movement) : null;
            $whole = is_array($movement) ? $movement : [];
            $isRefund = ($whole['transactionType'] ?? null) === 'Refund';
            $type = (string) ($whole['transactionType'] ?? '');

            foreach ($leaves ?? [[$type, $whole['totalAmount']['currencyAmount'] ?? null]] as $nth => [$path, $amount]) {
                $kind = self::kind($path) === 'other' ? self::kind($type) : self::kind($path);
                $told['@items'][] = [
                    'key' => ($whole['transactionId'] ?? '').'|'.$nth, 'kind' => $isRefund && $kind === 'charge' ? 'refund' : $kind,
                    'amount' => $amount, 'order' => self::named($whole, 'ORDER_ID'),
                ] + $whole;
            }
        }

        // An open one goes on changing while it is asked about.
        $rest = $isOpen ? null : Unexplained::of($told['OriginalTotal']['CurrencyAmount'] ?? null, array_column($told['@items'], 'amount'));

        if ($rest !== null) {
            $told['@items'][] = ['key' => Unexplained::KEY, 'kind' => Unexplained::WORD, 'amount' => $rest, 'order' => null, 'totalAmount' => ['currencyCode' => $told['OriginalTotal']['CurrencyCode'] ?? null]];
        }

        return $told;
    }

    /** @param  array<string, mixed>  $movement */
    private static function named(array $movement, string $name): ?string
    {
        foreach ((array) ($movement['relatedIdentifiers'] ?? []) as $one) {
            if (($one['relatedIdentifierName'] ?? null) === $name) {
                return (string) ($one['relatedIdentifierValue'] ?? '') ?: null;
            }
        }

        return null;
    }

    /**
     * The ends of the tree with their amounts, or null where they are not the whole.
     *
     * @param  array<string, mixed>  $movement
     * @return list<array{0: string, 1: string}>|null
     */
    private static function parts(array $movement): ?array
    {
        $tree = $movement['breakdowns'] ?? null;
        $ends = self::ends(is_array($tree) ? (array) ($tree['breakdowns'] ?? $tree) : [], '');

        try {
            $sum = array_reduce($ends, static fn (BigDecimal $sum, array $one): BigDecimal => $sum->plus(Amounts::number($one[1])), BigDecimal::zero());

            return $ends !== [] && $sum->isEqualTo(Amounts::number($movement['totalAmount']['currencyAmount'] ?? null)) ? $ends : null;
        } catch (MathException) {
            return null;
        }
    }

    /**
     * @param  array<array-key, mixed>  $tree
     * @return list<array{0: string, 1: string}>
     */
    private static function ends(array $tree, string $above): array
    {
        $ends = [];

        foreach ($tree as $one) {
            $name = $above.' > '.($one['breakdownType'] ?? '');
            $below = (array) ($one['breakdowns'] ?? []);
            $ends = [...$ends, ...($below === [] ? [[$name, (string) ($one['breakdownAmount']['currencyAmount'] ?? '')]] : self::ends($below, $name))];
        }

        return $ends;
    }

    /** The last word of the path that means something counts: a tax on a fee is a tax, a fee among sales a fee. */
    private static function kind(string $path): string
    {
        foreach (array_reverse(explode(' > ', $path)) as $step) {
            // "ProductAdsPayment" and "Product Charges" are read alike.
            $step = (string) preg_replace('/(?<=[a-z])(?=[A-Z])/', ' ', $step);

            foreach (self::PARTS as $words => $kind) {
                if (preg_match("/{$words}/i", $step) === 1) {
                    return $kind;
                }
            }
        }

        return 'other';
    }

    /**
     * @param  array<array-key, mixed>  $parts
     * @param  list<string>  $types
     */
    private static function added(array $parts, array $types): ?string
    {
        try {
            return (string) array_reduce($parts, static fn (BigDecimal $sum, mixed $one): BigDecimal => in_array($one['type'] ?? null, $types, true) ? $sum->plus(Amounts::number($one['subtotal']['amount'] ?? null)) : $sum, BigDecimal::zero());
        } catch (MathException) {
            return null;
        }
    }

    private static function positive(?string $amount): ?string
    {
        return $amount === null ? null : ltrim($amount, '-');
    }
}
