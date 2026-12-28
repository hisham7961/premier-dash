<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Reconcile;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions as P;
use App\Domain\Fabric\Contracts\Reference;
use App\Models\FabricCase;
use App\Models\FabricTie;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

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
        $needs = self::ofASide($of);

        return $needs !== null && $reader->hasPermission($needs);
    }

    private static function ofASide(Reference $of): ?string
    {
        return $of->source() === null ? self::OF_THE_BOOKS[$of->kind] ?? null : self::OF_A_SOURCE[$of->kind] ?? null;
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
        return array_all(self::needsOf($case), $reader->hasPermission(...));
    }

    /** @return list<string> what this one asks: where no source stands behind it, it is about a paper of the books and takes the finances as well */
    public static function needsOf(FabricCase $case): array
    {
        return array_values(array_unique([...self::CASES[$case->kind], ...($case->connect_source_id === null ? [P::FINANCE_VIEW] : [])]));
    }

    /**
     * Of some cases, those that are open to this reader. Every page that shows, counts or finds them asks here.
     *
     * @param  Builder<FabricCase>  $cases
     * @return Builder<FabricCase>
     */
    public static function among(Builder $cases, User $reader): Builder
    {
        return $cases->whereIn('kind', self::kinds($reader))->when(! $reader->hasPermission(P::FINANCE_VIEW), static fn (Builder $one): Builder => $one->whereNotNull('connect_source_id'));
    }

    /** Whether somebody may be told of it wherever it is met, by what they hold in the company it belongs to. */
    public static function isOpenTo(User $reader, FabricCase|FabricTie $one): bool
    {
        $needs = $one instanceof FabricCase ? self::needsOf($one) : [self::ofASide($one->from()), self::ofASide($one->to())];

        return array_all($needs, static fn (?string $right): bool => $right !== null && CompanyAuthority::holdsForEntity($reader, $right, (int) $one->legal_entity_id));
    }
}
