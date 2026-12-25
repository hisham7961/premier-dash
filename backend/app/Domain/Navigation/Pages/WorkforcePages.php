<?php

declare(strict_types=1);

namespace App\Domain\Navigation\Pages;

use App\Domain\Access\Permissions as P;
use App\Domain\Navigation\Page;

/**
 * The pages of the AI Workforce Center. `workforce` stands in the main menu and leads to all the others, which stand
 * under five headings: Virtual Headquarters (office, organisation, rooms, meetings), Workforce Management (employees,
 * studio, templates, skills, people, my assistant), Operations Center (tower, work, projects, schedules, results,
 * messages), Learning and Performance (academy, memory, lessons, performance, models, cost) and Governance and Control
 * (approvals, governance, quality, emergency, health, settings).
 *
 * A heading is no page and has no row. Each piece adds the rows of its own pages under theirs, with the addresses they
 * open with.
 */
final class WorkforcePages
{
    /** @return list<Page> */
    public static function all(): array
    {
        $offices = ['workforce.center.offices.index'];

        return [
            new Page('workforce', '/workforce', [P::WORKFORCE_VIEW], $offices, parts: ['group' => [P::WORKFORCE_VIEW_GROUP, P::REPORTS_VIEW_COMBINED]]),
            // Learning and Performance.
            new Page('workforce.costs', '/workforce/costs', [P::WORKFORCE_VIEW, P::WORKFORCE_VIEW_COSTS], [...$offices, 'workforce.offices.costs.show', 'workforce.offices.costs.by'], parts: ['budgets' => [P::WORKFORCE_MANAGE_BUDGETS]]),
            new Page('workforce.costs.budgets', '/workforce/costs/budgets', [P::WORKFORCE_VIEW, P::WORKFORCE_VIEW_COSTS], [...$offices, 'workforce.offices.costs.budgets.index']),
            new Page('workforce.costs.lines', '/workforce/costs/lines', [P::WORKFORCE_VIEW, P::WORKFORCE_VIEW_COSTS], [...$offices, 'workforce.offices.costs.entries']),
            new Page('workforce.costs.load', '/workforce/costs/load', [P::WORKFORCE_VIEW, P::WORKFORCE_VIEW_COSTS], [...$offices, 'workforce.offices.costs.load']),
            // Governance and Control.
            new Page('workforce.approvals', '/workforce/approvals', [P::WORKFORCE_VIEW], [...$offices, 'workforce.offices.approvals.index']),
            new Page('workforce.approvals.one', '/workforce/approvals/{approval}', [P::WORKFORCE_VIEW], [...$offices, 'workforce.offices.approvals.show']),
            new Page('workforce.governance', '/workforce/governance', [P::WORKFORCE_VIEW], [...$offices, 'workforce.offices.governance.show'], parts: ['set' => [P::WORKFORCE_GOVERN]]),
            new Page('workforce.emergency', '/workforce/emergency', [P::WORKFORCE_VIEW], [...$offices, 'workforce.offices.emergency.show'], parts: ['stop' => [P::WORKFORCE_STOP]]),
            new Page('workforce.trail', '/workforce/trail', [P::WORKFORCE_VIEW, P::WORKFORCE_VIEW_AUDIT], [...$offices, 'workforce.offices.trail']),
            new Page('workforce.settings', '/workforce/settings', [P::WORKFORCE_VIEW], $offices, parts: ['turn' => [P::WORKFORCE_ADMINISTER]]),
        ];
    }
}
