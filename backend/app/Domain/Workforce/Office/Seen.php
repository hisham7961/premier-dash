<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Office;

/**
 * The one table of the picture: what is found in the records, the state it is called by, the posture somebody is
 * drawn in, the mark over them and the place where they are drawn. Written out in
 * `docs/v6/OFFICE_DESIGN_AND_STATE_MAPPING.md`, which a test holds to this.
 *
 * Of an employee several rows may be true at once. The first in the order of this list holds.
 */
enum Seen: string
{
    // An employee, by what its records say.
    case InAMeeting = 'in_a_meeting';
    case InAMeetingWithoutAPlace = 'in_a_meeting_without_a_place';
    case LooksAtAResult = 'looks_at_a_result';
    case LooksAtAResultAtItsDesk = 'looks_at_a_result_at_its_desk';
    case ChecksItsResult = 'checks_its_result';
    case Works = 'works';
    case ComesToRest = 'comes_to_rest';
    case NothingHeard = 'nothing_heard';
    case Suspended = 'suspended';
    case NotToday = 'not_today';
    case Held = 'held';
    case NeedsApproval = 'needs_approval';
    case NeedsAnswer = 'needs_answer';
    case Failed = 'failed';
    case Blocked = 'blocked';
    case Paused = 'paused';
    case WorkIsHeld = 'work_is_held';
    case ResultIsLookedAt = 'result_is_looked_at';
    case Queued = 'queued';
    case HandedIn = 'handed_in';
    case Free = 'free';

    // A person, by what they are doing on the board and by what they said themselves.
    case PersonAway = 'person_away';
    case PersonOff = 'person_off';
    case PersonWorks = 'person_works';
    case PersonBusy = 'person_busy';
    case PersonFree = 'person_free';
    case PersonNeverSaid = 'person_never_said';

    /** One of `Stands::STATES`. */
    public function state(): string
    {
        return $this->row()[0];
    }

    /** One of `POSTURES` in `resources/js/office/contract.js`. */
    public function posture(): string
    {
        return $this->row()[1];
    }

    /** One of `MARKS` in `resources/js/office/contract.js`. */
    public function mark(): string
    {
        return $this->row()[2];
    }

    /** @return 'desk'|'table'|'board'|'none' their desk, the table of a meeting, the wall of the reviews, or nowhere in the house */
    public function place(): string
    {
        return $this->row()[3];
    }

    /** Whether work is really going on: it lights a window and counts among those who work. */
    public function isAtWork(): bool
    {
        return in_array($this, [self::InAMeeting, self::InAMeetingWithoutAPlace, self::LooksAtAResult, self::LooksAtAResultAtItsDesk, self::ChecksItsResult, self::Works, self::PersonWorks], true);
    }

    /** Whether it may be otherwise in a moment, so that the page asks again soon. */
    public function isMoving(): bool
    {
        return $this->isAtWork() || $this === self::ComesToRest;
    }

    /** The same where the table is full or the wall is taken: at the desk, and called by the same state. */
    public function atTheDesk(): self
    {
        return match ($this) {
            self::InAMeeting => self::InAMeetingWithoutAPlace,
            self::LooksAtAResult => self::LooksAtAResultAtItsDesk,
            default => $this,
        };
    }

    public function isOfAPerson(): bool
    {
        return str_starts_with($this->value, 'person_');
    }

    /** @return array{0: string, 1: string, 2: string, 3: 'desk'|'table'|'board'|'none'} */
    private function row(): array
    {
        return match ($this) {
            self::InAMeeting => ['meeting', 'sits_in_meeting', 'busy', 'table'],
            self::InAMeetingWithoutAPlace => ['meeting', 'sits_at_desk', 'busy', 'desk'],
            self::LooksAtAResult => ['reviewing', 'reviews_standing', 'review', 'board'],
            self::LooksAtAResultAtItsDesk => ['reviewing', 'reads_at_desk', 'review', 'desk'],
            self::ChecksItsResult => ['working', 'reads_at_desk', 'busy', 'desk'],
            self::Works, self::PersonWorks => ['working', 'works_at_desk', 'busy', 'desk'],
            self::ComesToRest => ['stopping', 'stands_by', 'stopped', 'desk'],
            self::NothingHeard => ['unknown', 'sits_at_desk', 'old', 'desk'],
            self::Suspended, self::NotToday, self::PersonAway, self::PersonOff => ['off', 'away', 'off', 'none'],
            self::Held, self::Paused, self::WorkIsHeld => ['paused', 'stands_by', 'stopped', 'desk'],
            self::NeedsApproval => ['waiting_approval', 'waits_at_desk', 'waits', 'desk'],
            self::NeedsAnswer => ['waiting_answer', 'waits_at_desk', 'waits', 'desk'],
            self::Failed => ['failed', 'stands_by', 'failed', 'desk'],
            self::Blocked => ['blocked', 'stands_by', 'stopped', 'desk'],
            self::ResultIsLookedAt => ['reviewing', 'waits_at_desk', 'review', 'desk'],
            self::Queued => ['queued', 'sits_at_desk', 'none', 'desk'],
            self::HandedIn => ['done', 'sits_at_desk', 'done', 'desk'],
            self::Free, self::PersonFree => ['available', 'sits_at_desk', 'none', 'desk'],
            // Their own word. Nobody saw them at anything, so they are not drawn at it.
            self::PersonBusy => ['working', 'sits_at_desk', 'busy', 'desk'],
            self::PersonNeverSaid => ['unknown', 'away', 'none', 'none'],
        };
    }
}
