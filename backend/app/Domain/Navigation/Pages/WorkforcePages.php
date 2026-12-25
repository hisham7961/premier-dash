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
            new Page('workforce.memory', '/workforce/memory', [P::WORKFORCE_VIEW], ['workforce.offices.knowledge.index'], parts: ['keep' => [P::WORKFORCE_KNOWLEDGE], 'log' => [P::WORKFORCE_VIEW_AUDIT], 'terms' => [P::WORKFORCE_GOVERN]]),
            new Page('workforce.memoryItem', '/workforce/memory/:knowledge', [P::WORKFORCE_VIEW], ['workforce.offices.knowledge.show'], parts: ['keep' => [P::WORKFORCE_KNOWLEDGE], 'hold' => [P::LEGAL_MANAGE_SETTINGS]]),
            new Page('workforce.publicKnowledge', '/workforce/public-knowledge', [P::WORKFORCE_VIEW], ['workforce.center.public_knowledge.index'], parts: ['propose' => [P::WORKFORCE_KNOWLEDGE], 'decide' => [P::WORKFORCE_ADMINISTER]]),
            new Page('workforce.preferences', '/workforce/preferences', [P::WORKFORCE_VIEW], ['workforce.mine.preferences.index']),
            // Governance and Control.
            new Page('workforce.settings', '/workforce/settings', [P::WORKFORCE_VIEW], $offices, parts: ['turn' => [P::WORKFORCE_ADMINISTER]]),
        ];
    }
}
