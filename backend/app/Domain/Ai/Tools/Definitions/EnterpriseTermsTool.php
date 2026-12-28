<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools\Definitions;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Tools\Enterprise\EnterpriseGround;
use App\Domain\Ai\Tools\Enterprise\EnterpriseLines;
use App\Domain\Ai\Tools\Enterprise\EnterpriseTool;
use App\Domain\Ai\Tools\ToolRefused;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Enterprise\Terms\Aside;
use App\Domain\Enterprise\Terms\Comparison;
use App\Domain\Enterprise\Terms\InNumbers;
use App\Domain\Enterprise\Terms\Reckoning;
use App\Domain\Enterprise\Terms\Terms;
use App\Domain\Enterprise\Terms\WhatStandsOut;
use App\Domain\Fabric\Contracts\Span;
use App\Domain\Strategy\Center\InTurn;
use App\Domain\Strategy\Said;
use App\Models\EnterpriseTerm;
use App\Models\LegalEntity;
use App\Models\User;
use Carbon\CarbonImmutable;

/** What the verified terms of contracts promise, in numbers, and what happened beside them. Never the words of a contract. */
final class EnterpriseTermsTool extends EnterpriseTool
{
    private const MOST_GAPS = 10;

    public function __construct(EnterpriseGround $ground, InTurn $inTurn, private readonly WhatStandsOut $beside, private readonly Reckoning $reckoning)
    {
        parent::__construct($ground, $inTurn);
    }

    public function key(): string
    {
        return 'enterprise_terms';
    }

    public function purpose(): string
    {
        return 'What the contracts of the company promise, as a second person verified it: rebates, fees, commissions, days to deliver and to pay, promised service and credits, in numbers. And what happened beside them in some days, with what it comes to by the clause and until when one may ask. It gives no words of a contract and no judgement: whether anybody owes anything is for somebody qualified who reads it.';
    }

    protected function takes(): array
    {
        return ['kind' => ['type' => 'string', 'enum' => EnterpriseTerm::KINDS, 'description' => 'Only this kind of term.'], ...self::days(), 'currency' => ['type' => 'string', 'description' => 'One currency for what it is held against.']];
    }

    protected function read(LegalEntity $company, User $reader, EnterpriseLines $lines, array $arguments): ?array
    {
        foreach ([Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE] as $right) {
            $reader->hasPermission($right) || throw ToolRefused::notPermitted($right, $reader);
        }

        if (! $reader->hasPermission(Permissions::ENTERPRISE_VIEW_SUPPLY) && ! $reader->hasPermission(Permissions::ENTERPRISE_VIEW_COMMERCE)) {
            throw ToolRefused::notPermitted(Permissions::ENTERPRISE_VIEW_SUPPLY, $reader);
        }

        $kind = self::choice($arguments, 'kind', EnterpriseTerm::KINDS);
        $days = self::range($arguments, 'last_90_days');
        $terms = InNumbers::speaking((int) $company->id, $reader, $days->startDate(), $days->endDate(), $kind === null ? null : [$kind]);

        $this->promised($lines, $terms);

        if ($terms !== []) {
            $lines->figure('terms', EnterpriseLines::word('columns.terms'), count($terms));
            $this->workedOut($lines, $terms, new Span(CarbonImmutable::parse($days->startDate()), CarbonImmutable::parse($days->endDate())), $reader);
            $this->beside($company, $reader, $lines, array_map(static fn (EnterpriseTerm $one): int => (int) $one->id, $terms), MetricContext::from(app(CompanyContext::class), $days, isset($arguments['currency']) ? strtoupper((string) $arguments['currency']) : null));
        }

        return ['start' => $days->startDate(), 'end' => $days->endDate()];
    }

    /** @param  list<EnterpriseTerm>  $terms */
    private function promised(EnterpriseLines $lines, array $terms): void
    {
        $rows = [];

        foreach ($terms as $one) {
            // The paper is named by its number alone: what stands in it, its title too, stays with whoever may open it.
            $lines->restsOn(null, $one->agreedWith(), EnterpriseLines::word('of_a_contract'), Said::of('enterprise_terms.states.'.$one->state), $one->holds_from?->toDateString(), Terms::lastDay($one), $one->verified_at?->toDateString(), $one->id.'.'.$one->lock_version);

            foreach (InNumbers::of($one) as $field) {
                $rows[] = [
                    'partner' => $one->agreedWith(), 'kind' => Said::of('enterprise_terms.kinds.'.$one->kind), 'what' => $field['title'], 'value' => $field['value'] instanceof Metric ? $field['value'] : null, 'says' => $field['value'] instanceof Said ? $field['value'] : null,
                    'since' => $one->holds_from?->toDateString(), 'until' => Terms::lastDay($one), 'version' => ['code' => (string) $one->lock_version],
                ];
            }
        }

        $lines->table('promised', EnterpriseLines::word('titles.promised'), self::columns('partner', 'kind', 'what', 'value', 'says', 'since', 'until', 'version'), $rows);
    }

    /** @param  list<EnterpriseTerm>  $terms */
    private function workedOut(EnterpriseLines $lines, array $terms, Span $days, User $reader): void
    {
        $rows = [];

        foreach (array_filter($terms, static fn (EnterpriseTerm $one): bool => in_array($one->kind, [EnterpriseTerm::REBATE, EnterpriseTerm::BONUS], true)) as $one) {
            $its = $this->reckoning->of($one, $days, $reader);

            if ($its->why !== null) {
                $lines->beside('not_worked_out.'.$one->id, Said::of('enterprise_terms.why.'.$its->why));

                continue;
            }

            foreach ($its->periods() as $period) {
                $rows[] = [
                    'partner' => $one->agreedWith(), 'kind' => Said::of('enterprise_terms.kinds.'.$one->kind), 'since' => $period->stretch->from, 'until' => $period->stretch->to,
                    ...array_map(static fn ($much): ?Metric => $much === null ? null : Metric::ok($much->rounded()), ['worked_out' => $period->earned, 'credited' => $period->credited, 'open' => $period->open]),
                ];
            }
        }

        $lines->table('worked_out', EnterpriseLines::word('titles.worked_out'), self::columns('partner', 'kind', 'since', 'until', 'worked_out', 'credited', 'open'), $rows);
    }

    /** @param  list<int>  $terms */
    private function beside(LegalEntity $company, User $reader, EnterpriseLines $lines, array $terms, MetricContext $context): void
    {
        $its = $this->beside->in($company, $context, $reader);

        foreach ($its->found as $one) {
            // Of a term that is not told here nothing is told that follows from it.
            if (in_array((int) $one->term->id, $terms, true) && ($one->besides === null || ! InNumbers::isPrivileged($one->besides))) {
                $lines->found('beside.'.$one->kind.'.'.$one->term->id.'.'.$one->on, self::whole($one), 'notable', $one->figure());
            }
        }

        $gaps = array_filter($its->gaps, static fn (array $gap): bool => in_array((int) $gap['term']->id, $terms, true));
        $lines->thereIsMore(count($gaps) > self::MOST_GAPS);

        foreach (array_slice($gaps, 0, self::MOST_GAPS) as $gap) {
            $lines->beside('gap', Comparison::gap($gap));
        }
    }

    private static function whole(Aside $one): Said
    {
        $until = $one->askUntil();

        return $until === null ? $one->said() : Said::of('enterprise_tools.ask_until', ['said' => $one->said(), 'until' => $until]);
    }

    /** @return array<string, array{en: string, ar: string}> */
    private static function columns(string ...$keys): array
    {
        return array_combine($keys, array_map(static fn (string $one): array => EnterpriseLines::word('columns.'.$one), $keys));
    }
}
