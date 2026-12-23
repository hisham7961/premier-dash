<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Legal\CountryPackRegistry;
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
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\PersonalAccessToken;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The compliance packs over HTTP: who may draft one, who may put one in front of a reader.
 *
 * `CountryPackRegistryTest` proves the rules. This proves the gates in front of them, which are a
 * separate claim: drafting what a country's law might say and publishing it as what the law *is* are
 * two different authorities, and the routes charge two different permissions for them.
 *
 * ## The reauth trap, written down because it has caught people
 *
 * `Reauthentication::isFresh(null)` returns **true** — a request with no Sanctum token at all has
 * nothing to be stale, so `EnsureRecentAuthentication` lets it through. `actingAs()` creates no
 * token, so a reauth test written with it passes for the wrong reason. Every request below that
 * touches a reauth route therefore goes through {@see self::asToken()} with a token whose
 * `reauth_confirmed_at` is set, or deliberately is not.
 */
final class CountryPackApiTest extends TestCase
{
    use RefreshDatabase;

    private ?User $curator = null;

    private ?User $approver = null;

    #[Test]
    public function reading_the_packs_costs_legal_view_and_nothing_less(): void
    {
        $outsider = $this->userWith([]);

        $this->actingAs($outsider)->getJson('/api/v1/legal/packs')->assertForbidden();
        $this->actingAs($outsider)->getJson('/api/v1/legal/rule-grammar')->assertForbidden();

        $reader = $this->userWith([Permissions::LEGAL_VIEW]);

        $this->actingAs($reader)->getJson('/api/v1/legal/packs')->assertOk();
        $this->actingAs($reader)->getJson('/api/v1/legal/rule-grammar')->assertOk();
    }

    #[Test]
    public function a_reader_cannot_draft_and_a_curator_cannot_publish(): void
    {
        // The two authorities §8 asks to be kept apart, each refused in the other's place.
        $pack = $this->pack();
        $version = $this->reviewedVersionWithARule($pack);
        $reader = $this->userWith([Permissions::LEGAL_VIEW]);

        $this->actingAs($reader)
            ->postJson('/api/v1/legal/packs', $this->packPayload())
            ->assertForbidden();

        $this->actingAs($this->curator())
            ->postJson("/api/v1/legal/packs/{$pack->id}/versions/{$version->id}/publication")
            ->assertForbidden();
    }

    #[Test]
    public function publishing_and_withdrawing_both_need_the_password_again(): void
    {
        // The test of which acts carry `reauth` is not how destructive they are but whether their
        // consequence leaves the building. These two are the moments a figure starts, and stops,
        // being shown to somebody as the law.
        $pack = $this->pack();
        $version = $this->reviewedVersionWithARule($pack);

        [$approval] = app(CountryPackRegistry::class)->requestPublication($version, $this->curator());
        self::assertInstanceOf(Approval::class, $approval);
        $decided = $this->decide($approval);

        $stale = $this->tokenFor($this->approver(), false);

        $this->asToken($stale, 'POST', "/api/v1/legal/packs/{$pack->id}/versions/{$version->id}/publish", [
            'approval_id' => (int) $decided->id,
        ])->assertStatus(403)->assertJsonPath('error', 'reauth_required');

        self::assertSame(CountryPackVersion::REVIEWED, $version->fresh()?->status);

        $fresh = $this->tokenFor($this->approver());

        $this->asToken($fresh, 'POST', "/api/v1/legal/packs/{$pack->id}/versions/{$version->id}/publish", [
            'approval_id' => (int) $decided->id,
        ])->assertOk()->assertJsonPath('data.is_active', true);

        $this->asToken($stale, 'POST', "/api/v1/legal/packs/{$pack->id}/versions/{$version->id}/withdraw", [
            'reason' => 'Superseded by a later decree.',
        ])->assertStatus(403)->assertJsonPath('error', 'reauth_required');

        self::assertSame(CountryPackVersion::ACTIVE, $version->fresh()?->status);
    }

    /**
     * Somebody told only that what they approved is not what is there can check neither. The two fingerprints
     * go with the refusal, whichever address gives it.
     */
    #[Test]
    public function an_approval_of_other_rules_is_refused_with_both_fingerprints(): void
    {
        $pack = $this->pack();
        $version = $this->reviewedVersionWithARule($pack);
        [$approval] = app(CountryPackRegistry::class)->requestPublication($version, $this->curator());
        self::assertInstanceOf(Approval::class, $approval);
        $decided = $this->decide($approval);

        // A second rule comes in after the approval was given.
        $this->ruleVersionFor($pack, $version);

        $refused = $this->asToken($this->tokenFor($this->approver()), 'POST', "/api/v1/legal/packs/{$pack->id}/versions/{$version->id}/publish", [
            'approval_id' => (int) $decided->id,
        ])->assertStatus(422)->assertJsonPath('digests.approved', $decided->payload_digest);

        self::assertContains('digest_mismatch', $refused->json('problems'));
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', (string) $refused->json('digests.now'));
        self::assertNotSame($decided->payload_digest, $refused->json('digests.now'));
        self::assertSame(CountryPackVersion::REVIEWED, $version->fresh()?->status);
        self::assertFalse((bool) $decided->fresh()?->wasConsumed(), 'nothing was done, so nothing was spent');

        // A refusal for another reason has nothing to put beside it.
        $this->asToken($this->tokenFor($this->approver()), 'POST', "/api/v1/legal/packs/{$pack->id}/versions/{$version->id}/publish", [
            'approval_id' => 999_999,
        ])->assertClientError()->assertJsonMissingPath('digests')->assertJsonPath('problems', ['dry_run_is_stale']);
    }

    #[Test]
    public function the_full_round_trip_moves_the_countrys_coverage(): void
    {
        $pack = $this->pack();

        self::assertSame(
            Jurisdiction::COVERAGE_UNKNOWN,
            $this->jurisdiction()->fresh()?->coverage_status,
            'a country with no pack claims nothing about itself',
        );

        $version = $this->reviewedVersionWithARule($pack);

        // Coverage tracks the pack at every step, not only at publication: a reviewed pack means
        // somebody has researched and reviewed this country's law, which is a different and true
        // thing to say from either "unknown" or "in force". What is *not* in force is reported
        // separately, by `is_active` on the version.
        self::assertSame('reviewed', $this->jurisdiction()->fresh()?->coverage_status);
        self::assertFalse($version->isActive());

        $requested = $this->actingAs($this->approver())
            ->postJson("/api/v1/legal/packs/{$pack->id}/versions/{$version->id}/publication")
            ->assertCreated()
            ->assertJsonPath('data.operation', 'legal.country_pack.publish');

        $approval = Approval::query()->findOrFail($requested->json('data.approval_id'));
        $decided = $this->decide($approval);

        $this->asToken(
            $this->tokenFor($this->approver()),
            'POST',
            "/api/v1/legal/packs/{$pack->id}/versions/{$version->id}/publish",
            ['approval_id' => (int) $decided->id],
        )
            ->assertOk()
            ->assertJsonPath('data.status', CountryPackVersion::ACTIVE)
            ->assertJsonPath('data.is_readable', true);

        self::assertSame('active', $this->jurisdiction()->fresh()?->coverage_status);

        // And withdrawing takes it back with a reason attached, rather than leaving a gap.
        $this->asToken(
            $this->tokenFor($this->approver()),
            'POST',
            "/api/v1/legal/packs/{$pack->id}/versions/{$version->id}/withdraw",
            ['reason' => 'The decree was repealed on 1 March.'],
        )
            ->assertOk()
            ->assertJsonPath('data.withdrawal_reason', 'The decree was repealed on 1 March.')
            ->assertJsonPath('data.is_active', false);

        self::assertSame(Jurisdiction::COVERAGE_UNKNOWN, $this->jurisdiction()->fresh()?->coverage_status);
    }

    #[Test]
    public function a_withdrawal_without_a_reason_is_refused(): void
    {
        // A reader who notices coverage drop needs an answer rather than a gap.
        $pack = $this->pack();
        $version = $this->publishedVersion($pack);

        $this->asToken(
            $this->tokenFor($this->approver()),
            'POST',
            "/api/v1/legal/packs/{$pack->id}/versions/{$version->id}/withdraw",
            [],
        )->assertStatus(422)->assertJsonValidationErrors('reason');

        self::assertSame(CountryPackVersion::ACTIVE, $version->fresh()?->status);
    }

    #[Test]
    public function coverage_cannot_be_set_through_any_of_these_endpoints(): void
    {
        // There is no route that takes it, and the field a client might reach for is not silently
        // dropped: the pack endpoints never accept it, so sending it changes nothing at all.
        $pack = $this->pack();

        $this->actingAs($this->curator())
            ->patchJson("/api/v1/legal/packs/{$pack->id}", [
                'title' => 'Value added tax (amended)',
                'coverage_status' => 'active',
            ])
            ->assertOk();

        self::assertSame(Jurisdiction::COVERAGE_UNKNOWN, $this->jurisdiction()->fresh()?->coverage_status);
        self::assertSame('Value added tax (amended)', $pack->fresh()?->title);
    }

    #[Test]
    public function a_pack_does_not_change_country_topic_or_whether_it_is_synthetic(): void
    {
        // Declared in the request rules so the registry's refusal is what a client meets, rather than
        // `validated()` dropping them and the request quietly succeeding while ignoring half of it.
        $pack = $this->pack();
        $other = Jurisdiction::query()->create([
            'code' => 'SA',
            'level' => 'country',
            'country_code' => 'SA',
            'name' => 'Saudi Arabia',
            'name_ar' => 'السعودية',
            'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
            'created_by' => $this->curator()->id,
        ]);

        $response = $this->actingAs($this->curator())
            ->patchJson("/api/v1/legal/packs/{$pack->id}", [
                'jurisdiction_id' => (int) $other->id,
                'topic' => 'corporate_tax',
                'test_only' => true,
            ])
            ->assertStatus(422);

        self::assertSame([
            'a_pack_does_not_change_country',
            'a_pack_does_not_change_topic',
            'a_synthetic_pack_does_not_become_a_real_one',
        ], $response->json('problems'));
    }

    #[Test]
    public function a_version_cannot_be_marked_active_by_hand(): void
    {
        $pack = $this->pack();
        $version = $this->reviewedVersionWithARule($pack);

        $this->actingAs($this->curator())
            ->postJson("/api/v1/legal/packs/{$pack->id}/versions/{$version->id}/status", [
                'status' => CountryPackVersion::ACTIVE,
            ])
            ->assertStatus(422)
            ->assertJsonPath('problems.0', 'not_reachable_without_an_approval:active');

        self::assertSame(CountryPackVersion::REVIEWED, $version->fresh()?->status);
    }

    #[Test]
    public function a_version_of_another_pack_reads_as_absent(): void
    {
        $pack = $this->pack();
        $other = $this->pack(['code' => 'AE.ct', 'topic' => 'corporate_tax']);
        $version = $this->reviewedVersionWithARule($other);

        $this->actingAs($this->curator())
            ->postJson("/api/v1/legal/packs/{$pack->id}/versions/{$version->id}/status", [
                'status' => CountryPackVersion::DRAFT,
            ])
            ->assertNotFound();
    }

    #[Test]
    public function the_list_hides_synthetic_packs_until_a_curator_asks_for_them(): void
    {
        $this->pack();
        $this->pack(['code' => 'AE.vat.fixture', 'topic' => 'corporate_tax', 'test_only' => true]);

        $reader = $this->userWith([Permissions::LEGAL_VIEW]);

        $this->actingAs($reader)->getJson('/api/v1/legal/packs')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.test_only', false);

        $this->actingAs($reader)->getJson('/api/v1/legal/packs?include=synthetic')
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    #[Test]
    public function the_coverage_view_lists_every_topic_including_the_unresearched_ones(): void
    {
        // §4: no coverage means unknown, not compliance. A topic nobody has looked at has to appear
        // saying so, rather than be absent from a list a reader could mistake for complete.
        $pack = $this->pack();
        $this->publishedVersion($pack);

        $response = $this->actingAs($this->userWith([Permissions::LEGAL_VIEW]))
            ->getJson("/api/v1/legal/jurisdictions/{$this->jurisdiction()->id}/coverage")
            ->assertOk()
            ->assertJsonPath('data.jurisdiction.coverage_status', 'active')
            ->assertJsonPath('data.jurisdiction.has_coverage', true);

        $topics = collect($response->json('data.topics'));

        self::assertCount(count(CountryPack::TOPICS), $topics, 'every known topic, not only the covered ones');

        $vat = $topics->firstWhere('topic', 'value_added_tax');
        self::assertSame(CountryPackVersion::ACTIVE, $vat['status']);
        self::assertTrue($vat['has_content']);

        $untouched = $topics->firstWhere('topic', 'corporate_tax');
        self::assertNull($untouched['pack_id']);
        self::assertNull($untouched['status'], 'absent law reads as nothing, never as a zero');
        self::assertFalse($untouched['has_content']);
    }

    #[Test]
    public function a_synthetic_pack_never_claims_a_topic_is_covered(): void
    {
        $pack = $this->pack(['code' => 'AE.vat.fixture', 'test_only' => true]);
        $this->publishedVersion($pack);

        $response = $this->actingAs($this->userWith([Permissions::LEGAL_VIEW]))
            ->getJson("/api/v1/legal/jurisdictions/{$this->jurisdiction()->id}/coverage")
            ->assertOk()
            // Published, and the country is still unknown: a fixture is not evidence.
            ->assertJsonPath('data.jurisdiction.coverage_status', Jurisdiction::COVERAGE_UNKNOWN)
            ->assertJsonPath('data.jurisdiction.has_coverage', false);

        $vat = collect($response->json('data.topics'))->firstWhere('topic', 'value_added_tax');

        self::assertTrue($vat['test_only']);
        self::assertSame(CountryPackVersion::ACTIVE, $vat['status']);
        self::assertFalse($vat['has_content'], 'the pack is live and still holds no law');
    }

    #[Test]
    public function the_pack_response_carries_the_countrys_coverage_so_a_client_need_not_guess(): void
    {
        $pack = $this->pack();

        $this->actingAs($this->userWith([Permissions::LEGAL_VIEW]))
            ->getJson("/api/v1/legal/packs/{$pack->id}")
            ->assertOk()
            ->assertJsonPath('data.jurisdiction.coverage_status', Jurisdiction::COVERAGE_UNKNOWN)
            ->assertJsonStructure(['data' => ['versions'], 'meta' => ['note']]);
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

    /** A token whose re-authentication is fresh, or deliberately is not. */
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

    /** @return array<string, mixed> */
    private function packPayload(array $overrides = []): array
    {
        return $overrides + [
            'jurisdiction_id' => (int) $this->jurisdiction()->id,
            'topic' => 'value_added_tax',
            'code' => 'AE.vat',
            'title' => 'Value added tax',
            'title_ar' => 'ضريبة القيمة المضافة',
        ];
    }

    private function pack(array $overrides = []): CountryPack
    {
        $response = $this->actingAs($this->curator())
            ->postJson('/api/v1/legal/packs', $this->packPayload($overrides))
            ->assertCreated();

        return CountryPack::query()->findOrFail($response->json('data.id'));
    }

    /**
     * A reviewed version carrying one rule, which is the least a publication needs.
     *
     * A pack with no rules cannot be published — `carries_no_rules` — because an empty pack marked
     * active would move a country's coverage to "active" on the strength of nothing.
     */
    private function reviewedVersionWithARule(CountryPack $pack): CountryPackVersion
    {
        $response = $this->actingAs($this->curator())
            ->postJson("/api/v1/legal/packs/{$pack->id}/versions", [
                'version_label' => '2026.01',
                'effective_from' => '2026-01-01',
            ])
            ->assertCreated();

        $version = CountryPackVersion::query()->findOrFail($response->json('data.id'));

        $this->ruleVersionFor($pack, $version);

        $this->actingAs($this->curator())
            ->postJson("/api/v1/legal/packs/{$pack->id}/versions/{$version->id}/status", [
                'status' => CountryPackVersion::REVIEWED,
            ])
            ->assertOk();

        $this->actingAs($this->curator())
            ->postJson("/api/v1/legal/packs/{$pack->id}/versions/{$version->id}/dry-run")
            ->assertCreated()
            ->assertJsonPath('data.verdict', 'passed');

        return $version->fresh() ?? $version;
    }

    private function publishedVersion(CountryPack $pack): CountryPackVersion
    {
        $version = $this->reviewedVersionWithARule($pack);

        [$approval] = app(CountryPackRegistry::class)->requestPublication($version, $this->curator());
        self::assertInstanceOf(Approval::class, $approval);

        [$published, $problems] = app(CountryPackRegistry::class)->publish(
            $version,
            $this->approver(),
            (int) $this->decide($approval)->id,
        );

        self::assertSame([], $problems);
        self::assertInstanceOf(CountryPackVersion::class, $published);

        return $published;
    }

    /** One rule version under a pack version, built through the models the registry writes. */
    private function ruleVersionFor(CountryPack $pack, CountryPackVersion $packVersion): LegalRuleVersion
    {
        static $sequence = 0;
        $sequence++;

        /** @var LegalRule $rule */
        $rule = LegalRule::query()->create([
            'country_pack_id' => $pack->id,
            'key' => 'vat.registration.threshold_'.$sequence,
            'kind' => 'registration_threshold',
            'title' => 'Mandatory registration threshold',
            'title_ar' => 'حد التسجيل الإلزامي',
            'created_by' => $this->curator()->id,
        ]);

        $expression = ['compare' => ['input' => 'turnover_12m', 'op' => '>=', 'value' => '375000']];

        /** @var LegalRuleVersion $version */
        $version = LegalRuleVersion::query()->create([
            'legal_rule_id' => $rule->id,
            'country_pack_version_id' => $packVersion->id,
            'version_label' => '2026.01',
            'status' => LegalRuleVersion::DRAFT,
            'expression' => $expression,
            'expression_digest' => hash('sha256', json_encode($expression, JSON_THROW_ON_ERROR)),
            'inputs' => [
                'turnover_12m' => ['type' => 'decimal', 'source' => 'derived', 'unit' => 'currency:AED'],
            ],
            'outcome' => ['amount' => '375000', 'unit' => 'currency:AED', 'measured_over' => 'rolling_12_months'],
            'effective_from' => '2026-01-01',
            'provenance' => LegalRuleVersion::HUMAN,
            'recorded_by' => $this->curator()->id,
            'recorded_at' => now(),
        ]);

        $version->citations()->create([
            'legal_source_version_id' => $this->acceptedText()->id,
            'article_note' => 'Article 19',
        ]);

        return $version;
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
