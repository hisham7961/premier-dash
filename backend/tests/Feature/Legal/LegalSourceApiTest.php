<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\SourceDigest;
use App\Models\Approval;
use App\Models\Jurisdiction;
use App\Models\LegalAuthority;
use App\Models\LegalSource;
use App\Models\LegalSourceVersion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\PersonalAccessToken;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The source registry over HTTP: who may register a source, who may put its text in force.
 *
 * `SourceRegistryTest` proves the rules. This proves the three gates in front of them, which are a
 * separate claim and the one §8 actually makes: describing where a law is published, deciding that
 * the source is trustworthy, and sending this platform onto somebody's network are three different
 * authorities, and the routes charge three different permissions for them.
 *
 * ## Why every test here carries a real bearer token
 *
 * `Reauthentication::isFresh(null)` returns **true** — a request with no Sanctum token at all has
 * nothing to be stale, so `EnsureRecentAuthentication` lets it through. `actingAs()` creates no
 * token, so a reauth test written with it passes for the wrong reason. Every request below that
 * touches a reauth route therefore goes through {@see self::asToken()} with a token whose
 * `reauth_confirmed_at` is set, or deliberately is not.
 */
final class LegalSourceApiTest extends TestCase
{
    use RefreshDatabase;

    // ── The three gates ──────────────────────────────────────────────────────────────

    #[Test]
    public function the_registry_is_refused_without_legal_view(): void
    {
        $this->seedPermissions();
        $reader = $this->userWith([Permissions::DASHBOARD_VIEW]);

        $this->actingAs($reader)->getJson('/api/v1/legal/sources')->assertForbidden();
        $this->actingAs($reader)->postJson('/api/v1/legal/sources/normalise', ['text' => 'a'])->assertForbidden();
    }

    #[Test]
    public function reading_the_registry_costs_nothing_beyond_legal_view(): void
    {
        $this->seedPermissions();
        $this->source();

        $response = $this->actingAs($this->userWith([Permissions::LEGAL_VIEW]))
            ->getJson('/api/v1/legal/sources');

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Federal Tax Authority')
            ->assertJsonPath('data.0.is_citable', false)
            ->assertJsonPath('data.0.fetch_allowed', false)
            // A registry that lists a country can be read as a country that is covered. §6 and §8
            // both insist on the difference, so the list says so rather than leaving it to be
            // noticed.
            ->assertJsonStructure(['meta' => ['kinds', 'trust_tiers', 'review_states', 'monitoring_states', 'coverage_note']]);

        self::assertNotSame('', (string) $response->json('meta.coverage_note'));
    }

    #[Test]
    public function a_reader_may_not_register_a_source_and_a_curator_may_not_accept_one(): void
    {
        $this->seedPermissions();
        $source = $this->source();
        $payload = $this->sourcePayload();

        // Reading the law is not describing where it comes from.
        $reader = $this->userWith([Permissions::LEGAL_VIEW]);
        $this->actingAs($reader)->postJson('/api/v1/legal/sources', $payload)->assertForbidden();

        // And describing where it comes from is not deciding that the source is trustworthy. §8
        // separates the two, and the routes charge separately for them.
        $curator = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_JURISDICTIONS]);
        $this->actingAs($curator)
            ->postJson("/api/v1/legal/sources/{$source->id}/review", ['review_state' => 'accepted'])
            ->assertForbidden();

        // Nor is either of them permission to put this platform on somebody's network.
        $this->asToken($this->tokenFor($curator), 'put', "/api/v1/legal/sources/{$source->id}/fetch-permission", [
            'fetch_allowed' => true,
        ])->assertForbidden();
    }

    #[Test]
    public function putting_a_text_in_force_asks_for_the_password_again(): void
    {
        $this->seedPermissions();
        [$version, $approver] = $this->versionAwaitingAcceptance();
        $approval = $this->approvalFor($version, $approver);

        $stale = $this->tokenFor($approver, confirmed: false);

        $this->asToken($stale, 'post', $this->acceptUrl($version), ['approval_id' => $approval->id])
            ->assertStatus(403)
            ->assertJsonPath('error', 'reauth_required');

        self::assertSame(
            LegalSourceVersion::DRAFT,
            $version->fresh()?->status,
            'a refused re-authentication must leave nothing in force',
        );

        $this->asToken($this->tokenFor($approver), 'post', $this->acceptUrl($version), [
            'approval_id' => $approval->id,
        ])->assertOk()->assertJsonPath('data.status', LegalSourceVersion::ACCEPTED);
    }

    #[Test]
    public function taking_a_text_out_of_force_asks_for_the_password_again(): void
    {
        $this->seedPermissions();
        [$accepted, $approver] = $this->acceptedVersion();

        $this->asToken($this->tokenFor($approver, confirmed: false), 'post', $this->withdrawUrl($accepted), [
            'reason' => 'Accepted in error.',
        ])->assertStatus(403)->assertJsonPath('error', 'reauth_required');

        self::assertSame(LegalSourceVersion::ACCEPTED, $accepted->fresh()?->status);

        $this->asToken($this->tokenFor($approver), 'post', $this->withdrawUrl($accepted), [
            'reason' => 'Accepted in error.',
        ])->assertOk()->assertJsonPath('data.status', LegalSourceVersion::WITHDRAWN);
    }

    #[Test]
    public function permitting_a_fetch_asks_for_the_password_again_and_says_it_is_read_only(): void
    {
        $this->seedPermissions();
        $source = $this->source();
        $settings = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_SETTINGS]);

        // Accept the source first: `allowFetch` refuses one nobody has accepted.
        $this->acceptSource($source);

        $url = "/api/v1/legal/sources/{$source->id}/fetch-permission";

        $this->asToken($this->tokenFor($settings, confirmed: false), 'put', $url, ['fetch_allowed' => true])
            ->assertStatus(403)
            ->assertJsonPath('error', 'reauth_required');

        self::assertFalse((bool) $source->fresh()?->fetch_allowed);

        $response = $this->asToken($this->tokenFor($settings), 'put', $url, ['fetch_allowed' => true]);

        $response->assertOk()->assertJsonPath('data.fetch_allowed', true);
        self::assertNotSame('', (string) $response->json('meta.note'), '§8: the fetch is read-only, said out loud');

        $this->assertDatabaseHas('audit_logs', ['action' => 'legal.source.fetch_permission']);
    }

    // ── Registering ──────────────────────────────────────────────────────────────────

    #[Test]
    public function registering_a_source_answers_201_and_leaves_it_uncitable(): void
    {
        $this->seedPermissions();

        $response = $this->actingAs($this->curator())
            ->postJson('/api/v1/legal/sources', $this->sourcePayload());

        $response->assertStatus(201)
            ->assertJsonPath('data.review_state', LegalSource::PROPOSED)
            ->assertJsonPath('data.is_citable', false)
            ->assertJsonPath('data.fetch_host', 'tax.example.gov')
            ->assertJsonPath('data.fetch_allowed', false)
            ->assertJsonPath('data.versions_count', 0);

        $this->assertDatabaseHas('audit_logs', ['action' => 'legal.source.registered']);
    }

    #[Test]
    public function the_audit_trail_records_the_host_and_not_the_url(): void
    {
        $this->seedPermissions();

        $this->actingAs($this->curator())->postJson('/api/v1/legal/sources', $this->sourcePayload([
            // A path that carries something §8 asks to keep out of a log.
            'url' => 'https://tax.example.gov/vat?session=abc123',
        ]))->assertStatus(201);

        $context = (string) DB::table('audit_logs')
            ->where('action', 'legal.source.registered')
            ->value('context');

        self::assertStringContainsString('tax.example.gov', $context);
        self::assertStringNotContainsString('session=abc123', $context, '§8 asks for redacted logs');
    }

    #[Test]
    public function a_url_nobody_could_follow_is_refused_with_its_reason(): void
    {
        $this->seedPermissions();

        $this->actingAs($this->curator())
            ->postJson('/api/v1/legal/sources', $this->sourcePayload(['url' => 'https://169.254.169.254/latest/']))
            ->assertStatus(422)
            ->assertJsonPath('problems', ['not_a_url:url']);
    }

    #[Test]
    public function an_unknown_jurisdiction_is_a_404_and_an_unknown_kind_is_a_422(): void
    {
        $this->seedPermissions();

        // The difference matters to a form: one is "you named a thing that is not there", the other
        // is "what you sent cannot be right".
        $this->actingAs($this->curator())
            ->postJson('/api/v1/legal/sources', $this->sourcePayload(['jurisdiction_id' => 999999]))
            ->assertStatus(404)
            ->assertJsonPath('problems', ['unknown:jurisdiction']);

        $this->actingAs($this->curator())
            ->postJson('/api/v1/legal/sources', $this->sourcePayload(['kind' => 'rumour']))
            ->assertStatus(422)
            ->assertJsonPath('problems', ['unknown:kind']);
    }

    #[Test]
    public function moving_the_url_says_in_the_answer_that_the_fetch_permission_went_with_it(): void
    {
        $this->seedPermissions();
        $source = $this->source();
        $this->acceptSource($source);

        $settings = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_SETTINGS]);
        $this->asToken($this->tokenFor($settings), 'put', "/api/v1/legal/sources/{$source->id}/fetch-permission", [
            'fetch_allowed' => true,
        ])->assertOk();

        $response = $this->actingAs($this->curator())
            ->patchJson("/api/v1/legal/sources/{$source->id}", ['url' => 'https://elsewhere.example.gov/vat']);

        $response->assertOk()
            ->assertJsonPath('data.fetch_host', 'elsewhere.example.gov')
            ->assertJsonPath('data.fetch_allowed', false);

        // Silently withdrawing it would leave somebody believing the monitor still reads this
        // source. A note is the whole difference between a safe default and a surprise.
        self::assertNotSame('', (string) $response->json('meta.note'));
    }

    #[Test]
    public function reviewing_the_same_state_twice_is_a_409_not_a_second_decision(): void
    {
        $this->seedPermissions();
        $source = $this->source();
        $approver = $this->approver();

        $this->actingAs($approver)
            ->postJson("/api/v1/legal/sources/{$source->id}/review", ['review_state' => 'accepted'])
            ->assertOk()
            ->assertJsonPath('data.is_citable', true);

        $this->actingAs($approver)
            ->postJson("/api/v1/legal/sources/{$source->id}/review", ['review_state' => 'accepted'])
            ->assertStatus(409)
            ->assertJsonPath('problems', ['already:accepted']);
    }

    // ── Versions ─────────────────────────────────────────────────────────────────────

    #[Test]
    public function recording_a_version_answers_201_with_digests_the_caller_did_not_choose(): void
    {
        $this->seedPermissions();
        $source = $this->source();
        $text = 'Article 3. The rate is 5%.';

        $response = $this->actingAs($this->curator())
            ->postJson("/api/v1/legal/sources/{$source->id}/versions", [
                'version_label' => 'Decree-Law 47 of 2022',
                'original_text' => $text,
                'effective_from' => '2026-01-01',
                // Ignored. §8 asks for a checksum, and a checksum the caller supplied is a claim
                // about a checksum.
                'content_digest' => str_repeat('f', 64),
            ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.status', LegalSourceVersion::DRAFT)
            ->assertJsonPath('data.is_frozen', false)
            ->assertJsonPath('data.is_citable', false)
            ->assertJsonPath('data.content_digest', SourceDigest::content($text))
            ->assertJsonPath('data.normalised_digest', SourceDigest::normalised($text))
            ->assertJsonPath('data.approval_id', null);

        $this->assertDatabaseHas('audit_logs', ['action' => 'legal.source_version.recorded']);
    }

    #[Test]
    public function the_audit_trail_of_a_version_carries_its_digest_and_not_its_text(): void
    {
        $this->seedPermissions();
        $source = $this->source();

        $this->actingAs($this->curator())
            ->postJson("/api/v1/legal/sources/{$source->id}/versions", [
                'version_label' => 'v1',
                'original_text' => 'Article 3. A sentence that must not be copied into every log row.',
            ])->assertStatus(201);

        $context = (string) DB::table('audit_logs')
            ->where('action', 'legal.source_version.recorded')
            ->value('context');

        self::assertStringNotContainsString('must not be copied', $context);
        self::assertStringContainsString(
            SourceDigest::content('Article 3. A sentence that must not be copied into every log row.'),
            $context,
        );
    }

    #[Test]
    public function asking_to_accept_a_version_returns_an_approval_and_not_an_acceptance(): void
    {
        $this->seedPermissions();
        [$version, $approver] = $this->versionAwaitingAcceptance();

        $response = $this->actingAs($approver)->postJson($this->acceptanceUrl($version));

        $response->assertStatus(201)
            ->assertJsonPath('data.operation', ApprovalOperation::SOURCE_ACCEPT)
            ->assertJsonPath('data.status', Approval::PENDING)
            ->assertJsonPath('data.payload_digest', (string) $this->pendingApproval()->payload_digest);

        self::assertSame(
            LegalSourceVersion::DRAFT,
            $version->fresh()?->status,
            'asking is not deciding: §8 activates only when the approval is valid',
        );

        $this->assertDatabaseHas('audit_logs', ['action' => 'legal.source_version.acceptance_requested']);
    }

    #[Test]
    public function accepting_without_an_approval_that_exists_is_a_404(): void
    {
        $this->seedPermissions();
        [$version, $approver] = $this->versionAwaitingAcceptance();

        $this->asToken($this->tokenFor($approver), 'post', $this->acceptUrl($version), ['approval_id' => 999999])
            ->assertStatus(404)
            ->assertJsonPath('problems', ['unknown:approval']);
    }

    #[Test]
    public function accepting_on_an_approval_for_other_words_is_refused(): void
    {
        $this->seedPermissions();
        [$version, $approver] = $this->versionAwaitingAcceptance();
        $approval = $this->approvalFor($version, $approver);

        // The draft is edited after the approval was granted — which a draft permits on purpose,
        // and which is exactly why §4 binds the approval to the digest rather than to the row.
        $this->actingAs($this->curator());
        $version->forceFill([
            'original_text' => 'Article 3. The rate is 9%.',
            'content_digest' => SourceDigest::content('Article 3. The rate is 9%.'),
            'normalised_digest' => SourceDigest::normalised('Article 3. The rate is 9%.'),
        ])->save();

        $this->asToken($this->tokenFor($approver), 'post', $this->acceptUrl($version), [
            'approval_id' => $approval->id,
        ])->assertStatus(422)->assertJsonPath('problems', ['digest_mismatch']);

        self::assertSame(LegalSourceVersion::DRAFT, $version->fresh()?->status);
    }

    #[Test]
    public function an_accepted_version_reads_as_frozen_and_the_answer_says_so(): void
    {
        $this->seedPermissions();
        [$version, $approver] = $this->versionAwaitingAcceptance();
        $approval = $this->approvalFor($version, $approver);

        $response = $this->asToken($this->tokenFor($approver), 'post', $this->acceptUrl($version), [
            'approval_id' => $approval->id,
        ]);

        $response->assertOk()
            ->assertJsonPath('data.status', LegalSourceVersion::ACCEPTED)
            ->assertJsonPath('data.is_frozen', true)
            ->assertJsonPath('data.is_citable', true)
            ->assertJsonPath('data.approval_id', (int) $approval->id)
            ->assertJsonPath('data.effective_from', '2026-01-01');

        self::assertNotSame('', (string) $response->json('meta.note'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'legal.source_version.accepted']);
    }

    #[Test]
    public function rejecting_a_version_keeps_its_words_and_refuses_a_second_rejection(): void
    {
        $this->seedPermissions();
        [$version, $approver] = $this->versionAwaitingAcceptance();

        $this->actingAs($approver)
            ->postJson($this->rejectUrl($version), ['note' => 'Superseded before it was recorded.'])
            ->assertOk()
            ->assertJsonPath('data.status', LegalSourceVersion::REJECTED)
            ->assertJsonPath('data.original_text', 'Article 3. The rate is 5%.')
            ->assertJsonPath('data.is_citable', false);

        $this->actingAs($approver)
            ->postJson($this->rejectUrl($version), [])
            ->assertStatus(409)
            ->assertJsonPath('problems', ['not_awaiting_acceptance']);
    }

    #[Test]
    public function withdrawing_a_version_needs_a_reason_and_records_it_beside_the_row(): void
    {
        $this->seedPermissions();
        [$accepted, $approver] = $this->acceptedVersion();

        $this->asToken($this->tokenFor($approver), 'post', $this->withdrawUrl($accepted), ['reason' => ''])
            ->assertStatus(422);

        $response = $this->asToken($this->tokenFor($approver), 'post', $this->withdrawUrl($accepted), [
            'reason' => 'The authority republished it under another number.',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.status', LegalSourceVersion::WITHDRAWN)
            // The words stay readable. §8 asks that version history be preserved, and a rule that
            // cited this still cites it.
            ->assertJsonPath('data.original_text', 'Article 3. The rate is 5%.');

        self::assertNotSame('', (string) $response->json('meta.note'));

        // The reason is in the audit trail and not on the row, because the row is frozen and
        // editing it to record why it was withdrawn is the retroactive rewriting §30 forbids.
        $context = (string) DB::table('audit_logs')
            ->where('action', 'legal.source_version.withdrawn')
            ->value('context');

        self::assertStringContainsString('republished it under another number', $context);
        self::assertNull($accepted->fresh()?->source_note);
    }

    #[Test]
    public function a_version_asked_for_under_the_wrong_source_is_not_found(): void
    {
        $this->seedPermissions();
        [$version, $approver] = $this->versionAwaitingAcceptance();
        $other = $this->source(['name' => 'Another authority']);

        // The id alone is not an address. Were the pair unchecked, a client could reach any version
        // through any source and the history would read as that source's.
        $this->actingAs($approver)
            ->postJson("/api/v1/legal/sources/{$other->id}/versions/{$version->id}/acceptance")
            ->assertStatus(404);
    }

    // ── Reading ──────────────────────────────────────────────────────────────────────

    #[Test]
    public function a_source_reads_with_its_whole_history_newest_first(): void
    {
        $this->seedPermissions();
        [$accepted, $approver] = $this->acceptedVersion();
        $source = $accepted->source;
        self::assertInstanceOf(LegalSource::class, $source);

        $this->actingAs($this->curator())
            ->postJson("/api/v1/legal/sources/{$source->id}/versions", [
                'version_label' => 'as amended 2027',
                'original_text' => 'Article 3. The rate is 9%.',
                'effective_from' => '2027-01-01',
                'change_kind' => 'amendment',
                'supersedes_id' => $accepted->id,
            ])->assertStatus(201);

        $response = $this->actingAs($this->userWith([Permissions::LEGAL_VIEW]))
            ->getJson("/api/v1/legal/sources/{$source->id}");

        $response->assertOk()
            ->assertJsonCount(2, 'data.versions')
            ->assertJsonPath('data.versions.0.effective_from', '2027-01-01')
            ->assertJsonPath('data.versions.1.effective_from', '2026-01-01');
    }

    #[Test]
    public function a_source_that_names_a_jurisdiction_and_an_authority_reads_with_both(): void
    {
        $this->seedPermissions();

        $jurisdiction = Jurisdiction::query()->create([
            'code' => 'AE-DU', 'level' => 'emirate', 'country_code' => 'AE',
            'name' => 'Dubai', 'name_ar' => 'دبي',
        ]);

        $authority = LegalAuthority::query()->create([
            'jurisdiction_id' => $jurisdiction->id, 'code' => 'AE-FTA', 'kind' => 'tax',
            'name' => 'Federal Tax Authority', 'name_ar' => 'الهيئة الاتحادية للضرائب',
        ]);

        $source = $this->source([
            'jurisdiction_id' => $jurisdiction->id,
            'authority_id' => $authority->id,
        ]);

        // Both endpoints eager-load these relations, and an eager load that names a column the
        // table does not have answers with a Postgres error rather than a row — a 500, and only on
        // the rows that actually have an authority. `EagerLoadColumnTest` caught exactly that here;
        // this is the test that exercises it through a request.
        $reader = $this->userWith([Permissions::LEGAL_VIEW]);

        $this->actingAs($reader)->getJson('/api/v1/legal/sources')
            ->assertOk()
            ->assertJsonPath('data.0.jurisdiction.code', 'AE-DU')
            ->assertJsonPath('data.0.jurisdiction.level', 'emirate')
            ->assertJsonPath('data.0.authority.name', 'Federal Tax Authority')
            ->assertJsonPath('data.0.authority.name_ar', 'الهيئة الاتحادية للضرائب');

        $this->actingAs($reader)->getJson("/api/v1/legal/sources/{$source->id}")
            ->assertOk()
            ->assertJsonPath('data.authority.id', (int) $authority->id)
            ->assertJsonPath('data.jurisdiction.name_ar', 'دبي');
    }

    #[Test]
    public function the_registry_filters_by_country_kind_and_review_state(): void
    {
        $this->seedPermissions();
        $accepted = $this->source(['country_code' => 'AE', 'name' => 'FTA']);
        $this->acceptSource($accepted);
        $this->source(['country_code' => 'KW', 'name' => 'Ministry of Finance', 'kind' => 'ministry']);

        $reader = $this->userWith([Permissions::LEGAL_VIEW]);

        $this->actingAs($reader)->getJson('/api/v1/legal/sources?country=ae')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'FTA');

        $this->actingAs($reader)->getJson('/api/v1/legal/sources?kind=ministry')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Ministry of Finance');

        $this->actingAs($reader)->getJson('/api/v1/legal/sources?review_state=proposed')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Ministry of Finance');
    }

    #[Test]
    public function the_normaliser_shows_what_the_change_detector_compares(): void
    {
        $this->seedPermissions();

        // Being told "this is an amendment" without being able to see what was compared makes the
        // hash an oracle. §8 asks for detection by normalised hash; this is how a reviewer checks it.
        //
        // The right-to-left mark sits *inside* the sentence rather than at its end on purpose:
        // Laravel's `TrimStrings` already strips an invisible at either edge, so a mark placed last
        // would be gone before the controller saw it and this would prove the middleware rather
        // than the normaliser.
        $text = "المادة  ٣:\u{200F}  النسبة ٥٪";

        $response = $this->actingAs($this->userWith([Permissions::LEGAL_VIEW]))
            ->postJson('/api/v1/legal/sources/normalise', ['text' => $text]);

        $response->assertOk()
            ->assertJsonPath('data.content_digest', SourceDigest::content($text))
            ->assertJsonPath('data.normalised_digest', SourceDigest::normalised($text));

        $normalised = (string) $response->json('data.normalised_text');

        self::assertStringContainsString('3', $normalised, 'Arabic-Indic digits fold to ASCII');
        self::assertStringNotContainsString("\u{200F}", $normalised, 'invisible marks are stripped');
        self::assertNotSame('', (string) $response->json('meta.note'));

        // The two digests differ, which is the whole point of keeping both: one says the bytes
        // changed, the other says the words did.
        self::assertNotSame(
            (string) $response->json('data.content_digest'),
            (string) $response->json('data.normalised_digest'),
        );
    }

    #[Test]
    public function an_unknown_source_is_a_404_on_every_route_that_names_one(): void
    {
        $this->seedPermissions();
        $approver = $this->approver();

        $this->actingAs($this->userWith([Permissions::LEGAL_VIEW]))
            ->getJson('/api/v1/legal/sources/999999')->assertStatus(404);

        $this->actingAs($this->curator())
            ->patchJson('/api/v1/legal/sources/999999', ['name' => 'x'])->assertStatus(404);

        $this->actingAs($this->curator())
            ->postJson('/api/v1/legal/sources/999999/versions', ['version_label' => 'v1', 'original_text' => 'a'])
            ->assertStatus(404);

        $this->actingAs($approver)
            ->postJson('/api/v1/legal/sources/999999/review', ['review_state' => 'accepted'])->assertStatus(404);
    }

    // ── Helpers ──────────────────────────────────────────────────────────────────────

    /** @return array<string, mixed> */
    private function sourcePayload(array $overrides = []): array
    {
        return $overrides + [
            'country_code' => 'AE',
            'kind' => 'tax_authority',
            'name' => 'Federal Tax Authority',
            'url' => 'https://tax.example.gov/vat',
            'original_language' => 'ar',
            'trust_tier' => 'official',
            'text_is_permitted' => true,
        ];
    }

    /** A registered, still proposed source. */
    private function source(array $overrides = []): LegalSource
    {
        $response = $this->actingAs($this->curator())
            ->postJson('/api/v1/legal/sources', $this->sourcePayload($overrides));

        $response->assertStatus(201);

        $row = LegalSource::query()->whereKey((int) $response->json('data.id'))->first();
        self::assertInstanceOf(LegalSource::class, $row);

        return $row;
    }

    private function acceptSource(LegalSource $source): void
    {
        $this->actingAs($this->approver())
            ->postJson("/api/v1/legal/sources/{$source->id}/review", ['review_state' => 'accepted'])
            ->assertOk();
    }

    /**
     * A draft version, and somebody who may decide it.
     *
     * @return array{0: LegalSourceVersion, 1: User}
     */
    private function versionAwaitingAcceptance(): array
    {
        $source = $this->source();
        $this->acceptSource($source);

        $response = $this->actingAs($this->curator())
            ->postJson("/api/v1/legal/sources/{$source->id}/versions", [
                'version_label' => 'Decree-Law 47 of 2022',
                'original_text' => 'Article 3. The rate is 5%.',
                'effective_from' => '2026-01-01',
            ]);

        $response->assertStatus(201);

        $version = LegalSourceVersion::query()->whereKey((int) $response->json('data.id'))->first();
        self::assertInstanceOf(LegalSourceVersion::class, $version);

        return [$version, $this->approver()];
    }

    /**
     * An accepted, frozen version.
     *
     * @return array{0: LegalSourceVersion, 1: User}
     */
    private function acceptedVersion(): array
    {
        [$version, $approver] = $this->versionAwaitingAcceptance();
        $approval = $this->approvalFor($version, $approver);

        $this->asToken($this->tokenFor($approver), 'post', $this->acceptUrl($version), [
            'approval_id' => $approval->id,
        ])->assertOk();

        $fresh = $version->fresh();
        self::assertInstanceOf(LegalSourceVersion::class, $fresh);

        return [$fresh, $approver];
    }

    /** An approval granted and standing for exactly this version's text. */
    private function approvalFor(LegalSourceVersion $version, User $approver): Approval
    {
        $this->actingAs($approver)->postJson($this->acceptanceUrl($version))->assertStatus(201);

        $approval = $this->pendingApproval();

        [$decided, $problems] = app(ApprovalGate::class)->approve(
            (int) $approval->id,
            $approver,
            (string) $approval->payload_digest,
            null,
            'tax agent',
        );

        self::assertSame([], $problems);
        self::assertInstanceOf(Approval::class, $decided);

        return $decided;
    }

    /** The one pending source-acceptance approval these fixtures raise. */
    private function pendingApproval(): Approval
    {
        $row = Approval::query()
            ->where('operation', ApprovalOperation::SOURCE_ACCEPT)
            ->latest('id')
            ->first();

        self::assertInstanceOf(Approval::class, $row);

        return $row;
    }

    private function acceptanceUrl(LegalSourceVersion $version): string
    {
        return "/api/v1/legal/sources/{$version->legal_source_id}/versions/{$version->id}/acceptance";
    }

    private function acceptUrl(LegalSourceVersion $version): string
    {
        return "/api/v1/legal/sources/{$version->legal_source_id}/versions/{$version->id}/accept";
    }

    private function rejectUrl(LegalSourceVersion $version): string
    {
        return "/api/v1/legal/sources/{$version->legal_source_id}/versions/{$version->id}/reject";
    }

    private function withdrawUrl(LegalSourceVersion $version): string
    {
        return "/api/v1/legal/sources/{$version->legal_source_id}/versions/{$version->id}/withdraw";
    }

    private function curator(): User
    {
        return $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_JURISDICTIONS]);
    }

    private function approver(): User
    {
        return $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_APPROVE_RULES]);
    }

    /**
     * A bearer token, with or without a fresh re-authentication stamped on it.
     *
     * The stamp sits on the Sanctum token row, not on the session, because SEC-03 is about the
     * device in somebody's hand: a second device holding a second token has not re-authenticated
     * merely because the first one did.
     */
    private function tokenFor(User $user, bool $confirmed = true): string
    {
        $plain = $user->createToken('Test device', $user->permissionKeys() ?: ['*'])->plainTextToken;

        $row = PersonalAccessToken::findToken($plain);
        self::assertInstanceOf(PersonalAccessToken::class, $row);

        $row->forceFill(['reauth_confirmed_at' => $confirmed ? now() : null])->save();

        return $plain;
    }

    /**
     * A request as a token holder.
     *
     * `forgetGuards()` matters: one application serves every request inside a test and Sanctum's
     * guard caches the first user it resolves, so a second token in the same test would be silently
     * ignored and the assertion would pass for the wrong reason.
     *
     * @param  array<string, mixed>  $payload
     */
    private function asToken(string $token, string $method, string $uri, array $payload = []): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer '.$token)->json($method, $uri, $payload);
    }
}
