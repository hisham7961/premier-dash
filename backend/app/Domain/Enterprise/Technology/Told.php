<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Technology;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\Told\Reach;
use App\Domain\Intelligence\Told\Telling;
use App\Domain\Intelligence\Told\ToldSource;
use App\Domain\Intelligence\Told\ToldSources;
use App\Domain\Strategy\Center\InsideOneCompany;
use App\Domain\Support\ReadOnce;
use App\Models\ConnectAccount;
use Carbon\CarbonImmutable;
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
        $telling = self::telling($source, $company, $asked);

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

    /**
     * A figure made of such rows, as far as these days are known, in the words of the registry: none where nobody read any
     * of them, and an estimate where some of them were not read.
     *
     * A file covers the days of its lines, and so does what only arrived. Bills come by the month: whoever told a day of a
     * month told of that month.
     *
     * @param  ?int  $from  where the figure is of one source alone
     */
    public static function asFarAsItIsRead(string $source, int $company, DateRange $days, Metric $figure, ?int $from = null): Metric
    {
        $telling = self::telling($source, $company, $days);
        $telling = $from === null ? $telling : $telling->ofSource($from);
        $byHand = ReadOnce::of('sources brought by hand of company '.$company, static fn (): array => DB::table('connect_sources as s')->join('connect_accounts as a', 'a.id', '=', 's.connect_account_id')->where('s.legal_entity_id', $company)->where('a.origin', ConnectAccount::FILE)->pluck('s.id')->all());
        $meant = static fn (Reach $one): Reach => $one->isNothingYet() || ($one->readOn !== null && ! in_array($one->source, $byHand, false)) ? $one
            : new Reach($one->company, $one->source, $one->name, CarbonImmutable::parse($one->from)->startOfMonth()->toDateString(), CarbonImmutable::parse($one->to)->endOfMonth()->toDateString(), $one->readOn);

        return $telling->reaching($meant)->asFarAsItIsKnown($figure, $days->startDate(), $days->endDate());
    }

    private static function telling(string $source, int $company, DateRange $days): Telling
    {
        return app(InsideOneCompany::class)->run($company, static fn (): Telling => Telling::of($source, MetricContext::from(app(CompanyContext::class), $days, 'KWD')));
    }
}
