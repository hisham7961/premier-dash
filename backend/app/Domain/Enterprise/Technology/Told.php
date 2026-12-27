<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Technology;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\Told\Telling;
use App\Domain\Intelligence\Told\ToldSource;
use App\Domain\Intelligence\Told\ToldSources;
use App\Domain\Strategy\Center\InsideOneCompany;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Rows of a dataset for one company, narrowed as the figures of the registry are: only sources that are believed, each
 * fact once. So what stands on a page by project adds up to the figure of the same name.
 */
final readonly class Told
{
    /**
     * @param  bool  $withGone  also what a source had once and has no more: whoever tells of the past needs it
     * @return ?Builder the rows as `f`; null where no source tells of it
     */
    public static function rows(string $source, int $company, ?DateRange $days = null, bool $withGone = false): ?Builder
    {
        $asked = $days ?? DateRange::of(now()->toDateString(), now()->toDateString());
        $telling = app(InsideOneCompany::class)->run($company, static fn (): Telling => Telling::of($source, MetricContext::from(app(CompanyContext::class), $asked, 'KWD')));

        if ($telling->voices === []) {
            return null;
        }

        /** @var ToldSource $told */
        $told = ToldSources::all()[$source];
        $table = 'fabric_'.$told->dataset;
        $again = $told->isStanding ? null : $telling->counts()->isToldAgain($table, 'f');

        return DB::table($table.' as f')->where('f.legal_entity_id', $company)->whereRaw($telling->believes($told->day))
            ->unless($withGone, static fn (Builder $its): Builder => $its->whereNull('f.gone_at'))
            ->when($again !== null, static fn (Builder $its): Builder => $its->whereRaw('not '.$again))
            ->when($days !== null, static fn (Builder $its): Builder => $its->whereBetween('f.on_day', [$days?->startDate(), $days?->endDate()]));
    }
}
