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
            // The office as it is seen. Its page is led to from here and drawn by the piece that builds the pages.
            new Page('workforce.office', '/workforce/office', [P::WORKFORCE_VIEW], [...$offices, 'workforce.offices.now', 'workforce.offices.events', 'workforce.offices.figures.show', 'workforce.offices.layout.show', 'workforce.mine.houses'], parts: ['arrange' => [P::WORKFORCE_DESIGN_OFFICE], 'give' => [P::WORKFORCE_ASSIGN], 'costs' => [P::WORKFORCE_VIEW_COSTS]]),
            // Virtual Headquarters: who works for whom.
            new Page('workforce.organisation', '/workforce/organisation', [P::WORKFORCE_VIEW], [...$offices, 'workforce.offices.organisation', 'workforce.offices.departments.index'], parts: ['staff' => [P::WORKFORCE_STAFF]]),
            // The house of the office: what stands, the draft somebody arranges, and its versions. Arranging is one right.
            new Page('workforce.rooms', '/workforce/rooms', [P::WORKFORCE_VIEW, P::WORKFORCE_DESIGN_OFFICE], [...$offices, 'workforce.offices.layout.show', 'workforce.offices.layout.choices', 'workforce.offices.room_sets.index']),
            new Page('workforce.rooms.arrange', '/workforce/rooms/arrange', [P::WORKFORCE_VIEW, P::WORKFORCE_DESIGN_OFFICE], ['workforce.offices.layout.show', 'workforce.offices.layout.choices', 'workforce.offices.room_sets.index']),
            new Page('workforce.rooms.versions', '/workforce/rooms/versions', [P::WORKFORCE_VIEW, P::WORKFORCE_DESIGN_OFFICE], ['workforce.offices.layout.versions.index']),
            // Operations Center: what goes on at this moment, what a day came to, what comes again.
            new Page('workforce.tower', '/workforce/tower', [P::WORKFORCE_VIEW], [...$offices, 'workforce.offices.tower.show', 'workforce.mine.tower'], parts: ['costs' => [P::WORKFORCE_VIEW_COSTS]]),
            new Page('workforce.tower.count', '/workforce/tower/:count', [P::WORKFORCE_VIEW], ['workforce.offices.tower.count']),
            new Page('workforce.day', '/workforce/day', [P::WORKFORCE_VIEW], [...$offices, 'workforce.offices.tower.day']),
            new Page('workforce.schedules', '/workforce/schedules', [P::WORKFORCE_VIEW], [...$offices, 'workforce.offices.schedules.index', 'workforce.offices.schedules.coming', 'workforce.offices.tower.heard'], parts: ['set' => [P::WORKFORCE_SCHEDULE]]),
            new Page('workforce.schedules.item', '/workforce/schedules/:schedule', [P::WORKFORCE_VIEW], ['workforce.offices.schedules.show'], parts: ['set' => [P::WORKFORCE_SCHEDULE]]),
            // The work of an office, one piece of it, and what came out.
            new Page('workforce.work', '/workforce/work', [P::WORKFORCE_VIEW], [...$offices, 'workforce.offices.orders.board', 'workforce.offices.orders.tasks'], parts: ['give' => [P::WORKFORCE_ASSIGN]]),
            new Page('workforce.work.item', '/workforce/work/:order', [P::WORKFORCE_VIEW], ['workforce.offices.orders.show', 'workforce.offices.runs.index', 'workforce.offices.runs.show', 'workforce.offices.results.index'], parts: ['give' => [P::WORKFORCE_ASSIGN], 'costs' => [P::WORKFORCE_VIEW_COSTS]]),
            new Page('workforce.ask', '/workforce/ask', [P::WORKFORCE_VIEW], [...$offices, 'workforce.offices.playbooks'], parts: ['plan' => [P::WORKFORCE_ASSIGN]]),
            new Page('workforce.projects', '/workforce/projects', [P::WORKFORCE_VIEW], [...$offices, 'workforce.offices.projects.index', 'workforce.offices.playbooks'], parts: ['ask' => [P::WORKFORCE_ASSIGN]]),
            new Page('workforce.projects.item', '/workforce/projects/:project', [P::WORKFORCE_VIEW], ['workforce.offices.projects.show', 'workforce.offices.projects.plans.show', 'workforce.offices.results.show'], parts: ['ask' => [P::WORKFORCE_ASSIGN], 'decide' => [P::WORKFORCE_PLAN], 'costs' => [P::WORKFORCE_VIEW_COSTS]]),
            new Page('workforce.results', '/workforce/results', [P::WORKFORCE_VIEW], [...$offices, 'workforce.offices.results.index']),
            new Page('workforce.results.item', '/workforce/results/:result', [P::WORKFORCE_VIEW], ['workforce.offices.results.show'], parts: ['file' => [P::REPORTS_EXPORT]]),
            // Workforce Management.
            new Page('workforce.employees', '/workforce/employees', [P::WORKFORCE_VIEW], [...$offices, 'workforce.offices.employees.index']),
            // Each part of the page of an employee asks an address of its own, and says so itself where it is closed.
            new Page('workforce.employee', '/workforce/employees/:deployment', [P::WORKFORCE_VIEW], ['workforce.offices.deployments.show', 'workforce.offices.deployments.history'],
                parts: ['staff' => [P::WORKFORCE_STAFF], 'appoint' => [P::WORKFORCE_APPOINT], 'give' => [P::WORKFORCE_ASSIGN], 'costs' => [P::WORKFORCE_VIEW_COSTS]]),
            new Page('workforce.employee.look', '/workforce/employees/:deployment/look', [P::WORKFORCE_VIEW, P::WORKFORCE_DESIGN_OFFICE], ['workforce.offices.deployments.show']),
            new Page('workforce.people', '/workforce/people', [P::WORKFORCE_VIEW], [...$offices, 'workforce.offices.people.index'], parts: ['staff' => [P::WORKFORCE_STAFF]]),
            new Page('workforce.person', '/workforce/people/:person', [P::WORKFORCE_VIEW], ['workforce.offices.colleagues.show'], parts: ['staff' => [P::WORKFORCE_STAFF], 'give' => [P::WORKFORCE_ASSIGN]]),
            // What waits for one person, over every office that is open to them.
            new Page('workforce.mine', '/workforce/my-work', [P::WORKFORCE_VIEW], ['workforce.mine.orders']),
            new Page('workforce.look', '/workforce/my-look', [P::WORKFORCE_VIEW], ['workforce.mine.look.show']),
            // Whoever writes an employee and whoever approves one work in it. Only the first is told of proposals.
            new Page('workforce.studio', '/workforce/studio', [P::WORKFORCE_VIEW], ['workforce.offices.studio.show'], [P::WORKFORCE_STAFF, P::WORKFORCE_APPOINT], ['proposals' => [P::WORKFORCE_STAFF], 'approvers' => [P::WORKFORCE_GOVERN]]),
            new Page('workforce.studio.new', '/workforce/studio/new', [P::WORKFORCE_VIEW, P::WORKFORCE_STAFF], ['workforce.offices.studio.roles', 'workforce.offices.studio.beginning']),
            new Page('workforce.studio.templates', '/workforce/studio/templates', [P::WORKFORCE_VIEW], ['workforce.offices.studio.templates.index'], [P::WORKFORCE_STAFF, P::WORKFORCE_APPOINT]),
            new Page('workforce.studio.template', '/workforce/studio/templates/:template', [P::WORKFORCE_VIEW], ['workforce.offices.studio.templates.show'], [P::WORKFORCE_STAFF, P::WORKFORCE_APPOINT], ['write' => [P::WORKFORCE_STAFF]]),
            new Page('workforce.studio.version', '/workforce/studio/versions/:version', [P::WORKFORCE_VIEW], ['workforce.offices.versions.builder'], [P::WORKFORCE_STAFF, P::WORKFORCE_APPOINT], ['write' => [P::WORKFORCE_STAFF], 'approve' => [P::WORKFORCE_APPOINT]]),
            new Page('workforce.studio.preview', '/workforce/studio/versions/:version/preview', [P::WORKFORCE_VIEW], ['workforce.offices.versions.preview']),
            new Page('workforce.studio.compare', '/workforce/studio/versions/:version/compare', [P::WORKFORCE_VIEW], ['workforce.offices.versions.compare']),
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
            // What is said: messages, meetings with their minutes, and the assistant of whoever reads. The talk with an employee is a part of its page.
            new Page('workforce.messages', '/workforce/messages', [P::WORKFORCE_VIEW], [...$offices, 'workforce.offices.messages.index'], parts: ['ask' => [P::WORKFORCE_ASSIGN]]),
            new Page('workforce.messages.one', '/workforce/messages/:message', [P::WORKFORCE_VIEW], ['workforce.offices.messages.show'], parts: ['ask' => [P::WORKFORCE_ASSIGN]]),
            new Page('workforce.meetings', '/workforce/meetings', [P::WORKFORCE_VIEW], [...$offices, 'workforce.offices.meetings.index', 'workforce.offices.meetings.now'], parts: ['call' => [P::WORKFORCE_ASSIGN]]),
            new Page('workforce.meetings.one', '/workforce/meetings/:meeting', [P::WORKFORCE_VIEW], ['workforce.offices.meetings.show'], parts: ['call' => [P::WORKFORCE_ASSIGN], 'decide' => [P::WORKFORCE_REVIEW], 'speak' => [P::WORKFORCE_USE_AI, P::AI_USE]]),
            new Page('workforce.assistant', '/workforce/assistant', [P::WORKFORCE_VIEW, P::WORKFORCE_USE_AI], [...$offices, 'workforce.offices.assistant.show'], parts: ['speak' => [P::AI_USE]]),
            // Governance and Control.
            new Page('workforce.quality', '/workforce/quality', [P::WORKFORCE_VIEW], [...$offices, 'workforce.offices.quality.show'], parts: ['review' => [P::WORKFORCE_REVIEW]]),
            new Page('workforce.quality.item', '/workforce/quality/reviews/:review', [P::WORKFORCE_VIEW], ['workforce.offices.quality.reviews.show'], parts: ['review' => [P::WORKFORCE_REVIEW]]),
            new Page('workforce.quality.reviews', '/workforce/quality/reviews', [P::WORKFORCE_VIEW], [...$offices, 'workforce.offices.quality.reviews.index']),
            new Page('workforce.quality.rules', '/workforce/quality/rules', [P::WORKFORCE_VIEW], [...$offices, 'workforce.offices.quality.rules.show'], parts: ['set' => [P::WORKFORCE_GOVERN]]),
            new Page('workforce.approvals', '/workforce/approvals', [P::WORKFORCE_VIEW], [...$offices, 'workforce.offices.approvals.index']),
            new Page('workforce.approvals.one', '/workforce/approvals/:approval', [P::WORKFORCE_VIEW], [...$offices, 'workforce.offices.approvals.show']),
            new Page('workforce.governance', '/workforce/governance', [P::WORKFORCE_VIEW], [...$offices, 'workforce.offices.governance.show'], parts: ['set' => [P::WORKFORCE_GOVERN]]),
            new Page('workforce.health', '/workforce/health', [P::WORKFORCE_VIEW], [...$offices, 'workforce.offices.tower.health'], any: [P::WORKFORCE_STOP, P::WORKFORCE_GOVERN, P::WORKFORCE_ADMINISTER], parts: ['installation' => [P::WORKFORCE_ADMINISTER]]),
            new Page('workforce.emergency', '/workforce/emergency', [P::WORKFORCE_VIEW], [...$offices, 'workforce.offices.emergency.show'], parts: ['stop' => [P::WORKFORCE_STOP]]),
            new Page('workforce.trail', '/workforce/trail', [P::WORKFORCE_VIEW, P::WORKFORCE_VIEW_AUDIT], [...$offices, 'workforce.offices.trail']),
            new Page('workforce.settings', '/workforce/settings', [P::WORKFORCE_VIEW], $offices, parts: ['turn' => [P::WORKFORCE_ADMINISTER]]),
        ];
    }
}
