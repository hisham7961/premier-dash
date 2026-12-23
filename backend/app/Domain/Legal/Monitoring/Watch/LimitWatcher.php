<?php

declare(strict_types=1);

namespace App\Domain\Legal\Monitoring\Watch;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Legal\Derived\ThresholdPosition;
use App\Domain\Legal\EntityBooks;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * How near this entity is to a limit an approved rule states.
 *
 * That a business is over a limit is the same disclosure as its turnover, in one bit, so being told
 * costs what reading the figure does: the permission, and every company it adds up.
 */
final class LimitWatcher implements Watcher
{
    public const PASSED = 'a_limit_was_passed';

    public const NEAR = 'a_limit_is_near';

    public const UNDECIDED = 'a_limit_could_not_be_compared';

    public const CONTESTED = 'two_versions_of_a_limit_claim_today';

    public function __construct(private readonly ThresholdPosition $limits) {}

    public function subject(): string
    {
        return MonitoringSubjects::TAX_THRESHOLDS;
    }

    public function look(Look $at): Sightings
    {
        $seen = new Sightings;
        $position = $this->limits->for($at->entity, CarbonImmutable::parse($at->today));
        $passed = [];
        $near = [];

        foreach ($position['thresholds'] as $limit) {
            if ($limit['crossed'] === null) {
                $seen->couldNotLook(self::UNDECIDED);
            }

            // What is certain can be near a limit while nobody knows whether the rest passed it.
            match (true) {
                $limit['crossed'] === true => $passed[] = (int) $limit['rule_version_id'],
                ($limit['crossed'] === false || $limit['at_least']) && self::isNear($limit) => $near[] = (int) $limit['rule_version_id'],
                default => null,
            };
        }

        if ($position['rules_ambiguous'] !== []) {
            $seen->couldNotLook(self::CONTESTED);
        }

        foreach ([self::PASSED => $passed, self::NEAR => $near] as $code => $versions) {
            $seen->saw(new Sighting(
                $code,
                Sighting::records('legal_rule_version', $versions),
                needs: [Permissions::FINANCE_VIEW],
                link: '/legal/thresholds',
                needsCompanies: EntityBooks::verifiedCompanies($at->entity),
            ));
        }

        return $seen;
    }

    /** @param  array<string, mixed>  $limit */
    private static function isNear(array $limit): bool
    {
        $figure = $limit['figure'];

        if (! $figure instanceof Metric || $limit['amount'] === null) {
            return false;
        }

        // Below the limit even with what nobody can place, which is then what it has to be near with.
        $stands = $limit['crossed'] === false ? $limit['up_to'] ?? $figure->decimal() : $figure->decimal();

        return BigDecimal::of($stands)->multipliedBy(100)->isGreaterThanOrEqualTo(
            BigDecimal::of((string) $limit['amount'])->multipliedBy((int) config('premier.legal.monitoring.near_a_limit_percent', 80)),
        );
    }
}
