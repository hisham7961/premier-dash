<?php

declare(strict_types=1);

namespace App\Domain\Ai\Research;

use App\Domain\Legal\Derived\DerivedFigure;
use App\Domain\Legal\Derived\PartOfTrade;
use App\Domain\Legal\Rules\EntityAttribute;
use App\Domain\Legal\Rules\RuleExpression;
use App\Domain\Legal\Rules\RuleGrammar;
use App\Domain\Legal\Rules\RuleInputs;
use App\Domain\Legal\Rules\ShareOf;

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
        // An answer of these two is a field to write and not one word.
        $shares = array_intersect_key($offered['lists'], ['rate_share' => true, 'penalty_share' => true]);
        $lists = array_diff_key($offered['lists'], $shares);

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
            'A return with "first_period_after_registration" true names its "tax".',
            'A profit_division by "shares" has a whole number for each thing the passage counts, the same for two that count alike, and a "divided_when". The other two ways have none of these. "for_its_parts" is true only where a country says how its states divide a profit for their own taxes.',
            'A double_tax_relief by "exemption" has a "left_out_percent", and only that way has "losses_too". One by "credit" has a "credit_limit", and with "share_of_the_tax" both an "income_counted" and a "limited_for". "over_a_treaty" is true only where the passage says it also holds where a treaty says otherwise.',
            ...array_map(static fn (string $name, array $list): string => $name.': '.$codes($list), array_keys($lists), $lists),
            'rate_share, what a rate is taken on. Write the field as it stands here for what the passage names, and leave it out where the passage does not say: '.self::shares($shares['rate_share']),
            'FROM and TO are the ends of the part of the profit as plain figures, and TO is left empty for everything above FROM, such as "taxable_profit:FROM-:XXX".',
            'A percentage of anything else is no rate, and would be read as the rate of the tax itself. Leave that rule out.',
            'penalty_share, the same for a penalty: '.self::shares($shares['penalty_share']),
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
            self::parts($offered),
            'STATE: '.($offered['states'] === [] ? 'none is on record, so no figure of one state can be asked for' : implode(' | ', array_column($offered['states'], 'code'))),
            '{"type": T, "source": "entity", "entity_key": K}, about the company itself. K with its T: '.self::typed($offered['records'][RuleInputs::FROM_ENTITY]),
            self::theCompany($offered),
            '{"type": T, "source": "sale", "sale_key": K}, about one sale. K with its T: '.self::typed($offered['records'][RuleInputs::FROM_SALE]),
            '{"type": T, "source": "record", "record_key": K}, about one record. One rule asks about one sort of record. K with its T: '.self::typed($offered['records'][RuleInputs::FROM_RECORD]),
            '{"type": T, "source": "supplied"}, for something none of the others holds. T is '.implode(' | ', RuleInputs::TYPES).'.',
        ]);
    }

    /** @param  array<string, mixed>  $kind */
    private static function kind(array $kind): string
    {
        $fields = array_map(static fn (array $field): string => isset($field['writes'])
            ? implode(' or ', $field['writes']).' '.$field['list']
            : $field['field'].($field['required'] ? '*' : '').' '.$field['type'].($field['in_both_languages'] ? ' (and '.$field['field'].'_ar in Arabic)' : ''), $kind['fields']);

        return '- '.$kind['code'].' ('.$kind['en'].'): '.($fields === [] ? 'none, "outcome" is {}' : implode('; ', $fields));
    }

    /**
     * Each thing a percentage can be a share of, as the field to write, with the taxes it goes with.
     *
     * @param  list<array<string, mixed>>  $list
     */
    private static function shares(array $list): string
    {
        $places = ['{from}' => 'FROM', '{to}' => 'TO', '{currency}' => 'XXX', '{words}' => 'the words of the text, at most 120 letters'];

        return implode(' | ', array_map(static fn (array $one): string => strtr((string) json_encode($one['sets'], JSON_UNESCAPED_UNICODE), $places).' '.$one['en']
            .($one['taxes'] === null ? '' : ' ('.implode(', ', $one['taxes']).')')
            .($one['in'] === ShareOf::MONEY ? ' (for an amount of money, not for a percentage)' : ''), $list));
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

    /** @param  array<string, mixed>  $offered */
    private static function parts(array $offered): string
    {
        $of = [];

        foreach ($offered['records'][RuleInputs::FROM_DERIVED] as $figure) {
            $of[implode(' | ', $figure['parts'])][] = $figure['code'];
        }

        unset($of['']);

        return 'Where the text speaks of a part of them only, these also have "of": '
            .implode('; ', array_map(static fn (string $parts, array $keys): string => implode(', ', $keys).' with '.$parts, array_keys($of), $of))
            .'. Beside "of": "'.PartOfTrade::CATEGORY.'" stands "category": the category of products as the business files them.';
    }

    /**
     * What an input about the company itself says besides its key, and the forms of company it can be
     * compared with.
     *
     * @param  array<string, mixed>  $offered
     */
    private static function theCompany(array $offered): string
    {
        $asked = $offered['records'][RuleInputs::FROM_ENTITY];
        $that = static fn (string $what): string => implode(', ', array_column(array_filter($asked, static fn (array $one): bool => $one[$what]), 'code'));
        $forms = [];

        foreach ($offered['forms'] as $form) {
            $forms[$form['country']][] = $form['code'].' ('.$form['en'].')';
        }

        return implode("\n", [
            'These also have "where": W: '.$that('somewhere').'. W is '.EntityAttribute::HERE.', the place this law is of | '
                .EntityAttribute::IN_A_COUNTRY.', with "country": the two letters of the country | '.EntityAttribute::IN_A_STATE.', with "state": a STATE | '
                .EntityAttribute::ABROAD.', outside the country it was formed in | '.EntityAttribute::ANYWHERE.'.',
            'These also have "registration": R: '.$that('registration').'. R is '.implode(' | ', array_column($offered['registrations'], 'code')).'.',
            'A legal_form is compared with the code of a form of company that a rule of kind entity_form describes for the same country. '
                .($forms === [] ? 'None is on file yet, so describe the form in a rule of that kind first.' : 'On file: '.self::perCodeOf($forms).'.'),
        ]);
    }

    /** @param  array<string, list<string>>  $lists */
    private static function perCodeOf(array $lists): string
    {
        return implode('; ', array_map(static fn (string $of, array $list): string => $of.' '.implode(', ', $list), array_keys($lists), $lists));
    }

    /** @param  array<string, list<array{code: string}>>  $lists */
    private static function perCode(array $lists): string
    {
        return implode('; ', array_map(static fn (string $of, array $list): string => $of.' ('.implode('|', array_column($list, 'code')).')', array_keys($lists), $lists));
    }
}
