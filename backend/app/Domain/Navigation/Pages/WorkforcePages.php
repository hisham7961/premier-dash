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
            // The work of an office, one piece of it, and what came out.
            new Page('workforce.work', '/workforce/work', [P::WORKFORCE_VIEW], [...$offices, 'workforce.offices.orders.index', 'workforce.offices.methods'], parts: ['give' => [P::WORKFORCE_ASSIGN]]),
            new Page('workforce.work.item', '/workforce/work/:order', [P::WORKFORCE_VIEW], ['workforce.offices.orders.show', 'workforce.offices.runs.index'], parts: ['give' => [P::WORKFORCE_ASSIGN], 'costs' => [P::WORKFORCE_VIEW_COSTS]]),
            new Page('workforce.results', '/workforce/results', [P::WORKFORCE_VIEW], [...$offices, 'workforce.offices.results.index']),
            new Page('workforce.results.item', '/workforce/results/:result', [P::WORKFORCE_VIEW], ['workforce.offices.results.show'], parts: ['file' => [P::REPORTS_EXPORT]]),
            // Learning and Performance.
            new Page('workforce.performance', '/workforce/performance', [P::WORKFORCE_VIEW], [...$offices, 'workforce.offices.performance.index'], parts: ['costs' => [P::WORKFORCE_VIEW_COSTS], 'staff' => [P::WORKFORCE_STAFF]]),
            new Page('workforce.performance.item', '/workforce/performance/:deployment', [P::WORKFORCE_VIEW], ['workforce.offices.performance.show'], parts: ['costs' => [P::WORKFORCE_VIEW_COSTS]]),
            new Page('workforce.models', '/workforce/models', [P::WORKFORCE_VIEW], [...$offices, 'workforce.offices.quality.models'], parts: ['costs' => [P::WORKFORCE_VIEW_COSTS]]),
            // Governance and Control.
            new Page('workforce.quality', '/workforce/quality', [P::WORKFORCE_VIEW], [...$offices, 'workforce.offices.quality.show'], parts: ['review' => [P::WORKFORCE_REVIEW], 'rules' => [P::WORKFORCE_GOVERN]]),
            new Page('workforce.quality.item', '/workforce/quality/reviews/:review', [P::WORKFORCE_VIEW], ['workforce.offices.quality.reviews.show'], parts: ['review' => [P::WORKFORCE_REVIEW]]),
            new Page('workforce.settings', '/workforce/settings', [P::WORKFORCE_VIEW], $offices, parts: ['turn' => [P::WORKFORCE_ADMINISTER]]),
        ];
    }
}
