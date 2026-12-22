<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Models\User;

/**
 * Which halves of a tax position a reader may see.
 *
 * A tax position holds two kinds of figure and they are gated by two different grants, because
 * they are two different disclosures.
 *
 * | Half | What it is | Grant |
 * |---|---|---|
 * | recorded | tax Odoo posted, and the sales it was posted against | `finance.view_tax` |
 * | modelled | what an approved rule says it should have been | `legal.view_financial_exposure` |
 *
 * **The recorded half costs the finance grant, not `legal.view`.** This is an additive legal
 * surface and §2 is explicit that V4 adds no parallel system; a surface that served posted tax to
 * anyone holding `legal.view` would be a side door around `finance.view_tax`, which already gates
 * the same amounts in the report catalogue. The narrower permission would become decorative, which
 * is the judgement `LedgerDisclosure` records at length about income and the profit grant.
 *
 * **The modelled half costs `legal.view_financial_exposure`**, whose catalogue entry names exactly
 * this figure: *"Modelled statutory tax liability, potential penalty exposure and the legal cost
 * forecast. None of these is a posted amount."* §4's Control Tower already withholds its estimated
 * liability behind it, and the same figure must not be readable at a second address for less.
 *
 * ## A withheld figure is still named
 *
 * Every figure is returned whatever this allows; the ones a reader may not see carry
 * `not_permitted` and say so. A figure that vanishes from a payload reads as a figure that is
 * nought, which is the mistake §4 forbids about coverage and which is no better about tax.
 *
 * ## Why there is no `everything()`
 *
 * {@see TaxPosition::for()} takes one of these and has no default. A caller that forgets gets a
 * type error rather than the whole position, for the reason `CompanyContext::$unscoped` defaults
 * to false: an unresolved disclosure must close, not open.
 */
final readonly class TaxDisclosure
{
    public function __construct(
        /** Tax Odoo posted, the base it was posted against, and the sales behind the base. */
        public bool $recorded,
        /** What an approved rule version says the tax should have been, and the gap to the record. */
        public bool $modelled,
    ) {}

    public static function visibleTo(User $user): self
    {
        // `hasPermission`, which is how this platform asks. `can()` goes through Laravel's gate and
        // this codebase registers no ability by that name, so it would answer false for everybody
        // and withhold the position from the readers entitled to it.
        return new self(
            recorded: $user->hasPermission(Permissions::FINANCE_VIEW_TAX),
            modelled: $user->hasPermission(Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE),
        );
    }

    /**
     * A figure this reader may not see, named rather than dropped.
     *
     * §4's rule about coverage applies to money too: a figure absent from a payload reads as a
     * figure that is nought, so every figure is returned and the ones that are withheld say which
     * grant would open them, by the name the grant has where it is given.
     */
    public static function withheld(string $permission): Metric
    {
        [, $name, $nameAr] = Permissions::catalogue()[$permission];

        return Metric::unavailable(
            Unavailable::NOT_PERMITTED,
            'It needs the permission “'.$name.'”.',
            ['permission' => $permission],
            'يحتاج إلى صلاحية «'.$nameAr.'».',
        );
    }

    /** Whether anything at all is readable, which decides whether the route answers 403 or a body. */
    public function allowsAnything(): bool
    {
        return $this->recorded || $this->modelled;
    }
}
