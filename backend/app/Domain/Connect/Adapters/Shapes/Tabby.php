<?php

declare(strict_types=1);

namespace App\Domain\Connect\Adapters\Shapes;

use App\Domain\Connect\Contracts\ShapesARow;

/**
 * Tabby tells a payment with what was captured of it and what was given back. Authorised is no money yet, and `CLOSED`
 * says both that all was captured and that it was closed without anything: only the captures tell the two apart.
 */
final class Tabby implements ShapesARow
{
    public function shape(string $dataset, array $told): array
    {
        $captures = $told['captures'] ?? null;
        $refunds = $told['refunds'] ?? null;

        // Tabby writes no list where there was none.
        if (! isset($told['id'], $told['amount'], $told['status']) || ! is_array($captures ??= []) || ! is_array($refunds ??= [])) {
            return [$told];
        }

        if ($dataset === 'refunds') {
            return array_values(array_map(static fn (mixed $one): array => (is_array($one) ? $one : []) + ['@payment' => $told], $refunds));
        }

        $amount = static fn (mixed $one): mixed => $one['amount'] ?? null;
        $captured = $captures === [] ? '0' : Amounts::sum(array_map($amount, $captures));
        $isAll = $captured !== null && Amounts::compare($captured, $told['amount']) >= 0;

        return [[...$told,
            '@captured' => $captured,
            '@refunded' => $refunds === [] ? '0' : Amounts::sum(array_map($amount, $refunds)),
            '@captured_at' => $captures === [] ? null : max(array_column($captures, 'created_at') ?: [null]),
            '@state' => match (true) {
                $told['status'] === 'AUTHORIZED' && $captures === [] => 'authorised',
                $told['status'] === 'CLOSED' && $captures === [] => 'voided',
                in_array($told['status'], ['AUTHORIZED', 'CLOSED'], true) => $isAll ? 'captured' : 'partly_captured',
                default => $told['status'],
            },
        ]];
    }
}
