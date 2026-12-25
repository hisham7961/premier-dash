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
            new Page('workforce.work', '/workforce/work', [P::WORKFORCE_VIEW], [...$offices, 'workforce.offices.orders.board', 'workforce.offices.orders.tasks'], parts: ['give' => [P::WORKFORCE_ASSIGN]]),
            new Page('workforce.work.item', '/workforce/work/:order', [P::WORKFORCE_VIEW], ['workforce.offices.orders.show', 'workforce.offices.runs.index', 'workforce.offices.runs.show', 'workforce.offices.results.index'], parts: ['give' => [P::WORKFORCE_ASSIGN], 'costs' => [P::WORKFORCE_VIEW_COSTS]]),
            new Page('workforce.results', '/workforce/results', [P::WORKFORCE_VIEW], [...$offices, 'workforce.offices.results.index']),
            new Page('workforce.results.item', '/workforce/results/:result', [P::WORKFORCE_VIEW], ['workforce.offices.results.show'], parts: ['file' => [P::REPORTS_EXPORT]]),
            // Workforce Management.
            new Page('workforce.skills', '/workforce/skills', [P::WORKFORCE_VIEW], ['workforce.offices.skills.index']),
            new Page('workforce.skillReviews', '/workforce/skills/review', [P::WORKFORCE_VIEW, P::WORKFORCE_GOVERN], ['workforce.center.skills.waiting']),
            new Page('workforce.skill', '/workforce/skills/:skill', [P::WORKFORCE_VIEW], ['workforce.offices.skills.show', 'workforce.center.skills.show'], parts: ['review' => [P::WORKFORCE_GOVERN]]),
            // Learning and Performance.
            new Page('workforce.performance', '/workforce/performance', [P::WORKFORCE_VIEW], [...$offices, 'workforce.offices.performance.index'], parts: ['costs' => [P::WORKFORCE_VIEW_COSTS]]),
            new Page('workforce.performance.item', '/workforce/performance/:deployment', [P::WORKFORCE_VIEW], ['workforce.offices.performance.show'], parts: ['costs' => [P::WORKFORCE_VIEW_COSTS]]),
            new Page('workforce.performance.advice', '/workforce/performance/advice', [P::WORKFORCE_VIEW], [...$offices, 'workforce.offices.quality.advice'], parts: ['staff' => [P::WORKFORCE_STAFF]]),
            new Page('workforce.models', '/workforce/models', [P::WORKFORCE_VIEW], [...$offices, 'workforce.offices.quality.models'], parts: ['costs' => [P::WORKFORCE_VIEW_COSTS]]),
            new Page('workforce.costs', '/workforce/costs', [P::WORKFORCE_VIEW, P::WORKFORCE_VIEW_COSTS], [...$offices, 'workforce.offices.costs.show', 'workforce.offices.costs.by'], parts: ['budgets' => [P::WORKFORCE_MANAGE_BUDGETS]]),
            new Page('workforce.costs.budgets', '/workforce/costs/budgets', [P::WORKFORCE_VIEW, P::WORKFORCE_VIEW_COSTS], [...$offices, 'workforce.offices.costs.budgets.index']),
            new Page('workforce.costs.lines', '/workforce/costs/lines', [P::WORKFORCE_VIEW, P::WORKFORCE_VIEW_COSTS], [...$offices, 'workforce.offices.costs.entries']),
            new Page('workforce.costs.load', '/workforce/costs/load', [P::WORKFORCE_VIEW, P::WORKFORCE_VIEW_COSTS], [...$offices, 'workforce.offices.costs.load']),
            new Page('workforce.memory', '/workforce/memory', [P::WORKFORCE_VIEW], ['workforce.offices.knowledge.index'], parts: ['keep' => [P::WORKFORCE_KNOWLEDGE], 'log' => [P::WORKFORCE_VIEW_AUDIT], 'terms' => [P::WORKFORCE_GOVERN]]),
            new Page('workforce.memoryItem', '/workforce/memory/:knowledge', [P::WORKFORCE_VIEW], ['workforce.offices.knowledge.show'], parts: ['keep' => [P::WORKFORCE_KNOWLEDGE], 'hold' => [P::LEGAL_MANAGE_SETTINGS]]),
            new Page('workforce.publicKnowledge', '/workforce/public-knowledge', [P::WORKFORCE_VIEW], ['workforce.center.public_knowledge.index'], parts: ['propose' => [P::WORKFORCE_KNOWLEDGE], 'decide' => [P::WORKFORCE_ADMINISTER]]),
            // What everybody here is tried on and taught, and what came of the work.
            new Page('workforce.academy', '/workforce/academy', [P::WORKFORCE_VIEW], ['workforce.offices.academy.index', 'workforce.offices.academy.choices'], parts: ['teach' => [P::WORKFORCE_TRAIN], 'keep_lessons' => [P::WORKFORCE_KNOWLEDGE]]),
            new Page('workforce.academyEmployee', '/workforce/academy/employees/:deployment', [P::WORKFORCE_VIEW], ['workforce.offices.academy.employee', 'workforce.offices.academy.trials.index'], parts: ['try' => [P::WORKFORCE_TRAIN]]),
            new Page('workforce.trial', '/workforce/academy/trials/:trial', [P::WORKFORCE_VIEW], ['workforce.offices.academy.trials.show']),
            new Page('workforce.materials', '/workforce/academy/materials', [P::WORKFORCE_VIEW], ['workforce.offices.academy.materials.index'], parts: ['teach' => [P::WORKFORCE_TRAIN]]),
            new Page('workforce.material', '/workforce/academy/materials/:material', [P::WORKFORCE_VIEW], ['workforce.offices.academy.materials.show'], parts: ['teach' => [P::WORKFORCE_TRAIN]]),
            new Page('workforce.exercises', '/workforce/academy/exercises', [P::WORKFORCE_VIEW], ['workforce.offices.academy.exercises.index', 'workforce.offices.academy.curricula.index', 'workforce.offices.academy.choices'], parts: ['teach' => [P::WORKFORCE_TRAIN]]),
            new Page('workforce.feedback', '/workforce/academy/feedback', [P::WORKFORCE_VIEW], ['workforce.offices.academy.feedback.index'], parts: ['review' => [P::WORKFORCE_TRAIN]]),
            new Page('workforce.lessons', '/workforce/lessons', [P::WORKFORCE_VIEW], ['workforce.offices.academy.lessons.index'], parts: ['keep' => [P::WORKFORCE_KNOWLEDGE]]),
            new Page('workforce.lesson', '/workforce/lessons/:lesson', [P::WORKFORCE_VIEW], ['workforce.offices.academy.lessons.show'], parts: ['keep' => [P::WORKFORCE_KNOWLEDGE]]),
            new Page('workforce.preferences', '/workforce/preferences', [P::WORKFORCE_VIEW], ['workforce.mine.preferences.index']),
            // Governance and Control.
            new Page('workforce.quality', '/workforce/quality', [P::WORKFORCE_VIEW], [...$offices, 'workforce.offices.quality.show'], parts: ['review' => [P::WORKFORCE_REVIEW]]),
            new Page('workforce.quality.item', '/workforce/quality/reviews/:review', [P::WORKFORCE_VIEW], ['workforce.offices.quality.reviews.show'], parts: ['review' => [P::WORKFORCE_REVIEW]]),
            new Page('workforce.quality.reviews', '/workforce/quality/reviews', [P::WORKFORCE_VIEW], [...$offices, 'workforce.offices.quality.reviews.index']),
            new Page('workforce.quality.rules', '/workforce/quality/rules', [P::WORKFORCE_VIEW], [...$offices, 'workforce.offices.quality.rules.show'], parts: ['set' => [P::WORKFORCE_GOVERN]]),
            new Page('workforce.approvals', '/workforce/approvals', [P::WORKFORCE_VIEW], [...$offices, 'workforce.offices.approvals.index']),
            new Page('workforce.approvals.one', '/workforce/approvals/:approval', [P::WORKFORCE_VIEW], [...$offices, 'workforce.offices.approvals.show']),
            new Page('workforce.governance', '/workforce/governance', [P::WORKFORCE_VIEW], [...$offices, 'workforce.offices.governance.show'], parts: ['set' => [P::WORKFORCE_GOVERN]]),
            new Page('workforce.emergency', '/workforce/emergency', [P::WORKFORCE_VIEW], [...$offices, 'workforce.offices.emergency.show'], parts: ['stop' => [P::WORKFORCE_STOP]]),
            new Page('workforce.trail', '/workforce/trail', [P::WORKFORCE_VIEW, P::WORKFORCE_VIEW_AUDIT], [...$offices, 'workforce.offices.trail']),
            new Page('workforce.settings', '/workforce/settings', [P::WORKFORCE_VIEW], $offices, parts: ['turn' => [P::WORKFORCE_ADMINISTER]]),
        ];
    }
}
