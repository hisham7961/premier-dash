<?php

declare(strict_types=1);

namespace App\Domain\Money;

/**
 * What was given back of a payment, as SQL over a row of `fabric_charges`: one answer for everybody who takes it off.
 *
 * Some payment companies say it with the payment. Others leave it untold there and tell each refund by itself, and then
 * it is the refunds that were paid and name this payment, in its currency.
 */
final class GivenBack
{
    /** @param  string  $charge  the name the payment has in the statement */
    public static function of(string $charge): string
    {
        return "coalesce({$charge}.refunded, (select sum(its_refund.amount) from fabric_refunds its_refund where its_refund.legal_entity_id = {$charge}.legal_entity_id and its_refund.connect_source_id = {$charge}.connect_source_id"
            ." and its_refund.charge_key = {$charge}.key and its_refund.currency = {$charge}.currency and its_refund.state = 'done' and its_refund.gone_at is null), 0)";
    }
}
