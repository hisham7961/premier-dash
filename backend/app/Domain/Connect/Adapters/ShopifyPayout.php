<?php

declare(strict_types=1);

namespace App\Domain\Connect\Adapters;

use App\Domain\Connect\Contracts\ShapesARow;

/**
 * Shopify names the direction of a payout beside its amount. Money it took from the bank is below nought here, whichever
 * sign it is told with; without a direction there is no amount, and the payout is laid aside.
 */
final readonly class ShopifyPayout implements ShapesARow
{
    public function shape(string $dataset, array $told): array
    {
        $amount = $told['net']['amount'] ?? null;
        $told['net']['amount'] = match ($told['transactionType'] ?? null) {
            'DEPOSIT' => $amount,
            'WITHDRAWAL' => is_string($amount) ? '-'.ltrim($amount, '-') : null,
            default => null,
        };

        $items = $told['@items'] ?? null;
        $rest = is_array($items) ? Unexplained::of($told['net']['amount'], array_map(static fn (mixed $one): mixed => $one['net']['amount'] ?? null, $items)) : null;

        if ($rest !== null) {
            $of = ['amount' => $rest, 'currencyCode' => $told['net']['currencyCode'] ?? null];
            $told['@items'][] = ['id' => Unexplained::KEY, 'type' => Unexplained::WORD, 'amount' => $of, 'net' => $of];
        }

        return [$told];
    }
}
