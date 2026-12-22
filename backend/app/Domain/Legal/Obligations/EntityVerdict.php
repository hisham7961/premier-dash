<?php

declare(strict_types=1);

namespace App\Domain\Legal\Obligations;

use App\Domain\Legal\Rules\RuleVerdict;
use App\Models\LegalEntity;
use App\Models\LegalRuleVersion;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * What a rule says about one entity, by what was on record on one date.
 *
 * A stored rule that cannot be run is unknown and never a no. A no would drop it without a word, and
 * whatever was left would look settled.
 */
final class EntityVerdict
{
    public static function of(LegalEntity $entity, LegalRuleVersion $version, string $on): RuleVerdict
    {
        [$evidence] = FactEvidence::gather(
            $entity,
            is_array($version->inputs) ? $version->inputs : [],
            CarbonImmutable::parse($on),
        );

        try {
            return $version->evaluate($evidence);
        } catch (Throwable) {
            return RuleVerdict::couldNotBeEvaluated();
        }
    }
}
