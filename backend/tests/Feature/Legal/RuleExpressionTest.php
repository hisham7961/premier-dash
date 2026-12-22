<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Legal\Rules\RuleExpression;
use App\Domain\Legal\Rules\RuleInputs;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The closed grammar a rule is written in.
 *
 * §6 forbids "arbitrary code, SQL, eval or model-generated executable scripts", which only means
 * anything if the validator actually refuses everything outside the grammar. So most of what is below
 * is refusals, and each one names the thing it is keeping out.
 */
final class RuleExpressionTest extends TestCase
{
    /** @return array<string, array{type: string, source: string, unit?: string, values?: list<string>}> */
    private function inputs(): array
    {
        return [
            'turnover_12m' => [
                'type' => RuleInputs::DECIMAL,
                'source' => RuleInputs::FROM_DERIVED,
                'unit' => 'currency:AED',
            ],
            'employees' => ['type' => RuleInputs::INTEGER, 'source' => RuleInputs::FROM_SUPPLIED],
            'registered_on' => ['type' => RuleInputs::DATE, 'source' => RuleInputs::FROM_SUPPLIED],
            'activity' => ['type' => RuleInputs::STRING, 'source' => RuleInputs::FROM_SUPPLIED],
            'market' => ['type' => RuleInputs::COUNTRY_CODE, 'source' => RuleInputs::FROM_SUPPLIED],
            'resident' => ['type' => RuleInputs::BOOLEAN, 'source' => RuleInputs::FROM_SUPPLIED],
            'activities' => [
                'type' => RuleInputs::STRING,
                'source' => RuleInputs::FROM_SUPPLIED,
                'reads' => RuleInputs::READS_SET,
            ],
            'holdings' => [
                'type' => RuleInputs::STRING,
                'source' => RuleInputs::FROM_SUPPLIED,
                'reads' => RuleInputs::READS_ORDERED_SET,
                'order_unit' => 'percent',
            ],
        ];
    }

    #[Test]
    public function a_real_shaped_rule_validates(): void
    {
        self::assertSame([], RuleExpression::problemsWith([
            'all' => [
                ['compare' => ['input' => 'turnover_12m', 'op' => '>=', 'value' => '375000']],
                ['not' => ['in' => ['input' => 'activity', 'values' => ['exempt_financial', 'bare_land']]]],
                ['any' => [
                    ['compare' => ['input' => 'resident', 'op' => '=', 'value' => true]],
                    ['compare' => ['input' => 'market', 'op' => '=', 'value' => 'AE']],
                ]],
            ],
        ], $this->inputs()));
    }

    #[Test]
    public function every_operator_validates_on_its_own(): void
    {
        // Keyed in the order `OPERATORS` declares, so that adding an operator without a case here
        // fails rather than passing quietly on the ones that already existed.
        $each = [
            'all' => ['all' => [['always' => true]]],
            'any' => ['any' => [['always' => true]]],
            'not' => ['not' => ['always' => true]],
            'always' => ['always' => true],
            'compare' => ['compare' => ['input' => 'employees', 'op' => '>', 'value' => 10]],
            'in' => ['in' => ['input' => 'market', 'values' => ['AE', 'SA']]],
            'known' => ['known' => ['input' => 'turnover_12m']],
            'any_in' => ['any_in' => ['input' => 'activities', 'values' => ['logistics', 'retail']]],
            'all_in' => ['all_in' => ['input' => 'activities', 'values' => ['logistics', 'retail']]],
            'any_ranked_in' => ['any_ranked_in' => [
                'input' => 'holdings', 'from' => 'highest', 'take' => 3, 'values' => ['alpha'],
            ]],
            'all_ranked_in' => ['all_ranked_in' => [
                'input' => 'holdings', 'from' => 'lowest', 'take' => 1, 'values' => ['alpha'],
            ]],
        ];

        self::assertSame(
            RuleExpression::OPERATORS,
            array_keys($each),
            'the operator list and the cases below have drifted apart',
        );

        foreach ($each as $name => $node) {
            self::assertSame([], RuleExpression::problemsWith($node, $this->inputs()), $name);
        }
    }

    /** @return iterable<string, array{mixed, string}> */
    public static function malformedNodes(): iterable
    {
        yield 'not an array' => ['turnover > 10', 'not_a_node:expression'];
        yield 'an empty array' => [[], 'not_a_node:expression'];
        yield 'null' => [null, 'not_a_node:expression'];
        yield 'two operators at once' => [
            ['always' => true, 'not' => ['always' => true]],
            'not_one_operator:expression',
        ];
        yield 'a positional node' => [['always'], 'not_one_operator:expression'];
        yield 'an operator nobody declared' => [['eval' => '1 == 1'], 'unknown_operator:eval'];
        yield 'sql wearing an operator name' => [
            ['select' => 'select 1 from users'],
            'unknown_operator:select',
        ];
        yield 'always false' => [['always' => false], 'always_is_only_true:expression'];
        yield 'always with a payload' => [['always' => ['x']], 'always_is_only_true:expression'];
        yield 'an empty all' => [['all' => []], 'needs_children:expression.all'];
        yield 'an empty any' => [['any' => []], 'needs_children:expression.any'];
        yield 'a keyed all' => [['all' => ['a' => ['always' => true]]], 'needs_children:expression.all'];
        yield 'in with no values' => [
            ['in' => ['input' => 'market', 'values' => []]],
            'needs_values:expression.in',
        ];
        yield 'known with an extra key' => [
            ['known' => ['input' => 'market', 'default' => 'AE']],
            'not_a_knowledge_check:expression',
        ];
        yield 'compare with an extra key' => [
            ['compare' => ['input' => 'employees', 'op' => '>', 'value' => 1, 'unit' => 'count']],
            'unknown_keys:expression.compare',
        ];
        yield 'a comparison nobody declared' => [
            ['compare' => ['input' => 'activity', 'op' => 'like', 'value' => 'free%']],
            'unknown_comparison:expression',
        ];
        yield 'compare with no input' => [
            ['compare' => ['op' => '>', 'value' => 1]],
            'missing:input:expression',
        ];
    }

    #[Test]
    #[DataProvider('malformedNodes')]
    public function the_grammar_refuses_what_is_outside_it(mixed $node, string $problem): void
    {
        self::assertContains($problem, RuleExpression::problemsWith($node, [
            'employees' => ['type' => RuleInputs::INTEGER, 'source' => RuleInputs::FROM_SUPPLIED],
            'activity' => ['type' => RuleInputs::STRING, 'source' => RuleInputs::FROM_SUPPLIED],
            'market' => ['type' => RuleInputs::COUNTRY_CODE, 'source' => RuleInputs::FROM_SUPPLIED],
        ]));
    }

    #[Test]
    public function an_input_the_declaration_does_not_name_is_refused(): void
    {
        // Nothing could ever supply it, so the rule would read `unknown` for ever and the trace would
        // report a gap nobody can close.
        foreach ([
            ['compare' => ['input' => 'profit', 'op' => '>', 'value' => '1']],
            ['in' => ['input' => 'profit', 'values' => ['a']]],
            ['known' => ['input' => 'profit']],
        ] as $node) {
            self::assertSame(['undeclared_input:profit'], RuleExpression::problemsWith($node, $this->inputs()));
        }
    }

    #[Test]
    public function an_ordered_comparison_on_an_unordered_type_is_refused(): void
    {
        foreach (['<', '<=', '>', '>='] as $operator) {
            self::assertContains(
                'not_ordered:market',
                RuleExpression::problemsWith(
                    ['compare' => ['input' => 'market', 'op' => $operator, 'value' => 'AE']],
                    $this->inputs(),
                ),
                $operator.' on a country code',
            );
        }

        // Equality is fine on any type: it asks whether two values are the same, which needs no order.
        foreach (['=', '!='] as $operator) {
            self::assertSame([], RuleExpression::problemsWith(
                ['compare' => ['input' => 'market', 'op' => $operator, 'value' => 'AE']],
                $this->inputs(),
            ));
        }
    }

    #[Test]
    public function a_literal_of_the_wrong_type_is_refused_where_it_is_written(): void
    {
        self::assertSame(
            ['not_a_decimal:turnover_12m'],
            RuleExpression::problemsWith(
                ['compare' => ['input' => 'turnover_12m', 'op' => '>=', 'value' => 'a lot']],
                $this->inputs(),
            ),
        );

        // The one that matters most: a float threshold. A rule comparing against 375000.0 has already
        // lost the exactness §7 requires, and no later rounding puts it back.
        self::assertSame(
            ['float_is_not_exact:turnover_12m'],
            RuleExpression::problemsWith(
                ['compare' => ['input' => 'turnover_12m', 'op' => '>=', 'value' => 375000.0]],
                $this->inputs(),
            ),
        );

        self::assertSame(
            ['not_a_date:registered_on'],
            RuleExpression::problemsWith(
                ['compare' => ['input' => 'registered_on', 'op' => '<', 'value' => '2026-02-30']],
                $this->inputs(),
            ),
        );

        // And inside a membership, for every member rather than the first.
        self::assertSame(
            ['not_a_country_code:market'],
            RuleExpression::problemsWith(
                ['in' => ['input' => 'market', 'values' => ['AE', 'ARE']]],
                $this->inputs(),
            ),
        );
    }

    #[Test]
    public function a_tree_deeper_than_the_cap_is_refused(): void
    {
        $node = ['always' => true];

        for ($i = 0; $i < RuleExpression::MAX_DEPTH; $i++) {
            $node = ['not' => $node];
        }

        $problems = RuleExpression::problemsWith($node, []);

        self::assertNotSame([], $problems);
        self::assertStringStartsWith('too_deep:', $problems[0]);

        // One level shallower passes, so the cap is the cap and not an off-by-one.
        $shallower = ['always' => true];

        for ($i = 0; $i < RuleExpression::MAX_DEPTH - 2; $i++) {
            $shallower = ['not' => $shallower];
        }

        self::assertSame([], RuleExpression::problemsWith($shallower, []));
    }

    #[Test]
    public function a_tree_wider_than_the_cap_is_refused(): void
    {
        // Not a theoretical limit: §7 lets a model propose rules, and an unbounded tree is a
        // denial-of-service vector the moment a proposal can be stored.
        $children = array_fill(0, RuleExpression::MAX_NODES + 1, ['always' => true]);

        self::assertContains(
            'too_large:expression',
            RuleExpression::problemsWith(['all' => $children], []),
        );

        self::assertSame([], RuleExpression::problemsWith(
            ['all' => array_fill(0, RuleExpression::MAX_NODES - 1, ['always' => true])],
            [],
        ));
    }

    #[Test]
    public function every_problem_in_a_tree_is_reported_not_just_the_first(): void
    {
        // A reviewer reading a proposed rule should see everything wrong with it at once, and an
        // import should report every bad rule instead of stopping at the first.
        $problems = RuleExpression::problemsWith([
            'all' => [
                ['compare' => ['input' => 'nobody', 'op' => '>', 'value' => '1']],
                ['always' => false],
                ['in' => ['input' => 'market', 'values' => []]],
            ],
        ], $this->inputs());

        self::assertContains('undeclared_input:nobody', $problems);
        self::assertContains('always_is_only_true:expression.all[1]', $problems);
        self::assertContains('needs_values:expression.all[2].in', $problems);
    }

    #[Test]
    public function the_path_in_a_problem_says_where_to_look(): void
    {
        self::assertSame(
            ['always_is_only_true:expression.all[0].any[1].not'],
            RuleExpression::problemsWith([
                'all' => [
                    ['any' => [
                        ['always' => true],
                        ['not' => ['always' => false]],
                    ]],
                ],
            ], []),
        );
    }

    #[Test]
    public function the_inputs_a_rule_reads_are_what_it_actually_references(): void
    {
        self::assertSame(
            ['activity', 'employees', 'market', 'turnover_12m'],
            RuleExpression::inputsRead([
                'all' => [
                    ['compare' => ['input' => 'turnover_12m', 'op' => '>=', 'value' => '375000']],
                    ['not' => ['in' => ['input' => 'activity', 'values' => ['exempt_financial']]]],
                    ['any' => [
                        ['known' => ['input' => 'market']],
                        ['compare' => ['input' => 'employees', 'op' => '>', 'value' => 0]],
                        // Read twice, named once.
                        ['compare' => ['input' => 'employees', 'op' => '<', 'value' => 500]],
                    ]],
                ],
            ]),
        );

        self::assertSame([], RuleExpression::inputsRead(['always' => true]));
    }

    #[Test]
    public function the_digest_does_not_move_when_only_the_encoding_does(): void
    {
        // §4 makes a change invalidate an approval. A reviewer approved a tree, not a key order, and
        // asking them to re-approve a reordering would teach them to re-approve without reading.
        $one = ['compare' => ['input' => 'turnover_12m', 'op' => '>=', 'value' => '375000']];
        $same = ['compare' => ['value' => '375000', 'input' => 'turnover_12m', 'op' => '>=']];

        self::assertSame(RuleExpression::digest($one), RuleExpression::digest($same));

        // Child order, by contrast, is content: `any` short of one child reads differently, and an
        // `all` a reviewer reads top to bottom is a different document when reordered.
        self::assertNotSame(
            RuleExpression::digest(['all' => [['always' => true], $one]]),
            RuleExpression::digest(['all' => [$one, ['always' => true]]]),
        );

        // And the figure is content, which is the whole point.
        self::assertNotSame(
            RuleExpression::digest($one),
            RuleExpression::digest(['compare' => ['input' => 'turnover_12m', 'op' => '>=', 'value' => '400000']]),
        );

        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', RuleExpression::digest($one));
    }
}
