<?php

declare(strict_types=1);

namespace App\Domain\Legal\Monitoring\Watch;

use App\Domain\Legal\EntityBooks;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\OdooConnection;

/**
 * Whose books a look at this entity may open, asked at the moment of looking.
 *
 * A look is set hours or weeks before it is taken. A link withdrawn, a company closed or an account
 * disconnected in between is a grant taken away, so it is left out and the record says why.
 */
final class WatchedCompanies
{
    public const LINK_WITHDRAWN = 'the_link_is_no_longer_verified';

    public const NOT_ACTIVE = 'the_company_is_not_active';

    public const NOT_FOLLOWED = 'the_company_is_not_followed_here';

    public const DISCONNECTED = 'its_account_is_not_connected';

    public const REASONS = [self::LINK_WITHDRAWN, self::NOT_ACTIVE, self::NOT_FOLLOWED, self::DISCONNECTED];

    /**
     * @param  list<int>  $whenSet  the companies the entity had when the look was set
     * @return array{read: list<int>, left_out: list<array{company_id: int, why: string}>}
     */
    public static function of(LegalEntity $entity, array $whenSet = []): array
    {
        $linked = EntityBooks::verifiedCompanies($entity);
        $companies = Company::query()
            ->whereKey(array_values(array_unique([...$linked, ...$whenSet])))
            ->orderBy('id')
            ->get(['id', 'odoo_connection_id', 'is_active', 'is_selected']);
        $connected = OdooConnection::activeConnections()->pluck('id')->map(intval(...))->all();

        $read = [];
        $leftOut = [];

        foreach ($companies as $company) {
            $why = match (true) {
                ! in_array((int) $company->id, $linked, true) => self::LINK_WITHDRAWN,
                ! $company->is_active => self::NOT_ACTIVE,
                ! $company->is_selected => self::NOT_FOLLOWED,
                ! in_array((int) $company->odoo_connection_id, $connected, true) => self::DISCONNECTED,
                default => null,
            };

            if ($why === null) {
                $read[] = (int) $company->id;
            } else {
                $leftOut[] = ['company_id' => (int) $company->id, 'why' => $why];
            }
        }

        return ['read' => $read, 'left_out' => $leftOut];
    }
}
