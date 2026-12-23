<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Legal\LegalRuleRegistry;
use App\Domain\Legal\Rules\RuleEvaluator;
use App\Models\Approval;
use App\Models\AuditLog;
use App\Models\CountryPack;
use App\Models\CountryPackVersion;
use App\Models\Jurisdiction;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use App\Models\LegalSource;
use App\Models\LegalSourceVersion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\PersonalAccessToken;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The rules over HTTP: who may write one, who may put one in force, and what a simulation says.
 *
 * `LegalRuleRegistryTest` proves the rules. This proves the gates in front of them and the three
 * things the HTTP layer is uniquely responsible for keeping true:
 *
 * - every problem comes back at once, so a curator fixing a rule is not made to resubmit to find the
 *   next complaint;
 * - a model's proposal is marked as one everywhere it appears, and cannot be enacted from any route;
 * - a simulation answers `unknown` as `unknown`, with the evidence it lacked named, and never as a
 *   `no` — §4's "no coverage means unknown, not 100% compliance" reaching the wire.
 *
 * The reauth trap is the one `CountryPackApiTest` documents: `Reauthentication::isFresh(null)` is
 * **true**, so `actingAs()` would pass a reauth test for the wrong reason. Activation goes through
 * {@see self::asToken()}.
 */
final class LegalRuleApiTest extends TestCase
{
    use RefreshDatabase;

    private ?User $curator = null;

    private ?User $approver = null;

    #[Test]
    public function the_grammar_is_readable_by_anybody_who_may_see_the_centre(): void
    {
        // A catalogue of what a rule may say, not of anybody's data. A client needs it before it has
        // chosen a country, which is why it is flat rather than nested under a pack.
        $response = $this->actingAs($this->userWith([Permissions::LEGAL_VIEW]))
            ->getJson('/api/v1/legal/rule-grammar')
            ->assertOk();

        self::assertSame(
            [
                'all', 'any', 'not', 'always', 'compare', 'in', 'known', 'any_in', 'all_in',
                // The ordered pair. Published in the same list, because a curator chooses between
                // "any of these shareholders" and "any of the three largest" at the same moment —
                // and separately below, because only these two carry an ordering and a cut.
                'any_ranked_in', 'all_ranked_in',
            ],
            $response->json('data.operators'),
        );
        self::assertSame(
            ['any_ranked_in' => 'any', 'all_ranked_in' => 'all'],
            $response->json('data.ordered_operators'),
        );
        self::assertSame(['highest', 'lowest'], $response->json('data.order_ends'));
        self::assertSame(50, $response->json('data.max_places'));
        self::assertSame(['=', '!=', '<', '<=', '>', '>='], $response->json('data.comparisons'));
        self::assertSame(['decimal', 'integer', 'date'], $response->json('data.ordered_input_types'));
        self::assertSame(
            ['amount', 'unit', 'measured_over', 'basis', 'measures', 'conversion_basis', 'conversion_day', 'tax', 'dated_by', 'ends_when_below'],
            array_keys($response->json('data.outcome_fields.registration_threshold')),
        );
        // The figures a threshold may be measured against, derived from the catalogue so a
        // curator's editor needs no second list to keep in step.
        self::assertSame(
            ['turnover', 'taxable_turnover', 'purchases', 'taxable_purchases'],
            array_keys($response->json('data.derived_figures')),
        );
        // What a rule may ask of one recorded row, and of which kind of row.
        self::assertSame(
            ['product_file', 'crossing', 'presence', 'payment'],
            array_values(array_unique(array_column($response->json('data.record_attributes'), 'subject'))),
        );
        self::assertSame(['required'], $response->json('data.product_requirements.registration'));
        self::assertSame(
            ['supplier_country', 'customer_country', 'dispatch_country', 'destination_country'],
            $response->json('data.cross_border_questions.place_of_supply'),
        );
        // The two words a loss relief cannot be written without knowing.
        self::assertSame(['none', 'years', 'indefinite'], $response->json('data.carry_terms'));
        self::assertSame(['corporate_income'], $response->json('data.taxes_that_bear_losses'));
        self::assertContains('rent', $response->json('data.cost_kinds'));
        // No arithmetic, no loops, no way to call anything: the grammar is closed on purpose.
        self::assertSame(12, $response->json('data.max_depth'));
        self::assertSame(200, $response->json('data.max_nodes'));
    }

    #[Test]
    public function a_reader_cannot_write_a_rule_and_a_curator_cannot_enact_one(): void
    {
        [$pack, $packVersion] = $this->packVersion();
        $rule = $this->rule($pack);
        $version = $this->reviewedVersion($pack, $rule, $packVersion);
        $reader = $this->userWith([Permissions::LEGAL_VIEW]);

        $this->actingAs($reader)
            ->postJson("/api/v1/legal/packs/{$pack->id}/rules", $this->rulePayload())
            ->assertForbidden();

        $this->actingAs($this->curator())
            ->postJson($this->versionUrl($pack, $rule, $version).'/activation')
            ->assertForbidden();
    }

    #[Test]
    public function an_invalid_rule_is_refused_with_every_problem_at_once(): void
    {
        // The reason the registry answers `[result, problems]` rather than throwing on the first
        // thing it finds. A curator who has to resubmit three times to learn three facts about one
        // form will write the rule wrong a fourth time.
        [$pack, $packVersion] = $this->packVersion();
        $rule = $this->rule($pack);

        $response = $this->actingAs($this->curator())
            ->postJson($this->versionsUrl($pack, $rule), [
                'country_pack_version_id' => (int) $packVersion->id,
                'version_label' => '2026.01',
                'expression' => ['compare' => ['input' => 'profit', 'op' => '>=', 'value' => '1']],
                'inputs' => [
                    'turnover_12m' => ['type' => 'decimal', 'source' => 'derived', 'unit' => 'currency:AED'],
                ],
                'outcome' => ['amount' => '375000', 'measured_over' => 'year'],
            ])
            ->assertStatus(422);

        $problems = $response->json('problems');

        self::assertContains('undeclared_input:profit', $problems);
        self::assertContains('declared_but_never_read:turnover_12m', $problems);
        self::assertContains('missing:unit', $problems);
        self::assertSame(0, LegalRuleVersion::query()->count(), 'nothing invalid became a row');
    }

    #[Test]
    public function the_digest_is_computed_by_the_server_and_refused_from_the_payload(): void
    {
        // §4's "changes invalidate approval" is only true while the digest is of what is stored.
        [$pack, $packVersion] = $this->packVersion();
        $rule = $this->rule($pack);

        $this->actingAs($this->curator())
            ->postJson($this->versionsUrl($pack, $rule), $this->versionPayload($packVersion, [
                'expression_digest' => str_repeat('a', 64),
            ]))
            ->assertStatus(422)
            ->assertJsonPath('problems.0', 'not_writable:expression_digest');

        $response = $this->actingAs($this->curator())
            ->postJson($this->versionsUrl($pack, $rule), $this->versionPayload($packVersion))
            ->assertCreated()
            ->assertJsonPath('data.digest_matches', true)
            ->assertJsonPath('data.provenance', LegalRuleVersion::HUMAN)
            ->assertJsonPath('data.is_proposal', false);

        self::assertSame(64, strlen((string) $response->json('data.expression_digest')));
    }

    #[Test]
    public function a_model_proposal_is_marked_as_one_and_cannot_be_enacted_from_any_route(): void
    {
        // §7 lets a model propose, §29 requires a person to enact. Three routes refuse it before the
        // database would: marking it active, requesting activation, and activating.
        [$pack, $packVersion] = $this->packVersion();
        $rule = $this->rule($pack);

        $proposed = $this->actingAs($this->curator())
            ->postJson($this->versionsUrl($pack, $rule).'/propose', $this->versionPayload($packVersion, [
                'confidence' => '0.820',
            ]))
            ->assertCreated()
            ->assertJsonPath('data.provenance', LegalRuleVersion::AI_PROPOSED)
            ->assertJsonPath('data.is_proposal', true)
            ->assertJsonPath('data.confidence', '0.820');

        $version = $this->withACase(LegalRuleVersion::query()->findOrFail($proposed->json('data.id')));
        $this->cite($pack, $rule, $version);
        $this->review($pack, $rule, $version);

        $this->actingAs($this->approver())
            ->postJson($this->versionUrl($pack, $rule, $version).'/activation')
            ->assertStatus(422)
            ->assertJsonPath('problems.0', 'a_proposal_cannot_be_activated');

        // And a person signing for it is what changes that, in its own request.
        $this->actingAs($this->approver())
            ->postJson($this->versionUrl($pack, $rule, $version).'/responsibility', [
                'note' => 'Checked against Article 19 of the decree.',
            ])
            ->assertOk()
            ->assertJsonPath('data.provenance', LegalRuleVersion::HUMAN)
            ->assertJsonPath('data.is_proposal', false)
            ->assertJsonPath('data.confidence', null)
            ->assertJsonPath('data.review_note', 'Checked against Article 19 of the decree.');

        $this->actingAs($this->approver())
            ->postJson($this->versionUrl($pack, $rule, $version).'/activation')
            ->assertCreated();
    }

    #[Test]
    public function a_proposal_outside_zero_to_one_confidence_is_refused(): void
    {
        [$pack, $packVersion] = $this->packVersion();
        $rule = $this->rule($pack);

        $this->actingAs($this->curator())
            ->postJson($this->versionsUrl($pack, $rule).'/propose', $this->versionPayload($packVersion, [
                'confidence' => '1.5',
            ]))
            ->assertStatus(422)
            ->assertJsonPath('problems.0', 'out_of_range:confidence');
    }

    #[Test]
    public function a_rule_cannot_be_activated_without_citing_an_accepted_text(): void
    {
        // A statutory figure computed from an uncited rule is an assertion, not a calculation.
        [$pack, $packVersion] = $this->packVersion();
        $rule = $this->rule($pack);
        $version = $this->draftVersion($pack, $rule, $packVersion);
        $this->review($pack, $rule, $version);

        $this->actingAs($this->approver())
            ->postJson($this->versionUrl($pack, $rule, $version).'/activation')
            ->assertStatus(422)
            ->assertJsonPath('problems.0', 'cites_no_accepted_text');
    }

    #[Test]
    public function activation_needs_the_password_again_and_then_freezes_the_rule(): void
    {
        [$pack, $packVersion] = $this->packVersion();
        $rule = $this->rule($pack);
        $version = $this->citedReviewedVersion($pack, $rule, $packVersion);

        $requested = $this->actingAs($this->approver())
            ->postJson($this->versionUrl($pack, $rule, $version).'/activation')
            ->assertCreated()
            ->assertJsonPath('data.operation', 'legal.rule_version.activate');

        $approval = Approval::query()->findOrFail($requested->json('data.approval_id'));
        $decided = $this->decide($approval);
        $url = $this->versionUrl($pack, $rule, $version).'/activate';

        $this->asToken($this->tokenFor($this->approver(), false), 'POST', $url, [
            'approval_id' => (int) $decided->id,
        ])->assertStatus(403)->assertJsonPath('error', 'reauth_required');

        self::assertSame(LegalRuleVersion::REVIEWED, $version->fresh()?->status);

        $this->asToken($this->tokenFor($this->approver()), 'POST', $url, [
            'approval_id' => (int) $decided->id,
        ])
            ->assertOk()
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.is_frozen', true);
    }

    /**
     * The law belongs to no company, so its acts are filed under none and name who did them instead.
     * What it then changes for one company is on that company's trail, under that company.
     */
    #[Test]
    public function putting_a_rule_in_force_replacing_it_and_refusing_one_are_each_on_the_one_trail(): void
    {
        [$pack, $packVersion] = $this->packVersion();
        $rule = $this->rule($pack);
        $first = $this->citedReviewedVersion($pack, $rule, $packVersion);
        $ask = fn (LegalRuleVersion $version): Approval => Approval::query()->findOrFail(
            $this->actingAs($this->approver())->postJson($this->versionUrl($pack, $rule, $version).'/activation')->assertCreated()->json('data.approval_id'),
        );
        $enact = fn (LegalRuleVersion $version, Approval $given): TestResponse => $this->asToken(
            $this->tokenFor($this->approver()), 'POST', $this->versionUrl($pack, $rule, $version).'/activate', ['approval_id' => (int) $given->id],
        );
        $enact($first, $this->decide($ask($first)))->assertOk();

        $next = $this->withACase(LegalRuleVersion::query()->findOrFail($this->actingAs($this->curator())->postJson($this->versionsUrl($pack, $rule), $this->versionPayload($packVersion, [
            'version_label' => '2026.06', 'effective_from' => '2026-06-01', 'supersedes_id' => (int) $first->id,
        ]))->assertCreated()->json('data.id')));
        $this->cite($pack, $rule, $next);
        $this->review($pack, $rule, $next);

        $turnedDown = $ask($next);
        app(ApprovalGate::class)->reject((int) $turnedDown->id, $this->approver(), (string) $turnedDown->payload_digest, 'Not yet');
        $enact($next, $turnedDown)->assertUnprocessable();
        self::assertNull(AuditLog::query()->where('action', 'legal.rule_version.superseded')->first(), 'a refusal replaces nothing');

        $enact($next, $this->decide($ask($next)))->assertOk();

        $trail = fn (string $action): Collection => AuditLog::query()->where('action', $action)->orderBy('id')->get();
        self::assertSame([(int) $first->id, (int) $next->id], $trail('legal.rule_version.activated')->pluck('subject_id')->map(static fn (string $id): int => (int) $id)->all());
        self::assertCount(1, $trail('legal.approval.refused'));
        self::assertCount(2, $trail('legal.approval.granted'));

        $replaced = $trail('legal.rule_version.superseded')->sole();
        self::assertSame([(int) $first->id, (int) $next->id], [(int) $replaced->subject_id, $replaced->context['superseded_by_id']]);

        foreach (['legal.rule_version.activated', 'legal.rule_version.superseded', 'legal.approval.granted', 'legal.approval.refused'] as $action) {
            self::assertSame([(int) $this->approver()->id], $trail($action)->pluck('user_id')->map(intval(...))->unique()->values()->all(), $action);
            self::assertSame([null], $trail($action)->pluck('company_id')->unique()->values()->all(), $action);
        }

        self::assertFalse(Schema::hasTable('legal_audit_logs'), 'there is one trail');
    }

    #[Test]
    public function the_evidence_cannot_be_taken_out_from_under_a_rule_in_force(): void
    {
        [$pack, $packVersion] = $this->packVersion();
        $rule = $this->rule($pack);
        $version = $this->activeVersion($pack, $rule, $packVersion);
        $cited = (int) $version->citations()->firstOrFail()->legal_source_version_id;

        $this->actingAs($this->curator())
            ->deleteJson($this->versionUrl($pack, $rule, $version)."/citations/{$cited}")
            ->assertStatus(422)
            ->assertJsonPath('problems.0', 'already_active');

        self::assertSame(1, $version->citations()->count());
    }

    #[Test]
    public function a_citation_may_be_added_and_removed_while_the_rule_is_a_draft(): void
    {
        [$pack, $packVersion] = $this->packVersion();
        $rule = $this->rule($pack);
        $version = $this->draftVersion($pack, $rule, $packVersion);
        $text = $this->acceptedText();

        $this->actingAs($this->curator())
            ->postJson($this->versionUrl($pack, $rule, $version).'/citations', [
                'legal_source_version_id' => (int) $text->id,
                'article_note' => 'Article 19(1)',
            ])
            ->assertCreated()
            ->assertJsonPath('data.article_note', 'Article 19(1)');

        $this->actingAs($this->curator())
            ->postJson($this->versionUrl($pack, $rule, $version).'/citations', [
                'legal_source_version_id' => (int) $text->id,
            ])
            ->assertStatus(422)
            ->assertJsonPath('problems.0', 'already_cited');

        $this->actingAs($this->curator())
            ->deleteJson($this->versionUrl($pack, $rule, $version)."/citations/{$text->id}")
            ->assertNoContent();

        self::assertSame(0, $version->citations()->count());
    }

    #[Test]
    public function a_simulation_answers_unknown_as_unknown_and_never_as_no(): void
    {
        // The claim this whole engine exists to make. A threshold nobody supplied a turnover for is
        // not a turnover under the threshold, and a client shown `no` would tell somebody they need
        // not register.
        [$pack, $packVersion] = $this->packVersion();
        $rule = $this->rule($pack);
        $version = $this->draftVersion($pack, $rule, $packVersion);
        $url = $this->versionUrl($pack, $rule, $version).'/simulate';
        $reader = $this->userWith([Permissions::LEGAL_VIEW]);

        $this->actingAs($reader)->postJson($url, ['evidence' => []])
            ->assertOk()
            ->assertJsonPath('data.answer', RuleEvaluator::UNKNOWN)
            ->assertJsonPath('data.missing', ['turnover_12m'])
            ->assertJsonPath('data.has_gaps', true)
            // Available for a draft on purpose, and labelled as one rather than read as a finding.
            ->assertJsonPath('data.version.status', LegalRuleVersion::DRAFT)
            ->assertJsonPath('data.version.is_active', false);

        $this->actingAs($reader)->postJson($url, [
            'evidence' => ['turnover_12m' => ['value' => '400000', 'unit' => 'currency:AED']],
        ])
            ->assertOk()
            ->assertJsonPath('data.answer', RuleEvaluator::YES)
            ->assertJsonPath('data.missing', [])
            ->assertJsonPath('data.has_gaps', false);

        $this->actingAs($reader)->postJson($url, [
            'evidence' => ['turnover_12m' => ['value' => '100000', 'unit' => 'currency:AED']],
        ])
            ->assertOk()
            ->assertJsonPath('data.answer', RuleEvaluator::NO);
    }

    #[Test]
    public function a_simulation_says_why_it_could_not_compare_rather_than_answering_no(): void
    {
        // Evidence in the wrong unit is not evidence of a smaller figure. The trace names the step.
        [$pack, $packVersion] = $this->packVersion();
        $rule = $this->rule($pack);
        $version = $this->draftVersion($pack, $rule, $packVersion);

        $response = $this->actingAs($this->userWith([Permissions::LEGAL_VIEW]))
            ->postJson($this->versionUrl($pack, $rule, $version).'/simulate', [
                'evidence' => ['turnover_12m' => ['value' => '400000', 'unit' => 'currency:USD']],
            ])
            ->assertOk()
            ->assertJsonPath('data.answer', RuleEvaluator::UNKNOWN);

        self::assertNotEmpty($response->json('data.refused'), 'the mismatch is reported, not swallowed');
        self::assertSame([], $response->json('data.missing'), 'the evidence was supplied; it could not be used');
    }

    #[Test]
    public function a_simulation_writes_nothing(): void
    {
        [$pack, $packVersion] = $this->packVersion();
        $rule = $this->rule($pack);
        $version = $this->draftVersion($pack, $rule, $packVersion);
        $before = $version->fresh()?->toArray();

        $this->actingAs($this->userWith([Permissions::LEGAL_VIEW]))
            ->postJson($this->versionUrl($pack, $rule, $version).'/simulate', [
                'evidence' => ['turnover_12m' => ['value' => '400000', 'unit' => 'currency:AED']],
            ])
            ->assertOk();

        self::assertSame($before, $version->fresh()?->toArray());
    }

    #[Test]
    public function a_rule_of_another_pack_reads_as_absent(): void
    {
        [$pack, $packVersion] = $this->packVersion();
        $other = $this->pack(['code' => 'AE.ct', 'topic' => 'corporate_tax']);
        $rule = $this->rule($pack);
        $version = $this->draftVersion($pack, $rule, $packVersion);

        $this->actingAs($this->curator())
            ->getJson("/api/v1/legal/packs/{$other->id}/rules/{$rule->id}")
            ->assertNotFound();

        $this->actingAs($this->curator())
            ->postJson("/api/v1/legal/packs/{$other->id}/rules/{$rule->id}/versions/{$version->id}/simulate")
            ->assertNotFound();
    }

    #[Test]
    public function a_rule_shows_its_citations_and_its_outcome_fields(): void
    {
        [$pack, $packVersion] = $this->packVersion();
        $rule = $this->rule($pack);
        $version = $this->citedReviewedVersion($pack, $rule, $packVersion);

        $this->actingAs($this->userWith([Permissions::LEGAL_VIEW]))
            ->getJson("/api/v1/legal/packs/{$pack->id}/rules/{$rule->id}")
            ->assertOk()
            ->assertJsonPath('data.versions.0.id', (int) $version->id)
            ->assertJsonPath('data.versions.0.citations.0.article_note', 'Article 19')
            // Each field carries its type and whether the kind requires it, so an editor can be
            // built without hard-coding the table on the client.
            ->assertJsonPath('meta.outcome_fields.amount', ['type' => 'decimal', 'required' => true])
            ->assertJsonPath('meta.outcome_fields.basis', ['type' => 'text', 'required' => false]);
    }

    // ------------------------------------------------------------- fixtures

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

    private function tokenFor(User $user, bool $confirmed = true): string
    {
        $plain = $user->createToken('Test device', $user->permissionKeys() ?: ['*'])->plainTextToken;

        $row = PersonalAccessToken::findToken($plain);
        self::assertInstanceOf(PersonalAccessToken::class, $row);

        $row->forceFill(['reauth_confirmed_at' => $confirmed ? now() : null])->save();

        return $plain;
    }

    /** @param  array<string, mixed>  $payload */
    private function asToken(string $token, string $method, string $uri, array $payload = []): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer '.$token)->json($method, $uri, $payload);
    }

    private function decide(Approval $approval): Approval
    {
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

    private function versionsUrl(CountryPack $pack, LegalRule $rule): string
    {
        return "/api/v1/legal/packs/{$pack->id}/rules/{$rule->id}/versions";
    }

    private function versionUrl(CountryPack $pack, LegalRule $rule, LegalRuleVersion $version): string
    {
        return $this->versionsUrl($pack, $rule)."/{$version->id}";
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
        $response = $this->actingAs($this->curator())
            ->postJson('/api/v1/legal/packs', $overrides + [
                'jurisdiction_id' => (int) $this->jurisdiction()->id,
                'topic' => 'value_added_tax',
                'code' => 'AE.vat',
                'title' => 'Value added tax',
                'title_ar' => 'ضريبة القيمة المضافة',
            ])
            ->assertCreated();

        return CountryPack::query()->findOrFail($response->json('data.id'));
    }

    /** @return array{CountryPack, CountryPackVersion} */
    private function packVersion(): array
    {
        $pack = $this->pack();

        $response = $this->actingAs($this->curator())
            ->postJson("/api/v1/legal/packs/{$pack->id}/versions", [
                'version_label' => '2026.01',
                'effective_from' => '2026-01-01',
            ])
            ->assertCreated();

        return [$pack, CountryPackVersion::query()->findOrFail($response->json('data.id'))];
    }

    /** @return array<string, mixed> */
    private function rulePayload(array $overrides = []): array
    {
        return $overrides + [
            'key' => 'vat.registration.mandatory_threshold',
            'kind' => 'registration_threshold',
            'title' => 'Mandatory registration threshold',
            'title_ar' => 'حد التسجيل الإلزامي',
        ];
    }

    private function rule(CountryPack $pack, array $overrides = []): LegalRule
    {
        $response = $this->actingAs($this->curator())
            ->postJson("/api/v1/legal/packs/{$pack->id}/rules", $this->rulePayload($overrides))
            ->assertCreated();

        return LegalRule::query()->findOrFail($response->json('data.id'));
    }

    /** @return array<string, mixed> */
    private function versionPayload(CountryPackVersion $packVersion, array $overrides = []): array
    {
        return $overrides + [
            'country_pack_version_id' => (int) $packVersion->id,
            'version_label' => '2026.01',
            'expression' => ['compare' => ['input' => 'turnover_12m', 'op' => '>=', 'value' => '375000']],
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
            'effective_from' => '2026-01-01',
        ];
    }

    private function draftVersion(CountryPack $pack, LegalRule $rule, CountryPackVersion $packVersion): LegalRuleVersion
    {
        $response = $this->actingAs($this->curator())
            ->postJson($this->versionsUrl($pack, $rule), $this->versionPayload($packVersion))
            ->assertCreated();

        return $this->withACase(LegalRuleVersion::query()->findOrFail($response->json('data.id')));
    }

    /** With nothing on record the limit cannot be said to be crossed, or not to be. */
    private function withACase(LegalRuleVersion $version): LegalRuleVersion
    {
        [$kept, $problems] = app(LegalRuleRegistry::class)->setCases($version, [
            ['name' => 'Nothing on record', 'evidence' => [], 'expects' => 'unknown'],
        ]);

        self::assertSame([], $problems);

        return $kept ?? $version;
    }

    private function review(CountryPack $pack, LegalRule $rule, LegalRuleVersion $version): void
    {
        $this->actingAs($this->curator())
            ->postJson($this->versionUrl($pack, $rule, $version).'/status', [
                'status' => LegalRuleVersion::REVIEWED,
            ])
            ->assertOk();
    }

    private function cite(CountryPack $pack, LegalRule $rule, LegalRuleVersion $version): void
    {
        $this->actingAs($this->curator())
            ->postJson($this->versionUrl($pack, $rule, $version).'/citations', [
                'legal_source_version_id' => (int) $this->acceptedText()->id,
                'article_note' => 'Article 19',
            ])
            ->assertCreated();
    }

    private function reviewedVersion(CountryPack $pack, LegalRule $rule, CountryPackVersion $packVersion): LegalRuleVersion
    {
        $version = $this->draftVersion($pack, $rule, $packVersion);
        $this->review($pack, $rule, $version);

        return $version->fresh() ?? $version;
    }

    private function citedReviewedVersion(CountryPack $pack, LegalRule $rule, CountryPackVersion $packVersion): LegalRuleVersion
    {
        $version = $this->draftVersion($pack, $rule, $packVersion);
        $this->cite($pack, $rule, $version);
        $this->review($pack, $rule, $version);

        return $version->fresh() ?? $version;
    }

    private function activeVersion(CountryPack $pack, LegalRule $rule, CountryPackVersion $packVersion): LegalRuleVersion
    {
        $version = $this->citedReviewedVersion($pack, $rule, $packVersion);

        [$approval] = app(LegalRuleRegistry::class)->requestActivation($version, $this->curator());
        self::assertInstanceOf(Approval::class, $approval);

        [$active, $problems] = app(LegalRuleRegistry::class)->activate(
            $version,
            $this->approver(),
            (int) $this->decide($approval)->id,
        );

        self::assertSame([], $problems);
        self::assertInstanceOf(LegalRuleVersion::class, $active);

        return $active;
    }

    private function acceptedText(): LegalSourceVersion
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

        /** @var LegalSourceVersion $version */
        $version = LegalSourceVersion::query()->create([
            'legal_source_id' => $source->id,
            'version_label' => '2026.01',
            'status' => LegalSourceVersion::ACCEPTED,
            'content_digest' => hash('sha256', $body),
            'normalised_digest' => hash('sha256', trim($body)),
            'original_text' => $body,
            'original_language' => 'ar',
            'effective_from' => '2026-01-01',
            // A rule enters into force only on a text somebody compared with the original.
            'verification_state' => LegalSourceVersion::HUMAN_VERIFIED,
            'reviewed_by' => $this->curator()->id,
            'reviewed_at' => now(),
            'recorded_by' => $this->curator()->id,
            'recorded_at' => now(),
        ]);

        return $version;
    }
}
