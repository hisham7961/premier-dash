<?php

declare(strict_types=1);

namespace App\Domain\Legal\Simulation;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Books\AccountsClosed;
use App\Domain\Legal\Tax\TaxDisclosure;
use App\Models\LegalEntity;
use App\Models\User;
use Closure;

/**
 * What one reader may see of a simulated answer.
 *
 * An answer mixes kinds of thing that are not each other's to give away. What the law says about a
 * jurisdiction is public. What this business has measured is a finance figure, and that figure under
 * a supposition is a simulation. What a plan would cost or expose it to is this platform's modelling
 * of the owner's intentions, which is the most telling of them, and what it would come to in tax
 * takes the permission to see amounts of tax besides. A figure a reader may not see is replaced in
 * place by one that names the permission, so a withheld penalty never reads as no penalty.
 *
 * What the author typed is not withheld from somebody the author shared the scenario with: it is the
 * question, and sharing the question is what sharing a scenario means.
 */
final readonly class SimulationDisclosure
{
    public function __construct(
        /** Cost and penalty amounts worked out by a scenario. */
        public bool $exposure,
        /** Figures measured from this business's own books. */
        public bool $figures,
        /** Those figures as a change in sales or prices would leave them. */
        public bool $simulations,
        /** What a scenario would come to in tax, which is an estimate of tax like any other. */
        public bool $tax,
        /** What stands in place of one for a reader who may not see it, naming what they lack. */
        private ?Metric $insteadOfTax = null,
        private ?User $reader = null,
    ) {}

    public static function visibleTo(User $reader): self
    {
        $lacks = $reader->firstMissing(TaxDisclosure::MODELLED);

        return new self(
            exposure: $reader->hasPermission(Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE),
            figures: $reader->hasPermission(Permissions::FINANCE_VIEW),
            simulations: $reader->hasPermission(Permissions::FINANCE_VIEW_SIMULATIONS),
            tax: $lacks === null,
            insteadOfTax: $lacks === null ? null : TaxDisclosure::withheld($lacks, $reader),
            reader: $reader,
        );
    }

    /** For code that answers no reader. A controller never uses it. */
    public static function nothingWithheld(): self
    {
        return new self(exposure: true, figures: true, simulations: true, tax: true);
    }

    public function modelled(Metric $figure): Metric
    {
        return $this->exposure ? $figure : self::withheld(
            Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE,
            'This amount needs permission to view legal and tax exposure.',
            'يتطلب هذا المبلغ صلاحية الاطلاع على التعرّض القانوني والضريبي.',
        );
    }

    /** An amount of tax, or of anything else charged by law on what the scenario does. */
    public function tax(Metric $figure): Metric
    {
        return $this->tax ? $figure : $this->insteadOfTax ?? TaxDisclosure::withheld(TaxDisclosure::MODELLED[0]);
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
     * What one entity turned over, read out of its books: closed as well where they are kept here and an
     * account in it was closed to this reader.
     *
     * @param  Closure(): Metric  $figure
     */
    public function soldBy(LegalEntity $entity, string $until, Closure $figure): Metric
    {
        return $this->measured(fn (): Metric => ($this->reader === null ? null : AccountsClosed::whyNotTheTurnoverTo($this->reader, $entity, null, $until)) ?? $figure());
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
     * An amount of tax or its base as text beside the figure, for a trace. Null and never a mask: the
     * figure above it already says why.
     */
    public function text(?string $amount): ?string
    {
        return $this->tax ? $amount : null;
    }

    private static function withheld(string $permission, string $en, string $ar): Metric
    {
        return Metric::missing(Unavailable::NOT_PERMITTED, $en, $ar, ['permission' => $permission]);
    }
}
