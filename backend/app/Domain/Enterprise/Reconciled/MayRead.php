<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Reconciled;

use App\Domain\Access\Permissions as P;
use App\Domain\Fabric\Contracts\Reference;
use App\Models\FabricCase;
use App\Models\User;

/** Who reads which side of the money, and which kind of case: both of its sides stand in one, so it takes what both take. */
final class MayRead
{
    private const OF_A_SOURCE = [
        'order' => P::ENTERPRISE_VIEW_COMMERCE, 'return' => P::ENTERPRISE_VIEW_COMMERCE, 'invoice' => P::ENTERPRISE_VIEW_COMMERCE, 'parcel' => P::ENTERPRISE_VIEW_COMMERCE,
        'charge' => P::ENTERPRISE_VIEW_TREASURY, 'refund' => P::ENTERPRISE_VIEW_TREASURY, 'dispute' => P::ENTERPRISE_VIEW_TREASURY, 'payout' => P::ENTERPRISE_VIEW_TREASURY, 'movement' => P::ENTERPRISE_VIEW_TREASURY,
        'supply' => P::ENTERPRISE_VIEW_SUPPLY, 'freight' => P::ENTERPRISE_VIEW_SUPPLY,
    ];

    private const OF_THE_BOOKS = ['order' => P::SALES_VIEW, 'invoice' => P::FINANCE_VIEW, 'charge' => P::FINANCE_VIEW, 'movement' => P::FINANCE_VIEW, 'supply' => P::PURCHASES_VIEW];

    private const CASES = [
        FabricCase::ORDER_INVOICE => [P::ENTERPRISE_VIEW_COMMERCE, P::FINANCE_VIEW], FabricCase::INVOICE_PAYMENT => [P::ENTERPRISE_VIEW_COMMERCE, P::ENTERPRISE_VIEW_TREASURY], FabricCase::PAYMENT_PAYOUT => [P::ENTERPRISE_VIEW_TREASURY],
        FabricCase::PAYOUT_BANK => [P::ENTERPRISE_VIEW_TREASURY], FabricCase::REFUND => [P::ENTERPRISE_VIEW_COMMERCE, P::ENTERPRISE_VIEW_TREASURY], FabricCase::COD => [P::ENTERPRISE_VIEW_TREASURY],
        FabricCase::STOCK => [P::ENTERPRISE_VIEW_SUPPLY], FabricCase::FEE => [P::ENTERPRISE_VIEW_TREASURY],
    ];

    public static function side(User $reader, Reference $of): bool
    {
        $needs = $of->source() === null ? self::OF_THE_BOOKS[$of->kind] ?? null : self::OF_A_SOURCE[$of->kind] ?? null;

        return $needs !== null && $reader->hasPermission($needs);
    }

    /** @return list<string> what a case of this kind asks of its reader */
    public static function needs(string $kind): array
    {
        return self::CASES[$kind];
    }

    /** @return list<string> */
    public static function kinds(User $reader): array
    {
        return array_keys(array_filter(self::CASES, static fn (array $needs): bool => array_all($needs, $reader->hasPermission(...))));
    }

    public static function a(User $reader, FabricCase $case): bool
    {
        return in_array($case->kind, self::kinds($reader), true) && ($case->connect_source_id !== null || $reader->hasPermission(P::FINANCE_VIEW));
    }
}
