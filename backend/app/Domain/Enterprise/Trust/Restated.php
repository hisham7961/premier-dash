<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Trust;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Enterprise\Metrics\Dictionary;
use App\Domain\Fabric\Contracts\Taking;
use App\Domain\Intelligence\MetricRegistry;
use App\Models\FabricToldFigure;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** A figure as a report told it and as it is today, with why they differ. The report is never written again. */
final readonly class Restated
{
    /** Beside a kept figure that the file told only together with other companies. */
    public const string AFTER = 'worked_out_after';

    public function __construct(private FigureNow $figures, private WhoWasBelieved $believed) {}

    /**
     * @param  iterable<FabricToldFigure>  $told
     * @return array{figures: list<array{told: FabricToldFigure, name: array{en: string, ar: string}, then: Metric, now: Metric, is_restated: bool, why: list<string>}>, left_out: int}
     */
    public function of(iterable $told, User $reader): array
    {
        $open = Dictionary::openTo($reader);
        [$found, $leftOut, $by] = [[], 0, []];

        foreach ($told as $one) {
            isset($open[$one->figure]) ? $by[implode('|', [$one->legal_entity_id, $one->from_day->toDateString(), $one->to_day->toDateString(), $one->currency])][$one->figure] = $one : $leftOut++;
        }

        foreach ($by as $of => $its) {
            [$company, $from, $to, $currency] = explode('|', (string) $of);

            foreach (array_chunk($its, 12, true) as $some) {
                $now = $this->figures->of((int) $company, array_map(strval(...), array_keys($some)), $from, $to, $currency);

                foreach ($some as $figure => $one) {
                    $isSame = $this->isSame($one, $now[$figure]);
                    $found[] = [
                        'told' => $one, 'name' => ['en' => $open[$figure]->en, 'ar' => $open[$figure]->ar], 'then' => self::then($one), 'now' => $now[$figure], 'is_restated' => ! $isSame,
                        'why' => $isSame ? [] : $this->why($one, $from, $to),
                    ];
                }
            }
        }

        return ['figures' => $found, 'left_out' => $leftOut];
    }

    private function isSame(FabricToldFigure $one, Metric $now): bool
    {
        return $one->value === null || $now->decimal() === null ? $one->value === null && $now->decimal() === null : bccomp($now->decimal(), (string) $one->value, 8) === 0;
    }

    private static function then(FabricToldFigure $one): Metric
    {
        return Metric::fromKept(array_diff_key((array) $one->told, [self::AFTER => true]));
    }

    /** @return non-empty-list<string> codes of `enterprise_trust.report.why` */
    private function why(FabricToldFigure $one, string $from, string $to): array
    {
        $company = (int) $one->legal_entity_id;
        $since = static fn (array $modes, bool $in): bool => array_any(array_keys((array) $one->seen_to), static fn (string $dataset): bool => DB::table('fabric_records')->where('legal_entity_id', $company)->where('dataset', $dataset)
            ->where('id', '>', (int) $one->seen_to[$dataset])->whereIn('mode', $modes, not: ! $in)->exists());

        $why = array_keys(array_filter([
            'rule' => $one->figure_version !== Dictionary::versionOf(MetricRegistry::all()[$one->figure]),
            'speaks' => $this->believed->spoke($company, $one->figure, $from, $to) != (array) $one->spoke,
            'replayed' => $since([Taking::REPLAY], true),
            'late' => $since([Taking::REPLAY], false),
        ]));

        return $why === [] ? ['other'] : $why;
    }
}
