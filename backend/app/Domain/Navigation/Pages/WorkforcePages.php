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
            // Workforce Management.
            new Page('workforce.skills', '/workforce/skills', [P::WORKFORCE_VIEW], ['workforce.offices.skills.index']),
            new Page('workforce.skillReviews', '/workforce/skills/review', [P::WORKFORCE_VIEW, P::WORKFORCE_GOVERN], ['workforce.center.skills.index', 'workforce.center.skills.show']),
            new Page('workforce.skill', '/workforce/skills/:skill', [P::WORKFORCE_VIEW], ['workforce.offices.skills.show', 'workforce.center.skills.show'], parts: ['review' => [P::WORKFORCE_GOVERN]]),
            // Governance and Control.
            new Page('workforce.settings', '/workforce/settings', [P::WORKFORCE_VIEW], $offices, parts: ['turn' => [P::WORKFORCE_ADMINISTER]]),
        ];
    }
}
