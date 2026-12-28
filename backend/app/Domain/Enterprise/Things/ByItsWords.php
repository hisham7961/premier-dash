<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Things;

use App\Domain\Fabric\Identity\Keys;
use App\Models\FabricEntity;
use App\Models\FabricEntityLink;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** The things of a company by what people write of them: a part of the name, the number here, what a source calls them, a code on the offer. */
final class ByItsWords
{
    /** @return Builder<FabricEntity> those that stand */
    public static function among(int $company, string $kind, ?string $search): Builder
    {
        $of = FabricEntity::query()->where('legal_entity_id', $company)->where('kind', $kind)->where('state', FabricEntity::STANDS);
        $search = trim((string) $search);

        if ($search === '') {
            return $of;
        }

        $hangs = static fn () => DB::table('fabric_entity_links as l')->select('l.fabric_entity_id')->where('l.legal_entity_id', $company)->where('l.kind', $kind)->where('l.state', FabricEntityLink::LINKED)->whereNull('l.valid_to');

        return $of->where(static fn (Builder $any) => $any->where('name', 'ilike', '%'.addcslashes($search, '%_\\').'%')
            ->when(ctype_digit($search) && strlen($search) < 18, static fn (Builder $or) => $or->orWhere('id', (int) $search))
            ->orWhereIn('id', $hangs()->whereIn('l.key', [$search, 's:'.mb_strtolower($search), 'p:'.$search, 'v:'.$search, 'b:'.$search]))
            // An offer goes by the number of its store, and people by the code on it.
            ->when($kind === 'product', static fn (Builder $or) => $or->orWhereIn('id', $hangs()->join('fabric_listings as f', static fn ($join) => $join->on('f.legal_entity_id', '=', 'l.legal_entity_id')->on('f.connect_source_id', '=', 'l.connect_source_id'))
                ->whereRaw('l.key = '.Keys::sql('product', 'listings', 'f'))->whereRaw('(lower(btrim(f.sku)) = ? or btrim(f.barcode) = ?)', [mb_strtolower($search), $search]))));
    }
}
