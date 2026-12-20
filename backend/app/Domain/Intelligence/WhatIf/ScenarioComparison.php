<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\WhatIf;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Models\User;
use App\Models\WhatIfScenario;

/**
 * V3 §36's *"comparing"*: several saved suppositions put side by side, honestly.
 *
 * The whole difficulty of a comparison is that two scenarios can look comparable and not be. A
 * scenario saved about May and one saved about July are each correct and their profits have nothing
 * to say to one another; two saved in different reporting currencies are worse, because the figures
 * line up to the same number of digits. So this class does three things rather than one.
 *
 * **It runs each scenario against its own saved period and currency.** Replaying one under the
 * period somebody happens to be looking at now would answer a question nobody saved.
 *
 * **It publishes one baseline per distinct period and currency**, keyed, with every scenario naming
 * the baseline it was measured against. That makes "these two are about different months" a fact in
 * the shape of the answer rather than a sentence a client may not render.
 *
 * **It says whether the set is comparable at all**, and when not, which scenarios disagree about
 * what. A reader who has been told the columns are not like for like can still read each one; a
 * reader who has not been told will subtract one from another.
 */
final class ScenarioComparison
{
    public function __construct(
        private readonly SimulationEngine $engine,
        private readonly ScenarioLibrary $library,
    ) {}

    /**
     * @param  array<int, WhatIfScenario>  $scenarios
     * @param  array<int, int>  $asked  the ids the request named, in order
     * @return array<string, mixed>
     */
    public function compare(array $scenarios, MetricContext $context, User $reader, array $asked = []): array
    {
        $baselines = [];
        $columns = [];
        $periods = [];
        $currencies = [];

        foreach ($scenarios as $scenario) {
            $definition = ScenarioDefinition::fromRow((array) $scenario->definition);
            $currency = $definition->currency ?? $context->reportingCurrency;
            $key = $definition->periodKey().'|'.$currency;

            $periods[$definition->periodKey()] = true;
            $currencies[$currency] = true;

            $column = [
                'id' => $scenario->id,
                'name' => $scenario->name,
                'author' => $scenario->user?->name,
                'is_mine' => $scenario->isOwnedBy($reader),
                'shared' => $scenario->shared,
                'period' => $definition->periodKey(),
                'currency' => $currency,
                'baseline_key' => $key,
                'assumptions' => $definition->assumptions,
                'runnable' => $definition->isRunnable(),
                'problems' => $definition->problems,
            ];

            if (! $definition->isRunnable()) {
                $columns[] = $column;

                continue;
            }

            $scenarioContext = $context
                ->withRange($definition->dateRange())
                ->withCurrency($currency);

            $run = $this->engine->run($scenarioContext, $definition->assumptions);

            // One baseline per period and currency, not one per column: the measured figures do not
            // depend on what anybody supposed about them.
            $baselines[$key] ??= [
                'period' => $definition->periodKey(),
                'currency' => $currency,
                'figures' => $run['baseline'],
            ];

            $columns[] = [
                ...$column,
                'scenario' => $run['scenario'],
                'impact' => $run['impact'],
                'break_even' => $run['break_even'],
                'cash_flow_impact' => $run['cash_flow_impact'],
            ];

            $this->library->markRun($scenario);
        }

        return [
            'scenarios' => $columns,
            'baselines' => $baselines,
            'comparable' => count($periods) <= 1 && count($currencies) <= 1,
            'warnings' => $this->warnings($columns, array_keys($periods), array_keys($currencies), $asked),
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $columns
     * @param  array<int, string>  $periods
     * @param  array<int, string>  $currencies
     * @param  array<int, int>  $asked
     * @return array<int, array<string, mixed>>
     */
    private function warnings(array $columns, array $periods, array $currencies, array $asked): array
    {
        $warnings = [[
            'code' => 'these_figures_are_simulated',
            'severity' => 'info',
            'message' => 'Every scenario column is supposed, not recorded. Nothing here is an accounting figure, nothing is written to Odoo, and no historical record has changed.',
            'message_ar' => 'كل عمود سيناريو مفترَض لا مسجَّل. لا شيء هنا رقم محاسبي، ولا يُكتب شيء منه إلى أودو، ولم يتغيّر أي سجل تاريخي.',
        ]];

        if (count($periods) > 1) {
            $warnings[] = [
                'code' => 'these_scenarios_are_about_different_periods',
                'severity' => 'warning',
                'periods' => $periods,
                'message' => 'These scenarios were saved about different periods, so their figures are not a like-for-like comparison. Each column names the baseline it was measured against.',
                'message_ar' => 'حُفظت هذه السيناريوهات عن مدد مختلفة، فأرقامها ليست مقارنة متكافئة. ويسمّي كل عمود الأساس المقاس الذي قيس عليه.',
            ];
        }

        if (count($currencies) > 1) {
            $warnings[] = [
                'code' => 'these_scenarios_report_in_different_currencies',
                'severity' => 'warning',
                'currencies' => $currencies,
                'message' => 'These scenarios report in different currencies. The figures line up to the same number of digits and mean different amounts; nothing here converts one column into another.',
                'message_ar' => 'تعرض هذه السيناريوهات بعملات مختلفة. تتراصّ الأرقام بالعدد نفسه من الخانات وتعني مبالغ مختلفة، ولا يحوّل شيء هنا عموداً إلى آخر.',
            ];
        }

        foreach ($columns as $column) {
            if ($column['runnable'] === false) {
                $warnings[] = [
                    'code' => 'a_scenario_could_not_be_run',
                    'severity' => 'warning',
                    'scenario' => $column['id'],
                    'problems' => $column['problems'],
                    'message' => 'The scenario "'.$column['name'].'" was saved in a shape this platform no longer runs, so it has no figures here. Its stored assumptions are published unchanged so they can be edited.',
                    'message_ar' => 'حُفظ السيناريو «'.$column['name'].'» بشكل لم تعد المنصّة تشغّله، فلا أرقام له هنا. وتُنشر افتراضاته المحفوظة كما هي ليتسنّى تعديلها.',
                ];
            }
        }

        $missing = array_values(array_diff($asked, array_column($columns, 'id')));

        if ($missing !== []) {
            $warnings[] = [
                'code' => 'a_scenario_asked_for_was_not_found',
                'severity' => 'warning',
                'scenarios' => $missing,
                'message' => 'Some scenarios asked for are not in this comparison: they do not exist, or they belong to somebody who has not shared them.',
                'message_ar' => 'بعض السيناريوهات المطلوبة ليست في هذه المقارنة: إمّا أنها غير موجودة أو تخصّ شخصاً لم يشاركها.',
            ];
        }

        return $warnings;
    }
}
