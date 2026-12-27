<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Told;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Support\ReadOnce;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * How far a source was read, told by what arrived, until whoever reads says so itself: from the first day anything is
 * told of to the last day anything came in. A source that never told anything of it is not read, and a day before its
 * first is not a day without sales.
 */
final readonly class ReadAsFarAsItTells implements SaysHowFarItIsRead
{
    public function of(array $companies, string $dataset): array
    {
        sort($companies);

        return ReadOnce::of('how far '.$dataset.' is read of '.implode(',', $companies), static function () use ($companies, $dataset): array {
            $table = 'fabric_'.$dataset;

            return DB::table('connect_sources as s')
                ->joinLateral(DB::table($table.' as t')->selectRaw('min(t.on_day) as first_day, max(t.on_day) as last_day')->whereColumn('t.connect_source_id', 's.id')->whereNull('t.gone_at'), 'days')
                // What a source took back is no longer told, and what stands is what the day of a source is looked up by.
                // The last to come in is among the last there are: asking all of them would read the whole table.
                ->leftJoinLateral(DB::query()->selectRaw('max(l.taken_at) as taken_at')->fromSub(
                    DB::table($table.' as n')->select('n.taken_at')->whereColumn('n.connect_source_id', 's.id')->whereNull('n.gone_at')->orderByDesc('n.on_day')->limit(50), 'l',
                ), 'arrived')
                ->whereIn('s.legal_entity_id', $companies)
                ->whereNotNull('days.first_day')
                ->orderBy('s.id')
                ->get(['s.id', 's.legal_entity_id', 's.name', 'days.first_day', 'days.last_day', 'arrived.taken_at'])
                ->map(static function (object $one): Reach {
                    $came = CarbonImmutable::parse((string) $one->taken_at)->setTimezone(BusinessTime::zone())->toDateString();

                    return new Reach((int) $one->legal_entity_id, (int) $one->id, (string) $one->name, (string) $one->first_day, max($came, (string) $one->last_day));
                })
                ->all();
        });
    }
}
