<?php

declare(strict_types=1);

namespace App\Domain\Connect\Adapters\Shapes;

use App\Domain\Connect\Contracts\ShapesARow;

/**
 * MyFatoorah tells an invoice with every try to pay it. A try is a payment, an invoice nobody tried to pay is none. The
 * amounts stand with the invoice and belong to the try that went well, the charge of MyFatoorah among them, in the
 * currency of the account; what the customer paid can be in another.
 */
final class MyFatoorah implements ShapesARow
{
    public function shape(string $dataset, array $told): array
    {
        return match ($dataset) {
            'charges' => $this->charges($told),
            'payouts' => [$this->payout($told)],
            default => [$told],
        };
    }

    /**
     * @param  array<string, mixed>  $told
     * @return list<array<string, mixed>>
     */
    private function charges(array $told): array
    {
        $amount = $told['Amount'] ?? null;
        $tries = $told['Transactions'] ?? null;

        if (! is_array($amount) || ! is_array($tries)) {
            return [$told];
        }

        [$phone, $mail] = array_map(static fn (mixed $one): string => is_scalar($one) ? (string) $one : '', [$told['Customer']['Mobile'] ?? null, $told['Customer']['Email'] ?? null]);
        // Of a customer who gave no number the code of the country alone is told. It is nobody.
        $who = $mail !== '' ? $mail : (strlen((string) preg_replace('/\D+/', '', $phone)) >= 10 ? $phone : null);
        $isSame = ($amount['PayCurrency'] ?? null) === ($amount['BaseCurrency'] ?? '');
        $rows = [];

        foreach ($tries as $one) {
            $isTaken = ($one['Status'] ?? null) === 'SUCCESS';
            $row = ['Invoice' => $told['Invoice'] ?? null, 'Transaction' => $one, 'Amount' => $amount, '@who' => $who, '@captured' => $isTaken ? $amount['ValueInPayCurrency'] ?? null : '0'];
            $rows[] = match (true) {
                ! $isTaken => $row,
                $isSame => $row + ['@fee' => $amount['ServiceCharge'] ?? null, '@fee_tax' => $amount['ServiceChargeVAT'] ?? null, '@net' => $amount['ReceivableAmount'] ?? null, '@taken_at' => $told['Invoice']['PaidDate'] ?? null],
                default => $row + ['@paid_currency' => $amount['BaseCurrency'] ?? null, '@paid_amount' => $amount['ValueInBaseCurrency'] ?? null, '@taken_at' => $told['Invoice']['PaidDate'] ?? null],
            };
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $told
     * @return array<string, mixed>
     */
    private function payout(array $told): array
    {
        if (! is_array($told['@items'] ?? null)) {
            return $told;
        }

        // Whether MyFatoorah counts invoices or the payments of them is not said. Fewer than told by either way, and some are missing.
        $came = max(count($told['@items']), array_sum(array_map(static fn (mixed $one): int => count((array) ($one['Transactions'] ?? [])), $told['@items'])));

        if (Amounts::compare($told['Deposit']['TransactionsCount'] ?? ($came === 0 ? 1 : 0), $came) === 1) {
            unset($told['@items']);

            return $told;
        }

        $items = [];

        foreach ($told['@items'] as $one) {
            $amount = $one['Amount'] ?? [];
            $paid = array_find((array) ($one['Transactions'] ?? []), static fn (mixed $try): bool => is_array($try) && ($try['Status'] ?? null) === 'SUCCESS');
            $items[] = [
                'id' => $one['Invoice']['Id'] ?? null, 'kind' => 'charge', 'payment' => $paid['PaymentId'] ?? null, 'currency' => $amount['BaseCurrency'] ?? null, 'amount' => $amount['ValueInBaseCurrency'] ?? null,
                'fee' => Amounts::sum([$amount['ServiceCharge'] ?? null, $amount['ServiceChargeVAT'] ?? null]), 'net' => $one['Deposit']['DepositedValue'] ?? null, 'on' => $one['Invoice']['PaidDate'] ?? null,
            ];
        }

        $sums = PayoutSums::of($items);

        return [...$told, '@items' => $items, ...array_intersect_key($sums, ['@gross' => 1, '@fees' => 1, '@from' => 1, '@to' => 1])];
    }
}
