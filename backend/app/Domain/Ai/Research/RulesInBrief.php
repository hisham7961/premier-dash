<?php

declare(strict_types=1);

namespace App\Domain\Ai\Research;

use App\Domain\Legal\Derived\DerivedFigure;
use App\Domain\Legal\Rules\RuleExpression;
use App\Domain\Legal\Rules\RuleGrammar;
use App\Domain\Legal\Rules\RuleInputs;

/**
 * What a rule may be made of, short enough to be sent with every part of a text.
 *
 * Put together from the lists the page for writing a rule offers, so a model is offered what a person
 * is and nothing that would then be refused.
 */
final class RulesInBrief
{
    public static function said(): string
    {
        $offered = RuleGrammar::offered();
        $codes = static fn (array $list): string => implode(' | ', array_column($list, 'code'));

        return implode("\n", [
            'KINDS, and the fields of "outcome" for each. A field with * has to be there. Leave out every other field the passage does not state.',
            ...array_map(self::kind(...), $offered['kinds']),
            '',
            'VALUES',
            'decimal: an exact figure written as a string, such as "5" or "12.5". Never a bare number with a point.',
            'unit: '.implode(' | ', RuleInputs::UNITS).' | currency:XXX, where XXX is the three letters of the currency.',
            'text: at most 120 letters, in English. rule_key: the key of another rule of the same subject. date: a day written YYYY-MM-DD.',
            'A limit has a "conversion_basis" only where the passage says at which exchange rate an amount in another currency is compared with it, and a "conversion_day" only where it names the day.',
            'A limit on the number of sales has the unit "count" and measures one of the numbers of sales. What was sold to a state or a country is measured in the one whose law it is.',
            ...array_map(static fn (string $name, array $list): string => $name.': '.$codes($list), array_keys($offered['lists']), $offered['lists']),
            'answers of a cross_border_treatment: '.self::perCode($offered['answers']),
            'requirements of a product_requirement: '.self::perCode($offered['demands']),
            '',
            'EXPRESSION, which says when the rule holds. One object with one of these keys:',
            '{"always": true} where it holds for everybody in the place, and then "inputs" is {}.',
            '{"all": [..]}, {"any": [..]}, {"not": {..}}',
            '{"compare": {"input": NAME, "op": OP, "value": V}} where OP is '.implode(' ', RuleExpression::COMPARISONS),
            '{"in": {"input": NAME, "values": [..]}}',
            '{"known": {"input": NAME}} where the text speaks of something not being on record.',
            '',
            'INPUTS, an object that holds every NAME the expression uses and no other. A NAME is small letters, digits and underscores. Each is one of:',
            '{"type": T, "source": "fact", "fact_key": K}, what is on record about the company. A decimal also has a "unit". K with its T: '.self::typed($offered['records'][RuleInputs::FROM_FACT]),
            '{"type": "decimal", "source": "derived", "derived_key": K, "unit": U, "period": P}, what its books add up to over a window. P is '.implode(' | ', DerivedFigure::WINDOWS).'. K: '.self::figures($offered['records'][RuleInputs::FROM_DERIVED]),
            'STATE: '.($offered['states'] === [] ? 'none is on record, so no figure of one state can be asked for' : implode(' | ', array_column($offered['states'], 'code'))),
            '{"type": T, "source": "sale", "sale_key": K}, about one sale. K with its T: '.self::typed($offered['records'][RuleInputs::FROM_SALE]),
            '{"type": T, "source": "record", "record_key": K}, about one record. One rule asks about one sort of record. K with its T: '.self::typed($offered['records'][RuleInputs::FROM_RECORD]),
            '{"type": T, "source": "supplied"}, for something none of the others holds. T is '.implode(' | ', RuleInputs::TYPES).'.',
        ]);
    }

    /** @param  array<string, mixed>  $kind */
    private static function kind(array $kind): string
    {
        $fields = array_map(static fn (array $field): string => $field['field'].($field['required'] ? '*' : '').' '.$field['type']
            .($field['in_both_languages'] ? ' (and '.$field['field'].'_ar in Arabic)' : ''), $kind['fields']);

        return '- '.$kind['code'].' ('.$kind['en'].'): '.($fields === [] ? 'none, "outcome" is {}' : implode('; ', $fields));
    }

    /** @param  list<array<string, mixed>>  $records */
    private static function typed(array $records): string
    {
        return implode('; ', array_map(static function (array $one): string {
            $types = is_array($one['types'] ?? null) ? implode('/', array_column($one['types'], 'code')) : (string) $one['type'];
            $values = array_column($one['values'] ?? [], 'code');

            return $one['code'].' '.$types.(($one['unit'] ?? null) === null ? '' : ' in '.$one['unit']).($values === [] ? '' : ' ('.implode('|', $values).')');
        }, $records));
    }

    /** @param  list<array<string, mixed>>  $figures */
    private static function figures(array $figures): string
    {
        return implode('; ', array_map(static fn (array $one): string => $one['code']
            .($one['unit'] === null ? '' : ' (unit '.$one['unit'].($one['over'] ? '' : ', no period').')')
            .($one['country'] ? ' (with "country": the two letters of the country)' : '')
            .($one['state'] ? ' (with "state": a STATE)' : ''), $figures));
    }

    /** @param  array<string, list<array{code: string}>>  $lists */
    private static function perCode(array $lists): string
    {
        return implode('; ', array_map(static fn (string $of, array $list): string => $of.' ('.implode('|', array_column($list, 'code')).')', array_keys($lists), $lists));
    }
}
