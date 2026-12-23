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
        return self::explained($entity, $version, $on)[0];
    }

    /**
     * The same answer, with why each input the record could not supply was not there.
     *
     * @return array{0: RuleVerdict, 1: array<string, string>} the reasons are keyed by input
     */
    public static function explained(LegalEntity $entity, LegalRuleVersion $version, string $on): array
    {
        [$evidence, $gaps] = FactEvidence::gather(
            $entity,
            is_array($version->inputs) ? $version->inputs : [],
            CarbonImmutable::parse($on),
            place: $version,
        );

        try {
            return [$version->evaluate($evidence), $gaps];
        } catch (Throwable) {
            return [RuleVerdict::couldNotBeEvaluated(), $gaps];
        }
    }
}
