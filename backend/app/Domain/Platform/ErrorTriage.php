<?php

declare(strict_types=1);

namespace App\Domain\Platform;

use App\Domain\Access\AuditLogger;
use App\Models\PlatformErrorGroup;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Moving a fault's state, which only a person does — V4-OPS.
 *
 * Deliberately not derived. "We know about this one" and "this is fixed" are judgements, and a
 * status a machine moved is a status nobody trusts: a group auto-resolved because it went quiet for
 * a week is a group that comes back on the eighth day having told everybody it was dealt with.
 *
 * ## Resolved is a claim about the future, so it is checked against it
 *
 * The explorer does not hide a resolved group that has happened since. {@see
 * PlatformErrorGroup::hasRegressed()} compares the last occurrence against the moment it was
 * resolved, because a fault marked resolved on Monday and last seen on Thursday is how a known
 * problem goes quiet in the interface while it is still breaking somebody's screen. Nothing here
 * clears that: a person has to look again.
 *
 * ## And the note is the useful part
 *
 * A state on its own says what somebody decided. The note says why — "this is the Odoo 303, see the
 * connection panel" — and it is the difference between a resolved group a colleague trusts and one
 * they reopen because they cannot tell what was done.
 */
final class ErrorTriage
{
    public const MOVED = 'platform_error.state_moved';

    public const ACTIONS = [self::MOVED];

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Move a group to a new state.
     *
     * @return array{0: PlatformErrorGroup|null, 1: list<string>}
     */
    public function move(
        PlatformErrorGroup $group,
        string $state,
        User $by,
        ?string $note = null,
    ): array {
        $problems = $this->problemsWith($group, $state, $note);

        if ($problems !== []) {
            return [null, $problems];
        }

        $from = (string) $group->state;

        $group->state = $state;

        /*
         * Back to open clears the person and the moment, because the CHECK ties them to a state
         * that is not open — and a group that is open while naming somebody who triaged it reads
         * as a group somebody is working on.
         */
        if ($state === PlatformErrorGroup::OPEN) {
            $group->state_changed_by = null;
            $group->state_changed_at = null;
            $group->state_note = null;
        } else {
            $group->state_changed_by = $by->id;
            $group->state_changed_at = CarbonImmutable::now();
            $group->state_note = $note === null || trim($note) === '' ? null : trim($note);
        }

        $group->save();

        $this->audit->log(
            self::MOVED,
            $group,
            [
                'from' => $from,
                'to' => $state,

                /*
                 * The note travels in the audit payload, and it is the one free-text field here
                 * that a person wrote about a fault rather than about a customer. It is still
                 * scrubbed on the way out to a provider — the audit trail is inside the platform.
                 */
                'note' => $group->state_note,
                'occurrences_at_the_time' => (int) $group->occurrences,
            ],
            [],
            $by,
        );

        return [$group, []];
    }

    /**
     * What is wrong with a move, by name.
     *
     * @return list<string>
     */
    private function problemsWith(PlatformErrorGroup $group, string $state, ?string $note): array
    {
        $problems = [];

        if (! in_array($state, PlatformErrorGroup::STATES, true)) {
            return ['unknown_state'];
        }

        if ($state === (string) $group->state) {
            return ['already_in_that_state'];
        }

        /*
         * Ignoring a fault is the one move that silences something nobody has fixed, so it needs a
         * reason. The others do not: acknowledging says "seen", resolving is a claim the explorer
         * checks against the next occurrence by itself, and reopening needs no defence.
         */
        if ($state === PlatformErrorGroup::IGNORED && ($note === null || trim($note) === '')) {
            $problems[] = 'ignoring_needs_a_reason';
        }

        if ($note !== null && mb_strlen($note) > 2000) {
            $problems[] = 'note_too_long';
        }

        return $problems;
    }
}
