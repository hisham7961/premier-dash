<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Approval;

use App\Models\Approval;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * What a piece knows about the records it has approved by the shared gate. One class for each operation,
 * declared to {@see ApprovedRecords} in the provider of the piece.
 */
interface ApprovedRecord
{
    /** The record a request is about, or null where it is gone. Locked where it is about to be written. */
    public function find(Approval $request, bool $lock = false): ?Model;

    /**
     * What a yes is given to, worked out afresh. A request is asked for with its `payload()` as well.
     */
    public function whatIsApproved(Model $record): WhatIsApproved;

    /** @return list<int> everybody who wrote any of it. None of them may approve it where the business wants two people */
    public function preparers(Model $record): array;

    /**
     * What stands in the way of a yes that the payload does not show.
     *
     * @return list<string> keys
     */
    public function objections(Model $record, User $by): array;

    /** What follows from the decision, in the same transaction. */
    public function decided(Model $record, Approval $decided, User $by): void;
}
