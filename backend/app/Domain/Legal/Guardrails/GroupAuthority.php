<?php

declare(strict_types=1);

namespace App\Domain\Legal\Guardrails;

use App\Domain\Access\StandingGrant;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Whether somebody may decide for the whole group.
 *
 * A group policy reaches every company, so writing or agreeing to one needs somebody who holds every
 * company. Otherwise the permission to manage one company's settings would be a way to stop, or to
 * loosen, what happens in another.
 */
final class GroupAuthority
{
    public static function holds(?User $user): bool
    {
        if ($user === null) {
            return false;
        }

        if ($user->is_owner) {
            return true;
        }

        $beyond = DB::table('companies as c')
            ->where('c.is_active', true)
            ->whereNotExists(static fn ($held) => $held
                ->from('user_company_access as a')
                ->whereColumn('a.company_id', 'c.id')
                ->where('a.user_id', $user->id))
            ->exists();

        // A legal person with no company of its own is reached by a direct grant or not at all.
        $standalone = DB::table('legal_entities as e')
            ->whereNotExists(static fn ($held) => StandingGrant::only($held->from(StandingGrant::TABLE.' as g'), 'g')
                ->whereColumn('g.legal_entity_id', 'e.id')
                ->where('g.user_id', $user->id))
            ->whereNotExists(static fn ($linked) => $linked
                ->from('legal_entity_companies as l')
                ->whereColumn('l.legal_entity_id', 'e.id')
                ->where('l.link_state', 'verified'))
            ->exists();

        return ! $beyond && ! $standalone;
    }
}
