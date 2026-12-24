<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Planning;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\EntityClock;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\Goals\GoalProgress;
use App\Domain\Intelligence\Goals\GoalSpan;
use App\Domain\Intelligence\Goals\SumOfBudgets;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Intelligence\ValueType;
use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Evidence\EvidenceDraft;
use App\Domain\Strategy\Evidence\EvidenceKind;
use App\Domain\Strategy\Figures\CompanyFigures;
use App\Domain\Strategy\Parties\PartyRole;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Standing;
use App\Models\StrategyAnalysis;
use App\Models\StrategyParty;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * What the figures of the company and its book of parties say to an analysis: that something rose or fell over twelve
 * months, that few customers carry much. It is suggested with the figure behind it, and nothing is said where
 * nothing was measured.
 */
final readonly class AnalysisLook
{
    /** Figures that say a strength or a weakness when they move. */
    private const MOVES = ['net_invoiced_sales', 'margin_percent', 'operating_profit', 'recurring_revenue', 'return_rate', 'collection_rate', 'delivery_on_time_rate'];

    /** Less than this is noise: in per cent of the figure, and for a share in points. */
    private const LEAST_CHANGE = '5';

    private const LEAST_POINTS = '2';

    /** How many of the largest are counted together. */
    private const LARGEST = 3;

    public function __construct(private CompanyFigures $figures, private EvidenceDesk $evidence, private AnalysisDesk $desk, private EntityClock $clock, private AuditLogger $audit) {}

    /** @return array{suggested: int, looked_at: int, not_known: list<Said>} */
    public function look(Knowledge $who, StrategyAnalysis $analysis, User $by): array
    {
        $told = match ($analysis->kind) {
            StrategyAnalysis::SWOT => $this->moves($who, $analysis, $by),
            StrategyAnalysis::FORCES => $this->forces($who, $analysis, $by),
            default => ['suggested' => 0, 'looked_at' => 0, 'not_known' => []],
        };
        $analysis->update(['looked_at' => now()]);
        $this->audit->log('strategy.analysis.looked', $analysis, ['suggested' => $told['suggested']], actor: $by);

        return $told;
    }

    /** @return array{suggested: int, looked_at: int, not_known: list<Said>} */
    private function moves(Knowledge $who, StrategyAnalysis $analysis, User $by): array
    {
        $told = ['suggested' => 0, 'looked_at' => 0, 'not_known' => []];
        $now = $this->lastYear($who);
        $was = GoalSpan::before(GoalSpan::TWELVE_MONTHS, $now);

        foreach (self::MOVES as $id) {
            if (! MeasuredBy::exists($id) || CompanyFigures::standsOnOneDay($id) || ! Needed::holds($by, $this->figures->needs($who->company, [$id]), (int) $who->company->id)) {
                continue;
            }

            $told['looked_at']++;
            [$here, $before] = [$this->figures->metric($who->company, $id, $now), $this->figures->metric($who->company, $id, $was)];

            if (! $here->metric->isAvailable() || ! $before->metric->isAvailable()) {
                $told['not_known'][] = Said::of('strategy_plans.found.not_known', ['figure' => MeasuredBy::said($id), 'why' => ($here->metric->isAvailable() ? $before : $here)->metric->explained()]);

                continue;
            }

            [$new, $old] = [(string) $here->metric->decimal(), (string) $before->metric->decimal()];
            $isShare = MetricRegistry::has($id) && MetricRegistry::get($id)->valueType === ValueType::PERCENT;
            $change = $isShare ? bcsub($new, $old, 1) : GoalProgress::changePercent($old, $new);

            if ($change === null || bccomp(ltrim($change, '-'), $isShare ? self::LEAST_POINTS : self::LEAST_CHANGE, 1) < 0) {
                continue;
            }

            $rose = ! str_starts_with($change, '-');
            $told['suggested'] += $this->desk->suggest(
                $analysis, $rose === MeasuredBy::moreIsBetter($id) ? 'strength' : 'weakness', $id,
                Said::of('strategy_plans.found.'.($rose ? 'rose' : 'fell').($isShare ? '_points' : ''), ['figure' => MeasuredBy::said($id), 'change' => ltrim($change, '-'), 'from' => InSentence::day($now->startDate()), 'to' => InSentence::day($now->endDate())]), $now->endDate(),
                [$this->evidence->keep($who->company, EvidenceDraft::ofFigure($here)), $this->evidence->keep($who->company, EvidenceDraft::ofFigure($before))],
            ) ? 1 : 0;
        }

        return $told;
    }

    /** @return array{suggested: int, looked_at: int, not_known: list<Said>} */
    private function forces(Knowledge $who, StrategyAnalysis $analysis, User $by): array
    {
        $told = ['suggested' => 0, 'looked_at' => 3, 'not_known' => []];
        $rivals = StrategyParty::query()->where('state', StrategyParty::CONFIRMED)->whereHas('roles', static fn ($roles) => $roles->where('role', PartyRole::COMPETITOR))->get();

        if ($rivals->isEmpty()) {
            $told['not_known'][] = Said::of('strategy_plans.steps.rivals_unknown');
        } else {
            $today = $this->clock->today($who->company)->toDateString();
            $told['suggested'] += $this->desk->suggest($analysis, 'rivalry', 'rivals', Said::of('strategy_plans.found.rivals', ['count' => $rivals->count()]), $today, [$this->evidence->keep($who->company, new EvidenceDraft(
                EvidenceKind::ESTIMATE, ['method' => 'strategy.plans.confirmed_rivals', 'inputs' => ['parties' => $rivals->modelKeys()]], Standing::INFERRED, Said::of('strategy_plans.found.rivals', ['count' => $rivals->count()]), (string) $rivals->count(), 'count',
                happenedFrom: $today, limitations: [Said::of('strategy_plans.found.only_the_confirmed')], needs: $rivals->flatMap(static fn (StrategyParty $one): array => $one->needs)->unique()->values()->all(),
            ))]) ? 1 : 0;
        }

        foreach (['buyers' => ['invoiced_revenue', 'customer'], 'suppliers' => ['purchase_total', 'supplier']] as $place => [$metric, $dimension]) {
            $said = $this->concentration($who, $analysis, $place, $metric, $dimension, $by);
            is_bool($said) ? $told['suggested'] += $said ? 1 : 0 : $told['not_known'][] = $said;
        }

        return $told;
    }

    /** How much of it the few largest carry. True where it is a new suggestion, a sentence where it is not known. */
    private function concentration(Knowledge $who, StrategyAnalysis $analysis, string $place, string $metric, string $dimension, User $by): bool|Said
    {
        $days = $this->lastYear($who);
        $needs = $this->figures->needs($who->company, [$metric], [$dimension]);
        $whole = $this->figures->metric($who->company, $metric, $days)->metric;

        if (! Needed::holds($by, $needs, (int) $who->company->id) || ! $whole->isAvailable()) {
            return Said::of('strategy_plans.found.not_known', ['figure' => MeasuredBy::said($metric), 'why' => $whole->isAvailable() ? Said::of('strategy_plans.problems.figure_not_shown') : $whole->explained()]);
        }

        $largest = array_slice($this->figures->ask($who->company, ['metrics' => [$metric], 'dimensions' => [$dimension], 'sort' => $metric, 'limit' => self::LARGEST], $days)->rows, 0, self::LARGEST);
        $amounts = array_map(static fn (array $row): array => ['amount' => $row['metrics'][$metric]->money()?->toDecimalString(), 'currency' => $row['metrics'][$metric]->money()?->currency], $largest);
        $share = in_array(null, array_column($amounts, 'amount'), true) ? null : GoalProgress::share((SumOfBudgets::of($amounts)[0] ?? null)?->toDecimalString(), $whole->decimal());

        if ($share === null) {
            return Said::of('strategy_plans.found.not_known', ['figure' => MeasuredBy::said($metric), 'why' => Said::of('strategy_plans.found.nothing_to_share')]);
        }

        $said = Said::of('strategy_plans.found.'.$place, ['count' => count($largest), 'share' => $share, 'from' => InSentence::day($days->startDate()), 'to' => InSentence::day($days->endDate())]);

        return $this->desk->suggest($analysis, $place, $metric, $said, $days->endDate(), [$this->evidence->keep($who->company, new EvidenceDraft(
            EvidenceKind::ESTIMATE, ['method' => 'strategy.plans.share_of_the_largest', 'inputs' => ['metric' => $metric, 'by' => $dimension, 'largest' => count($largest)]], Standing::ESTIMATED, $said, $share, 'percent',
            happenedFrom: $days->startDate(), happenedTo: $days->endDate(), needs: $needs,
        ))]);
    }

    private function lastYear(Knowledge $who): DateRange
    {
        return GoalSpan::endingBy(GoalSpan::TWELVE_MONTHS, CarbonImmutable::parse($this->clock->today($who->company)->toDateString())->subDay());
    }
}
