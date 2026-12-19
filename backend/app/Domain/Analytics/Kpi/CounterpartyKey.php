<?php

declare(strict_types=1);

namespace App\Domain\Analytics\Kpi;

use InvalidArgumentException;
use Stringable;

/**
 * One counterparty, named so that the name says which Odoo account it came from.
 *
 * ## Why a pair and not an id
 *
 * Odoo numbers every database's `res.partner` records from 1. An Odoo id therefore identifies a
 * partner only *within* one account, and the moment a second account is connected the ids
 * collide — on the owner's own benchmark dataset all 5,700 distinct partner identities collide,
 * which is to say every one of them. The row *filter* was connection-scoped and correct; the
 * **grouping key** was the bare id, so a scope spanning two accounts collapsed Alpha's partner 42
 * and Beta's partner 42 into one counterparty. One name won (`is_company desc, id`, so whichever
 * account synced first) and both businesses' trade sat behind it: one row named "Beta Shared
 * Hospital" carrying KWD 1,350.000 of open balance that was Alpha's 900 plus Beta's 450.
 *
 * So the identity is the pair `(odoo_connection_id, COALESCE(commercial_partner_odoo_id,
 * odoo_id))`. A single-account installation is unaffected — every row carries the same
 * connection, so the pair yields exactly the groups the bare id did.
 *
 * ## Why a token rather than two parameters
 *
 * The API needs ONE scalar: `GET /customers/{customer}`, `GET /suppliers/{supplier}`, a stored
 * insight subject, a drilldown key. Splitting those into two path segments would change every
 * route and every link in three clients. So the pair is rendered as `"<connectionId>:<odooId>"`
 * and parsed back here, in one place, rejecting anything malformed rather than guessing — a
 * malformed token is a 404, never a silent fall back to the bare id, because falling back is
 * exactly the merge this class exists to prevent.
 *
 * The same text is what SQL produces. {@see PartnerIdentity::PARTNER} and
 * {@see PartnerIdentity::identityOnDocument()} build `odoo_connection_id || ':' || coalesce(…)`,
 * so a token parsed from a URL compares directly against a grouped identity column with no
 * translation step in between, and a join between two such columns matches on the pair.
 *
 * `null` is preserved rather than collapsed. A document with no partner at all yields a null
 * identity in SQL (because `text || null` is null) and is excluded by the existing
 * `whereNotNull('identity')`, instead of being cast to 0 and sharing bucket 0 with every other
 * unknown partner — a defect in its own right that survives even on a single connection.
 */
final readonly class CounterpartyKey implements Stringable
{
    /** The character between the two halves. Never appears in either half, both being integers. */
    public const SEPARATOR = ':';

    private function __construct(
        public int $connectionId,
        public int $odooId,
    ) {}

    public static function of(int $connectionId, int $odooId): self
    {
        if ($connectionId <= 0 || $odooId <= 0) {
            throw new InvalidArgumentException('A counterparty key is a pair of positive ids.');
        }

        return new self($connectionId, $odooId);
    }

    /**
     * Parse a token, or fail.
     *
     * Strict on purpose. A bare id ("42") is refused rather than read as "whichever account",
     * and so is a trailing separator, a negative id, a float, or anything with a second
     * separator in it. The caller turns the failure into a 404.
     */
    public static function parse(string $token): self
    {
        $parts = explode(self::SEPARATOR, $token);

        if (count($parts) !== 2) {
            throw new InvalidArgumentException('A counterparty key is "<connectionId>:<odooId>".');
        }

        [$connection, $odoo] = $parts;

        if (! ctype_digit($connection) || ! ctype_digit($odoo)) {
            throw new InvalidArgumentException('Both halves of a counterparty key are whole numbers.');
        }

        return self::of((int) $connection, (int) $odoo);
    }

    /** The same parse, returning null instead of throwing. */
    public static function tryParse(?string $token): ?self
    {
        if ($token === null || $token === '') {
            return null;
        }

        try {
            return self::parse($token);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    /** The token as SQL and the clients see it. */
    public function __toString(): string
    {
        return $this->connectionId.self::SEPARATOR.$this->odooId;
    }
}
