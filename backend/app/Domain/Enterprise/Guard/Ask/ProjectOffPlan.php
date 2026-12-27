<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Guard\Ask;

use App\Domain\Access\EntityClock;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * A milestone of a project is open after the day the team itself set for it. How far a project is, is only told where
 * somebody approved a plan, so nothing here says it in percent.
 */
final class ProjectOffPlan extends OverACompany
{
    protected const USUAL = ['days' => '3', 'urgent_days' => '21', 'at_most' => '5'];

    public function __construct(string $key, string $right, private readonly EntityClock $clock)
    {
        parent::__construct($key, $right);
    }

    protected function look(LegalEntity $company, DateRange $days, MetricContext $context): array|Unavailable
    {
        $today = $this->clock->today($company);
        $all = DB::table('fabric_work_items')->where('legal_entity_id', $company->id)->whereNull('gone_at')->where('kind', 'milestone')->whereNotNull('due_on');

        if ((clone $all)->doesntExist()) {
            return self::cannot('no_milestones');
        }

        return $all->where('state', 'open')->where('due_on', '<=', $today->subDays((int) $this->at('days'))->toDateString())
            // A day of long ago is not asked about any more, and one somebody still has to look at is.
            ->where(fn ($either) => $either->where('due_on', '>=', $today->subYear()->toDateString())->orWhereIn(DB::raw("'milestone:' || connect_source_id || ':' || left(key, 150)"), $this->stands()->subjects))->orderBy('due_on')->limit((int) $this->at('at_most'))->get(['connect_source_id', 'key', 'title', 'project_key', 'due_on'])
            ->map(function (object $one) use ($today): Insight {
                $late = (int) CarbonImmutable::parse($one->due_on)->diffInDays(CarbonImmutable::parse($today->toDateString()));

                return $this->found('milestone', ['name' => (string) ($one->title ?? $one->key), 'project' => (string) $one->project_key, 'day' => $one->due_on, 'n' => $late], $late >= (int) $this->at('urgent_days') ? Insight::URGENT : Insight::NOTABLE, ['days' => $late, 'due_on' => $one->due_on], $late,
                    ['/enterprise/technology', ['view' => 'technology.projects']], 'milestone:'.$one->connect_source_id.':'.mb_substr($one->key, 0, 150), Insight::DOWN);
            })->all();
    }
}
