<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Obligations\FactEvidence;
use App\Domain\Legal\Rules\RuleExpression;
use App\Domain\Legal\Rules\RuleInputs;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Which inputs may be read as a set, and where saying so is refused.
 *
 * Every refusal here is an **authoring-time** one. That is not tidiness:
 * `RuleEvaluator::evaluate()` revalidates the declarations on every run and *throws*, and
 * `ObligationEngine` has no catch around it — so a declaration that is wrong in a way only the
 * engine notices does not degrade one obligation to unknown, it aborts an entity's whole walk.
 */
final class RuleSetDeclarationTest extends TestCase
{
    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, array<string, mixed>>
     */
    private function input(array $extra): array
    {
        return ['subject' => $extra + [
            'type' => RuleInputs::STRING,
            'source' => RuleInputs::FROM_SUPPLIED,
            'reads' => RuleInputs::READS_SET,
        ]];
    }

    #[Test]
    public function absent_means_one_value_so_every_rule_written_before_this_still_parses(): void
    {
        // Forced rather than chosen. `RuleEvaluator::evaluate()` re-runs `problemsWith()` on every
        // evaluation and throws on any problem, and `premier_rule_version_is_immutable()` refuses
        // an UPDATE to `inputs` once a version is active — so anything newly required would turn
        // stored active rules into uncaught exceptions with no remedy available to anybody. It is
        // the same reason `derived_key` is optional.
        self::assertSame([], RuleInputs::problemsWith([
            'activity' => ['type' => RuleInputs::STRING, 'source' => RuleInputs::FROM_SUPPLIED],
        ]));

        // And such an input is still read by `in` and refused by `any_in`.
        $declared = ['activity' => ['type' => RuleInputs::STRING, 'source' => RuleInputs::FROM_SUPPLIED]];

        self::assertSame([], RuleExpression::problemsWith(
            ['in' => ['input' => 'activity', 'values' => ['retail']]],
            $declared,
        ));

        self::assertSame(
            ['a_single_value_is_not_a_set:activity'],
            RuleExpression::problemsWith(
                [RuleExpression::ANY_IN => ['input' => 'activity', 'values' => ['retail']]],
                $declared,
            ),
        );
    }

    #[Test]
    public function a_set_is_read_one_way_in_one_rule(): void
    {
        // A `reads: set` input asked a scalar question would have to pick a member, which is the
        // ambiguity the gap `the_entity_has_several_and_the_rule_reads_one` exists to refuse.
        $declared = $this->input([]);

        foreach ([
            'compare' => ['compare' => ['input' => 'subject', 'op' => '=', 'value' => 'retail']],
            'in' => ['in' => ['input' => 'subject', 'values' => ['retail']]],
        ] as $label => $node) {
            self::assertSame(
                ['a_set_cannot_be_read_as_one_value:subject'],
                RuleExpression::problemsWith($node, $declared),
                $label,
            );
        }

        // `known` reads neither way: it asks whether this platform holds anything at all, which is
        // a question about the record and is the same question for a value and for a set.
        self::assertSame([], RuleExpression::problemsWith(['known' => ['input' => 'subject']], $declared));
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function refusedDeclarations(): iterable
    {
        yield 'a word that is not a reading' => [['reads' => 'several'], 'malformed_reads:subject'];

        yield 'a derived figure' => [
            ['type' => RuleInputs::DECIMAL, 'source' => RuleInputs::FROM_DERIVED, 'unit' => 'currency:AED'],
            'a_derived_figure_is_not_a_set:subject',
        ];

        yield 'a sale attribute' => [
            ['source' => RuleInputs::FROM_SALE, 'sale_key' => 'product_category'],
            'a_sale_attribute_is_not_a_set:subject',
        ];

        yield 'a field of one record' => [
            ['source' => RuleInputs::FROM_RECORD, 'record_key' => 'classification_code'],
            'a_recorded_field_is_not_a_set:subject',
        ];

        yield 'a type with no set story' => [
            ['type' => RuleInputs::BOOLEAN],
            'a_set_of_this_type_is_not_defined:subject',
        ];

        yield 'a kind whose rows are revisions' => [
            ['source' => RuleInputs::FROM_FACT, 'fact_key' => LegalFactKey::TAX_CLASSIFICATION],
            'a_set_is_not_recorded_for_this_kind:subject',
        ];

        yield 'a protected kind' => [
            ['source' => RuleInputs::FROM_FACT, 'fact_key' => LegalFactKey::SHAREHOLDER],
            'a_set_is_not_read_from_a_sensitive_kind:subject',
        ];
    }

    #[Test]
    #[DataProvider('refusedDeclarations')]
    public function a_set_is_refused_where_there_is_none_to_read(array $extra, string $expected): void
    {
        self::assertContains($expected, RuleInputs::problemsWith($this->input($extra)));
    }

    #[Test]
    public function a_set_of_a_protected_kind_is_refused_because_a_count_beside_a_literal_names_the_member(): void
    {
        // The masking line is held mechanically rather than by a convention about what a trace may
        // carry. The trace carries `members_in_the_list`, which discloses nothing on its own — but
        // `any_in(shareholder_countries, ['AE'])` answering with a count of 1 beside a list of one
        // literal names that shareholder's country exactly, and `ObligationEngine` persists the
        // trace into `applicability_reason` and serves it. A convention a one-element list breaks
        // is not a line.
        foreach (LegalFactKey::sensitiveKeys() as $key) {
            self::assertContains(
                'a_set_is_not_read_from_a_sensitive_kind:subject',
                RuleInputs::problemsWith($this->input([
                    'source' => RuleInputs::FROM_FACT,
                    'fact_key' => $key,
                    'type' => RuleInputs::STRING,
                ])),
                $key,
            );
        }
    }

    #[Test]
    public function the_kinds_a_set_can_be_read_from_are_the_open_multi_row_ones(): void
    {
        // Stated as a list so that a fact kind added to the catalogue without a thought about sets
        // shows up here rather than in a verdict.
        $readable = array_values(array_filter(
            LegalFactKey::all(),
            static fn (string $key): bool => ! LegalFactKey::isSensitive($key)
                && ! LegalFactKey::recordsOneStateOverTime($key),
        ));

        self::assertSame([
            LegalFactKey::LICENSED_ACTIVITY,
            LegalFactKey::ACTUAL_ACTIVITY,
            LegalFactKey::MARKET,
            LegalFactKey::CUSTOMER_COUNTRY,
            LegalFactKey::SUPPLIER_COUNTRY,
            // Two countries may each hold a company resident for the same year, so a rule asks
            // whether any residency is here and not what the residency is.
            LegalFactKey::TAX_RESIDENCY,
            LegalFactKey::LICENCE,
            LegalFactKey::CERTIFICATE,
            // Read only through the question it answers, "is it registered" or "how many branches", and
            // by no rule of itself: it answers no type.
            LegalFactKey::HAS_NONE,
        ], $readable);
        self::assertSame([], FactEvidence::typesOf(LegalFactKey::HAS_NONE));
    }

    #[Test]
    public function the_literals_in_one_set_question_are_capped_without_tightening_in(): void
    {
        $tooMany = array_map(static fn (int $i): string => 'code_'.$i, range(1, RuleExpression::MAX_SET_VALUES + 1));

        self::assertSame(
            ['too_many_values:expression.any_in'],
            RuleExpression::problemsWith(
                [RuleExpression::ANY_IN => ['input' => 'subject', 'values' => $tooMany]],
                $this->input([]),
            ),
        );

        // And `in` keeps the no-cap it has had since M2a. Tightening it now would turn stored
        // active rules into uncaught exceptions: the evaluator revalidates on every run, and the
        // freeze trigger forbids editing an active version's expression to fix it.
        self::assertSame([], RuleExpression::problemsWith(
            ['in' => ['input' => 'activity', 'values' => $tooMany]],
            ['activity' => ['type' => RuleInputs::STRING, 'source' => RuleInputs::FROM_SUPPLIED]],
        ));
    }

    #[Test]
    public function a_problem_path_names_the_set_operator_it_is_about(): void
    {
        // The reason the three membership operators share one validator with the operator as a
        // parameter: a reviewer reading `unknown_keys:expression.in` on an `all_in` node is sent to
        // the wrong node.
        self::assertSame(
            ['unknown_keys:expression.all_in', 'needs_values:expression.all_in'],
            RuleExpression::problemsWith(
                [RuleExpression::ALL_IN => ['input' => 'subject', 'items' => ['retail']]],
                $this->input([]),
            ),
        );
    }

    #[Test]
    public function a_set_question_declares_the_input_it_reads(): void
    {
        // Reused unchanged: an input nobody declared can never be supplied, so the rule would read
        // unknown for ever with nothing to say why.
        self::assertSame(
            ['undeclared_input:nobody_declared_this'],
            RuleExpression::problemsWith(
                [RuleExpression::ANY_IN => ['input' => 'nobody_declared_this', 'values' => ['retail']]],
                $this->input([]),
            ),
        );
    }

    #[Test]
    public function a_set_question_is_in_the_digest_and_in_what_the_rule_is_read_to_ask(): void
    {
        $node = [RuleExpression::ANY_IN => ['input' => 'subject', 'values' => ['retail']]];

        // Two things follow from this and both matter. The input is collected, so the registry's
        // declared-but-never-read check sees it and the trace does not report it missing for no
        // reason.
        self::assertSame(['subject'], RuleExpression::inputsRead($node));

        // And the question is inside `expression`, which is what `expression_digest` covers and
        // what §4's approval binds. A reading declared only in `inputs` would sit outside that
        // binding, because `LegalRuleRegistry::activationPayload()` does not carry `inputs`.
        self::assertNotSame(
            RuleExpression::digest($node),
            RuleExpression::digest([RuleExpression::ALL_IN => ['input' => 'subject', 'values' => ['retail']]]),
            'asking a different question of the same set must not hash alike',
        );
    }
}
