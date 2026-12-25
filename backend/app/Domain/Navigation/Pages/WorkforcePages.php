<?php

declare(strict_types=1);

namespace App\Domain\Navigation\Pages;

use App\Domain\Access\Permissions as P;
use App\Domain\Navigation\Page;

/**
 * The pages of the AI Workforce Center. One of them, `workforce`, stands in the main menu; the others are reached
 * from its five groups. Each piece adds the rows of its own pages under the group they stand in, with the addresses
 * they open with.
 */
final class WorkforcePages
{
    /** @return list<Page> */
    public static function all(): array
    {
        $offices = ['workforce.center.offices.index'];

        return [
            new Page('workforce', '/workforce', [P::WORKFORCE_VIEW], $offices, parts: ['group' => [P::WORKFORCE_VIEW_GROUP, P::REPORTS_VIEW_COMBINED]]),
            // Virtual Headquarters: office, organisation, rooms, meetings.
            new Page('workforce.headquarters', '/workforce/headquarters', [P::WORKFORCE_VIEW], $offices),
            // Workforce Management: employees, studio, templates, skills, people, my assistant.
            new Page('workforce.management', '/workforce/management', [P::WORKFORCE_VIEW], $offices),
            // Operations Center: tower, work, projects, schedules, results, messages.
            new Page('workforce.operations', '/workforce/operations', [P::WORKFORCE_VIEW], $offices),
            // Learning and Performance: academy, memory, lessons, performance, models, cost.
            new Page('workforce.learning', '/workforce/learning', [P::WORKFORCE_VIEW], $offices),
            // Governance and Control: approvals, governance, quality, emergency, health, settings.
            new Page('workforce.governance', '/workforce/governance', [P::WORKFORCE_VIEW], $offices),
            new Page('workforce.settings', '/workforce/settings', [P::WORKFORCE_VIEW], $offices, parts: ['turn' => [P::WORKFORCE_ADMINISTER]]),
        ];
    }
}
