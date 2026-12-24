<?php

declare(strict_types=1);

namespace App\Domain\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use LogicException;

/**
 * A record as it is now, with nobody else writing on it until the transaction is over.
 *
 * What was read before a transaction opened may have been changed since by somebody who was quicker. Whoever
 * decides on a record therefore takes it here first, asks again of what it says now, and then writes.
 *
 * Several are taken in one order everywhere, or two people wait for each other for ever: the record a
 * request is about, then the request (`ApprovalGate` does it for a rule that `HoldsItsRecord`), then the
 * work on it.
 */
final class HeldRow
{
    /**
     * The same object, filled with what stands in the database. Whether that had changed since it was read.
     *
     * Read past the scopes: whoever has the record in hand has been allowed it, and a schedule runs as nobody.
     */
    public static function now(Model $row): bool
    {
        if ($row->getConnection()->transactionLevel() === 0) {
            throw new LogicException('A row is held for as long as a transaction lasts, and there is none.');
        }

        $before = $row->getRawOriginal();
        $now = $row->newQueryWithoutScopes()->whereKey($row->getKey())->lockForUpdate()->firstOrFail()->getAttributes();
        $row->setRawAttributes($now, sync: true);

        // Of what was read then: a list reads some of the columns only.
        return Arr::only($now, array_keys($before)) != Arr::only($before, array_keys($now));
    }
}
