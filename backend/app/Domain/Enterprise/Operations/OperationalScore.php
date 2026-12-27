<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Operations;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Enterprise\Operations\Cases\Fulfilment;
use App\Domain\Enterprise\Trust\FigureNow;
use App\Domain\Enterprise\Views\Fit;
use App\Domain\Intelligence\Process\Mined;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Scoring\Score;
use App\Domain\Strategy\Scoring\ScoreDesk;
use App\Domain\Strategy\Scoring\ScoreModel;
use App\Domain\Strategy\Scoring\ScoreModels;
use App\Models\LegalEntity;
use App\Models\User;

/**
 * How well the work of a company runs, out of 100, by the kind of business it is. What does not fit that kind is no part
 * of its score. What fits and is not known takes its weight out of what is covered, and below the least there is no score.
 *
 * Its weights are those of the company, changed by proposal and approval as every score of the center. What is late is
 * asked by what was agreed: a company that agreed on nothing is not late, it is not judged.
 */
final readonly class OperationalScore
{
    public const GOODS = 'operations.goods';

    public const SOFTWARE = 'operations.software';

    public const SERVICES = 'operations.services';

    public const MIXED = 'operations.mixed';

    public const MODELS = [self::GOODS, self::SOFTWARE, self::SERVICES, self::MIXED];

    /** Of the kinds of business there are, those that send goods and those that run software. The rest serve. */
    private const SENDS_GOODS = ['trading', 'retail', 'wholesale', 'ecommerce', 'cosmetics', 'food_supplements', 'import_export', 'logistics'];

    private const RUNS_SOFTWARE = ['saas', 'software', 'hosting', 'mobile_apps', 'digital_services'];

    /** Half of the weights has to be known: under that a number would say more than anybody knows. */
    private const LEAST = '50';

    private const WEIGHTS = ['in_time' => '3', 'right_first' => '2', 'as_agreed' => '2', 'targets' => '2', 'at_first_try' => '2', 'service_up' => '3'];

    private const PARTS = [
        self::GOODS => ['in_time', 'right_first', 'as_agreed', 'targets', 'at_first_try'],
        self::SOFTWARE => ['in_time', 'right_first', 'as_agreed', 'targets', 'service_up'],
        self::SERVICES => ['in_time', 'right_first', 'as_agreed', 'targets'],
        self::MIXED => ['in_time', 'right_first', 'as_agreed', 'targets', 'at_first_try', 'service_up'],
    ];

    public function __construct(private ScoreDesk $desk, private Looks $looks, private Targets $targets, private Processes $processes, private Fit $fit) {}

    public static function declare(ScoreModels $models): void
    {
        foreach (self::PARTS as $key => $parts) {
            $models->register(new ScoreModel($key, array_intersect_key(self::WEIGHTS, array_flip($parts)), self::LEAST, 'enterprise_ops.score.parts', 'enterprise_ops.score.names.'.substr($key, strlen('operations.'))));
        }
    }

    /** By which of them a company is judged, or null while nobody told its business. */
    public function modelOf(LegalEntity $company): ?string
    {
        $does = $this->fit->activitiesOf([(int) $company->id]);

        if ($does === null || $does === []) {
            return null;
        }

        [$goods, $software] = [array_intersect($does, self::SENDS_GOODS) !== [], array_intersect($does, self::RUNS_SOFTWARE) !== []];

        return match (true) {
            $goods && $software => self::MIXED,
            $goods => self::GOODS,
            $software => self::SOFTWARE,
            default => self::SERVICES,
        };
    }

    /** @return array{name: string, score: Score, version: int, figures: array<string, Metric>}|null the parts as the figures they are, beside the score made of them */
    public function of(LegalEntity $company, DateRange $days, User $reader): ?array
    {
        $model = $this->modelOf($company);

        if ($model === null) {
            return null;
        }

        $figures = array_intersect_key($this->figures($company, $days, $reader), array_flip(self::PARTS[$model]));
        $score = $this->desk->work($model, array_map(static fn (Metric $one): string|Said => ! $one->isAvailable() || $one->isRange() || bccomp((string) $one->decimal(), '100', 4) > 0 ? Said::of('enterprise_ops.score.not_known', ['why' => $one->explained()]) : (string) $one->decimal(), $figures), $company);

        return ['name' => 'score.names.'.substr($model, strlen('operations.')), 'score' => $score, 'version' => $this->desk->inForce($model, $company)[1], 'figures' => $figures];
    }

    /** @return array<string, Metric> */
    private function figures(LegalEntity $company, DateRange $days, User $reader): array
    {
        $looks = array_filter($this->looks->of($company, $days, array_keys($this->processes->openTo($reader, $company))), static fn (LookedAt $one): bool => $one->mined !== null);
        [$kept, $judged, $again, $all, $meant, $asked] = [0, 0, 0, 0, 0, 0];

        foreach ($looks as $one) {
            $told = $one->mined->told;
            $kept += array_sum(array_column($told['agreed'], 'kept'));
            $judged += array_sum(array_column($told['agreed'], 'kept')) + array_sum(array_column($told['agreed'], 'late')) + array_sum(array_column($told['agreed'], 'open_late'));
            $all += $one->mined->cases();
            $again += $told['back'];

            // The usual way of a process is ours, and nobody is measured by it.
            if ($one->agreed !== null) {
                $meant += $told['meant']['as_meant'];
                $asked += $told['meant']['judged'];
            }
        }

        $targets = array_count_values(array_column($this->targets->of($company, $days, $reader), 'state'));
        $parcels = $looks[(new Fulfilment)->key()] ?? null;
        $none = static fn (string $why): Metric => Metric::missing('no_target_set', (string) __('enterprise_ops.score.none.'.$why, [], 'en'), (string) __('enterprise_ops.score.none.'.$why, [], 'ar'));

        return [
            'in_time' => $judged === 0 ? $none('in_time') : Mined::share($kept, $judged),
            'right_first' => $all === 0 ? $none('right_first') : Mined::share($all - $again, $all),
            'as_agreed' => $asked === 0 ? $none('as_agreed') : Mined::share($meant, $asked),
            'targets' => ($known = ($targets[Targets::KEPT] ?? 0) + ($targets[Targets::MISSED] ?? 0)) === 0 ? $none('targets') : Mined::share($targets[Targets::KEPT] ?? 0, $known),
            'at_first_try' => $parcels === null || $parcels->mined->cases() === 0 ? $none('at_first_try') : Mined::share($parcels->mined->cases() - $parcels->mined->told['back'], $parcels->mined->cases()),
            'service_up' => $reader->hasPermission(Permissions::ENTERPRISE_VIEW_TECHNOLOGY) ? app(FigureNow::class)->of((int) $company->id, ['service_uptime'], $days->startDate(), $days->endDate(), FigureNow::currencyOf($company))['service_uptime'] : $none('service_up'),
        ];
    }
}
