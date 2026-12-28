<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Assurance;

use App\Domain\Access\Permissions as P;
use App\Models\EnterpriseLeak;
use App\Models\FabricCase;
use App\Models\User;

/**
 * Where on its way money can be missing: it was not billed, not collected, not handed over, or too much of it was taken. One
 * sale can be missing at two of them at once, so what is missing at one is never added to what is missing at another.
 *
 * Half of the kinds are cases of the money that stand already; they are read from there and written nowhere again.
 */
final class LeakKinds
{
    public const string BILLED = 'billed';

    public const string COLLECTED = 'collected';

    public const string SETTLED = 'settled';

    public const string TAKEN = 'taken';

    public const array PLACES = [
        self::BILLED => [FabricCase::ORDER_INVOICE, EnterpriseLeak::SERVICE_UNINVOICED, EnterpriseLeak::SUBSCRIPTION_UNBILLED, EnterpriseLeak::BILLED_TOO_LITTLE],
        self::COLLECTED => [FabricCase::INVOICE_PAYMENT, EnterpriseLeak::ORDER_UNPAID, EnterpriseLeak::BILL_UNPAID],
        self::SETTLED => [FabricCase::PAYMENT_PAYOUT, FabricCase::PAYOUT_BANK, FabricCase::COD],
        self::TAKEN => [FabricCase::FEE, FabricCase::REFUND, EnterpriseLeak::REDUCTION_OVER, EnterpriseLeak::COMMISSION_OVER, EnterpriseLeak::CREDIT_MISSING],
    ];

    /** The cases that say money is missing. One about goods does not. */
    public const array CASES = [FabricCase::ORDER_INVOICE, FabricCase::INVOICE_PAYMENT, FabricCase::PAYMENT_PAYOUT, FabricCase::PAYOUT_BANK, FabricCase::COD, FabricCase::FEE, FabricCase::REFUND];

    /** Those where more was taken than should have been: there it is the other way round. */
    public const array TOO_MUCH = [FabricCase::FEE, FabricCase::REFUND];

    /** What a page about selling shows of it. */
    public const array OF_SELLING = [FabricCase::ORDER_INVOICE, FabricCase::INVOICE_PAYMENT, FabricCase::REFUND, EnterpriseLeak::SERVICE_UNINVOICED, EnterpriseLeak::SUBSCRIPTION_UNBILLED, EnterpriseLeak::BILLED_TOO_LITTLE, EnterpriseLeak::ORDER_UNPAID, EnterpriseLeak::BILL_UNPAID, EnterpriseLeak::REDUCTION_OVER, EnterpriseLeak::COMMISSION_OVER];

    private const array NEEDS = [
        FabricCase::ORDER_INVOICE => [P::ENTERPRISE_VIEW_COMMERCE, P::FINANCE_VIEW], FabricCase::INVOICE_PAYMENT => [P::ENTERPRISE_VIEW_COMMERCE, P::ENTERPRISE_VIEW_TREASURY], FabricCase::REFUND => [P::ENTERPRISE_VIEW_COMMERCE, P::ENTERPRISE_VIEW_TREASURY],
        FabricCase::PAYMENT_PAYOUT => [P::ENTERPRISE_VIEW_TREASURY], FabricCase::PAYOUT_BANK => [P::ENTERPRISE_VIEW_TREASURY], FabricCase::COD => [P::ENTERPRISE_VIEW_TREASURY], FabricCase::FEE => [P::ENTERPRISE_VIEW_TREASURY], FabricCase::STOCK => [P::ENTERPRISE_VIEW_SUPPLY],
        EnterpriseLeak::SERVICE_UNINVOICED => [P::ENTERPRISE_VIEW_COMMERCE, P::FINANCE_VIEW], EnterpriseLeak::SUBSCRIPTION_UNBILLED => [P::ENTERPRISE_VIEW_COMMERCE], EnterpriseLeak::BILLED_TOO_LITTLE => [P::ENTERPRISE_VIEW_COMMERCE], EnterpriseLeak::BILL_UNPAID => [P::ENTERPRISE_VIEW_COMMERCE, P::ENTERPRISE_VIEW_TREASURY],
        EnterpriseLeak::ORDER_UNPAID => [P::ENTERPRISE_VIEW_COMMERCE, P::ENTERPRISE_VIEW_TREASURY], EnterpriseLeak::REDUCTION_OVER => [P::ENTERPRISE_VIEW_COMMERCE],
        // What was agreed is an amount of a contract, and what was earned by it follows from what was bought.
        EnterpriseLeak::COMMISSION_OVER => [P::ENTERPRISE_VIEW_TREASURY, P::LEGAL_VIEW, P::LEGAL_VIEW_SENSITIVE_PARTIES, P::LEGAL_VIEW_FINANCIAL_EXPOSURE], EnterpriseLeak::CREDIT_MISSING => [P::ENTERPRISE_VIEW_TREASURY, P::LEGAL_VIEW, P::LEGAL_VIEW_SENSITIVE_PARTIES, P::LEGAL_VIEW_FINANCIAL_EXPOSURE, P::PURCHASES_VIEW, P::PURCHASES_VIEW_SUPPLIER_PRICING, P::FINANCE_VIEW_PAYABLES],
    ];

    /** @return list<string> the rights to both sides of it: what should have come, and what did */
    public static function needsOf(string $kind): array
    {
        return self::NEEDS[$kind];
    }

    /** @return list<string> what this reader may be told of */
    public static function openTo(User $reader): array
    {
        return array_keys(array_filter(array_diff_key(self::NEEDS, [FabricCase::STOCK => 1]), static fn (array $needs): bool => array_all($needs, $reader->hasPermission(...))));
    }

    public static function placeOf(string $kind): string
    {
        return (string) array_find_key(self::PLACES, static fn (array $kinds): bool => in_array($kind, $kinds, true));
    }
}
