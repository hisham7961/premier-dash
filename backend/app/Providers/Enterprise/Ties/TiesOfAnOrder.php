<?php

declare(strict_types=1);

namespace App\Providers\Enterprise\Ties;

use App\Domain\Fabric\Identity\RestsOnAThing;
use Illuminate\Support\Facades\DB;

/** What was tied to an order, and where it does not agree, is looked at again once somebody says which orders are one. */
final readonly class TiesOfAnOrder implements RestsOnAThing
{
    public function among(int $company, string $kind, array $things, array $links): array
    {
        if ($kind !== 'order') {
            return [];
        }

        $orders = static fn () => DB::table('fabric_entity_links as l')->where('l.legal_entity_id', $company)->where('l.kind', 'order')->where(static fn ($any) => $any->whereIn('l.id', $links)->orWhere(static fn ($of) => $of->whereIn('l.fabric_entity_id', $things)->where('l.state', 'linked')->whereNull('l.valid_to')));
        $ties = $orders()->join('fabric_ties as t', static fn ($join) => $join->on('t.from_origin', 'l.origin')->on('t.from_key', 'l.key')->on('t.legal_entity_id', 'l.legal_entity_id')->where('t.from_kind', 'order')->where('t.state', 'tied')->whereNull('t.valid_to'))->distinct()->count('t.id');
        $cases = $orders()->join('fabric_cases as x', static fn ($join) => $join->on('x.about_origin', 'l.origin')->on('x.about_key', 'l.key')->on('x.legal_entity_id', 'l.legal_entity_id')->where('x.about_kind', 'order')->whereNull('x.closed_at'))->distinct()->count('x.id');

        return array_values(array_filter([['what' => 'page', 'key' => 'ties', 'count' => $ties], ['what' => 'case', 'key' => 'cases', 'count' => $cases]], static fn (array $one): bool => $one['count'] > 0));
    }
}
