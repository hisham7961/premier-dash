<?php

declare(strict_types=1);

namespace App\Domain\Legal\Obligations;

use App\Domain\Legal\Industries\ConfirmedActivities;
use App\Domain\Legal\Rules\RuleReach;
use App\Models\LegalObligation;
use App\Models\LegalObligationContribution;
use App\Models\LegalRuleVersion;
use Illuminate\Database\Eloquent\Builder;

/**
 * Which duties belong to an activity.
 *
 * A rule can name several, and keeps one line about each duty, which carries the first of them that
 * the company does. So a duty is found under every activity of the company that one of its rules
 * names, and stays one duty.
 */
final class DutiesOfAnActivity
{
    /**
     * @param  Builder<LegalObligation>  $duties
     * @return Builder<LegalObligation>
     */
    public static function narrow(Builder $duties, string $activity): Builder
    {
        $doing = array_keys(array_filter(ConfirmedActivities::of(), static fn (array $held): bool => in_array($activity, $held, true)));
        $naming = $doing === [] ? [] : array_keys(array_filter(
            self::namedBy(LegalRuleVersion::query()->whereIn(
                'id', LegalObligationContribution::query()->whereIn('legal_entity_id', $doing)->select('legal_rule_version_id'),
            )),
            static fn (array $named): bool => in_array($activity, $named, true),
        ));

        return $duties->whereHas('contributions', static fn (Builder $lines): Builder => $lines->where(
            static fn (Builder $either): Builder => $either->where('activity_code', $activity)->orWhere(
                static fn (Builder $beside): Builder => $beside->whereIn('legal_entity_id', $doing)->whereIn('legal_rule_version_id', $naming),
            ),
        ));
    }

    /**
     * @param  Builder<LegalRuleVersion>  $versions
     * @return array<int, list<string>> the activities each version asks for, by its number
     */
    public static function namedBy(Builder $versions): array
    {
        return $versions->get(['id', 'expression', 'inputs'])
            ->mapWithKeys(static fn (LegalRuleVersion $version): array => [(int) $version->id => RuleReach::activities($version)])
            ->all();
    }
}
