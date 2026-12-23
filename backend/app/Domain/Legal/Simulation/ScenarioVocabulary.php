<?php

declare(strict_types=1);

namespace App\Domain\Legal\Simulation;

use App\Domain\Legal\ActivityNames;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Packs\FormsOfCompany;
use App\Domain\Legal\Rules\EntityAttribute;
use App\Domain\Legal\Rules\LawOfAPlace;
use App\Domain\Legal\Rules\RuleExpression;
use App\Domain\Legal\Rules\RuleOutcome;

/**
 * The codes the approved rules of a place actually use.
 *
 * A form, an activity and a customs heading are typed as codes, and a code no rule names gets an
 * honest answer that is no use to anybody: unknown. This lists the ones the rules in force compare
 * against, so that a form can offer them. A code that is not listed may still be typed.
 */
final class ScenarioVocabulary
{
    /**
     * Which inputs of a rule are answered by which field, by the rule's own name for the input, by
     * the fact it reads or by what it asks of the company itself.
     */
    private const FIELDS = [
        'entity_form' => ['names' => [SuppositionName::ENTITY_FORM], 'facts' => [], 'entity' => [EntityAttribute::LEGAL_FORM]],
        'activity_codes' => [
            'names' => [SuppositionName::ACTIVITY_CODE, SuppositionName::ACTIVITY_CODES],
            'facts' => [LegalFactKey::LICENSED_ACTIVITY, LegalFactKey::ACTUAL_ACTIVITY],
            'entity' => [],
        ],
        'classification_code' => ['names' => [SuppositionName::CLASSIFICATION_CODE], 'facts' => [], 'entity' => []],
    ];

    public function __construct(
        private readonly LawOfAPlace $rules = new LawOfAPlace,
        private readonly ActivityNames $activities = new ActivityNames,
        private readonly FormsOfCompany $forms = new FormsOfCompany,
    ) {}

    /**
     * @param  list<int>  $jurisdictionIds
     * @return array<string, list<array{code: string, label: string, label_ar: string, jurisdiction_ids: list<int>, named_by: list<string>}>>
     */
    public function for(array $jurisdictionIds, string $asOf): array
    {
        $found = array_fill_keys(array_keys(self::FIELDS), []);

        foreach ($jurisdictionIds as $place) {
            foreach ($this->rules->governingOn($place, $asOf, RuleOutcome::KINDS)['governing'] as [$rule, $version]) {
                $declared = is_array($version->inputs) ? $version->inputs : [];

                foreach (self::FIELDS as $field => $asks) {
                    $inputs = array_keys(array_filter(
                        $declared,
                        static fn (mixed $spec, string|int $name): bool => in_array($name, $asks['names'], true)
                            || (is_array($spec) && (in_array($spec['fact_key'] ?? null, $asks['facts'], true) || in_array($spec['entity_key'] ?? null, $asks['entity'], true))),
                        ARRAY_FILTER_USE_BOTH,
                    ));

                    foreach ($inputs === [] ? [] : RuleExpression::literalsFor($version->expression, $inputs) as $code) {
                        $found[$field][$code]['jurisdiction_ids'][$place] = $place;
                        $found[$field][$code]['named_by'][(string) $rule->key] = (string) $rule->key;
                    }
                }
            }
        }

        $called = $this->activities->of(array_map(strval(...), array_keys($found['activity_codes'])));

        // A form of company has rules of its own, which name it and may be the only ones that do.
        foreach ($jurisdictionIds as $place) {
            foreach ($this->forms->in($place, $asOf)['forms'] as $form) {
                $found['entity_form'][$form['code']]['jurisdiction_ids'][$place] = $place;
                $found['entity_form'][$form['code']]['named_by'][$form['rule']['rule_key']] = $form['rule']['rule_key'];
                $called[$form['code']] ??= ['en' => $form['name'], 'ar' => $form['name_ar']];
            }
        }

        return array_map(static function (array $codes) use ($called): array {
            ksort($codes);
            $rows = [];

            foreach ($codes as $code => $where) {
                $rows[] = [
                    'code' => (string) $code,
                    'label' => $called[$code]['en'] ?? (string) $code,
                    'label_ar' => $called[$code]['ar'] ?? (string) $code,
                    'jurisdiction_ids' => array_values($where['jurisdiction_ids']),
                    'named_by' => array_values($where['named_by']),
                ];
            }

            return $rows;
        }, $found);
    }
}
