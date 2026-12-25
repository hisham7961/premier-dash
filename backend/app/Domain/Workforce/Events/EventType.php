<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Events;

/**
 * Everything that is told as having happened, with what may be said about it. The contract for whoever reads the
 * events, now and in later releases: a case or a fact is only added, and `version()` goes up when the facts of a
 * type change their meaning.
 *
 * A fact is a word by its key, a number, a day or a moment, yes or no. {@see OfficeEvent} refuses any other key and
 * anything that reads like a sentence or a name.
 */
enum EventType: string
{
    case OrderGiven = 'order.given';
    case OrderStage = 'order.stage';
    case RunBegan = 'run.began';
    case RunStep = 'run.step';
    case RunEnded = 'run.ended';
    case DeliverableMade = 'deliverable.made';
    case CheckFailed = 'check.failed';
    case ReviewAsked = 'review.asked';
    case ReviewGiven = 'review.given';
    case ApprovalAsked = 'approval.asked';
    case ApprovalGiven = 'approval.given';
    case MeetingOpened = 'meeting.opened';
    case MeetingJoined = 'meeting.joined';
    case MeetingEnded = 'meeting.ended';
    case MessageSent = 'message.sent';
    case DeploymentStage = 'deployment.stage';
    case VersionStage = 'version.stage';
    case DeploymentPlaced = 'deployment.placed';
    case DeploymentRenamed = 'deployment.renamed';
    case DepartmentChanged = 'department.changed';
    case HoldPlaced = 'hold.placed';
    case HoldLifted = 'hold.lifted';
    case ScheduleMissed = 'schedule.missed';
    case LayoutChanged = 'layout.changed';
    case SeatChanged = 'seat.changed';
    case PersonStanding = 'person.standing';
    case PersonPlaced = 'person.placed';
    case ProjectStage = 'project.stage';

    public function version(): int
    {
        return $this === self::DeploymentPlaced ? 2 : 1;
    }

    /** @return list<string> the keys it may be told with */
    public function facts(): array
    {
        return match ($this) {
            self::OrderGiven => ['kind', 'stage', 'risk', 'priority', 'parent'],
            self::OrderStage => ['from', 'to', 'why'],
            self::RunBegan => ['attempt', 'steps_known'],
            self::RunStep => ['step', 'state', 'skill', 'steps_done', 'steps_known'],
            self::RunEnded => ['outcome', 'why', 'steps_done', 'steps_known'],
            self::DeliverableMade => ['deliverable', 'kind', 'number'],
            self::CheckFailed => ['deliverable', 'check', 'why'],
            self::ReviewAsked => ['review', 'deliverable', 'kind'],
            self::ReviewGiven => ['review', 'deliverable', 'verdict'],
            self::ApprovalAsked, self::ApprovalGiven => ['approval', 'operation', 'verdict'],
            self::MeetingOpened, self::MeetingJoined => ['kind', 'people'],
            self::MeetingEnded => ['kind', 'outcome', 'decisions', 'tasks'],
            self::MessageSent => ['message', 'kind'],
            self::DeploymentStage => ['from', 'to', 'why', 'version'],
            self::VersionStage => ['from', 'to', 'number'],
            self::DeploymentPlaced => ['department_from', 'manager_changed', 'reviewer_changed', 'responsible_changed', 'days_changed', 'leads', 'why'],
            self::DeploymentRenamed => ['name_changed', 'title_changed'],
            self::DepartmentChanged => ['what'],
            self::HoldPlaced, self::HoldLifted => ['hold', 'scope', 'why'],
            self::ScheduleMissed => ['schedule', 'slot', 'why'],
            self::LayoutChanged => ['layout', 'number', 'why'],
            self::SeatChanged => ['room', 'seat', 'floor', 'why'],
            self::PersonStanding => ['from', 'to', 'until'],
            self::PersonPlaced => ['what'],
            self::ProjectStage => ['project', 'from', 'to', 'why'],
        };
    }
}
