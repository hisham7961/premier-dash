<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools\Definitions;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Ai\Tools\AiTool;
use App\Domain\Ai\Tools\EngineReading;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolRefused;
use App\Domain\Ai\Tools\ToolResult;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Intelligence\WhatIf\Assumption;
use App\Domain\Intelligence\WhatIf\Lever;
use App\Domain\Intelligence\WhatIf\SimulationEngine;
use App\Domain\Support\Redactor;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;

/**
 * §36's simulator — *"what happens to profit if supplier prices rise by 10%?"*
 *
 * §41's sixth example question. The temptation it creates is specific and large: a model asked that
 * question with a margin figure in context will do the arithmetic itself, and the arithmetic looks
 * easy enough to be wrong invisibly. A ten per cent rise in purchase cost does not take ten per cent
 * off profit; it takes ten per cent off the part of cost that was purchased, which depends on what
 * share of this period's revenue had a cost basis at all, and on whether the figures the share is
 * taken from are even available.
 *
 * So the levers are a closed list, the maths is `SimulationEngine` — the same class
 * `/analytics/what-if` calls — and the model supplies nothing but which lever and what percentage.
 *
 * ## What a simulation is, stated where it cannot be dropped
 *
 * `SimulationEngine::BASIS` is one sentence: *this period's measured figures with the stated
 * assumptions applied; not an accounting figure, and not a forecast of a future period.* It travels
 * in the payload and is repeated as a direction, because a simulated figure described as next
 * quarter's profit is the one misreading of this screen that sounds most like a conclusion.
 *
 * ## Levers that are listed and not modelled
 *
 * Some of §36's levers exist in the catalogue and move nothing — an exchange-rate assumption, for
 * instance, where the figures are already in one currency. The catalogue says which are modelled,
 * the answer carries that, and a lever that moves nothing is reported as moving nothing rather than
 * being silently dropped: *"Never fabricate forecasts"* cuts both ways, and so does inventing an
 * effect for an assumption the engine does not model.
 */
final class ScenarioTool implements AiTool
{
    /** Assumptions in one simulation. More than this is a model exploring rather than asking. */
    private const MAX_ASSUMPTIONS = 6;

    public function __construct(private readonly SimulationEngine $engine) {}

    public function key(): string
    {
        return 'simulate_scenario';
    }

    public function purpose(): string
    {
        return 'Apply stated assumptions to this period\'s measured figures and report what moves: '
            .'what happens to revenue, cost, gross profit, margin and operating profit if a price, '
            .'a discount, a volume, a purchase cost, an expense, a tax or a subscription figure '
            .'changes by a given percentage. Always use this rather than computing the effect '
            .'yourself — the effect of a cost change depends on what share of revenue had a cost '
            .'basis at all, which only the engine knows. The result is a simulation of a measured '
            .'period, not an accounting figure and not a forecast of a future period.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'assumptions' => [
                    'type' => 'array',
                    'maxItems' => self::MAX_ASSUMPTIONS,
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'lever' => [
                                'type' => 'string',
                                'enum' => Lever::ALL,
                                'description' => 'Which figure the assumption moves.',
                            ],
                            'change_percent' => [
                                'type' => 'string',
                                'description' => 'The change as a percentage, e.g. "10" for a tenth '
                                    .'more or "-5" for five per cent less. A string, not a float: '
                                    .'these are exact decimals.',
                            ],
                        ],
                        'required' => ['lever', 'change_percent'],
                        'additionalProperties' => false,
                    ],
                    'description' => 'One or more assumptions to apply together.',
                ],
                'range' => [
                    'type' => 'string',
                    'description' => 'The measured period the assumptions are applied to, as a named '
                        .'period such as this_month. Defaults to last_90_days.',
                ],
            ],
            'required' => ['assumptions'],
            'additionalProperties' => false,
        ];
    }

    public function ceiling(): string
    {
        // Company-level figures with assumptions applied. Nobody is named.
        return Classification::INTERNAL;
    }

    public function permission(): ?string
    {
        // §27's key for asking what happens if a price or a volume moves, as the nine what-if
        // routes require it. Every figure inside a scenario still answers to its own grant.
        return Permissions::FINANCE_VIEW_SIMULATIONS;
    }

    public function run(array $arguments, ToolContext $context): ToolResult
    {
        if ($context->companyIds() === []) {
            throw ToolRefused::noCompanies();
        }

        $assumptions = $this->assumptions($arguments);
        $range = EngineReading::range($arguments, 'last_90_days');

        $metricContext = MetricContext::from(
            app(CompanyContext::class),
            $range,
            $context->currency,
            false,
        );

        $simulation = $this->engine->run($metricContext, $assumptions);

        return new ToolResult(
            data: [
                'period' => ['from' => $range->startDate(), 'to' => $range->endDate(), 'preset' => $range->preset],
                'currency' => $metricContext->reportingCurrency,
                'assumptions' => array_map(
                    static fn (Assumption $a): array => [
                        'lever' => $a->lever,
                        'change_percent' => $a->changePercent,
                        'modelled' => Lever::modelled($a->lever),
                    ],
                    $assumptions,
                ),
                'simulation' => EngineReading::plain($simulation),
                'levers' => EngineReading::plain(Lever::catalogue()),
                'is_simulated' => true,
                'basis' => SimulationEngine::BASIS,
                'basis_ar' => SimulationEngine::BASIS_AR,
            ],
            classification: Classification::INTERNAL,
            note: [
                'en' => SimulationEngine::BASIS,
                'ar' => SimulationEngine::BASIS_AR,
            ],
            direction: 'Say that this is a simulation of a measured period before giving any figure '
                .'from it, and never describe a simulated figure as next month\'s or next '
                .'quarter\'s. Report the baseline and the simulated value side by side so the '
                .'reader can see the size of the move, and say which assumptions produced it. Where '
                .'a lever is not modelled, say that the assumption changes nothing here and why — '
                .'do not estimate what it might have done. Where a figure reports itself '
                .'unavailable, say which measurement was missing instead of treating it as nought.',
        );
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return list<Assumption>
     */
    private function assumptions(array $arguments): array
    {
        $asked = $arguments['assumptions'] ?? null;

        if (! is_array($asked) || $asked === []) {
            throw ToolRefused::badArguments(
                'At least one assumption is needed: a lever and a percentage change. The levers are: '
                    .implode(', ', Lever::ALL).'.'
            );
        }

        if (count($asked) > self::MAX_ASSUMPTIONS) {
            throw ToolRefused::badArguments(
                'At most '.self::MAX_ASSUMPTIONS.' assumptions can be applied in one simulation.'
            );
        }

        $assumptions = [];

        foreach ($asked as $row) {
            $lever = is_array($row) ? ($row['lever'] ?? null) : null;
            $change = is_array($row) ? ($row['change_percent'] ?? null) : null;

            if (! is_string($lever) || ! in_array($lever, Lever::ALL, true)) {
                // The invented name is echoed back, through the redactor, so the next call can
                // correct itself rather than guess which of thirteen levers was rejected. A model
                // that asked for two levers and was told only that one of them was unknown has to
                // retry both.
                $named = is_string($lever) && $lever !== ''
                    ? " '".Redactor::string($lever)."'"
                    : '';

                throw ToolRefused::badArguments(
                    "Unknown lever{$named}. The levers are: ".implode(', ', Lever::ALL).'.',
                );
            }

            if (! is_scalar($change)) {
                throw ToolRefused::badArguments('Each assumption needs a change_percent, as a decimal string.');
            }

            try {
                $assumption = Assumption::of($lever, (string) $change);
            } catch (MathException) {
                throw ToolRefused::badArguments(
                    'change_percent must be a number, written as a decimal string such as "10" or "-7.5".'
                );
            }

            // The same ceiling the HTTP request validates, so a thousand-per-cent assumption is
            // refused here with the limit rather than inside the arithmetic. Compared as an exact
            // decimal: a percentage is a figure, and a float is not where a figure belongs.
            if (BigDecimal::of($assumption->changePercent)->abs()->isGreaterThan(Lever::LIMIT)) {
                throw ToolRefused::badArguments(
                    'A change of more than '.Lever::LIMIT.'% is outside what this simulator models.'
                );
            }

            $assumptions[] = $assumption;
        }

        return $assumptions;
    }
}
