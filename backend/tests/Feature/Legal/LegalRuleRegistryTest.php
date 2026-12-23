<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Access\ScopeSelection;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Legal\CountryPackRegistry;
use App\Domain\Legal\LegalRuleRegistry;
use App\Domain\Legal\Packs\PackDryRuns;
use App\Domain\Legal\Rules\RuleEvaluator;
use App\Domain\Legal\Rules\RuleExpression;
use App\Domain\Legal\Rules\RuleInputs;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Models\Approval;
use App\Models\CountryPack;
use App\Models\CountryPackVersion;
use App\Models\Jurisdiction;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use App\Models\LegalSource;
use App\Models\LegalSourceVersion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The registry that writes the rules, and the only path from a draft to one a figure may rest on.
 *
 * Three promises are under test, and all three are about the moment a rule becomes law:
 *
 * - it was validated before it was stored, and its digest is of what is stored;
 * - it cites a text somebody accepted;
 * - a person, not a model, decided.
 */
final class LegalRuleRegistryTest extends TestCase
{
    use RefreshDatabase;

    private ?User $curator = null;

    private ?User $approver = null;

    #[Test]
    public function a_rule_key_is_a_readable_dotted_identifier_and_unique_in_its_pack(): void
    {
        $pack = $this->pack();

        foreach (['vat', 'VAT.rate', 'vat..rate', 'vat.rate.', '1vat.rate', 'vat rate'] as $bad) {
            self::assertContains(
                'malformed:key',
                $this->rules()->ruleProblemsWith($pack, $this->ruleAttributes(['key' => $bad])),
                var_export($bad, true),
            );
        }

        $this->rule($pack);

        self::assertSame(
            ['already_taken:key'],
            $this->rules()->ruleProblemsWith($pack, $this->ruleAttributes()),
        );
    }

    #[Test]
    public function a_rule_does_not_change_its_kind_and_a_key_in_force_cannot_be_renamed(): void
    {
        [$pack, , $version] = $this->activatedRule();
        $rule = $version->rule;
        self::assertInstanceOf(LegalRule::class, $rule);

        // The kind decides what the outcome may say; every version beneath it was reviewed as the old
        // one.
        self::assertSame(
            ['a_rule_does_not_change_kind'],
            $this->rules()->ruleProblemsWith($pack, ['kind' => RuleOutcome::RATE], $rule),
        );

        // Obligations, filings and explanations cite the key, and a citation that resolves to nothing
        // reads as evidence.
        self::assertSame(
            ['a_key_in_force_cannot_be_renamed'],
            $this->rules()->ruleProblemsWith($pack, ['key' => 'vat.registration.other'], $rule),
        );
    }

    #[Test]
    public function a_declared_obligation_identity_is_held_to_the_same_shape_as_a_key(): void
    {
        /*
         * §15's merge identity. Two rules that carry the same one reach the same obligation, so a
         * malformed one does real damage: `obligation_key` is `topic:identity` and is compared as a
         * string, and a blank one would merge every rule that forgot to declare one into a single
         * filing. The column's own CHECK refuses that too; this is the refusal a curator meets,
         * with a reason, before the database has to.
         */
        $pack = $this->pack();

        foreach (['VAT.return', 'vat..return', 'vat.return.', '1vat.return', 'vat return'] as $bad) {
            self::assertContains(
                'malformed:obligation_identity',
                $this->rules()->ruleProblemsWith($pack, $this->ruleAttributes(['obligation_identity' => $bad])),
                var_export($bad, true),
            );
        }

        // Null and the empty string both mean "this rule is its own identity", which is what every
        // rule meant before the merge existed.
        foreach ([null, ''] as $silent) {
            self::assertSame(
                [],
                $this->rules()->ruleProblemsWith($pack, $this->ruleAttributes(['obligation_identity' => $silent])),
                var_export($silent, true),
            );
        }

        [$rule, $problems] = $this->rules()->createRule(
            $pack,
            $this->ruleAttributes(['obligation_identity' => '']),
            $this->curator(),
        );

        self::assertSame([], $problems);
        self::assertNull($rule?->obligation_identity, 'a blank declaration is stored as null, never as a blank');
    }

    #[Test]
    public function an_obligation_identity_in_force_cannot_be_changed(): void
    {
        // The same reasoning as the key, and the same refusal. Obligations already recorded carry
        // the key this identity produced; changing it would leave them keyed under an identity no
        // rule declares any more, and §9 requires an obligation already filed to keep the identity
        // it was filed under.
        [$pack, , $version] = $this->activatedRule();
        $rule = $version->rule;
        self::assertInstanceOf(LegalRule::class, $rule);

        self::assertSame(
            ['an_identity_in_force_cannot_be_changed'],
            $this->rules()->ruleProblemsWith($pack, ['obligation_identity' => 'vat.return'], $rule),
        );
    }

    #[Test]
    public function a_rule_in_a_pack_nobody_has_published_may_still_be_renamed(): void
    {
        $pack = $this->pack();
        $rule = $this->rule($pack);

        [$renamed, $problems] = $this->rules()->updateRule($rule, ['key' => 'vat.registration.voluntary']);

        self::assertSame([], $problems);
        self::assertSame('vat.registration.voluntary', $renamed?->key);
    }

    #[Test]
    public function an_invalid_expression_never_becomes_a_row(): void
    {
        // The reason this class exists. A rule stored without validation is a rule the engine throws
        // on later, at whichever unlucky moment somebody asks it a question.
        [$pack, $packVersion] = $this->packVersion();
        $rule = $this->rule($pack);

        [$version, $problems] = $this->rules()->recordVersion($rule, $packVersion, $this->versionAttributes([
            'expression' => ['eval' => '1 == 1'],
        ]), $this->curator());

        self::assertNull($version);
        self::assertContains('unknown_operator:eval', $problems);
        self::assertSame(0, LegalRuleVersion::query()->count());
    }

    #[Test]
    public function every_validator_runs_and_reports_at_once(): void
    {
        // A curator should see that the expression references an undeclared input *and* that the
        // outcome is missing its unit, rather than fixing one and resubmitting to learn about the other.
        [$pack, $packVersion] = $this->packVersion();
        $rule = $this->rule($pack);

        [, $problems] = $this->rules()->recordVersion($rule, $packVersion, $this->versionAttributes([
            'expression' => ['compare' => ['input' => 'profit', 'op' => '>=', 'value' => '1']],
            'outcome' => ['amount' => '375000', 'measured_over' => 'year'],
        ]), $this->curator());

        self::assertContains('undeclared_input:profit', $problems);
        self::assertContains('missing:unit', $problems);
        self::assertContains('declared_but_never_read:turnover_12m', $problems);
    }

    #[Test]
    public function a_declared_input_the_rule_never_reads_is_refused(): void
    {
        // It shows a reviewer a question the rule never puts, and §7's "missing inputs" trace would
        // name it as missing for no reason.
        [$pack, $packVersion] = $this->packVersion();
        $rule = $this->rule($pack);

        [, $problems] = $this->rules()->recordVersion($rule, $packVersion, $this->versionAttributes([
            'inputs' => [
                'turnover_12m' => [
                    'type' => RuleInputs::DECIMAL,
                    'source' => RuleInputs::FROM_DERIVED,
                    'unit' => 'currency:AED',
                ],
                'employees' => ['type' => RuleInputs::INTEGER, 'source' => RuleInputs::FROM_SUPPLIED],
            ],
        ]), $this->curator());

        self::assertSame(['declared_but_never_read:employees'], $problems);
    }

    #[Test]
    public function the_digest_is_computed_here_and_never_taken_from_the_caller(): void
    {
        // §4's "changes invalidate approval" holds only while the digest is of what is actually stored.
        // A digest the caller supplied is a claim about a digest.
        [$pack, $packVersion] = $this->packVersion();
        $rule = $this->rule($pack);

        self::assertContains(
            'not_writable:expression_digest',
            $this->rules()->versionProblemsWith($rule, $packVersion, $this->versionAttributes([
                'expression_digest' => str_repeat('a', 64),
            ])),
        );

        [$version] = $this->rules()->recordVersion($rule, $packVersion, $this->versionAttributes(), $this->curator());

        self::assertInstanceOf(LegalRuleVersion::class, $version);
        self::assertTrue($version->digestMatches());
        self::assertSame(RuleExpression::digest($version->expression), $version->expression_digest);
    }

    #[Test]
    public function a_version_cannot_be_added_to_a_published_pack_version(): void
    {
        // An active pack version's content is what a reviewer approved. Adding a rule after the fact
        // would put a figure in front of a reader on nobody's authority.
        [$pack, $packVersion] = $this->activatedRule();
        $this->publishPack($packVersion);

        $another = $this->rule($pack, ['key' => 'vat.rate.standard', 'kind' => RuleOutcome::RATE]);

        [, $problems] = $this->rules()->recordVersion(
            $another,
            $packVersion->fresh() ?? $packVersion,
            $this->versionAttributes(),
            $this->curator(),
        );

        self::assertContains('pack_version_is_already_published', $problems);
    }

    #[Test]
    public function a_rule_cannot_ride_on_another_packs_version(): void
    {
        [$pack, $packVersion] = $this->packVersion();
        $other = $this->pack(['code' => 'AE.ct', 'topic' => 'corporate_tax']);
        [, $otherVersion] = $this->packVersion($other, '2026.01');

        $rule = $this->rule($pack);

        self::assertContains(
            'pack_version_belongs_to_another_pack',
            $this->rules()->versionProblemsWith($rule, $otherVersion, $this->versionAttributes()),
        );

        self::assertSame([], $this->rules()->versionProblemsWith($rule, $packVersion, $this->versionAttributes()));
    }

    // --------------------------------------------------------- the citation

    #[Test]
    public function a_rule_cannot_be_activated_without_citing_an_accepted_text(): void
    {
        [, , $version] = $this->reviewedRule();

        self::assertSame(['cites_no_accepted_text'], $this->rules()->activationProblemsWith($version));

        // A draft text is somebody's claim that a law exists.
        [$citation, $problems] = $this->rules()->cite($version, (int) $this->text(LegalSourceVersion::DRAFT)->id, 'Article 19');

        self::assertSame([], $problems);
        self::assertSame('Article 19', $citation?->article());
        $this->rules()->markVersion($version, LegalRuleVersion::REVIEWED, $this->curator());
        self::assertSame(['cites_no_accepted_text'], $this->rules()->activationProblemsWith($version->fresh() ?? $version));

        // And an accepted one clears it.
        $this->rules()->cite($version, (int) $this->text(LegalSourceVersion::ACCEPTED)->id);
        $this->rules()->markVersion($version, LegalRuleVersion::REVIEWED, $this->curator());

        self::assertSame([], $this->rules()->activationProblemsWith($version->fresh() ?? $version));
    }

    #[Test]
    public function a_citation_is_refused_twice_and_refused_on_a_text_nobody_has(): void
    {
        [, , $version] = $this->reviewedRule();
        $text = $this->text(LegalSourceVersion::ACCEPTED);

        $this->rules()->cite($version, (int) $text->id);

        self::assertSame(['already_cited'], $this->rules()->cite($version, (int) $text->id)[1]);
        self::assertSame(['unknown:legal_source_version_id'], $this->rules()->cite($version, 999_999)[1]);
    }

    #[Test]
    public function the_evidence_cannot_be_taken_out_from_under_a_rule_in_force(): void
    {
        // Removing the evidence from under a rule a figure was computed from is the retroactive
        // rewriting §30 forbids, whatever the reason.
        [, , $version] = $this->activatedRule();
        $cited = (int) $version->citations()->firstOrFail()->legal_source_version_id;

        self::assertSame(['already_active'], $this->rules()->uncite($version, $cited)[1]);
        self::assertSame(['already_active'], $this->rules()->cite($version, (int) $this->text(LegalSourceVersion::ACCEPTED)->id)[1]);
        self::assertSame(1, $version->citations()->count());
    }

    #[Test]
    public function a_citation_may_be_removed_while_the_rule_is_still_a_draft(): void
    {
        [, , $version] = $this->reviewedRule();
        $text = $this->text(LegalSourceVersion::ACCEPTED);
        $this->rules()->cite($version, (int) $text->id);

        [$removed, $problems] = $this->rules()->uncite($version, (int) $text->id);

        self::assertTrue($removed);
        self::assertSame([], $problems);
        self::assertSame(0, $version->citations()->count());
    }

    #[Test]
    public function a_synthetic_pack_needs_no_citation(): void
    {
        $pack = $this->pack(['code' => 'AE.vat.test', 'test_only' => true]);
        [, $packVersion] = $this->packVersion($pack);
        $rule = $this->rule($pack);

        [$version] = $this->rules()->recordVersion($rule, $packVersion, $this->versionAttributes(), $this->curator());
        self::assertInstanceOf(LegalRuleVersion::class, $version);
        $this->rules()->markVersion($version, LegalRuleVersion::REVIEWED, $this->curator());

        self::assertSame([], $this->rules()->activationProblemsWith($version->fresh() ?? $version));
    }

    // -------------------------------------------------------- what a model may do

    #[Test]
    public function a_model_may_propose_and_the_proposal_is_validated_the_same_way(): void
    {
        [$pack, $packVersion] = $this->packVersion();
        $rule = $this->rule($pack);

        [$rejected, $problems] = $this->rules()->propose(
            $rule,
            $packVersion,
            $this->versionAttributes(['expression' => ['always' => false]]),
            $this->curator(),
            '0.900',
        );

        self::assertNull($rejected, 'an invalid proposal is refused rather than stored with a warning');
        self::assertContains('always_is_only_true:expression', $problems);

        [$proposal, $proposalProblems] = $this->rules()->propose(
            $rule,
            $packVersion,
            $this->versionAttributes(),
            $this->curator(),
            '0.820',
        );

        self::assertSame([], $proposalProblems);
        self::assertTrue($proposal?->isProposal());
        self::assertSame('0.820', $proposal?->confidence);
    }

    #[Test]
    public function a_confidence_score_outside_zero_to_one_is_refused(): void
    {
        [$pack, $packVersion] = $this->packVersion();
        $rule = $this->rule($pack);

        foreach (['1.5', '-0.1', 'high'] as $bad) {
            self::assertSame(
                ['out_of_range:confidence'],
                $this->rules()->propose($rule, $packVersion, $this->versionAttributes(), $this->curator(), $bad)[1],
                $bad,
            );
        }
    }

    #[Test]
    public function a_proposal_cannot_be_activated_until_somebody_signs_for_it(): void
    {
        // §7 lets a model propose; §29 requires a human to enact. The provenance has to be rewritten
        // by whoever takes responsibility, which is a deliberate act rather than a flag on a request.
        [$pack, $packVersion] = $this->packVersion();
        $rule = $this->rule($pack);

        [$proposal] = $this->rules()->propose($rule, $packVersion, $this->versionAttributes(), $this->curator(), '0.820');
        self::assertInstanceOf(LegalRuleVersion::class, $proposal);

        $this->rules()->cite($proposal, (int) $this->text(LegalSourceVersion::ACCEPTED)->id);
        $this->rules()->markVersion($proposal, LegalRuleVersion::REVIEWED, $this->curator());
        $proposal = $proposal->fresh() ?? $proposal;

        self::assertSame(['a_proposal_cannot_be_activated'], $this->rules()->activationProblemsWith($proposal));
        self::assertSame(['a_proposal_cannot_be_activated'], $this->rules()->requestActivation($proposal, $this->curator())[1]);

        [$owned, $problems] = $this->rules()->takeResponsibilityFor($proposal, $this->approver(), 'Checked against Article 19.');

        self::assertSame([], $problems);
        self::assertFalse($owned?->isProposal());
        self::assertNull($owned?->confidence, 'the score goes with the provenance');
        self::assertSame('Checked against Article 19.', $owned?->reviewNote());
        self::assertSame([], $this->rules()->activationProblemsWith($owned ?? $proposal));
    }

    #[Test]
    public function taking_responsibility_for_something_that_is_not_a_proposal_is_refused(): void
    {
        [, , $version] = $this->reviewedRule();

        self::assertSame(['not_a_proposal'], $this->rules()->takeResponsibilityFor($version, $this->approver())[1]);
    }

    // ------------------------------------------------------------ activation

    #[Test]
    public function marking_a_version_cannot_reach_active(): void
    {
        [, , $version] = $this->reviewedRule();

        self::assertSame(
            ['not_reachable_without_an_approval:active'],
            $this->rules()->markVersion($version, LegalRuleVersion::ACTIVE, $this->curator())[1],
        );
    }

    #[Test]
    public function activation_requires_a_review_and_a_start_date(): void
    {
        [$pack, $packVersion] = $this->packVersion();
        $rule = $this->rule($pack);

        [$draft] = $this->rules()->recordVersion(
            $rule,
            $packVersion,
            $this->versionAttributes(['effective_from' => null]),
            $this->curator(),
        );
        self::assertInstanceOf(LegalRuleVersion::class, $draft);
        $this->rules()->cite($draft, (int) $this->text(LegalSourceVersion::ACCEPTED)->id);

        self::assertSame(
            ['not_reviewed', 'missing:effective_from'],
            $this->rules()->activationProblemsWith($draft->fresh() ?? $draft),
        );
    }

    #[Test]
    public function a_draft_a_rule_with_no_case_and_a_rule_whose_case_fails_are_each_refused_by_name(): void
    {
        // Three things are missing, from three different people, so the refusal says which.
        [$pack, $packVersion] = $this->packVersion();
        [$version] = $this->rules()->recordVersion($this->rule($pack), $packVersion, $this->versionAttributes(), $this->curator());
        self::assertInstanceOf(LegalRuleVersion::class, $version);
        $this->rules()->cite($version, (int) $this->text(LegalSourceVersion::ACCEPTED)->id);

        self::assertSame(['not_reviewed'], $this->rules()->activationProblemsWith($version->fresh() ?? $version));

        $this->rules()->markVersion($version->fresh() ?? $version, LegalRuleVersion::REVIEWED, $this->curator());
        [$approval] = $this->rules()->requestActivation($version->fresh() ?? $version, $this->curator());
        self::assertInstanceOf(Approval::class, $approval);
        $decided = $this->decide($approval);

        $activatedWith = function (array $cases) use ($version, $decided): array {
            self::assertSame([], $this->rules()->setCases($version->fresh() ?? $version, $cases)[1]);
            $this->rules()->markVersion($version, LegalRuleVersion::REVIEWED, $this->curator());

            return $this->rules()->activate($version->fresh() ?? $version, $this->approver(), (int) $decided->id)[1];
        };

        self::assertSame(['has_no_case_to_pass'], $activatedWith([]), 'approved, and then its only case was taken away');
        self::assertSame(['a_case_fails'], $activatedWith([[
            // The limit is 375000 and reaching it is what counts, so the text answers no.
            'name' => 'One below the limit',
            'evidence' => ['turnover_12m' => ['value' => '374999', 'unit' => 'currency:AED']],
            'expects' => RuleEvaluator::YES,
        ]]));

        self::assertSame(LegalRuleVersion::REVIEWED, $version->fresh()?->status);
        self::assertNull($decided->fresh()?->consumed_at, 'a refusal does not spend the approval');
    }

    #[Test]
    public function activation_consumes_an_approval_bound_to_the_expression(): void
    {
        [, , $version] = $this->reviewedRule();
        $this->rules()->cite($version, (int) $this->text(LegalSourceVersion::ACCEPTED)->id);
        $this->rules()->markVersion($version, LegalRuleVersion::REVIEWED, $this->curator());
        $version = $version->fresh() ?? $version;

        [$approval, $problems] = $this->rules()->requestActivation($version, $this->curator());

        self::assertSame([], $problems);
        self::assertInstanceOf(Approval::class, $approval);
        self::assertSame((string) $version->expression_digest, $approval->subject_version);

        [$active, $activationProblems] = $this->rules()->activate(
            $version,
            $this->approver(),
            (int) $this->decide($approval)->id,
        );

        self::assertSame([], $activationProblems);
        self::assertTrue($active?->isActive());
        self::assertTrue($active?->isFrozen());
        self::assertSame(['already_active'], $this->rules()->activationProblemsWith($active ?? $version));
    }

    #[Test]
    public function a_rule_edited_after_the_approval_invalidates_it(): void
    {
        [, , $version] = $this->reviewedRule();
        $this->rules()->cite($version, (int) $this->text(LegalSourceVersion::ACCEPTED)->id);
        $this->rules()->markVersion($version, LegalRuleVersion::REVIEWED, $this->curator());
        $version = $version->fresh() ?? $version;

        [$approval] = $this->rules()->requestActivation($version, $this->curator());
        self::assertInstanceOf(Approval::class, $approval);
        $decided = $this->decide($approval);

        // The threshold moves. §4: "changes invalidate approval".
        $expression = ['compare' => ['input' => 'turnover_12m', 'op' => '>=', 'value' => '400000']];
        $version->forceFill([
            'expression' => $expression,
            'expression_digest' => RuleExpression::digest($expression),
        ])->save();

        [$active, $problems] = $this->rules()->activate($version->fresh() ?? $version, $this->approver(), (int) $decided->id);

        self::assertNull($active);
        self::assertSame(['digest_mismatch'], $problems, 'the approval was bound to the old threshold');
        self::assertSame(LegalRuleVersion::REVIEWED, $version->fresh()?->status);
    }

    #[Test]
    public function other_cases_and_other_texts_send_a_checked_version_back_to_be_checked(): void
    {
        [, , $version] = $this->reviewedRule();
        $text = (int) $this->text(LegalSourceVersion::ACCEPTED)->id;
        $check = fn () => $this->rules()->markVersion($version, LegalRuleVersion::REVIEWED, $this->curator());
        $asIs = $version->cases ?? [];

        self::assertSame([], $this->rules()->setCases($version, $asIs)[1]);
        self::assertSame(LegalRuleVersion::REVIEWED, $version->fresh()?->status, 'the same cases are what was checked');

        $change = [
            'cases' => fn (): array => $this->rules()->setCases($version, [[...$asIs[0], 'name' => 'Nobody recorded anything']]),
            'a text' => fn (): array => $this->rules()->cite($version, $text),
            'one text less' => fn (): array => $this->rules()->uncite($version, $text),
        ];

        foreach ($change as $what => $do) {
            $check();
            self::assertSame([], $do()[1], $what);
            self::assertSame(LegalRuleVersion::DRAFT, $version->fresh()?->status, $what);
            self::assertNull($version->fresh()?->reviewed_by, $what);
        }
    }

    #[Test]
    public function what_goes_in_force_is_the_wording_that_was_approved_even_if_it_moves_while_it_is_put_in_force(): void
    {
        [, , $version] = $this->reviewedRule();
        $this->rules()->cite($version, (int) $this->text(LegalSourceVersion::ACCEPTED)->id);
        $this->rules()->markVersion($version, LegalRuleVersion::REVIEWED, $this->curator());
        [$approval] = $this->rules()->requestActivation($version, $this->curator());
        self::assertInstanceOf(Approval::class, $approval);
        $decided = $this->decide($approval);

        // Read by the one who puts it in force, and then revised and checked again by somebody else.
        $read = LegalRuleVersion::query()->findOrFail($version->id);
        $expression = ['compare' => ['input' => 'turnover_12m', 'op' => '>=', 'value' => '400000']];
        [$revised, $problems] = $this->rules()->reviseVersion($version, $this->versionAttributes(['expression' => $expression]));
        self::assertSame([], $problems);
        $this->rules()->markVersion($revised ?? $version, LegalRuleVersion::REVIEWED, $this->curator());

        self::assertSame(['digest_mismatch'], $this->rules()->activate($read, $this->approver(), (int) $decided->id)[1]);
        self::assertSame(LegalRuleVersion::REVIEWED, $version->fresh()?->status);
        self::assertNull($decided->fresh()?->consumed_at, 'a refusal does not spend the approval');
    }

    #[Test]
    public function a_digest_that_stopped_matching_blocks_activation(): void
    {
        // Nothing in the registry writes an expression without recomputing the digest, so this is a
        // corruption report. Activating on it would bind an approval to a tree nobody saw.
        [, , $version] = $this->reviewedRule();
        $this->rules()->cite($version, (int) $this->text(LegalSourceVersion::ACCEPTED)->id);
        $this->rules()->markVersion($version, LegalRuleVersion::REVIEWED, $this->curator());

        $version->forceFill(['expression' => ['always' => true]])->save();

        self::assertContains(
            'digest_does_not_match_the_expression',
            $this->rules()->activationProblemsWith($version->fresh() ?? $version),
        );
    }

    #[Test]
    public function a_second_live_version_must_say_what_it_replaces_and_closes_it(): void
    {
        [, $packVersion, $first] = $this->activatedRule();
        $rule = $first->rule;
        self::assertInstanceOf(LegalRule::class, $rule);

        [$second] = $this->rules()->recordVersion($rule, $packVersion, $this->versionAttributes([
            'version_label' => '2026.02',
            'effective_from' => '2026-07-01',
        ]), $this->curator());
        self::assertInstanceOf(LegalRuleVersion::class, $second);
        $this->rules()->cite($second, (int) $this->text(LegalSourceVersion::ACCEPTED)->id);
        $this->rules()->markVersion($second, LegalRuleVersion::REVIEWED, $this->curator());
        $second = $second->fresh() ?? $second;

        [$approval] = $this->rules()->requestActivation($second, $this->curator());
        self::assertInstanceOf(Approval::class, $approval);

        [$failed, $problems] = $this->rules()->activate($second, $this->approver(), (int) $this->decide($approval)->id);

        self::assertNull($failed);
        self::assertSame(['another_version_is_live_and_this_does_not_supersede_it'], $problems);

        // Said properly, it closes the predecessor in the same transaction.
        $second->forceFill(['supersedes_id' => $first->id])->save();
        [$approvalTwo] = $this->rules()->requestActivation($second->fresh() ?? $second, $this->curator());
        self::assertInstanceOf(Approval::class, $approvalTwo);

        [$active, $activationProblems] = $this->rules()->activate(
            $second->fresh() ?? $second,
            $this->approver(),
            (int) $this->decide($approvalTwo)->id,
        );

        self::assertSame([], $activationProblems);
        self::assertTrue($active?->isActive());
        self::assertSame(LegalRuleVersion::SUPERSEDED, $first->fresh()?->status);
        self::assertSame((int) $second->id, (int) ($first->fresh()?->superseded_by_id ?? 0));

        // The predecessor stays readable: a filing made under it must stay answerable.
        self::assertTrue($first->fresh()?->isReadable());
    }

    // ------------------------------------------------------------ simulation

    #[Test]
    public function a_draft_rule_may_be_simulated_before_anybody_signs_for_it(): void
    {
        // The point of a simulation is to see what a rule would answer before it is law. What it must
        // never be is a figure presented as a determination, which is why the verdict is returned
        // beside the version's own status rather than alone.
        [, , $version] = $this->reviewedRule();

        [$over, $problems] = $this->rules()->simulate($version, [
            'turnover_12m' => ['value' => '400000', 'unit' => 'currency:AED'],
        ]);

        self::assertSame([], $problems);
        self::assertSame(RuleEvaluator::YES, $over?->answer);
        self::assertSame(LegalRuleVersion::REVIEWED, $version->status, 'simulating did not put it in force');

        [$under] = $this->rules()->simulate($version, [
            'turnover_12m' => ['value' => '100000', 'unit' => 'currency:AED'],
        ]);
        self::assertSame(RuleEvaluator::NO, $under?->answer);

        // And with nothing supplied: unknown, with the gap named. Not "under the threshold".
        [$nothing] = $this->rules()->simulate($version, []);
        self::assertSame(RuleEvaluator::UNKNOWN, $nothing?->answer);
        self::assertSame(['turnover_12m'], $nothing?->missing);
    }

    #[Test]
    public function a_simulation_of_a_corrupted_rule_reports_rather_than_raises(): void
    {
        [, , $version] = $this->reviewedRule();

        $version->forceFill(['expression' => ['always' => true]])->save();
        self::assertSame(
            ['digest_does_not_match_the_expression'],
            $this->rules()->simulate($version->fresh() ?? $version, [])[1],
        );

        $version->forceFill([
            'expression' => ['eval' => '1'],
            'expression_digest' => RuleExpression::digest(['eval' => '1']),
        ])->save();

        self::assertSame(
            ['the_stored_expression_is_not_valid'],
            $this->rules()->simulate($version->fresh() ?? $version, [])[1],
        );
    }

    // ------------------------------------------------------------- fixtures

    private function rules(): LegalRuleRegistry
    {
        return app(LegalRuleRegistry::class);
    }

    private function packs(): CountryPackRegistry
    {
        return app(CountryPackRegistry::class);
    }

    private function curator(): User
    {
        if ($this->curator === null) {
            $this->seedPermissions();
            $this->curator = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_JURISDICTIONS]);
        }

        return $this->curator;
    }

    private function approver(): User
    {
        if ($this->approver === null) {
            $this->seedPermissions();
            $this->approver = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_APPROVE_RULES]);
        }

        return $this->approver;
    }

    private function decide(Approval $approval): Approval
    {
        app(ScopeSelection::class);
        app(LegalEntityContext::class)->resolve($this->approver());

        [$decided, $problems] = app(ApprovalGate::class)->approve(
            (int) $approval->id,
            $this->approver(),
            (string) $approval->payload_digest,
            null,
            'tax agent',
        );

        self::assertSame([], $problems);
        self::assertInstanceOf(Approval::class, $decided);

        return $decided;
    }

    private function jurisdiction(): Jurisdiction
    {
        /** @var Jurisdiction $jurisdiction */
        $jurisdiction = Jurisdiction::query()->firstOrCreate(
            ['code' => 'AE'],
            [
                'level' => 'country',
                'country_code' => 'AE',
                'name' => 'United Arab Emirates',
                'name_ar' => 'الإمارات العربية المتحدة',
                'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
                'created_by' => $this->curator()->id,
            ],
        );

        return $jurisdiction;
    }

    private function pack(array $overrides = []): CountryPack
    {
        [$pack, $problems] = $this->packs()->createPack($overrides + [
            'jurisdiction_id' => $this->jurisdiction()->id,
            'topic' => 'value_added_tax',
            'code' => 'AE.vat',
            'title' => 'Value added tax',
            'title_ar' => 'ضريبة القيمة المضافة',
        ], $this->curator());

        self::assertSame([], $problems);
        self::assertInstanceOf(CountryPack::class, $pack);

        return $pack;
    }

    /** @return array{CountryPack, CountryPackVersion} */
    private function packVersion(?CountryPack $pack = null, string $label = '2026.01'): array
    {
        $pack ??= $this->pack();

        [$version, $problems] = $this->packs()->recordVersion($pack, [
            'version_label' => $label,
            'effective_from' => '2026-01-01',
        ], $this->curator());

        self::assertSame([], $problems);
        self::assertInstanceOf(CountryPackVersion::class, $version);

        return [$pack, $version];
    }

    /** @return array<string, mixed> */
    private function ruleAttributes(array $overrides = []): array
    {
        return $overrides + [
            'key' => 'vat.registration.mandatory_threshold',
            'kind' => RuleOutcome::REGISTRATION_THRESHOLD,
            'title' => 'Mandatory registration threshold',
            'title_ar' => 'حد التسجيل الإلزامي',
        ];
    }

    private function rule(CountryPack $pack, array $overrides = []): LegalRule
    {
        [$rule, $problems] = $this->rules()->createRule($pack, $this->ruleAttributes($overrides), $this->curator());

        self::assertSame([], $problems);
        self::assertInstanceOf(LegalRule::class, $rule);

        return $rule;
    }

    /** @return array<string, mixed> */
    private function versionAttributes(array $overrides = []): array
    {
        return $overrides + [
            'version_label' => '2026.01',
            'expression' => ['compare' => ['input' => 'turnover_12m', 'op' => '>=', 'value' => '375000']],
            'inputs' => [
                'turnover_12m' => [
                    'type' => RuleInputs::DECIMAL,
                    'source' => RuleInputs::FROM_DERIVED,
                    'unit' => 'currency:AED',
                    'period' => 'rolling_12_months',
                ],
            ],
            'outcome' => [
                'amount' => '375000',
                'unit' => 'currency:AED',
                'measured_over' => 'rolling_12_months',
            ],
            'cases' => [['name' => 'Nothing on record', 'evidence' => [], 'expects' => RuleEvaluator::UNKNOWN]],
            'effective_from' => '2026-01-01',
        ];
    }

    /** @return array{CountryPack, CountryPackVersion, LegalRuleVersion} */
    private function reviewedRule(): array
    {
        [$pack, $packVersion] = $this->packVersion();
        $rule = $this->rule($pack);

        [$version, $problems] = $this->rules()->recordVersion($rule, $packVersion, $this->versionAttributes(), $this->curator());

        self::assertSame([], $problems);
        self::assertInstanceOf(LegalRuleVersion::class, $version);

        $this->rules()->markVersion($version, LegalRuleVersion::REVIEWED, $this->curator());

        return [$pack, $packVersion, $version->fresh() ?? $version];
    }

    /** @return array{CountryPack, CountryPackVersion, LegalRuleVersion} */
    private function activatedRule(): array
    {
        [$pack, $packVersion, $version] = $this->reviewedRule();
        $this->rules()->cite($version, (int) $this->text(LegalSourceVersion::ACCEPTED)->id, 'Article 19(1)');
        $this->rules()->markVersion($version, LegalRuleVersion::REVIEWED, $this->curator());
        $version = $version->fresh() ?? $version;

        [$approval] = $this->rules()->requestActivation($version, $this->curator());
        self::assertInstanceOf(Approval::class, $approval);

        [$active, $problems] = $this->rules()->activate($version, $this->approver(), (int) $this->decide($approval)->id);

        self::assertSame([], $problems);
        self::assertInstanceOf(LegalRuleVersion::class, $active);

        return [$pack, $packVersion, $active];
    }

    private function publishPack(CountryPackVersion $version): CountryPackVersion
    {
        $this->packs()->markVersion($version, CountryPackVersion::REVIEWED, $this->curator());
        $version = $version->fresh() ?? $version;

        self::assertSame([], app(PackDryRuns::class)->run($version, $this->curator())[1]);

        [$approval, $problems] = $this->packs()->requestPublication($version, $this->curator());

        self::assertSame([], $problems);
        self::assertInstanceOf(Approval::class, $approval);

        [$published, $publishProblems] = $this->packs()->publish(
            $version,
            $this->approver(),
            (int) $this->decide($approval)->id,
        );

        self::assertSame([], $publishProblems);
        self::assertInstanceOf(CountryPackVersion::class, $published);

        return $published;
    }

    private function text(string $status): LegalSourceVersion
    {
        /** @var LegalSource $source */
        $source = LegalSource::query()->create([
            'country_code' => 'AE',
            'kind' => 'tax_authority',
            'name' => 'Fixture authority publication',
            'url' => 'https://tax.example.gov/fixture/'.bin2hex(random_bytes(4)),
            'original_language' => 'ar',
            'trust_tier' => 'official',
            'created_by' => $this->curator()->id,
        ]);

        $body = 'Fixture text '.bin2hex(random_bytes(8));
        $citable = in_array($status, LegalSourceVersion::CITABLE, true);

        /** @var LegalSourceVersion $version */
        $version = LegalSourceVersion::query()->create([
            'legal_source_id' => $source->id,
            'version_label' => '2026.01',
            'status' => $status,
            'content_digest' => hash('sha256', $body),
            'normalised_digest' => hash('sha256', trim($body)),
            'original_text' => $body,
            'original_language' => 'ar',
            'effective_from' => '2026-01-01',
            // A rule enters into force only on a text somebody compared with the original.
            'verification_state' => LegalSourceVersion::HUMAN_VERIFIED,
            'reviewed_by' => $citable ? $this->curator()->id : null,
            'reviewed_at' => $citable ? now() : null,
            'recorded_by' => $this->curator()->id,
            'recorded_at' => now(),
        ]);

        return $version;
    }
}
