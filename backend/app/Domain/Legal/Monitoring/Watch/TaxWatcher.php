<?php

declare(strict_types=1);

namespace App\Domain\Legal\Monitoring\Watch;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Tax\TaxDisclosure;
use App\Domain\Legal\Tax\TaxPosition;
use Brick\Math\BigDecimal;

/** The tax of the quarter that ended: whether it can be worked out, and whether the books agree. */
final class TaxWatcher implements Watcher
{
    public const DIFFERS = 'tax_in_the_books_is_not_what_the_rules_give';

    public const NOT_WORKED_OUT = 'tax_could_not_be_worked_out';

    public const CONTESTED = 'two_versions_of_a_rate_claim_the_period';

    public function __construct(private readonly TaxPosition $tax) {}

    public function subject(): string
    {
        return MonitoringSubjects::TAX;
    }

    public function look(Look $at): Sightings
    {
        // Read whole: nobody is being shown anything yet, and what is found names what it costs.
        $position = $this->tax->for($at->entity, $at->from, $at->to, new TaxDisclosure(recorded: true, modelled: true));
        $estimate = $position['figures']['tax_estimated'];
        $difference = $position['figures']['estimate_difference'];
        $entity = Sighting::records('legal_entity', [$at->entityId()]);
        $needs = [Permissions::FINANCE_VIEW_TAX, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE];

        $found = match (true) {
            $position['basis']['rules_ambiguous'] !== [] => self::CONTESTED,
            ! $estimate->isAvailable() || ! $difference->isAvailable() => self::NOT_WORKED_OUT,
            ! self::isNought($difference) => self::DIFFERS,
            default => null,
        };

        return $found === null ? new Sightings : (new Sightings)->saw(new Sighting(
            $found,
            $entity,
            needs: $needs,
            link: '/legal/tax-position',
            lasts: false,
            needsCompanies: EntityBooks::verifiedCompanies($at->entity),
        ));
    }

    private static function isNought(Metric $figure): bool
    {
        return BigDecimal::of($figure->decimal())->isZero();
    }
}
