<?php

declare(strict_types=1);

namespace App\Domain\Legal\Simulation;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Models\User;
use Closure;

/**
 * What one reader may see of a simulated answer.
 *
 * An answer mixes kinds of thing that are not each other's to give away. What the law says about a
 * jurisdiction is public. What this business has measured is a finance figure, and that figure under
 * a supposition is a simulation. What a plan would cost, withhold or expose it to is this platform's
 * modelling of the owner's intentions, which is the most telling of them. A figure a reader may not see is replaced in place by one that names the permission, so
 * a withheld penalty never reads as no penalty.
 *
 * What the author typed is not withheld from somebody the author shared the scenario with: it is the
 * question, and sharing the question is what sharing a scenario means.
 */
final readonly class SimulationDisclosure
{
    public function __construct(
        /** Tax, cost and penalty amounts worked out by a scenario. */
        public bool $exposure,
        /** Figures measured from this business's own books. */
        public bool $figures,
        /** Those figures as a change in sales or prices would leave them. */
        public bool $simulations,
    ) {}

    public static function visibleTo(User $reader): self
    {
        return new self(
            exposure: $reader->hasPermission(Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE),
            figures: $reader->hasPermission(Permissions::FINANCE_VIEW),
            simulations: $reader->hasPermission(Permissions::FINANCE_VIEW_SIMULATIONS),
        );
    }

    /** For code that answers no reader. A controller never uses it. */
    public static function nothingWithheld(): self
    {
        return new self(exposure: true, figures: true, simulations: true);
    }

    public function modelled(Metric $figure): Metric
    {
        return $this->exposure ? $figure : self::withheld(
            Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE,
            'This amount needs permission to view legal and tax exposure.',
            'يتطلب هذا المبلغ صلاحية الاطلاع على التعرّض القانوني والضريبي.',
        );
    }

    /**
     * A figure from the books, read only for somebody who may see it.
     *
     * Asked for rather than handed over, because whatever is read is kept with the run: a stored run
     * must not hold a figure its own runner was refused.
     *
     * @param  Closure(): Metric  $figure
     */
    public function measured(Closure $figure): Metric
    {
        return $this->figures ? $figure() : self::withheld(
            Permissions::FINANCE_VIEW,
            'This figure needs permission to view finance.',
            'يتطلب هذا الرقم صلاحية عرض المالية.',
        );
    }

    /**
     * A figure from the books as the scenario would leave it.
     *
     * The finance simulator asks for its own permission, and the same question costs the same here:
     * a figure somebody may not simulate there is not worked out for them by another door.
     *
     * @param  Closure(): Metric  $figure
     */
    public function simulated(Closure $figure): Metric
    {
        return $this->figures && ! $this->simulations
            ? self::withheld(
                Permissions::FINANCE_VIEW_SIMULATIONS,
                'Working out what this would do to the figures needs permission to view simulations.',
                'يتطلب احتساب أثر ذلك على الأرقام صلاحية عرض المحاكاة.',
            )
            : $this->measured($figure);
    }

    /**
     * An amount as text beside a figure, for a trace. Null and never a mask: the figure above it
     * already says why.
     */
    public function text(?string $amount): ?string
    {
        return $this->exposure ? $amount : null;
    }

    private static function withheld(string $permission, string $en, string $ar): Metric
    {
        return Metric::unavailable(Unavailable::NOT_PERMITTED, $en, ['permission' => $permission], $ar);
    }
}
