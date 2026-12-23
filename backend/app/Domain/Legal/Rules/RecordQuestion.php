<?php

declare(strict_types=1);

namespace App\Domain\Legal\Rules;

use App\Domain\Legal\Obligations\FactEvidence;
use App\Models\LegalEntity;
use App\Models\LegalRuleVersion;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * One approved rule version, asked about one recorded row.
 *
 * The place the two halves of the evidence meet: the row answers the `record` inputs and the entity
 * that keeps it answers everything else. One class, so that a product's file, a shipment, a presence
 * and a payment are all asked the same way and an unanswered field reads `unknown` for each of them.
 */
final class RecordQuestion
{
    /**
     * The verdict, the values it was reached on and why each missing one is missing.
     *
     * `$held` is what a stored determination keeps so that the same question can be asked again and
     * give the same answer. A protected value is left out of it and named in `$protected` instead.
     *
     * @param  array<string, mixed>  $values  keyed by {@see RecordAttribute}
     * @return array{verdict: RuleVerdict, held: array<string, mixed>, protected: list<string>, gaps: array<string, string>}
     */
    public static function ask(
        LegalRuleVersion $version,
        array $values,
        ?LegalEntity $entity,
        CarbonImmutable $asOf,
    ): array {
        $declared = is_array($version->inputs) ? $version->inputs : [];

        return self::answer($version, $declared, ...self::gather($declared, $values, $entity, $asOf, $version));
    }

    /**
     * Everything the rule is given, protected values among it, and why each missing one is missing.
     *
     * For a caller that seals what was read. Whatever is served or kept readable takes `held` from
     * {@see self::ask()} instead.
     *
     * @param  array<string, mixed>  $declared  the version's own inputs
     * @param  array<string, mixed>  $values  keyed by {@see RecordAttribute}
     * @param  LegalRuleVersion|null  $asking  whose place the facts of the entity are read for
     * @return array{0: array<string, mixed>, 1: array<string, string>}
     */
    public static function gather(array $declared, array $values, ?LegalEntity $entity, CarbonImmutable $asOf, ?LegalRuleVersion $asking = null): array
    {
        [$evidence, $gaps] = RecordEvidence::gather($declared, $values);

        if ($entity instanceof LegalEntity) {
            $ofTheEntity = array_filter(
                $declared,
                static fn ($input): bool => is_array($input) && ($input['source'] ?? null) !== RuleInputs::FROM_RECORD,
            );

            [$known, $unknown] = FactEvidence::gather($entity, $ofTheEntity, $asOf, place: $asking);

            $evidence += $known;
            $gaps += $unknown;
        }

        return [$evidence, $gaps];
    }

    /**
     * Ask again from the values a determination kept.
     *
     * @param  array<string, mixed>  $evidence
     */
    public static function askAgain(LegalRuleVersion $version, array $evidence): RuleVerdict
    {
        $declared = is_array($version->inputs) ? $version->inputs : [];

        return self::answer($version, $declared, $evidence, [])['verdict'];
    }

    /**
     * @param  array<string, mixed>  $declared
     * @param  array<string, mixed>  $evidence
     * @param  array<string, string>  $gaps
     * @return array{verdict: RuleVerdict, held: array<string, mixed>, protected: list<string>, gaps: array<string, string>}
     */
    private static function answer(LegalRuleVersion $version, array $declared, array $evidence, array $gaps): array
    {
        try {
            $verdict = $version->evaluate($evidence);
        } catch (InvalidArgumentException) {
            // A stored rule that will not run is a finding about the rule. The record is still
            // there and still unanswered, which is what `unknown` says.
            $verdict = RuleVerdict::couldNotBeEvaluated();
        }

        $held = [];
        $protected = [];

        foreach ($evidence as $name => $value) {
            if (ProtectedEvidence::isProtected(is_array($declared[$name] ?? null) ? $declared[$name] : [])) {
                $protected[] = $name;

                continue;
            }

            $held[$name] = $value;
        }

        $gaps = FactEvidence::outstanding($verdict, $gaps, $evidence);

        ksort($held);
        ksort($gaps);

        return ['verdict' => $verdict, 'held' => $held, 'protected' => $protected, 'gaps' => $gaps];
    }

    /**
     * What could not be read, one sentence each in both languages.
     *
     * @param  array<string, string>  $gaps  input name => reason
     * @return list<array{input: string, reason: string, text: string, text_ar: string}>
     */
    public static function explain(array $gaps): array
    {
        $rows = [];

        foreach ($gaps as $input => $reason) {
            $rows[] = [
                'input' => (string) $input,
                'reason' => $reason,
                'text' => (string) __('legal.rule_gap_'.$reason, [], 'en'),
                'text_ar' => (string) __('legal.rule_gap_'.$reason, [], 'ar'),
            ];
        }

        return $rows;
    }
}
