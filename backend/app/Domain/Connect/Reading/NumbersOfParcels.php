<?php

declare(strict_types=1);

namespace App\Domain\Connect\Reading;

use App\Domain\Connect\Contracts\KnowsTheNumbers;
use App\Domain\Connect\Contracts\WhichNumbers;
use App\Models\ConnectSource;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The parcels of one company a carrier may be asked about.
 *
 * A number is told to a carrier only where it is known to be his: the parcel names him, he told of it himself, or the
 * number has a form nobody else uses. The parcels of one carrier are no business of another, and what one account at a
 * provider was told is no reason to ask a second one there, though it tells that a parcel ended. One that came to its end
 * is asked about for a few more days, because a word may be taken back, and then never again.
 */
final readonly class NumbersOfParcels implements KnowsTheNumbers
{
    private const ENDS = ['delivered', 'returned', 'lost', 'cancelled'];

    public function toAsk(ConnectSource $source, WhichNumbers $which, ?string $after, int $most): array
    {
        $now = CarbonImmutable::now()->utc();
        $ends = "'".implode("','", self::ENDS)."'";

        // Two sources tell its beginning a little apart: what is far older than the span is not looked at, the rest is weighed below.
        return $this->its($source, $which, $now->subDays($which->daysBack + 30))
            ->when($after !== null, static fn (Builder $rows): Builder => $rows->whereRaw('number collate "C" > ? collate "C"', [$after]))
            ->groupBy('number')
            ->havingRaw('bool_or(is_his)')
            ->havingRaw('max(since) >= ?', [$now->subDays($which->daysBack)])
            // Whoever knows that it ended knows more than one who was told only that it left.
            ->havingRaw("coalesce(max(case when state in ({$ends}) then ended else null end), 'infinity') >= ?", [$now->subDays($which->afterItsEnd)])
            ->orderByRaw('number collate "C"')->limit($most)->pluck('number')->map(strval(...))->all();
    }

    public function hasAny(ConnectSource $source, WhichNumbers $which): bool
    {
        return $this->its($source, $which)->where('is_his', true)->exists();
    }

    private function its(ConnectSource $source, WhichNumbers $which, ?CarbonImmutable $since = null): Builder
    {
        $company = (int) $source->legal_entity_id;
        $like = $which->like;
        $isProof = $like !== null && $which->isProof;

        $parcels = DB::table('fabric_parcels')->where('legal_entity_id', $company)->whereNull('gone_at')
            ->where(static function (Builder $either) use ($source, $which, $isProof, $like): void {
                $either->where('connect_source_id', $source->id)->orWhereIn(DB::raw('lower(carrier)'), $which->carriers);
                $isProof && $either->orWhere(static fn (Builder $by): Builder => $by->whereNull('carrier')->where('key', '~', $like));
            })
            ->when($since !== null, static fn (Builder $rows): Builder => $rows->where('made_at', '>=', $since))
            ->selectRaw('key as number, made_at as since, state, coalesce(closed_at, delivered_at, seen_at, made_at) as ended,
                not exists (select 1 from connect_sources its join connect_accounts a on a.id = its.connect_account_id
                    join connect_sources mine on mine.id = ? join connect_accounts b on b.id = mine.connect_account_id
                    where its.id = fabric_parcels.connect_source_id and its.legal_entity_id = fabric_parcels.legal_entity_id and mine.legal_entity_id = fabric_parcels.legal_entity_id
                        and its.id <> mine.id and a.provider = b.provider) as is_his', [$source->id]);

        // An order names the number of its parcel and never whose it is: only the form of the number can say that.
        $orders = DB::table('fabric_orders')->where('legal_entity_id', $company)->whereNull('gone_at')
            ->whereRaw($isProof ? "refs->>'parcel' ~ ?" : 'false', $isProof ? [$like] : [])
            ->when($since !== null, static fn (Builder $rows): Builder => $rows->where('placed_at', '>=', $since))
            ->selectRaw("refs->>'parcel' as number, coalesce(shipped_at, placed_at) as since, 'unknown' as state, null::timestamptz as ended, true as is_his");

        return DB::query()->fromSub($parcels->unionAll($orders), 'known')->when($like !== null, static fn (Builder $rows): Builder => $rows->where('number', '~', $like));
    }
}
