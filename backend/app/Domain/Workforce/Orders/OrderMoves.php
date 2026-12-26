<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Orders;

use App\Domain\Workforce\Actor;
use App\Domain\Workforce\Orders\Stage as S;

/**
 * The closed list of moves: from where to where, who may make each, and what it asks for. What is not written here
 * cannot happen to a piece of work.
 */
final class OrderMoves
{
    /** A key that says why. */
    public const REASON = 'reason';

    /** The number of an answer given since the question. */
    public const ANSWER = 'answer';

    /** The number of an approval of this piece of work that counts now. */
    public const APPROVAL = 'approval';

    /** The number of the result that passed its gates, as `Deliverables::passed` gives it. */
    public const DELIVERABLE = 'deliverable';

    /** When it is tried again. */
    public const MOMENT = 'retry_at';

    /** Done by the hands of a person, who says what was done. No employee's work ends like this. */
    public const BY_HAND = 'by_hand';

    /** Who: `p` a person, `e` an employee, `x` the running itself, by a rule and not by anybody's word. */
    private const MOVES = [
        'requested' => ['draft' => 'pe', 'planned' => 'pex', 'queued' => 'pex', 'waiting' => 'pex', 'needs_answer' => 'ex', 'needs_approval' => 'pex', 'blocked' => 'pex', 'paused' => 'p', 'closed' => 'p', 'cancelled' => 'pex'],
        'draft' => ['planned' => 'pex', 'queued' => 'p', 'waiting' => 'px', 'needs_approval' => 'pex', 'closed' => 'p', 'cancelled' => 'pex'],
        'planned' => ['draft' => 'p', 'queued' => 'pex', 'waiting' => 'pex', 'needs_answer' => 'pex', 'needs_approval' => 'pex', 'blocked' => 'pex', 'paused' => 'p', 'closed' => 'p', 'cancelled' => 'pex'],
        'queued' => ['planned' => 'p', 'waiting' => 'pex', 'running' => 'pex', 'needs_answer' => 'pex', 'needs_approval' => 'pex', 'blocked' => 'pex', 'paused' => 'p', 'failed' => 'x', 'closed' => 'p', 'cancelled' => 'pex'],
        'waiting' => ['planned' => 'p', 'queued' => 'pex', 'needs_answer' => 'pex', 'needs_approval' => 'pex', 'blocked' => 'pex', 'paused' => 'p', 'failed' => 'x', 'closed' => 'p', 'cancelled' => 'pex'],
        'retry_scheduled' => ['planned' => 'p', 'queued' => 'px', 'needs_approval' => 'px', 'blocked' => 'px', 'paused' => 'p', 'failed' => 'x', 'closed' => 'p', 'cancelled' => 'px'],
        'reopened' => ['planned' => 'p', 'queued' => 'px', 'waiting' => 'px', 'needs_approval' => 'px', 'blocked' => 'px', 'closed' => 'p', 'cancelled' => 'px'],
        'running' => ['queued' => 'x', 'waiting' => 'ex', 'retry_scheduled' => 'x', 'in_review' => 'pex', 'stopping' => 'px', 'needs_answer' => 'pex', 'needs_approval' => 'pex', 'blocked' => 'pex', 'paused' => 'px', 'failed' => 'ex', 'completed' => 'pex', 'closed' => 'p', 'cancelled' => 'px'],
        'in_review' => ['queued' => 'pex', 'waiting' => 'px', 'running' => 'px', 'needs_answer' => 'pex', 'needs_approval' => 'pex', 'blocked' => 'pex', 'paused' => 'p', 'failed' => 'x', 'completed' => 'pex', 'closed' => 'p', 'cancelled' => 'px'],
        'stopping' => ['queued' => 'x', 'waiting' => 'x', 'planned' => 'x', 'needs_approval' => 'x', 'blocked' => 'x', 'paused' => 'x', 'failed' => 'x', 'closed' => 'p', 'cancelled' => 'x'],
        'needs_answer' => ['planned' => 'p', 'queued' => 'pe', 'waiting' => 'pe', 'needs_approval' => 'pe', 'blocked' => 'px', 'paused' => 'p', 'failed' => 'x', 'closed' => 'p', 'cancelled' => 'pex'],
        'needs_approval' => ['planned' => 'p', 'queued' => 'px', 'waiting' => 'px', 'in_review' => 'px', 'blocked' => 'px', 'paused' => 'p', 'failed' => 'x', 'completed' => 'px', 'closed' => 'p', 'cancelled' => 'pex'],
        'blocked' => ['planned' => 'p', 'queued' => 'px', 'waiting' => 'px', 'in_review' => 'px', 'completed' => 'px', 'needs_answer' => 'pe', 'needs_approval' => 'pex', 'paused' => 'p', 'failed' => 'x', 'closed' => 'p', 'cancelled' => 'px'],
        'paused' => ['planned' => 'p', 'queued' => 'p', 'waiting' => 'p', 'in_review' => 'p', 'completed' => 'p', 'needs_answer' => 'p', 'needs_approval' => 'p', 'blocked' => 'x', 'closed' => 'p', 'cancelled' => 'px'],
        'failed' => ['planned' => 'p', 'queued' => 'p', 'waiting' => 'p', 'needs_approval' => 'p', 'retry_scheduled' => 'px', 'closed' => 'p', 'cancelled' => 'px'],
        'completed' => ['closed' => 'px', 'reopened' => 'p'],
        'closed' => ['reopened' => 'p'],
        'cancelled' => ['reopened' => 'p'],
    ];

    private const HANDS = [Actor::PERSON => 'p', Actor::EMPLOYEE => 'e', Actor::PLATFORM => 'x'];

    public static function may(S $from, S $to, Actor $actor): bool
    {
        return str_contains(self::MOVES[$from->value][$to->value] ?? '', self::HANDS[$actor->kind]);
    }

    /** @return list<S> where this kind of actor may take it from here */
    public static function from(S $from, Actor $actor): array
    {
        return array_values(array_filter(S::cases(), static fn (S $to): bool => self::may($from, $to, $actor)));
    }

    /**
     * What has to be brought along.
     *
     * @param  string|null  $awaits  the question or the approval that is still open on it, whatever stage it stands in
     * @return list<string>
     */
    public static function asks(S $from, S $to, ?string $awaits = null): array
    {
        $asks = match ($to) {
            S::NeedsAnswer, S::NeedsApproval, S::Blocked, S::Paused, S::Failed, S::Cancelled, S::Stopping, S::Reopened => [self::REASON],
            S::RetryScheduled => [self::REASON, self::MOMENT],
            S::Completed => [self::DELIVERABLE],
            S::Closed => $from === S::Completed ? [] : [self::BY_HAND],
            default => [],
        };

        // Nobody finishes with their own hands what still waits for an approval.
        return $awaits !== null && (self::goesOn($to) || ($to === S::Closed && $awaits === self::APPROVAL)) ? [...$asks, $awaits] : $asks;
    }

    /** Whether work goes on by it, for which nothing may be open. */
    public static function goesOn(S $to): bool
    {
        return in_array($to, [S::Queued, S::Waiting, S::RetryScheduled, S::Running, S::InReview, S::Completed], true);
    }
}
