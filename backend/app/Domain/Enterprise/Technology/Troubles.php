<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Technology;

use App\Domain\Fabric\Datasets\Read;
use App\Models\FabricIncident;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** Incidents and warnings as services tell them: what kind, how grave, since when. Nothing is looked for by ourselves. */
final class Troubles
{
    public const array GRAVE = ['critical' => 0, 'high' => 1, 'medium' => 2, 'unknown' => 3, 'low' => 4];

    private const int MOST = 300;

    /**
     * Those that were open at some time in these days, the gravest and oldest first.
     *
     * @param  list<string>  $kinds
     * @return Collection<int, FabricIncident>
     */
    public static function of(int $company, CarbonImmutable $from, CarbonImmutable $to, array $kinds): Collection
    {
        return Read::of('incidents', [$company])->whereIn('kind', $kinds)->where('opened_at', '<', $to)
            ->where(static fn ($its) => $its->whereIn('state', ['open', 'watched'])->orWhere('closed_at', '>=', $from)->orWhere(static fn ($told) => $told->whereNull('closed_at')->where('opened_at', '>=', $from)))
            ->orderByRaw("state in ('open', 'watched') desc, array_position(array['critical','high','medium','unknown','low'], severity::text), opened_at")->limit(self::MOST)->get();
    }
}
