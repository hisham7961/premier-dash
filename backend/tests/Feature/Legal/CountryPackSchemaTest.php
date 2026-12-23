<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Rules\RuleExpression;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Models\Approval;
use App\Models\CountryPack;
use App\Models\CountryPackVersion;
use App\Models\Jurisdiction;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use App\Models\LegalRuleVersionSource;
use App\Models\LegalSource;
use App\Models\LegalSourceVersion;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * §33's M2 acceptance, asserted against Postgres rather than against application code.
 *
 * > "synthetic rules tested; real rules have official evidence and approval status; draft rules
 * > cannot activate"
 *
 * Each of those three is a constraint or a trigger here. The reason they are in the database and not
 * in a service is that a service is bypassed by a console command, a seeder, a backfill or a future
 * endpoint nobody thought to route through it — and the thing being bypassed would be "a figure a
 * reader acts on was approved by somebody".
 *
 * Every refusal is attempted inside a savepoint. Postgres aborts the surrounding transaction at the
 * first refused statement, so without one the second assertion in a test would fail with
 * `SQLSTATE[25P02]` instead of telling you anything.
 */
final class CountryPackSchemaTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Created once per test and reused.
     *
     * Not a static: `RefreshDatabase` empties `users` between tests, so a cached row from an earlier
     * test is a foreign key to something that no longer exists.
     */
    private ?User $curator = null;

    #[Test]
    public function a_pack_is_one_per_topic_rather_than_one_per_country(): void
    {
        // §6 asks for per-topic independence: corporate tax moves on its own evidence, and a pack keyed
        // by country alone would make every VAT correction a new version of everything.
        $jurisdiction = $this->jurisdiction();

        $this->pack($jurisdiction, 'value_added_tax');
        $this->pack($jurisdiction, 'corporate_tax');

        self::assertSame(2, CountryPack::where('jurisdiction_id', $jurisdiction->id)->count());

        $message = $this->refused(
            fn () => $this->pack($jurisdiction, 'value_added_tax'),
            'a second pack for the same topic',
        );

        self::assertStringContainsString('country_packs_one_per_topic', $message);
    }

    #[Test]
    public function a_synthetic_pack_stands_beside_a_real_one_and_cannot_become_it(): void
    {
        // The identity includes `test_only`, so there is no flag to flip: a fixture pack and a real
        // pack for the same topic are two rows, and promoting one is impossible rather than discouraged.
        $jurisdiction = $this->jurisdiction();

        $real = $this->pack($jurisdiction, 'value_added_tax');
        $synthetic = $this->pack($jurisdiction, 'value_added_tax', true);

        self::assertNotSame($real->id, $synthetic->id);
        self::assertTrue($synthetic->isSynthetic());
        self::assertFalse($real->isSynthetic());

        self::assertSame([$real->id], CountryPack::query()->real()->pluck('id')->all());
        self::assertSame([$synthetic->id], CountryPack::query()->synthetic()->pluck('id')->all());
    }

    #[Test]
    public function a_pack_belongs_to_a_country_and_the_database_will_not_let_go_of_that(): void
    {
        // The only RESTRICT in the legal graph. A pack whose jurisdiction had been nulled would be a
        // body of law belonging to no country — still readable, still cited, answering for nowhere.
        $jurisdiction = $this->jurisdiction();
        $this->pack($jurisdiction, 'value_added_tax');

        $message = $this->refused(
            fn () => DB::table('jurisdictions')->where('id', $jurisdiction->id)->delete(),
            'deleting a jurisdiction that holds a pack',
        );

        self::assertStringContainsString('country_packs_jurisdiction_id_foreign', $message);
    }

    #[Test]
    public function a_topic_or_a_kind_outside_the_vocabulary_is_refused(): void
    {
        $jurisdiction = $this->jurisdiction();

        self::assertStringContainsString('country_packs_topic_known', $this->refused(
            fn () => $this->pack($jurisdiction, 'vibes'),
            'an invented topic',
        ));

        $pack = $this->pack($jurisdiction, 'value_added_tax');

        self::assertStringContainsString('legal_rules_kind_known', $this->refused(
            fn () => $this->rule($pack, 'vat.guess', 'guess'),
            'an invented rule kind',
        ));
    }

    #[Test]
    public function every_kind_the_validator_accepts_is_a_kind_the_database_stores(): void
    {
        // The two lists are written in two places. A kind in one and not the other is a rule that
        // passes its review and then cannot be saved.
        $pack = $this->pack($this->jurisdiction(), 'value_added_tax');

        foreach (RuleOutcome::KINDS as $kind) {
            $this->rule($pack, 'kind.'.$kind, $kind);
        }

        self::assertSame(count(RuleOutcome::KINDS), DB::table('legal_rules')->count());
    }

    #[Test]
    public function only_one_version_of_a_pack_may_be_in_force(): void
    {
        // Two live versions of one topic is two different answers to one question, with nothing to say
        // which was right.
        $pack = $this->pack($this->jurisdiction(), 'value_added_tax');

        $this->activePackVersion($pack, '2018.01');

        $message = $this->refused(
            fn () => $this->activePackVersion($pack, '2026.01'),
            'a second active version',
        );

        self::assertStringContainsString('country_pack_versions_one_active', $message);
    }

    #[Test]
    public function activating_a_pack_version_without_an_approval_is_refused(): void
    {
        // §29 lists `country_pack.publish` as an approved operation. A constraint is what stops a
        // well-meaning backfill from publishing law on nobody's authority.
        $pack = $this->pack($this->jurisdiction(), 'value_added_tax');

        foreach ([
            ['approval_id' => null],
            ['activated_by' => null],
            ['activated_at' => null],
        ] as $missing) {
            $message = $this->refused(
                fn () => $this->activePackVersion($pack, '2026.0'.array_key_first($missing), $missing),
                'an active version missing '.array_key_first($missing),
            );

            self::assertStringContainsString('country_pack_versions_active_is_approved', $message);
        }
    }

    #[Test]
    public function a_draft_rule_cannot_activate_without_citing_an_accepted_text(): void
    {
        // The second and third clauses of M2's acceptance in one constraint: a real rule has official
        // evidence, and a draft without it cannot become law.
        [$pack, $packVersion] = $this->activePack();
        $rule = $this->rule($pack, 'vat.registration.mandatory_threshold', RuleOutcome::REGISTRATION_THRESHOLD);

        $message = $this->refused(
            fn () => $this->activeRuleVersion($rule, $packVersion),
            'activating a rule with no citation',
        );

        self::assertStringContainsString('it cites no source', $message);
    }

    #[Test]
    public function a_citation_of_a_text_nobody_accepted_does_not_count(): void
    {
        // A draft source is somebody's claim that a law exists. Citing one would let an unreviewed PDF
        // stand behind a figure a reader acts on.
        [$pack, $packVersion] = $this->activePack();
        $rule = $this->rule($pack, 'vat.registration.mandatory_threshold', RuleOutcome::REGISTRATION_THRESHOLD);

        $draftText = $this->sourceVersion(LegalSourceVersion::DRAFT);

        $message = $this->refused(
            function () use ($rule, $packVersion, $draftText) {
                $version = $this->ruleVersion($rule, $packVersion);
                $this->cite($version, $draftText);
                $version->update(['status' => LegalRuleVersion::ACTIVE, 'approval_id' => $this->approval()->id]);
            },
            'activating a rule citing a draft text',
        );

        // A different complaint from the one above, deliberately: "you cited nothing" and "everything
        // you cited is still a draft" are different mistakes, and a curator fixes them differently.
        self::assertStringContainsString('every source it cites is still a draft', $message);
    }

    #[Test]
    public function a_rule_citing_an_accepted_text_activates(): void
    {
        [$pack, $packVersion] = $this->activePack();
        $rule = $this->rule($pack, 'vat.registration.mandatory_threshold', RuleOutcome::REGISTRATION_THRESHOLD);

        $version = $this->ruleVersion($rule, $packVersion);
        $this->cite($version, $this->sourceVersion(LegalSourceVersion::ACCEPTED), 'Article 13(1)');

        $version->update(['status' => LegalRuleVersion::ACTIVE, 'approval_id' => $this->approval()->id]);

        self::assertTrue($version->fresh()?->isActive());
        self::assertSame('Article 13(1)', $version->citations()->first()?->article());
        self::assertTrue($version->digestMatches());

        // A superseded text still counts: a filing made in 2026 cites the law of 2026, and §9 requires
        // obligations filed under historical versions to be preserved.
        $second = $this->rule($pack, 'vat.rate.standard', RuleOutcome::RATE);
        $secondVersion = $this->ruleVersion($second, $packVersion);
        $this->cite($secondVersion, $this->sourceVersion(LegalSourceVersion::SUPERSEDED));
        $secondVersion->update(['status' => LegalRuleVersion::ACTIVE, 'approval_id' => $this->approval()->id]);

        self::assertTrue($secondVersion->fresh()?->isActive());
    }

    #[Test]
    public function a_row_set_to_active_by_hand_needs_an_approval_and_a_case(): void
    {
        // Whoever writes to the table does not pass the registry, and meets the same conditions.
        [$pack, $packVersion] = $this->activePack();
        $rule = $this->rule($pack, 'vat.registration.mandatory_threshold', RuleOutcome::REGISTRATION_THRESHOLD);
        $approval = $this->approval();

        $byHand = fn (LegalRuleVersion $version, array $more) => DB::table('legal_rule_versions')
            ->where('id', $version->id)
            ->update(['status' => LegalRuleVersion::ACTIVE] + $more);

        $withACase = $this->ruleVersion($rule, $packVersion);
        $this->cite($withACase, $this->sourceVersion(LegalSourceVersion::ACCEPTED));

        self::assertStringContainsString('legal_rule_versions_active_is_approved', $this->refused(
            fn () => $byHand($withACase, []),
            'an active rule nobody approved',
        ));

        $withNone = $this->ruleVersion($rule, $packVersion, ['version_label' => '2026.02', 'cases' => []]);
        $this->cite($withNone, $this->sourceVersion(LegalSourceVersion::ACCEPTED));

        self::assertStringContainsString('legal_rule_versions_active_has_a_case', $this->refused(
            fn () => $byHand($withNone, ['approval_id' => $approval->id]),
            'an active rule with nothing it can be held to',
        ));

        // With both, the same statement goes through.
        self::assertSame(1, $byHand($withACase, ['approval_id' => $approval->id]));
        self::assertTrue($withACase->fresh()?->isActive());
    }

    #[Test]
    public function a_synthetic_pack_is_exempt_from_the_citation_requirement(): void
    {
        // "Synthetic rules tested" is the first clause of M2's acceptance, and a fixture has no
        // official text behind it to cite. The exemption is what keeps the engine testable without
        // teaching anybody to attach a fake citation.
        $pack = $this->pack($this->jurisdiction(), 'value_added_tax', true);
        $packVersion = $this->activePackVersion($pack, '2026.01');
        $rule = $this->rule($pack, 'vat.registration.mandatory_threshold', RuleOutcome::REGISTRATION_THRESHOLD);

        $version = $this->activeRuleVersion($rule, $packVersion);

        self::assertTrue($version->fresh()?->isActive());
        self::assertSame(0, $version->citations()->count());
    }

    #[Test]
    public function a_model_may_propose_a_rule_and_may_not_enact_one(): void
    {
        // §7 lets a model propose; §29 requires a human to be the one who makes it law. The provenance
        // has to be rewritten by whoever takes responsibility, which is a deliberate and audited act.
        [$pack, $packVersion] = $this->activePack();
        $rule = $this->rule($pack, 'vat.registration.mandatory_threshold', RuleOutcome::REGISTRATION_THRESHOLD);

        $proposal = $this->ruleVersion($rule, $packVersion, [
            'provenance' => LegalRuleVersion::AI_PROPOSED,
            'confidence' => '0.820',
        ]);

        self::assertTrue($proposal->isProposal());
        $this->cite($proposal, $this->sourceVersion(LegalSourceVersion::ACCEPTED));

        // Made outside the savepoint: `refused()` rolls back everything the closure wrote, so an
        // approval created inside it would be gone by the time the second attempt references it.
        $approval = $this->approval();

        $message = $this->refused(
            fn () => $proposal->update(['status' => LegalRuleVersion::ACTIVE, 'approval_id' => $approval->id]),
            'activating an AI proposal',
        );

        self::assertStringContainsString('legal_rule_versions_ai_cannot_activate', $message);

        // Taking responsibility for it is what makes it enactable.
        $proposal->update(['provenance' => LegalRuleVersion::HUMAN, 'confidence' => null]);
        $proposal->update(['status' => LegalRuleVersion::ACTIVE, 'approval_id' => $approval->id]);

        self::assertTrue($proposal->fresh()?->isActive());
    }

    #[Test]
    public function a_confidence_score_belongs_only_to_a_proposal(): void
    {
        // A number beside a reviewed rule reads as a measurement of how true the law is, which is not
        // a thing this platform can measure.
        [$pack, $packVersion] = $this->activePack();
        $rule = $this->rule($pack, 'vat.rate.standard', RuleOutcome::RATE);

        $message = $this->refused(
            fn () => $this->ruleVersion($rule, $packVersion, ['confidence' => '0.900']),
            'a confidence score on a human-authored rule',
        );

        self::assertStringContainsString('legal_rule_versions_confidence_is_a_proposal', $message);
    }

    #[Test]
    public function an_active_rule_version_is_frozen(): void
    {
        // §4 makes a change invalidate an approval, and §30 forbids silent retroactive rewriting. The
        // way to change an active rule is to supersede it, which leaves the old answer answerable.
        [$pack, $packVersion] = $this->activePack();
        $rule = $this->rule($pack, 'vat.registration.mandatory_threshold', RuleOutcome::REGISTRATION_THRESHOLD);

        $version = $this->ruleVersion($rule, $packVersion);
        $this->cite($version, $this->sourceVersion(LegalSourceVersion::ACCEPTED));
        $version->update(['status' => LegalRuleVersion::ACTIVE, 'approval_id' => $this->approval()->id]);

        self::assertTrue($version->isFrozen());

        foreach ([
            'expression' => ['always' => true],
            'outcome' => ['amount' => '400000', 'unit' => 'currency:AED', 'measured_over' => 'year'],
            'effective_from' => '2020-01-01',
            'provenance' => LegalRuleVersion::IMPORTED,
            'reviewed_by' => null,
        ] as $column => $value) {
            $message = $this->refused(
                fn () => DB::table('legal_rule_versions')->where('id', $version->id)->update([$column => is_array($value) ? json_encode($value) : $value]),
                'changing '.$column.' on an active rule',
            );

            self::assertStringContainsString('is active and its content cannot be changed', $message);
        }

        // What a frozen row may still do is take its place in the chain: a version is superseded after
        // the fact by definition.
        DB::table('legal_rule_versions')->where('id', $version->id)->update([
            'status' => LegalRuleVersion::SUPERSEDED,
        ]);

        self::assertSame(LegalRuleVersion::SUPERSEDED, $version->fresh()?->status);
    }

    #[Test]
    public function the_remaining_guards_hold(): void
    {
        [$pack, $packVersion] = $this->activePack();
        $rule = $this->rule($pack, 'vat.rate.standard', RuleOutcome::RATE);

        // A digest that is not a digest would make §4's "changes invalidate approval" unverifiable.
        self::assertStringContainsString('legal_rule_versions_digest_is_hex', $this->refused(
            fn () => $this->ruleVersion($rule, $packVersion, ['expression_digest' => 'not-a-digest']),
            'a malformed digest',
        ));

        // A period that ends before it starts is a period nothing is in force for.
        self::assertStringContainsString('legal_rule_versions_period_ordered', $this->refused(
            fn () => $this->ruleVersion($rule, $packVersion, [
                'effective_from' => '2026-06-01',
                'effective_to' => '2026-01-01',
            ]),
            'a period that ends before it starts',
        ));

        self::assertStringContainsString('country_pack_versions_period_ordered', $this->refused(
            fn () => $this->packVersion($pack, '2026.99', [
                'effective_from' => '2026-06-01',
                'effective_to' => '2026-01-01',
            ]),
            'a pack period that ends before it starts',
        ));

        // A status outside the eight shared words.
        self::assertStringContainsString('legal_rule_versions_status_known', $this->refused(
            fn () => $this->ruleVersion($rule, $packVersion, ['status' => 'probably']),
            'an invented status',
        ));

        self::assertStringContainsString('legal_rule_versions_provenance_known', $this->refused(
            fn () => $this->ruleVersion($rule, $packVersion, ['provenance' => 'somebody']),
            'an invented provenance',
        ));

        // A key is unique within its pack, because obligations and filings cite it.
        $this->rule($pack, 'vat.rate.reduced', RuleOutcome::RATE);

        self::assertStringContainsString('legal_rules_key_unique', $this->refused(
            fn () => $this->rule($pack, 'vat.rate.reduced', RuleOutcome::EXEMPTION),
            'a duplicate rule key within one pack',
        ));
    }

    #[Test]
    public function a_version_cannot_supersede_itself(): void
    {
        [$pack, $packVersion] = $this->activePack();
        $rule = $this->rule($pack, 'vat.rate.standard', RuleOutcome::RATE);
        $version = $this->ruleVersion($rule, $packVersion);

        self::assertStringContainsString('legal_rule_versions_not_own_predecessor', $this->refused(
            fn () => DB::table('legal_rule_versions')->where('id', $version->id)->update(['supersedes_id' => $version->id]),
            'a version that supersedes itself',
        ));

        self::assertStringContainsString('country_pack_versions_not_own_predecessor', $this->refused(
            fn () => DB::table('country_pack_versions')->where('id', $packVersion->id)->update(['supersedes_id' => $packVersion->id]),
            'a pack version that supersedes itself',
        ));
    }

    #[Test]
    public function a_citation_keeps_the_text_it_relied_on(): void
    {
        // Restricting rather than nulling, because a citation whose text has been deleted is worse than
        // no citation: it reads as evidence and resolves to nothing.
        [$pack, $packVersion] = $this->activePack();
        $rule = $this->rule($pack, 'vat.rate.standard', RuleOutcome::RATE);
        $version = $this->ruleVersion($rule, $packVersion);
        $text = $this->sourceVersion(LegalSourceVersion::ACCEPTED);
        $this->cite($version, $text);

        // M1b gets there first: an accepted version cannot be deleted at all, cited or not.
        self::assertStringContainsString('is accepted and cannot be deleted', $this->refused(
            fn () => DB::table('legal_source_versions')->where('id', $text->id)->delete(),
            'deleting an accepted text',
        ));

        // And underneath it, the citation's own foreign key. Asserted on a draft text, which M1b would
        // have let go — so this proves the restriction rather than re-proving the trigger above.
        $draft = $this->sourceVersion(LegalSourceVersion::DRAFT);
        $this->cite($version, $draft, 'Article 4');

        self::assertStringContainsString('legal_rule_version_sources_legal_source_version_id_foreign', $this->refused(
            fn () => DB::table('legal_source_versions')->where('id', $draft->id)->delete(),
            'deleting a cited draft text',
        ));

        // And one text is cited once per rule version: a second row would double-count the evidence.
        self::assertStringContainsString('legal_rule_version_sources', $this->refused(
            fn () => $this->cite($version, $text, 'Article 2'),
            'citing the same text twice',
        ));
    }

    #[Test]
    public function the_clocks_and_the_chain_survive_a_supersession(): void
    {
        // The shape §8 asks for: the old version keeps its period and its citation, the new one starts
        // where the old stopped, and each points at the other.
        [$pack, $packVersion] = $this->activePack();
        $rule = $this->rule($pack, 'vat.registration.mandatory_threshold', RuleOutcome::REGISTRATION_THRESHOLD);

        $old = $this->ruleVersion($rule, $packVersion, [
            'version_label' => '2018.01',
            'effective_from' => '2018-01-01',
            'effective_to' => '2026-05-31',
        ]);
        $this->cite($old, $this->sourceVersion(LegalSourceVersion::SUPERSEDED));
        $old->update(['status' => LegalRuleVersion::SUPERSEDED, 'approval_id' => $this->approval()->id]);

        $new = $this->ruleVersion($rule, $packVersion, [
            'version_label' => '2026.01',
            'effective_from' => '2026-06-01',
            'supersedes_id' => $old->id,
        ]);
        $this->cite($new, $this->sourceVersion(LegalSourceVersion::ACCEPTED));
        $new->update(['status' => LegalRuleVersion::ACTIVE, 'approval_id' => $this->approval()->id]);

        DB::table('legal_rule_versions')->where('id', $old->id)->update(['superseded_by_id' => $new->id]);

        self::assertTrue($old->fresh()?->spokeOn('2020-07-01'));
        self::assertFalse($old->fresh()?->spokeOn('2026-07-01'));
        self::assertTrue($new->fresh()?->spokeOn('2026-07-01'));
        self::assertFalse($new->fresh()?->spokeOn('2026-05-31'));

        // Both are readable, which is what lets a past filing stay answerable.
        self::assertTrue($old->fresh()?->isReadable());
        self::assertTrue($new->fresh()?->isReadable());

        self::assertSame(
            [$new->id],
            LegalRuleVersion::query()->where('legal_rule_id', $rule->id)->inForceOn('2026-07-01')->pluck('id')->all(),
        );
        self::assertSame(
            [$old->id],
            LegalRuleVersion::query()->where('legal_rule_id', $rule->id)->inForceOn('2020-07-01')->pluck('id')->all(),
        );
    }

    #[Test]
    public function an_undated_version_is_not_treated_as_having_applied_for_ever(): void
    {
        // §1 forbids inventing the date an obligation starts, and a rule with an open start treated as
        // beginning at the beginning of time is how a penalty comes to be calculated from one.
        [$pack, $packVersion] = $this->activePack();
        $rule = $this->rule($pack, 'vat.rate.standard', RuleOutcome::RATE);
        $version = $this->ruleVersion($rule, $packVersion, ['effective_from' => null]);
        $undatedPack = $this->packVersion($pack, '2026.02', ['effective_from' => null]);

        self::assertFalse($version->spokeOn('2026-07-01'));
        self::assertFalse($undatedPack->spokeOn('2026-07-01'));

        // And the dated one beside it does speak, so the assertion above is about the missing date
        // rather than about `spokeOn` answering false for everything.
        self::assertTrue($packVersion->spokeOn('2026-07-01'));
    }

    #[Test]
    public function an_active_rule_version_runs_against_evidence_through_the_model(): void
    {
        // End to end: a stored row, read back from Postgres with its jsonb decoded, answering a
        // question. The jsonb round trip is the part worth asserting — an expression that survives
        // validation and then comes back as a different shape would fail at the worst moment.
        [$pack, $packVersion] = $this->activePack();
        $rule = $this->rule($pack, 'vat.registration.mandatory_threshold', RuleOutcome::REGISTRATION_THRESHOLD);

        $version = $this->ruleVersion($rule, $packVersion);
        $this->cite($version, $this->sourceVersion(LegalSourceVersion::ACCEPTED));
        $version->update(['status' => LegalRuleVersion::ACTIVE, 'approval_id' => $this->approval()->id]);

        $stored = LegalRuleVersion::query()->findOrFail($version->id);

        self::assertTrue($stored->digestMatches(), 'the digest no longer matches the stored expression');
        self::assertSame([], RuleOutcome::problemsWith((string) $rule->kind, $stored->outcome));

        $over = $stored->evaluate(['turnover_12m' => ['value' => '400000', 'unit' => 'currency:AED']]);
        self::assertTrue($over->isYes());

        $under = $stored->evaluate(['turnover_12m' => ['value' => '100000', 'unit' => 'currency:AED']]);
        self::assertTrue($under->isNo());

        $nothing = $stored->evaluate([]);
        self::assertTrue($nothing->isUnknown(), 'no evidence is not the same as under the threshold');
        self::assertSame(['turnover_12m'], $nothing->missing);
    }

    // ---------------------------------------------------------------- fixtures

    private function curator(): User
    {
        return $this->curator ??= User::query()->create([
            'name' => 'Legal curator',
            'email' => 'curator@example.test',
            'password' => bcrypt('irrelevant-to-this-suite'),
        ]);
    }

    private function jurisdiction(): Jurisdiction
    {
        /** @var Jurisdiction $jurisdiction */
        $jurisdiction = Jurisdiction::query()->create([
            'code' => 'AE',
            'level' => 'country',
            'country_code' => 'AE',
            'name' => 'United Arab Emirates',
            'name_ar' => 'الإمارات العربية المتحدة',
            'created_by' => $this->curator()->id,
        ]);

        return $jurisdiction;
    }

    private function pack(Jurisdiction $jurisdiction, string $topic, bool $synthetic = false): CountryPack
    {
        /** @var CountryPack $pack */
        $pack = CountryPack::query()->create([
            'jurisdiction_id' => $jurisdiction->id,
            'topic' => $topic,
            'code' => $jurisdiction->code.'.'.$topic.($synthetic ? '.test' : ''),
            'title' => ucfirst(str_replace('_', ' ', $topic)),
            'title_ar' => 'حزمة '.$topic,
            'test_only' => $synthetic,
            'notes' => $synthetic ? 'Fixture pack: no official evidence stands behind it.' : null,
            'created_by' => $this->curator()->id,
        ]);

        return $pack;
    }

    /** @param array<string, mixed> $overrides */
    private function packVersion(CountryPack $pack, string $label, array $overrides = []): CountryPackVersion
    {
        /** @var CountryPackVersion $version */
        $version = CountryPackVersion::query()->create($overrides + [
            'country_pack_id' => $pack->id,
            'version_label' => $label,
            'status' => CountryPackVersion::DRAFT,
            'published_on' => '2026-01-01',
            'effective_from' => '2026-01-01',
            'summary' => 'Fixture pack version.',
            'summary_ar' => 'نسخة حزمة اختبارية.',
            'recorded_by' => $this->curator()->id,
            'recorded_at' => now(),
        ]);

        return $version;
    }

    /** @param array<string, mixed> $overrides */
    private function activePackVersion(CountryPack $pack, string $label, array $overrides = []): CountryPackVersion
    {
        return $this->packVersion($pack, $label, $overrides + [
            'status' => CountryPackVersion::ACTIVE,
            'approval_id' => $this->approval(ApprovalOperation::COUNTRY_PACK_PUBLISH)->id,
            'activated_by' => $this->curator()->id,
            'activated_at' => now(),
        ]);
    }

    /** @return array{CountryPack, CountryPackVersion} */
    private function activePack(string $topic = 'value_added_tax'): array
    {
        $pack = $this->pack($this->jurisdiction(), $topic);

        return [$pack, $this->activePackVersion($pack, '2026.01')];
    }

    private function rule(CountryPack $pack, string $key, string $kind): LegalRule
    {
        /** @var LegalRule $rule */
        $rule = LegalRule::query()->create([
            'country_pack_id' => $pack->id,
            'key' => $key,
            'kind' => $kind,
            'title' => 'Fixture rule: '.$key,
            'title_ar' => 'قاعدة اختبارية: '.$key,
            'notes' => 'Covers the fixture case only.',
            'created_by' => $this->curator()->id,
        ]);

        return $rule;
    }

    /** @param array<string, mixed> $overrides */
    private function ruleVersion(LegalRule $rule, CountryPackVersion $packVersion, array $overrides = []): LegalRuleVersion
    {
        $expression = ['compare' => ['input' => 'turnover_12m', 'op' => '>=', 'value' => '375000']];

        /** @var LegalRuleVersion $version */
        $version = LegalRuleVersion::query()->create($overrides + [
            'legal_rule_id' => $rule->id,
            'country_pack_version_id' => $packVersion->id,
            'version_label' => '2026.01',
            'status' => LegalRuleVersion::DRAFT,
            'expression' => $expression,
            'expression_digest' => RuleExpression::digest($expression),
            'inputs' => [
                'turnover_12m' => [
                    'type' => 'decimal',
                    'source' => 'derived',
                    'unit' => 'currency:AED',
                    'period' => 'rolling_12_months',
                ],
            ],
            'outcome' => [
                'amount' => '375000',
                'unit' => 'currency:AED',
                'measured_over' => 'rolling_12_months',
            ],
            'cases' => [['name' => 'Nothing on record', 'evidence' => [], 'expects' => 'unknown']],
            'effective_from' => '2026-01-01',
            'provenance' => LegalRuleVersion::HUMAN,
            'reviewed_by' => $this->curator()->id,
            'reviewed_at' => now(),
            'review_note' => 'Checked against the fixture text.',
            'recorded_by' => $this->curator()->id,
            'recorded_at' => now(),
        ]);

        return $version;
    }

    /** @param array<string, mixed> $overrides */
    private function activeRuleVersion(LegalRule $rule, CountryPackVersion $packVersion, array $overrides = []): LegalRuleVersion
    {
        return $this->ruleVersion($rule, $packVersion, $overrides + [
            'status' => LegalRuleVersion::ACTIVE,
            'approval_id' => $this->approval()->id,
        ]);
    }

    private function sourceVersion(string $status): LegalSourceVersion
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

        $text = 'Fixture text '.bin2hex(random_bytes(8));

        /** @var LegalSourceVersion $version */
        $version = LegalSourceVersion::query()->create([
            'legal_source_id' => $source->id,
            'version_label' => '2026.01',
            'status' => $status,
            'content_digest' => hash('sha256', $text),
            'normalised_digest' => hash('sha256', trim($text)),
            // M1b's `legal_source_versions_cites_something`: a version holds the words or says where
            // they are. A digest of nothing is a claim with no text behind it.
            'original_text' => $text,
            'original_language' => 'ar',
            'effective_from' => '2026-01-01',
            // A rule enters into force only on a text somebody compared with the original.
            'verification_state' => LegalSourceVersion::HUMAN_VERIFIED,
            // M1b's `legal_source_versions_acceptance_is_attributed`: an accepted text names who
            // checked it and when. A fixture is not exempt from that, which is the point of it.
            'reviewed_by' => in_array($status, LegalSourceVersion::CITABLE, true) ? $this->curator()->id : null,
            'reviewed_at' => in_array($status, LegalSourceVersion::CITABLE, true) ? now() : null,
            'recorded_by' => $this->curator()->id,
            'recorded_at' => now(),
        ]);

        return $version;
    }

    private function cite(LegalRuleVersion $version, LegalSourceVersion $text, ?string $article = null): LegalRuleVersionSource
    {
        /** @var LegalRuleVersionSource $citation */
        $citation = LegalRuleVersionSource::query()->create([
            'legal_rule_version_id' => $version->id,
            'legal_source_version_id' => $text->id,
            'article_note' => $article,
        ]);

        return $citation;
    }

    /**
     * A decided approval, created directly.
     *
     * This suite is about what the *database* refuses, so the gate is deliberately not in the loop:
     * going through `ApprovalGate` here would test the gate instead, and leave the constraint
     * untested on every path that does not use it — which is the path these guards exist for.
     * `ApprovalGateTest` covers the gate; `CountryPackRegistryTest` will cover the two together.
     */
    private function approval(string $operation = ApprovalOperation::RULE_ACTIVATE): Approval
    {
        $payload = ['fixture' => true, 'operation' => $operation];

        /** @var Approval $approval */
        $approval = Approval::query()->create([
            'scope_kind' => Approval::SCOPE_GLOBAL,
            'operation' => $operation,
            'subject_type' => LegalRuleVersion::class,
            'subject_id' => 1,
            'payload' => $payload,
            'payload_digest' => hash('sha256', (string) json_encode($payload)),
            'status' => Approval::APPROVED,
            'requested_by' => $this->curator()->id,
            'requested_at' => now(),
            'decided_by' => $this->curator()->id,
            'decided_at' => now(),
            'decider_qualification' => 'tax agent',
            'expires_at' => now()->addDays(14),
        ]);

        return $approval;
    }

    /**
     * Attempt something the database should refuse, and return its complaint.
     *
     * Inside a savepoint: Postgres aborts the surrounding transaction at the first refused statement,
     * so without one every later statement in the test fails with `SQLSTATE[25P02]` instead of saying
     * anything useful.
     */
    private function refused(callable $attempt, string $what): string
    {
        DB::beginTransaction();

        try {
            $attempt();
        } catch (QueryException $e) {
            DB::rollBack();

            return $e->getMessage();
        }

        DB::rollBack();

        self::fail('the database should have refused '.$what);
    }
}
