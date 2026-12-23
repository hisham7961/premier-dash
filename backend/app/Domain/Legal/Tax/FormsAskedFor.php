<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Legal\EntityJurisdictions;
use App\Domain\Legal\Obligations\EntityVerdict;
use App\Domain\Legal\Obligations\FilingCycles;
use App\Domain\Legal\Rules\FirstPeriod;
use App\Domain\Legal\Rules\RecordQuestion;
use App\Domain\Legal\Rules\RuleExpression;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\RulesInForce;
use App\Domain\Legal\Simulation\SuppositionName;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalRuleVersion;
use Carbon\CarbonImmutable;

/**
 * Which forms an entity has to file, as the approved rules of its places answer it.
 *
 * A form comes from an approved filing rule and is asked of this entity's own recorded facts. Two
 * companies in one country get two answers where their facts differ, and one whose facts are missing
 * gets "not known" with the names of what is missing. There is no list of forms here and no country:
 * a form nobody approved a rule for is a form this platform has nothing to say about.
 */
final readonly class FormsAskedFor
{
    public function __construct(private RulesInForce $rules = new RulesInForce) {}

    /**
     * @return array{
     *     forms: list<array{form: string, frequency: string, applies: string, needs: list<array<string, string>>, rule_key: string, rule_version_id: int, title: string, title_ar: string|null, place: string, place_ar: string|null}>,
     *     ambiguous: list<array{rule_key: string, title: string, title_ar: string, rule_id: int, version_ids: list<int>}>
     * }
     */
    public function of(LegalEntity $entity, CarbonImmutable $on): array
    {
        $forms = [];
        $ambiguous = [];
        $cycles = new FilingCycles($entity);

        foreach (EntityJurisdictions::idsOn($entity, $on->toDateString()) as $id) {
            $place = Jurisdiction::query()->find($id);
            $found = $this->rules->governingOn($id, $on->toDateString(), [RuleOutcome::FILING_REQUIREMENT]);
            array_push($ambiguous, ...$found['ambiguous']);

            foreach ($found['governing'] as [$rule, $version]) {
                [$verdict, $gaps] = EntityVerdict::explained($entity, $version, $on->toDateString());
                $begun = $place === null ? null : FirstPeriod::of($rule, $version)?->besideOn($verdict, $entity, $place, $on, $cycles);
                $verdict = $begun['verdict'] ?? $verdict;

                $forms[] = [
                    'form' => (string) ($version->outcome['form'] ?? ''),
                    'frequency' => (string) ($version->outcome['frequency'] ?? ''),
                    'applies' => $verdict->answer,
                    // Not only what is missing: a sum may be there and leave the rule open all the same,
                    // where a sale nobody could place would take it over the line.
                    'needs' => $verdict->isUnknown() ? self::needed($version, array_intersect_key($gaps, array_flip(RuleExpression::inputsRead($version->expression))) + ($begun['gaps'] ?? [])) : [],
                    'rule_key' => (string) $rule->key,
                    'rule_version_id' => (int) $version->id,
                    'title' => (string) $rule->title,
                    'title_ar' => $rule->title_ar,
                    'place' => (string) $place?->name,
                    'place_ar' => $place?->name_ar,
                ];
            }
        }

        return ['forms' => $forms, 'ambiguous' => $ambiguous];
    }

    /**
     * What is missing before the rule can answer, by the name its author gave it and never a value.
     *
     * @param  array<string, string>  $gaps  the reason each input could not be read
     * @return list<array{input: string, label: string, label_ar: string, reason: string, text: string, text_ar: string}>
     */
    private static function needed(LegalRuleVersion $version, array $gaps): array
    {
        return array_map(static function (array $gap) use ($version): array {
            [$label, $labelAr] = SuppositionName::called($gap['input'], $version->inputs[$gap['input']] ?? []);

            return [...$gap, 'label' => $label, 'label_ar' => $labelAr];
        }, RecordQuestion::explain($gaps));
    }
}
