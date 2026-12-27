<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Access\AuthorityCeiling;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolRefused;
use App\Domain\Ai\Tools\ToolRegistry;
use App\Domain\Ai\Tools\ToolResult;
use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Models\ConnectSource;
use App\Models\LegalEntity;
use App\Models\User;
use App\Models\WorkforceDeployment;

/** The offices of {@see SkillWorld} with the connectivity center on, and the sources of {@see EnterpriseWorld} in it. */
trait CrewWorld
{
    use EnterpriseWorld;
    use SkillWorld;

    /** @var array<string, ConnectSource> what ours was given */
    private array $of;

    /** @param  list<string>|null  $permissions  what the insider holds, every right where nothing is said */
    private function openTheCrew(?array $permissions = null, string $now = '2026-06-15 09:00:00'): void
    {
        $this->travelTo($now);
        $this->openTheSkills($permissions);
        $this->turnTheEnterprise(true);

        foreach ([$this->ours, $this->ownBooks, $this->twoBooks, $this->theirs] as $company) {
            $this->turnTheEnterprise(true, $company);
        }

        $this->of = $this->sources($this->ours);
    }

    /**
     * A tool as an employee asks it: by the rights of a person, with one company in view.
     *
     * @param  array<string, mixed>  $arguments
     * @param  list<string>|null  $within  what the terms of the employee allow, everything where nothing is said
     */
    private function asks(string $tool, array $arguments = [], ?User $by = null, ?LegalEntity $of = null, ?array $within = null): ToolResult
    {
        $by ??= $this->insider;
        $ask = static fn (): ToolResult => app(ToolRegistry::class)->invoke($tool, $arguments, new ToolContext($by, app(CompanyContext::class), 'en'));

        return app(LegalEntityContext::class)->runOverThese($by, [(int) ($of ?? $this->ours)->id], $within === null ? $ask : static fn (): ToolResult => app(AuthorityCeiling::class)->within($within, $ask));
    }

    /** @param  array<string, mixed>  $arguments */
    private function refuses(string $tool, array $arguments = [], ?User $by = null, ?LegalEntity $of = null, ?array $within = null): string
    {
        try {
            $this->asks($tool, $arguments, $by, $of, $within);
        } catch (ToolRefused $refused) {
            return $refused->reason;
        }

        return 'answered';
    }

    /** An order of a connected shop with its lines. @param  array<string, mixed>  $as  @param  list<array<string, mixed>>  $lines */
    private function shopSold(string $key, string $total, array $as = [], array $lines = [], string $source = 'store'): void
    {
        $this->takeIn($this->of[$source], 'orders', [[
            'key' => $key, 'number' => $key, 'placed_at' => '2026-05-10T09:00:00Z', 'state' => 'completed', 'payment_state' => 'paid', 'pay_way' => 'card', 'currency' => 'KWD', 'total' => $total, 'tax' => '0', 'is_tax_inside' => true, ...$as,
            'children' => ['order_lines' => array_map(static fn (array $one, int $at): array => ['key' => 'l'.$at, 'product_key' => 'p1', 'sku' => 'SKU-1', 'name' => 'Article 1', 'quantity' => 1, ...$one], $lines, array_keys($lines))],
        ]]);
    }

    /**
     * Somebody at work who was written down by the first version of a role.
     *
     * @param  list<string>  $skills
     * @param  list<string>  $permissions
     */
    private function employeeAsOf(string $role, array $skills, array $permissions): WorkforceDeployment
    {
        return $this->employ($this->oursOffice, [
            'skills' => array_map(static fn (string $one): array => ['key' => $one, 'version' => app(SkillCatalogue::class)->get($one)->definition()->version], $skills), 'permissions' => $permissions,
        ], ['template_key' => $role, 'template_version' => 1]);
    }
}
