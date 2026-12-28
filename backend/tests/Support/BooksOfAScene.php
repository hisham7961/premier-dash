<?php

declare(strict_types=1);

namespace Tests\Support;

/**
 * What an invented Odoo holds of the invoices of a scene, in the shapes of {@see InventedShop}: each with one line of
 * goods, the entry of the customer, and the two halves of its cost, which say the same pieces once more.
 */
final class BooksOfAScene
{
    private const array EMPTIED = ['sale.order', 'sale.order.line', 'account.move', 'account.move.line', 'stock.move', 'stock.quant'];

    /**
     * @param  list<array{number: string, day: string, pieces: int, each: float, cost: float, company?: int, of?: string}>  $invoices  `of` is the number of the order it names
     * @return array<string, list<array<string, mixed>>>
     */
    public static function tables(array $invoices): array
    {
        $shop = InventedShop::tables();
        [$document] = $shop['account.move'];
        $lines = array_column($shop['account.move.line'], null, 'id');
        [$goods, $owed, $cost, $sent] = [$lines[8011], $lines[8017], $lines[8021], $lines[8022]];
        $tables = [...$shop, ...array_fill_keys(self::EMPTIED, [])];

        foreach ($invoices as $n => $one) {
            $id = 100 + $n;
            [$total, $spent] = [$one['pieces'] * $one['each'], $one['pieces'] * $one['cost']];
            $company = [$one['company'] ?? 1, 'A company of the scene'];
            $in = ['move_id' => [$id, $one['number']], 'move_name' => $one['number'], 'company_id' => $company, 'date' => $one['day'], 'write_date' => $one['day'].' 10:00:00'];
            $tables['account.move'][] = [
                'id' => $id, 'name' => $one['number'], 'company_id' => $company, 'invoice_date' => $one['day'], 'date' => $one['day'], 'invoice_date_due' => $one['day'], 'invoice_origin' => $one['of'] ?? false, 'ref' => $one['of'] ?? false,
                ...array_fill_keys(['amount_untaxed', 'amount_total', 'amount_residual', 'amount_untaxed_signed', 'amount_total_signed', 'amount_residual_signed'], $total),
                'create_date' => $one['day'].' 09:00:00', 'write_date' => $one['day'].' 10:00:00',
            ] + $document;
            $entry = static fn (int $line, float $balance, array $says): array => ['id' => 10 * $id + $line, 'balance' => $balance, 'amount_currency' => $balance, 'debit' => max($balance, 0.0), 'credit' => max(-$balance, 0.0)] + $says + $in;
            $says = static fn (float $each): array => ['quantity' => (float) $one['pieces'], 'price_unit' => $each, 'price_subtotal' => $one['pieces'] * $each, 'price_total' => $one['pieces'] * $each];
            array_push($tables['account.move.line'],
                $entry(1, -$total, $says($one['each'])) + $goods,
                $entry(2, $total, ['amount_residual' => $total, 'name' => $one['number']]) + $owed,
                $entry(3, $spent, $says(-$one['cost'])) + $cost,
                $entry(4, -$spent, $says($one['cost'])) + $sent,
            );
        }

        return $tables;
    }
}
