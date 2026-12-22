<?php

declare(strict_types=1);

namespace App\Domain\Legal\CrossBorder;

use App\Domain\Legal\LegalFactKey;

/**
 * Which declared related party a row of the books is with, as the register stood on the row's day.
 *
 * Found by the account and the commercial contact in it, never by a name. A party declared from a
 * later day says nothing about what happened before it.
 */
final class NamedCounterparty
{
    /**
     * The SQL for the party's id, with what it binds.
     *
     * @param  string  $account  the row's Odoo account, as a column
     * @param  string  $contact  the commercial contact's id in that account
     * @param  string  $day  the row's date
     * @param  int|null  $party  only this party
     * @param  int|null  $otherEntity  only parties that are this entity of the owner's
     * @return array{0: string, 1: list<int|string>}
     */
    public static function id(string $account, string $contact, string $day, int $entityId, ?int $party = null, ?int $otherEntity = null): array
    {
        $only = ($party === null ? '' : ' AND party.id = ?')
            .($otherEntity === null ? '' : ' AND party.counterparty_legal_entity_id = ?');

        return [
            "(SELECT min(party.id) FROM related_parties party
                JOIN partners known ON known.id = party.partner_id
                WHERE party.legal_entity_id = ? AND party.superseded_by_id IS NULL AND party.provenance <> ?
                    AND known.odoo_connection_id = {$account} AND known.odoo_id = {$contact}
                    AND party.effective_from <= {$day}
                    AND (party.effective_to IS NULL OR party.effective_to >= {$day}){$only})",
            [$entityId, LegalFactKey::AI_PROPOSED, ...array_values(array_filter([$party, $otherEntity], static fn (?int $id): bool => $id !== null))],
        ];
    }
}
