<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Access\MissingPermission;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Models\User;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Which halves of a tax position a reader may see.
 *
 * A tax position holds two kinds of figure and they are gated by two different grants, because
 * they are two different disclosures. An amount of tax is one whichever half it is in, so both of
 * them take `tax.view_exposure` besides, which can be held for one company and not for another.
 *
 * | Half | What it is | Grant, beside `tax.view_exposure` |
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
    /** Everything the recorded half takes. */
    public const RECORDED = [Permissions::FINANCE_VIEW_TAX, Permissions::TAX_VIEW_EXPOSURE];

    /** Everything an estimate of tax takes. */
    public const MODELLED = [Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE, Permissions::TAX_VIEW_EXPOSURE];

    public function __construct(
        /** Tax Odoo posted, the base it was posted against, and the sales behind the base. */
        public bool $recorded,
        /** What an approved rule version says the tax should have been, and the gap to the record. */
        public bool $modelled,
        /** What stands in place of the half this reader may not see, where it is known what they lack. */
        private ?Metric $insteadOfTheRecord = null,
        private ?Metric $insteadOfTheEstimate = null,
    ) {}

    public static function visibleTo(User $user): self
    {
        // `hasPermission`, which is how this platform asks. `can()` goes through Laravel's gate and
        // this codebase registers no ability by that name, so it would answer false for everybody
        // and withhold the position from the readers entitled to it.
        $recorded = $user->firstMissing(self::RECORDED);
        $modelled = $user->firstMissing(self::MODELLED);

        return new self(
            $recorded === null,
            $modelled === null,
            $recorded === null ? null : self::withheld($recorded, $user),
            $modelled === null ? null : self::withheld($modelled, $user),
        );
    }

    /**
     * The same for a page that is nothing but these figures, which is refused to whoever may see none
     * of them. The one permission both halves take is named where it is what is missing.
     */
    public static function demandedOf(User $reader): self
    {
        $may = self::visibleTo($reader);

        if (! $may->allowsAnything()) {
            throw $reader->hasPermission(Permissions::TAX_VIEW_EXPOSURE)
                ? new AccessDeniedHttpException((string) __('legal.tax_position_needs_a_figure_permission'))
                : MissingPermission::of(Permissions::TAX_VIEW_EXPOSURE, $reader);
        }

        return $may;
    }

    /**
     * Whether this reader may have one half, for whoever shows a single figure and no position.
     *
     * @param  list<string>  $half  one of the two lists above
     */
    public static function opens(User $user, array $half): bool
    {
        return $user->firstMissing($half) === null;
    }

    /** The same reader where whatever a rule works out is kept from them in any case. */
    public function withoutTheEstimate(): self
    {
        return new self($this->recorded, false, $this->insteadOfTheRecord, $this->insteadOfTheEstimate);
    }

    /** A figure of the recorded half this reader may not see, naming the permission they lack. */
    public function withheldFromTheRecord(): Metric
    {
        return $this->insteadOfTheRecord ?? self::withheld(self::RECORDED[0]);
    }

    /** The same for what a rule works out. */
    public function withheldFromTheEstimate(): Metric
    {
        return $this->insteadOfTheEstimate ?? self::withheld(self::MODELLED[0]);
    }

    /**
     * Why the recorded half is kept back, for an answer that has a place for the reason and none for
     * the figure. Null where nothing is.
     *
     * @return array{en: string, ar: string}|null
     */
    public function whyNotTheRecord(): ?array
    {
        return $this->recorded ? null : self::inBoth($this->withheldFromTheRecord());
    }

    /** @return array{en: string, ar: string}|null the same for what a rule works out */
    public function whyNotTheEstimate(): ?array
    {
        return $this->modelled ? null : self::inBoth($this->withheldFromTheEstimate());
    }

    /** @return array{en: string, ar: string} */
    private static function inBoth(Metric $withheld): array
    {
        return ['en' => (string) $withheld->detail, 'ar' => (string) $withheld->detailAr];
    }

    /**
     * A figure this reader may not see, named rather than dropped.
     *
     * §4's rule about coverage applies to money too: a figure absent from a payload reads as a
     * figure that is nought, so every figure is returned and the ones that are withheld say which
     * grant would open them, by the name the grant has where it is given.
     */
    public static function withheld(string $permission, ?User $reader = null): Metric
    {
        [$english, $arabic] = MissingPermission::said($permission, $reader);

        return Metric::unavailable(Unavailable::NOT_PERMITTED, $english, ['permission' => $permission], $arabic);
    }

    /** Whether anything at all is readable, which decides whether the route answers 403 or a body. */
    public function allowsAnything(): bool
    {
        return $this->recorded || $this->modelled;
    }
}
