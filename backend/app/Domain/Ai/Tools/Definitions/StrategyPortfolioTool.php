<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools\Definitions;

use App\Domain\Access\Permissions;
use App\Domain\Ai\Tools\Strategy\StrategyGround;
use App\Domain\Ai\Tools\Strategy\StrategyLines;
use App\Domain\Ai\Tools\Strategy\StrategyTool;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolRefused;
use App\Domain\Ai\Tools\ToolResult;
use App\Domain\Strategy\Center\InTurn;
use App\Domain\Strategy\Contracts\PortfolioFact;
use App\Domain\Strategy\Group\Portfolio;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Models\User;

/** The companies in view beside each other. It is the only one of these tools that reads several at once. */
final class StrategyPortfolioTool extends StrategyTool
{
    private const COMPANIES = 8;

    public function __construct(StrategyGround $ground, InTurn $inTurn, CompanyKnowledge $knowledge, private readonly Portfolio $portfolio)
    {
        parent::__construct($ground, $inTurn, $knowledge);
    }

    public function key(): string
    {
        return 'strategy_portfolio';
    }

    public function purpose(): string
    {
        return 'The companies in view beside each other: what each part of the strategic center says of each. Use it to compare companies. '
            .'Nothing is added up across them, and a company that has no answer to a line says why. Never add them up yourself.';
    }

    public function opens(array $arguments): array
    {
        return [...parent::opens($arguments), Permissions::REPORTS_VIEW_COMBINED];
    }

    public function run(array $arguments, ToolContext $context): ToolResult
    {
        // What the page that sets them beside each other asks for.
        foreach ([Permissions::STRATEGY_VIEW_PORTFOLIO, Permissions::REPORTS_VIEW_COMBINED] as $permission) {
            if (! $context->user->hasPermission($permission)) {
                throw ToolRefused::notPermitted($permission, $context->user);
            }
        }

        $companies = $this->ground->all($context->user);

        if ($companies->isEmpty()) {
            throw ToolRefused::noStrategicCenter();
        }

        $lines = new StrategyLines($companies->first(), $context->isArabic() ? 'ar' : 'en');
        $those = $companies->take(self::COMPANIES);
        $companies->count() > self::COMPANIES && $lines->say(Said::of('strategy_cso.tools.only_some', ['shown' => self::COMPANIES, 'all' => $companies->count()]));
        $told = $this->portfolio->of($those, $context->user);

        foreach ($told['companies'] as $one) {
            $lines->holdBack((bool) $one['withheld']);
            $lines->failed((int) $one['parts_that_failed']);
        }

        foreach ($those as $company) {
            foreach ($told['lines'] as $line) {
                $its = collect($line['of'])->firstWhere('company_id', (int) $company->id);
                $fact = $its['fact'] ?? null;

                if (! $fact instanceof PortfolioFact) {
                    $lines->add($line['title'], $its['why_none'] ?? null, of: $company);

                    continue;
                }

                $lines->add($line['title'], $fact->value ?? $fact->whyNone, on: $fact->asOf === null ? null : substr($fact->asOf, 0, 10), link: $fact->link, of: $company,
                    measures: $fact->figure === null ? [] : ['figure' => [Said::of('strategy_cso.tools.columns.figure'), $fact->figure->metric]]);
            }
        }

        return $lines->result('portfolio', now()->toIso8601String(), isOfSeveral: true);
    }

    protected function read(Knowledge $who, User $reader, StrategyLines $lines, array $arguments): void {}
}
