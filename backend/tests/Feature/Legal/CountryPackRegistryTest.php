<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Access\ScopeSelection;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Legal\CountryPackRegistry;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\LegalRuleRegistry;
use App\Domain\Legal\Packs\PackDryRuns;
use App\Domain\Legal\Rules\RuleExpression;
use App\Domain\Legal\Rules\RuleInputs;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Models\Approval;
use App\Models\CountryPack;
use App\Models\CountryPackVersion;
use App\Models\Jurisdiction;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The registry that writes the packs, and the only thing that may say what a country's coverage is.
 *
 * The coverage cases are the ones worth reading first. §4 — "No coverage means unknown, not 100%
 * compliance" — is true only while the field which says what is known is moved by the thing that
 * knows, and the way that promise breaks is quietly: a seeder, a backfill, a synthetic fixture.
 */
final class CountryPackRegistryTest extends TestCase
{
    use RefreshDatabase;

    private ?User $curator = null;

    private ?User $approver = null;

    #[Test]
    public function a_pack_needs_a_country_a_known_topic_and_both_titles(): void
    {
        self::assertSame(
            ['unknown:jurisdiction_id', 'unknown:topic', 'malformed:code', 'missing:title', 'missing:title_ar'],
            $this->registry()->packProblemsWith([]),
        );

        self::assertSame(
            ['unknown:topic'],
            $this->registry()->packProblemsWith($this->packAttributes(['topic' => 'vibes'])),
        );

        // Both languages, always: a pack titled in one of them is a pack half of this platform's
        // readers meet untitled.
        self::assertSame(
            ['missing:title_ar'],
            $this->registry()->packProblemsWith($this->packAttributes(['title_ar' => '  '])),
        );
    }

    #[Test]
    public function a_pack_code_is_readable_and_unique(): void
    {
        foreach (['ab', 'with space', 'سياسة', str_repeat('a', 65)] as $bad) {
            self::assertContains(
                'malformed:code',
                $this->registry()->packProblemsWith($this->packAttributes(['code' => $bad])),
                var_export($bad, true),
            );
        }

        [$pack, $problems] = $this->registry()->createPack($this->packAttributes(), $this->curator());

        self::assertSame([], $problems);
        self::assertInstanceOf(CountryPack::class, $pack);

        self::assertContains(
            'already_taken:code',
            $this->registry()->packProblemsWith($this->packAttributes(['topic' => 'corporate_tax'])),
        );
    }

    #[Test]
    public function one_pack_per_topic_per_country_and_a_synthetic_one_beside_it(): void
    {
        $this->registry()->createPack($this->packAttributes(), $this->curator());

        self::assertSame(
            ['already_covered:topic'],
            $this->registry()->packProblemsWith($this->packAttributes(['code' => 'AE.vat.2'])),
        );

        // The synthetic pack is a different row, not a different flag on the same one.
        [$synthetic, $problems] = $this->registry()->createPack(
            $this->packAttributes(['code' => 'AE.vat.test', 'test_only' => true]),
            $this->curator(),
        );

        self::assertSame([], $problems);
        self::assertTrue($synthetic?->isSynthetic());
    }

    #[Test]
    public function a_pack_does_not_change_country_topic_or_its_test_flag(): void
    {
        [$pack] = $this->registry()->createPack($this->packAttributes(), $this->curator());
        self::assertInstanceOf(CountryPack::class, $pack);

        $elsewhere = $this->jurisdiction('SA', 'Saudi Arabia');

        self::assertSame(
            ['a_pack_does_not_change_country'],
            $this->registry()->packProblemsWith(['jurisdiction_id' => $elsewhere->id], $pack),
        );

        // The topic is what a reviewer is qualified for; changing it carries their approval of a VAT
        // rule over to a corporate tax rule they never read.
        self::assertSame(
            ['a_pack_does_not_change_topic'],
            $this->registry()->packProblemsWith(['topic' => 'corporate_tax'], $pack),
        );

        self::assertSame(
            ['a_synthetic_pack_does_not_become_a_real_one'],
            $this->registry()->packProblemsWith(['test_only' => true], $pack),
        );
    }

    #[Test]
    public function a_recorded_version_is_a_draft_and_its_status_is_not_in_the_payload(): void
    {
        $pack = $this->pack();

        [$version, $problems] = $this->registry()->recordVersion($pack, [
            'version_label' => '2026.01',
            'effective_from' => '2026-01-01',
            'summary' => 'Fixture.',
            'summary_ar' => 'اختبار.',
        ], $this->curator());

        self::assertSame([], $problems);
        self::assertSame(CountryPackVersion::DRAFT, $version?->status);

        // Recording what a law says is not publishing it, and the one way to reach `active` without an
        // approval would be to accept the status from a request.
        self::assertSame(
            ['status_is_not_set_by_hand'],
            $this->registry()->versionProblemsWith($pack, [
                'version_label' => '2026.02',
                'status' => CountryPackVersion::ACTIVE,
            ]),
        );

        foreach (['approval_id', 'activated_by', 'activated_at', 'recorded_by'] as $field) {
            self::assertContains(
                'not_writable:'.$field,
                $this->registry()->versionProblemsWith($pack, ['version_label' => '2026.03', $field => 1]),
            );
        }
    }

    #[Test]
    public function a_version_label_is_unique_within_its_pack_and_the_period_is_ordered(): void
    {
        $pack = $this->pack();
        $this->registry()->recordVersion($pack, ['version_label' => '2026.01'], $this->curator());

        self::assertSame(
            ['already_taken:version_label'],
            $this->registry()->versionProblemsWith($pack, ['version_label' => '2026.01']),
        );

        self::assertContains(
            'not_a_date:effective_from',
            $this->registry()->versionProblemsWith($pack, ['version_label' => 'x', 'effective_from' => '2026-02-30']),
        );

        self::assertContains(
            'ends_before_it_starts:effective_to',
            $this->registry()->versionProblemsWith($pack, [
                'version_label' => 'x',
                'effective_from' => '2026-06-01',
                'effective_to' => '2026-01-01',
            ]),
        );
    }

    #[Test]
    public function marking_a_version_cannot_reach_active(): void
    {
        // The whole point of the gate. A status setter that could also publish would be the hole §29
        // exists to close.
        [$pack, $version] = $this->reviewedVersion();

        self::assertSame(
            ['not_reachable_without_an_approval:active'],
            $this->registry()->markVersion($version, CountryPackVersion::ACTIVE, $this->curator())[1],
        );

        self::assertSame(CountryPackVersion::REVIEWED, $version->fresh()?->status);
        self::assertNotNull($pack->fresh());
    }

    #[Test]
    public function publishing_requires_a_review_a_start_date_and_at_least_one_rule(): void
    {
        $pack = $this->pack();
        [$draft] = $this->registry()->recordVersion($pack, ['version_label' => '2026.01'], $this->curator());
        self::assertInstanceOf(CountryPackVersion::class, $draft);

        // §4's chain is research, draft, verify, review, publish. A reviewer's signature is the only
        // thing standing between a model's reading of a law and a figure somebody files.
        self::assertSame(
            ['not_reviewed', 'missing:effective_from', 'carries_no_rules'],
            $this->registry()->publicationProblemsWith($draft),
        );

        $draft->forceFill(['effective_from' => '2026-01-01'])->save();
        $this->registry()->markVersion($draft, CountryPackVersion::REVIEWED, $this->curator());

        self::assertSame(
            ['carries_no_rules'],
            $this->registry()->publicationProblemsWith($draft->fresh() ?? $draft),
        );
    }

    #[Test]
    public function a_synthetic_pack_may_publish_an_empty_version(): void
    {
        // Because the citation requirement is waived for it too: a fixture has no official text to
        // cite and no rules it is asserting about the world.
        $pack = $this->pack(['code' => 'AE.vat.test', 'test_only' => true]);
        [$version] = $this->registry()->recordVersion($pack, [
            'version_label' => '2026.01',
            'effective_from' => '2026-01-01',
        ], $this->curator());
        self::assertInstanceOf(CountryPackVersion::class, $version);

        $this->registry()->markVersion($version, CountryPackVersion::REVIEWED, $this->curator());

        self::assertSame([], $this->registry()->publicationProblemsWith($version->fresh() ?? $version));
    }

    #[Test]
    public function rewriting_a_rules_declarations_invalidates_a_pack_approval(): void
    {
        // The same §4 gap `LegalRuleRegistry::activationPayload()` had, found with it and closed with
        // it: `contentDigest()` folded in each rule's `expression_digest` and nothing about the
        // declarations that expression reads, and `inputs` is mutable until a version is active. So
        // a reviewer publishing a pack approved the expressions, and the question each rule asks of
        // the business could then be changed with every digest they saw left identical.
        [, $version] = $this->packReadyToPublish();

        [$approval, $problems] = $this->registry()->requestPublication($version, $this->curator());
        self::assertSame([], $problems);
        self::assertInstanceOf(Approval::class, $approval);

        $decided = $this->decide($approval);

        /** @var LegalRuleVersion $rule */
        $rule = LegalRuleVersion::query()->where('country_pack_version_id', $version->id)->firstOrFail();
        $inputs = is_array($rule->inputs) ? $rule->inputs : [];

        self::assertNotSame([], $inputs, 'the fixture must declare an input for this to mean anything');

        $before = $this->registry()->contentDigest($version);

        $first = (string) array_key_first($inputs);
        $inputs[$first]['fact_key'] = LegalFactKey::ACTUAL_ACTIVITY;
        LegalRuleVersion::query()->whereKey($rule->id)->update(['inputs' => $inputs]);

        // The expression is untouched, so every digest the reviewer was shown about it still
        // matches — which is exactly why this had to be folded in.
        self::assertSame(
            (string) $rule->expression_digest,
            (string) (LegalRuleVersion::query()->findOrFail($rule->id)->expression_digest),
        );

        self::assertNotSame($before, $this->registry()->contentDigest($version->fresh() ?? $version));

        [$published, $publishProblems] = $this->registry()->publish($version, $this->approver(), (int) $decided->id);

        self::assertNull($published);
        self::assertContains('digest_mismatch', $publishProblems);
    }

    #[Test]
    public function publishing_consumes_an_approval_bound_to_what_the_pack_holds(): void
    {
        [$pack, $version] = $this->packReadyToPublish();

        [$approval, $problems] = $this->registry()->requestPublication($version, $this->curator());

        self::assertSame([], $problems);
        self::assertInstanceOf(Approval::class, $approval);
        self::assertSame(Approval::PENDING, $approval->status);

        $decided = $this->decide($approval);

        [$published, $publishProblems] = $this->registry()->publish($version, $this->approver(), (int) $decided->id);

        self::assertSame([], $publishProblems);
        self::assertTrue($published?->isActive());
        self::assertSame((int) $decided->id, (int) ($published?->approval_id ?? 0));
        self::assertNotNull($published?->activated_at);
        self::assertSame((int) $this->approver()->id, (int) ($published?->activated_by ?? 0));

        // And the digest of what was published is stored, so a later reader can see what was approved.
        self::assertSame($this->registry()->contentDigest($published), $published?->content_digest);
        self::assertNotNull($pack->fresh()?->activeVersion());
    }

    #[Test]
    public function a_rule_edited_after_the_approval_invalidates_it(): void
    {
        // §4: "changes invalidate approval". The payload names the digest of the pack's rules, so a
        // threshold changed between the request and the publication no longer matches what was signed.
        [$pack, $version] = $this->packReadyToPublish();

        [$approval] = $this->registry()->requestPublication($version, $this->curator());
        self::assertInstanceOf(Approval::class, $approval);
        $decided = $this->decide($approval);

        $ruleVersion = LegalRuleVersion::query()->where('country_pack_version_id', $version->id)->firstOrFail();
        $expression = ['compare' => ['input' => 'turnover_12m', 'op' => '>=', 'value' => '400000']];
        $ruleVersion->forceFill([
            'expression' => $expression,
            'expression_digest' => RuleExpression::digest($expression),
        ])->save();

        [$published, $problems] = $this->registry()->publish(
            $version->fresh() ?? $version,
            $this->approver(),
            (int) $decided->id,
        );

        self::assertNull($published);
        self::assertNotSame([], $problems, 'the approval should no longer match the pack it was given for');
        self::assertSame(CountryPackVersion::REVIEWED, $version->fresh()?->status);
    }

    #[Test]
    public function the_days_a_pack_is_published_for_are_the_days_that_were_approved(): void
    {
        [, $version] = $this->packReadyToPublish();
        [$approval] = $this->registry()->requestPublication($version, $this->curator());
        self::assertInstanceOf(Approval::class, $approval);
        $decided = $this->decide($approval);

        // Read by the one who publishes it, and then dated otherwise and checked again by somebody else.
        $read = CountryPackVersion::query()->findOrFail($version->id);
        [$revised, $problems] = $this->registry()->reviseVersion($version, ['version_label' => '2026.01', 'effective_from' => '2020-01-01']);
        self::assertSame([], $problems);
        $this->registry()->markVersion($revised ?? $version, CountryPackVersion::REVIEWED, $this->curator());

        self::assertContains('digest_mismatch', $this->registry()->publish($read, $this->approver(), (int) $decided->id)[1]);
        self::assertSame(CountryPackVersion::REVIEWED, $version->fresh()?->status);
        self::assertNull($decided->fresh()?->consumed_at, 'a refusal does not spend the approval');
    }

    #[Test]
    public function a_second_live_version_must_say_what_it_replaces(): void
    {
        [$pack, $first] = $this->packReadyToPublish();
        $this->publish($first);

        [$second] = $this->registry()->recordVersion($pack, [
            'version_label' => '2026.02',
            'effective_from' => '2026-07-01',
        ], $this->curator());
        self::assertInstanceOf(CountryPackVersion::class, $second);
        $this->ruleVersionFor($pack, $second);
        $this->registry()->markVersion($second, CountryPackVersion::REVIEWED, $this->curator());
        $second = $second->fresh() ?? $second;
        $this->tryOut($second);

        [$approval] = $this->registry()->requestPublication($second, $this->curator());
        self::assertInstanceOf(Approval::class, $approval);
        $decided = $this->decide($approval);

        // The partial unique index refuses two active versions but cannot say which was meant.
        [$published, $problems] = $this->registry()->publish($second, $this->approver(), (int) $decided->id);

        self::assertNull($published);
        self::assertSame(['another_version_is_live_and_this_does_not_supersede_it'], $problems);
    }

    #[Test]
    public function a_supersession_closes_the_predecessor_in_the_same_breath(): void
    {
        [$pack, $first] = $this->packReadyToPublish();
        $this->publish($first);

        [$second] = $this->registry()->recordVersion($pack, [
            'version_label' => '2026.02',
            'effective_from' => '2026-07-01',
            'supersedes_id' => $first->id,
        ], $this->curator());
        self::assertInstanceOf(CountryPackVersion::class, $second);
        $this->ruleVersionFor($pack, $second);
        $this->registry()->markVersion($second, CountryPackVersion::REVIEWED, $this->curator());

        $this->publish($second->fresh() ?? $second);

        self::assertSame(CountryPackVersion::SUPERSEDED, $first->fresh()?->status);
        self::assertSame((int) $second->id, (int) ($first->fresh()?->superseded_by_id ?? 0));
        self::assertTrue($second->fresh()?->isActive());

        // The predecessor stays readable, because a filing made under it must stay answerable.
        self::assertTrue($first->fresh()?->isReadable());
    }

    #[Test]
    public function withdrawing_a_published_version_needs_a_reason(): void
    {
        [, $version] = $this->packReadyToPublish();
        $this->publish($version);

        self::assertSame(
            ['missing:withdrawal_reason'],
            $this->registry()->withdrawVersion($version->fresh() ?? $version, $this->approver(), '  ')[1],
        );

        [$withdrawn, $problems] = $this->registry()->withdrawVersion(
            $version->fresh() ?? $version,
            $this->approver(),
            'The decree it rests on was repealed and the replacement is not yet published.',
        );

        self::assertSame([], $problems);
        self::assertTrue($withdrawn?->wasWithdrawn());
        self::assertStringContainsString('repealed', (string) $withdrawn?->withdrawalReason());
        self::assertSame(CountryPackVersion::SUPERSEDED, $withdrawn?->status);
    }

    #[Test]
    public function a_draft_version_cannot_be_withdrawn(): void
    {
        $pack = $this->pack();
        [$draft] = $this->registry()->recordVersion($pack, ['version_label' => '2026.01'], $this->curator());
        self::assertInstanceOf(CountryPackVersion::class, $draft);

        self::assertSame(['not_published'], $this->registry()->withdrawVersion($draft, $this->approver(), 'why')[1]);
    }

    // ------------------------------------------------------------- coverage

    #[Test]
    public function a_country_with_no_pack_reads_unknown(): void
    {
        // §4: "No coverage means unknown, not 100% compliance." A jurisdiction row says a country
        // exists; it says nothing about whether this platform knows its law.
        $jurisdiction = $this->jurisdiction();

        self::assertSame(Jurisdiction::COVERAGE_UNKNOWN, $this->registry()->coverageFor($jurisdiction));
        self::assertFalse($jurisdiction->hasCoverage());
    }

    #[Test]
    public function coverage_follows_the_packs_as_they_advance(): void
    {
        $pack = $this->pack();
        $jurisdiction = $pack->jurisdiction;
        self::assertInstanceOf(Jurisdiction::class, $jurisdiction);

        [$version] = $this->registry()->recordVersion($pack, [
            'version_label' => '2026.01',
            'effective_from' => '2026-01-01',
        ], $this->curator());
        self::assertInstanceOf(CountryPackVersion::class, $version);

        self::assertSame(CountryPackVersion::DRAFT, $this->registry()->refreshCoverage($version));
        self::assertSame(CountryPackVersion::DRAFT, $jurisdiction->fresh()?->coverage_status);
        self::assertFalse($jurisdiction->fresh()?->hasCoverage(), 'a draft is not something a figure may rest on');

        $this->registry()->markVersion($version, CountryPackVersion::VERIFIED, $this->curator());
        self::assertSame(CountryPackVersion::VERIFIED, $jurisdiction->fresh()?->coverage_status);
        self::assertTrue($jurisdiction->fresh()?->hasCoverage());

        $this->ruleVersionFor($pack, $version->fresh() ?? $version);
        $this->registry()->markVersion($version->fresh() ?? $version, CountryPackVersion::REVIEWED, $this->curator());
        self::assertSame(CountryPackVersion::REVIEWED, $jurisdiction->fresh()?->coverage_status);

        $this->publish($version->fresh() ?? $version);
        self::assertSame(CountryPackVersion::ACTIVE, $jurisdiction->fresh()?->coverage_status);
    }

    #[Test]
    public function a_synthetic_pack_never_moves_a_countrys_coverage(): void
    {
        // The reason `test_only` is part of a pack's identity. A fixture that made a country look
        // researched would be this platform asserting a fact about a country nobody has checked.
        $pack = $this->pack(['code' => 'AE.vat.test', 'test_only' => true]);
        $jurisdiction = $pack->jurisdiction;
        self::assertInstanceOf(Jurisdiction::class, $jurisdiction);

        [$version] = $this->registry()->recordVersion($pack, [
            'version_label' => '2026.01',
            'effective_from' => '2026-01-01',
        ], $this->curator());
        self::assertInstanceOf(CountryPackVersion::class, $version);

        $this->registry()->markVersion($version, CountryPackVersion::REVIEWED, $this->curator());
        // Without a rule there is nothing to try out, and what was not tried out is not published.
        $this->ruleVersionFor($pack, $version);
        $this->publish($version->fresh() ?? $version);

        self::assertTrue($version->fresh()?->isActive(), 'the synthetic version did publish');
        self::assertSame(Jurisdiction::COVERAGE_UNKNOWN, $jurisdiction->fresh()?->coverage_status);
        self::assertFalse($jurisdiction->fresh()?->hasCoverage());
    }

    #[Test]
    public function coverage_is_the_highest_any_topic_reached_and_says_nothing_about_the_rest(): void
    {
        // One active topic beside one researched topic reads `active`, because the field answers "is
        // there anything here a figure may rest on". Per-topic truth is in the pack versions, which is
        // why §4's sentence is about the absence of coverage rather than its presence.
        $vat = $this->pack();
        $jurisdiction = $vat->jurisdiction;
        self::assertInstanceOf(Jurisdiction::class, $jurisdiction);

        $corporate = $this->pack(['code' => 'AE.ct', 'topic' => 'corporate_tax']);

        [$vatVersion] = $this->registry()->recordVersion($vat, [
            'version_label' => '2026.01',
            'effective_from' => '2026-01-01',
        ], $this->curator());
        self::assertInstanceOf(CountryPackVersion::class, $vatVersion);
        $this->ruleVersionFor($vat, $vatVersion);
        $this->registry()->markVersion($vatVersion, CountryPackVersion::REVIEWED, $this->curator());
        $this->publish($vatVersion->fresh() ?? $vatVersion);

        [$corporateVersion] = $this->registry()->recordVersion($corporate, [
            'version_label' => '2026.01',
        ], $this->curator());
        self::assertInstanceOf(CountryPackVersion::class, $corporateVersion);
        $this->registry()->markVersion($corporateVersion, CountryPackVersion::RESEARCHED, $this->curator());

        self::assertSame(CountryPackVersion::ACTIVE, $jurisdiction->fresh()?->coverage_status);
        self::assertSame(CountryPackVersion::RESEARCHED, $corporateVersion->fresh()?->status);
    }

    #[Test]
    public function a_topic_nobody_could_obtain_reads_as_that_rather_than_as_nothing(): void
    {
        // §4 distinguishes "we have not looked" from "we looked and the text is not available" from
        // "we decided not to cover this". All three are answers; only the first is `unknown`.
        $pack = $this->pack();
        $jurisdiction = $pack->jurisdiction;
        self::assertInstanceOf(Jurisdiction::class, $jurisdiction);

        [$version] = $this->registry()->recordVersion($pack, ['version_label' => '2026.01'], $this->curator());
        self::assertInstanceOf(CountryPackVersion::class, $version);

        $this->registry()->markVersion($version, CountryPackVersion::UNAVAILABLE, $this->curator());
        self::assertSame(CountryPackVersion::UNAVAILABLE, $jurisdiction->fresh()?->coverage_status);

        $this->registry()->markVersion($version->fresh() ?? $version, CountryPackVersion::UNSUPPORTED, $this->curator());
        self::assertSame(CountryPackVersion::UNSUPPORTED, $jurisdiction->fresh()?->coverage_status);

        self::assertFalse($jurisdiction->fresh()?->hasCoverage());
    }

    #[Test]
    public function withdrawing_the_only_published_version_takes_the_coverage_with_it(): void
    {
        // The case that matters most: a country that was covered and is not any more must stop
        // reading `active`, or every figure behind it keeps being shown.
        [, $version] = $this->packReadyToPublish();
        $jurisdiction = $version->pack?->jurisdiction;
        self::assertInstanceOf(Jurisdiction::class, $jurisdiction);

        $this->publish($version);
        self::assertSame(CountryPackVersion::ACTIVE, $jurisdiction->fresh()?->coverage_status);

        $this->registry()->withdrawVersion($version->fresh() ?? $version, $this->approver(), 'Repealed.');

        self::assertSame(Jurisdiction::COVERAGE_UNKNOWN, $jurisdiction->fresh()?->coverage_status);
        self::assertFalse($jurisdiction->fresh()?->hasCoverage());
    }

    // ------------------------------------------------------------- fixtures

    private function registry(): CountryPackRegistry
    {
        return app(CountryPackRegistry::class);
    }

    private function rules(): LegalRuleRegistry
    {
        return app(LegalRuleRegistry::class);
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

    /** Decide a pending approval. The gate needs both scopes resolved, in the order the middleware does. */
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

    private function publish(CountryPackVersion $version): CountryPackVersion
    {
        $this->tryOut($version);

        [$approval, $problems] = $this->registry()->requestPublication($version, $this->curator());

        self::assertSame([], $problems);
        self::assertInstanceOf(Approval::class, $approval);

        [$published, $publishProblems] = $this->registry()->publish(
            $version,
            $this->approver(),
            (int) $this->decide($approval)->id,
        );

        self::assertSame([], $publishProblems);
        self::assertInstanceOf(CountryPackVersion::class, $published);

        return $published;
    }

    private function jurisdiction(string $code = 'AE', string $name = 'United Arab Emirates'): Jurisdiction
    {
        /** @var Jurisdiction $jurisdiction */
        $jurisdiction = Jurisdiction::query()->firstOrCreate(
            ['code' => $code],
            [
                'level' => 'country',
                'country_code' => $code,
                'name' => $name,
                'name_ar' => $name,
                'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
                'created_by' => $this->curator()->id,
            ],
        );

        return $jurisdiction;
    }

    /** @return array<string, mixed> */
    private function packAttributes(array $overrides = []): array
    {
        return $overrides + [
            'jurisdiction_id' => $this->jurisdiction()->id,
            'topic' => 'value_added_tax',
            'code' => 'AE.vat',
            'title' => 'Value added tax',
            'title_ar' => 'ضريبة القيمة المضافة',
        ];
    }

    private function pack(array $overrides = []): CountryPack
    {
        [$pack, $problems] = $this->registry()->createPack($this->packAttributes($overrides), $this->curator());

        self::assertSame([], $problems);
        self::assertInstanceOf(CountryPack::class, $pack);

        return $pack;
    }

    /** @return array{CountryPack, CountryPackVersion} */
    private function reviewedVersion(): array
    {
        $pack = $this->pack();

        [$version] = $this->registry()->recordVersion($pack, [
            'version_label' => '2026.01',
            'effective_from' => '2026-01-01',
        ], $this->curator());
        self::assertInstanceOf(CountryPackVersion::class, $version);

        $this->registry()->markVersion($version, CountryPackVersion::REVIEWED, $this->curator());

        return [$pack, $version->fresh() ?? $version];
    }

    /** A pack whose version is reviewed, dated and carries one activated rule. */
    private function packReadyToPublish(): array
    {
        [$pack, $version] = $this->reviewedVersion();
        $this->ruleVersionFor($pack, $version);
        $this->tryOut($version);

        return [$pack, $version->fresh() ?? $version];
    }

    /** What has to be done before anybody may ask for a version to be published. */
    private function tryOut(CountryPackVersion $version): void
    {
        self::assertSame([], app(PackDryRuns::class)->run($version, $this->curator())[1]);
    }

    private function ruleVersionFor(CountryPack $pack, CountryPackVersion $packVersion): LegalRuleVersion
    {
        static $sequence = 0;
        $sequence++;

        [$rule, $ruleProblems] = $this->rules()->createRule($pack, [
            'key' => 'vat.registration.threshold_'.$sequence,
            'kind' => RuleOutcome::REGISTRATION_THRESHOLD,
            'title' => 'Mandatory registration threshold',
            'title_ar' => 'حد التسجيل الإلزامي',
        ], $this->curator());

        self::assertSame([], $ruleProblems);
        self::assertInstanceOf(LegalRule::class, $rule);

        [$version, $problems] = $this->rules()->recordVersion($rule, $packVersion, [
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
            'effective_from' => '2026-01-01',
        ], $this->curator());

        self::assertSame([], $problems);
        self::assertInstanceOf(LegalRuleVersion::class, $version);

        return $version;
    }
}
