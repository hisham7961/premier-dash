<?php

declare(strict_types=1);

namespace App\Domain\Legal\Monitoring\Watch;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Legal\Books\AccountsClosed;
use App\Domain\Legal\Derived\LimitPlaces;
use App\Domain\Legal\Derived\ThresholdPosition;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Obligations\LimitDuties;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * How near this entity is to a limit an approved rule states.
 *
 * That a business is over a limit is the same disclosure as its turnover, in one bit, so being told
 * costs what reading the figure does: the permission, and every company it adds up. The day it was passed
 * and the last day to register go with it, and the figure never does.
 */
final class LimitWatcher implements Watcher
{
    public const PASSED = 'a_limit_was_passed';

    public const NEAR = 'a_limit_is_near';

    public const UNDECIDED = 'a_limit_could_not_be_compared';

    public const CONTESTED = 'two_versions_of_a_limit_claim_today';

    public const ELSEWHERE = 'a_limit_elsewhere_may_be_missing';

    public function __construct(private readonly ThresholdPosition $limits) {}

    public function subject(): string
    {
        return MonitoringSubjects::TAX_THRESHOLDS;
    }

    public function look(Look $at): Sightings
    {
        $seen = new Sightings;
        $position = $this->limits->for($at->entity, CarbonImmutable::parse($at->today), sinceWhen: true);
        $duties = LimitDuties::of($at->entity, array_column($position['thresholds'], 'rule_id'), $at->today);
        $passed = [];
        $near = [];

        foreach ($position['thresholds'] as $limit) {
            if ($limit['crossed'] === null) {
                $seen->couldNotLook(self::UNDECIDED);
            }

            // Passed before and left again, with nothing on record that answered it.
            $asks = $limit['passed']['asks'] ?? null;
            $about = Sighting::records('legal_rule_version', [$limit['rule_version_id']])[0];

            // What is certain can be near a limit while nobody knows whether the rest passed it.
            match (true) {
                $limit['crossed'] === true || $asks !== null => $passed[] = $about + [
                    // A place it only has a branch or customers in, which whoever is told has to be told of.
                    'is_elsewhere' => $limit['known_from']['code'] !== LimitPlaces::HOME,
                    'passed_on' => $asks['on'] ?? $limit['passed']['on'] ?? null,
                    'is_exact' => $asks['is_exact'] ?? $limit['passed']['is_exact'] ?? false,
                    'register_by' => ($duties[$limit['rule_id']] ?? null)?->due_on?->toDateString(),
                ],
                ($limit['crossed'] === false || $limit['at_least']) && self::isNear($limit) => $near[] = $about,
                default => null,
            };
        }

        if ($position['rules_ambiguous'] !== []) {
            $seen->couldNotLook(self::CONTESTED);
        }

        if ($position['may_miss'] !== null) {
            $seen->couldNotLook(self::ELSEWHERE);
        }

        foreach ([self::PASSED => $passed, self::NEAR => $near] as $code => $about) {
            $seen->saw(new Sighting(
                $code,
                $about,
                // That a limit is near says what was turned over, and an account somebody closed may be in it.
                needs: EntityBooks::verifiedCompanies($at->entity) === [] && AccountsClosed::areUsed($at->entity, null, $at->to, ['income'])
                    ? [Permissions::FINANCE_VIEW, Permissions::BOOKS_VIEW_SENSITIVE] : [Permissions::FINANCE_VIEW],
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
