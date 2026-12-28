<?php

declare(strict_types=1);

namespace App\Domain\Connect\Adapters\Shapes;

use App\Domain\Connect\Contracts\ShapesARow;

/**
 * What Stripe tells in several places of one object. A charge says in three fields how far it went, its fee stands in
 * the balance transaction and in the currency of the balance, and a few currencies are counted otherwise than
 * ISO 4217 has it (docs.stripe.com/currencies).
 */
final class Stripe implements ShapesARow
{
    /** Counted with two places though they have none, and the ariary without though it has some. */
    private const PLACES = ['isk' => 2, 'ugx' => 2, 'mga' => 0];

    private const HOLDS = ['reserve_hold', 'reserve_release', 'reserved_funds', 'reserve_transaction', 'payment_network_reserve_hold', 'payment_network_reserve_release', 'payout_minimum_balance_hold', 'payout_minimum_balance_release'];

    private const KINDS = [
        'charge' => 'charge', 'payment' => 'charge',
        'refund' => 'refund', 'payment_refund' => 'refund', 'refund_failure' => 'refund', 'payment_failure_refund' => 'refund', 'payment_reversal' => 'refund',
        'stripe_fee' => 'fee', 'stripe_fx_fee' => 'fee', 'tax_fee' => 'tax', 'adjustment' => 'adjustment',
    ];

    public function shape(string $dataset, array $told): array
    {
        return match ($dataset) {
            'charges' => [$this->charge($told)],
            'refunds' => $this->refund($told),
            'disputes' => [$this->dispute($told)],
            'payouts' => [$this->payout($told)],
            'balances' => $this->balances($told),
            default => [$told],
        };
    }

    /**
     * @param  array<string, mixed>  $told
     * @return array<string, mixed>
     */
    private function charge(array $told): array
    {
        $currency = $told['currency'] ?? null;
        $isCaptured = ($told['captured'] ?? null) === true && ($told['status'] ?? null) === 'succeeded';
        $isPart = $isCaptured && Amounts::compare($told['amount_captured'] ?? null, $told['amount'] ?? null) === -1;
        $given = $told['amount_refunded'] ?? null;

        $told['@state'] = match (true) {
            ($told['status'] ?? null) === 'failed' => 'failed',
            // Under way, as a debit of a bank is for days. That is no money and no authorisation either.
            ($told['status'] ?? null) !== 'succeeded' => 'unknown',
            $isPart => 'partly_captured',
            $isCaptured => 'captured',
            // What was only held is handed back whole when it is cancelled or runs out.
            ($told['refunded'] ?? null) === true => 'voided',
            default => 'authorised',
        };
        $told['@amount'] = $this->of($told['amount'] ?? null, $currency);
        $told['@captured'] = $isCaptured ? $this->of($told['amount_captured'] ?? null, $currency) : '0';

        // After a part was captured the rest may be told as given back though it never came. Only the refunds know.
        if (! $isPart || Amounts::sign($given) === 0) {
            $told['@refunded'] = $isCaptured ? $this->of($given, $currency) : '0';
        }

        $way = $told['payment_method_details']['type'] ?? null;
        $told['@way'] = isset($told['payment_method_details']['card']['wallet']['type']) ? 'card_in_a_wallet' : $way;
        $told['@scheme'] = $told['payment_method_details']['card']['brand'] ?? null;

        return [...$told, ...$this->settled($told['balance_transaction'] ?? null, $currency, $isCaptured)];
    }

    /**
     * What became of it in the balance. A fee in another currency than the payment is not one of its amounts: it is
     * left out here and stands with the items of the payout, in its own.
     *
     * @return array<string, mixed>
     */
    private function settled(mixed $moved, mixed $currency, bool $isCaptured): array
    {
        if (! is_array($moved) || ! isset($moved['currency'])) {
            return $isCaptured ? [] : ['@fee' => null];
        }

        $own = $moved['currency'];
        $at = $isCaptured ? ['@captured_at' => $moved['created'] ?? null] : [];

        if ($own !== $currency) {
            return $at + ['@paid_currency' => $own, '@paid_amount' => $this->of($moved['amount'] ?? null, $own), '@rate' => $moved['exchange_rate'] ?? null];
        }

        $taxes = array_column(array_filter((array) ($moved['fee_details'] ?? []), static fn (mixed $one): bool => ($one['type'] ?? null) === 'tax'), 'amount');
        $tax = Amounts::sum($taxes);

        return $at + ['@fee' => $this->of(Amounts::less($moved['fee'] ?? null, $tax), $own), '@fee_tax' => $this->of($tax, $own), '@net' => $this->of($moved['net'] ?? null, $own)];
    }

    /**
     * A refund of what was only held gives no money back, because none had come.
     *
     * @param  array<string, mixed>  $told
     * @return list<array<string, mixed>>
     */
    private function refund(array $told): array
    {
        $charge = $told['charge'] ?? null;

        if (is_array($charge) && ($charge['captured'] ?? null) === false) {
            return [];
        }

        return [['@amount' => $this->of($told['amount'] ?? null, $told['currency'] ?? null), '@charge' => is_array($charge) ? $charge['id'] ?? null : $charge] + $told];
    }

    /**
     * @param  array<string, mixed>  $told
     * @return array<string, mixed>
     */
    private function dispute(array $told): array
    {
        $currency = $told['currency'] ?? null;
        $told['@amount'] = $this->of($told['amount'] ?? null, $currency);
        $moved = $told['balance_transactions'] ?? null;

        if (is_array($moved) && $moved !== [] && array_all($moved, static fn (mixed $one): bool => is_array($one) && ($one['currency'] ?? null) === $currency)) {
            $told['@fee'] = $this->of(Amounts::sum(array_column($moved, 'fee')), $currency);
            $told['@recovered'] = $this->of(Amounts::sum(array_column(array_filter($moved, static fn (array $one): bool => Amounts::sign($one['amount'] ?? null) === 1), 'amount')), $currency);
        }

        return $told;
    }

    /**
     * @param  array<string, mixed>  $told
     * @return array<string, mixed>
     */
    private function payout(array $told): array
    {
        $currency = $told['currency'] ?? null;
        $told['@amount'] = $this->of($told['amount'] ?? null, $currency);
        $told['@arrived'] = ($told['status'] ?? null) === 'paid' ? $told['arrival_date'] ?? null : null;
        $told['@reference'] = $told['trace_id']['value'] ?? $told['statement_descriptor'] ?? null;

        if (! isset($told['@items'])) {
            return $told;
        }

        // The payout stands among its own items, as what left the balance.
        $items = array_values(array_filter((array) $told['@items'], static fn (mixed $one): bool => is_array($one) && ($one['type'] ?? null) !== 'payout'));

        // A payout of money with nothing in it is one of which it is not told yet.
        if ($items === [] && Amounts::sign($told['amount'] ?? null) !== 0) {
            unset($told['@items']);

            return $told;
        }

        $told['@items'] = array_map(fn (array $one): array => $this->item($one), $items);

        return [...$told, ...($told['@amount'] === null ? [] : PayoutSums::of($told['@items'], $told['@amount']))];
    }

    /**
     * @param  array<string, mixed>  $one
     * @return array<string, mixed>
     */
    private function item(array $one): array
    {
        $source = is_string($one['source'] ?? null) ? $one['source'] : null;
        $type = is_string($one['type'] ?? null) ? $one['type'] : '';
        $kind = match (true) {
            in_array($type, self::HOLDS, true) => Amounts::sign($one['amount'] ?? null) === 1 ? 'release' : 'reserve',
            // A dispute is told as an adjustment whose source is the dispute.
            $type === 'adjustment' && preg_match('/^d[pu]_/', (string) $source) === 1 => 'dispute',
            default => self::KINDS[$type] ?? 'other',
        };
        $currency = is_string($one['currency'] ?? null) ? $one['currency'] : null;

        return [
            'id' => $one['id'] ?? null, 'kind' => $kind, 'for_key' => $source, 'for_kind' => $source === null ? null : (in_array($kind, ['charge', 'refund', 'dispute'], true) ? $kind : 'other'),
            'amount' => $this->of($one['amount'] ?? null, $currency), 'fee' => $this->of($one['fee'] ?? null, $currency), 'net' => $this->of($one['net'] ?? null, $currency),
            'currency' => $currency, 'on' => $one['created'] ?? null,
        ];
    }

    /**
     * @param  array<string, mixed>  $told
     * @return list<array<string, mixed>>
     */
    private function balances(array $told): array
    {
        $rows = [];

        foreach (['available' => 'available', 'pending' => 'pending', 'connect_reserved' => 'reserved'] as $list => $kind) {
            foreach ((array) ($told[$list] ?? []) as $one) {
                $rows[] = ['kind' => $kind, 'currency' => $one['currency'] ?? null, 'amount' => $this->of($one['amount'] ?? null, $one['currency'] ?? null), '@read_at' => $told['@read_at'] ?? null, '@read_on' => $told['@read_on'] ?? null];
            }
        }

        return $rows;
    }

    private function of(mixed $given, mixed $currency): ?string
    {
        return Amounts::ofSmallest($given, $currency, self::PLACES[is_string($currency) ? $currency : ''] ?? null);
    }
}
