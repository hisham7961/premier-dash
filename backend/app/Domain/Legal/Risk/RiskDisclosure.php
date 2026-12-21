<?php

declare(strict_types=1);

namespace App\Domain\Legal\Risk;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Tax\TaxDisclosure;
use App\Models\User;

/**
 * Which parts of the risk register a reader may see.
 *
 * `legal.view` opens the register itself: a reader holding it sees that a risk exists, how severe
 * it is, when it was found, when the law wants it dealt with, and what state the remediation is
 * in. Two narrower grants gate two things inside it, and they gate different kinds of harm.
 *
 * | Part | What it is | Grant |
 * |---|---|---|
 * | exposure | every penalty figure, every band, every roll-up | `legal.view_financial_exposure` |
 * | parties | the bilingual title and description, which name people | `legal.view_sensitive_parties` |
 *
 * **Exposure** is `legal.view_financial_exposure`, whose catalogue entry names this figure in as
 * many words — *"Modelled statutory tax liability, potential penalty exposure and the legal cost
 * forecast. None of these is a posted amount."* §4's Control Tower and M4's tax position already
 * withhold their estimated liability behind it, and R21.16 asks for the same gate here. A figure
 * readable at a second address for less is a gate that has been removed, not narrowed.
 *
 * **Parties** is `legal.view_sensitive_parties`. A risk's own description is where the facts of a
 * dispute live, and those facts name employees, customers and counterparties. The governance
 * register already masks its titles on this grant, and a risk description is at least as personal
 * as the minute of a board decision.
 *
 * ## A withheld figure is still named
 *
 * Both halves withhold in place. A money figure comes back as
 * `Metric::unavailable(Unavailable::NOT_PERMITTED)` naming the grant it needs; a title comes back
 * null beside a published `masked` boolean. Nothing disappears from the payload, because a key
 * that vanishes reads as a figure of nought and a row that vanishes reads as a risk that does not
 * exist — and a compliance surface that quietly shrinks for some readers is worse than one that
 * says "not yours to see".
 *
 * ## Why there is no `everything()`
 *
 * The same reason {@see TaxDisclosure} has none: every entry point takes one
 * of these and has no default, so a caller that forgets gets a type error rather than the whole
 * register. An unresolved disclosure must close, not open.
 */
final readonly class RiskDisclosure
{
    public function __construct(
        /** Every penalty amount, band and roll-up. */
        public bool $exposure,
        /** The bilingual title and description, which name the people a risk is about. */
        public bool $parties,
    ) {}

    public static function visibleTo(User $user): self
    {
        // `hasPermission`, which is how this platform asks. `can()` goes through Laravel's gate and
        // this codebase registers no ability by that name, so it would answer false for everybody
        // and withhold the register from the readers entitled to it.
        return new self(
            exposure: $user->hasPermission(Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE),
            parties: $user->hasPermission(Permissions::LEGAL_VIEW_SENSITIVE_PARTIES),
        );
    }

    /** A reader with neither narrower grant still sees the register; this says what they lose. */
    public function allowsAnything(): bool
    {
        return $this->exposure || $this->parties;
    }
}
