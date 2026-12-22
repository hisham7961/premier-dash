<?php

declare(strict_types=1);

namespace Tests\Feature\Platform;

use App\Domain\Access\Permissions;
use App\Domain\Platform\ErrorCapture;
use App\Domain\Platform\IntegrationProvider;
use App\Models\PlatformErrorGroup;
use App\Models\PlatformIntegration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The owner's own screens for monitoring and faults — V4-OPS.
 *
 * Two guarantees these cases exist for, beyond the engines already tested: a stored secret is never
 * returned by any route to anybody, and connecting an outside service is its own permission rather
 * than a consequence of being able to change a setting.
 */
final class PlatformApiTest extends TestCase
{
    use RefreshDatabase;

    private ?User $admin = null;

    #[Test]
    public function the_list_names_every_provider_whether_or_not_it_is_configured(): void
    {
        // The screen is how the owner discovers that connecting monitoring is possible at all, and
        // a list showing only what was already connected would be empty on the one day it matters.
        $response = $this->actingAs($this->admin())->getJson('/api/v1/admin/integrations');

        $response->assertOk();

        self::assertSame(IntegrationProvider::ALL, array_column($response->json('data'), 'provider'));

        foreach ($response->json('data') as $row) {
            self::assertFalse($row['is_configured']);
            self::assertFalse($row['is_enabled']);
            self::assertNull($row['verified_at']);
            self::assertNotSame('', trim((string) $row['what_it_does_ar']));
        }
    }

    #[Test]
    public function a_stored_secret_is_never_returned_by_any_route(): void
    {
        /*
         * Not for the owner, not for a superuser. A route that returned a secret would be one
         * screenshot, one screen-share or one browser extension away from publishing it.
         */
        $this->actingAs($this->admin())
            ->putJson('/api/v1/admin/integrations/'.IntegrationProvider::GOOGLE_SIGN_IN, [
                'public_config' => [
                    'client_id' => '1234567890-synthetic.apps.googleusercontent.test',
                    'redirect_uri' => 'https://dash.example.test/auth/google/callback',
                ],
                'secret' => 'GOCSPX-a-synthetic-secret-9876',
            ])
            ->assertOk();

        $response = $this->actingAs($this->admin())->getJson('/api/v1/admin/integrations');

        self::assertStringNotContainsString('GOCSPX-a-synthetic-secret-9876', $response->getContent() ?: '');
        self::assertStringNotContainsString('a-synthetic-secret', $response->getContent() ?: '');

        /*
         * The last four ARE published, deliberately: the owner needs to tell the key they pasted
         * from the one they rotated, and reading the whole thing back to them to answer that
         * question would defeat the encryption.
         */
        $google = collect($response->json('data'))->firstWhere('provider', IntegrationProvider::GOOGLE_SIGN_IN);

        self::assertSame('9876', $google['secret_last_four'], 'the last four are the useful part');
        self::assertTrue($google['is_configured']);
        self::assertFalse($google['is_enabled'], 'configuring is not enabling');
    }

    #[Test]
    public function a_value_posted_into_the_wrong_box_is_refused_by_name(): void
    {
        $this->actingAs($this->admin())
            ->putJson('/api/v1/admin/integrations/'.IntegrationProvider::SENTRY, [
                'public_config' => [
                    'dsn' => 'https://abc123@o1.ingest.example.test/42',
                    'auth_token' => 'sntrys_pasted_into_the_wrong_box',
                ],
            ])
            ->assertStatus(422)
            ->assertJsonPath('problems', ['unknown_field:auth_token']);

        self::assertSame(0, PlatformIntegration::query()->count());
    }

    #[Test]
    public function connecting_an_outside_service_is_its_own_permission(): void
    {
        /*
         * Deliberately not `admin.manage_settings`. A person who may set a default currency is not
         * thereby a person who may decide that this platform's data leaves the building.
         */
        $this->seedPermissions();
        $settingsOnly = $this->userWith([Permissions::ADMIN_VIEW, Permissions::ADMIN_MANAGE_SETTINGS]);

        $this->actingAs($settingsOnly)->getJson('/api/v1/admin/integrations')->assertForbidden();
        $this->actingAs($settingsOnly)
            ->putJson('/api/v1/admin/integrations/'.IntegrationProvider::SENTRY, [
                'public_config' => ['dsn' => 'https://abc123@o1.ingest.example.test/42'],
            ])
            ->assertForbidden();
    }

    #[Test]
    public function a_provider_that_is_not_configured_cannot_be_enabled_and_the_refusal_names_the_field(): void
    {
        $this->actingAs($this->admin())
            ->putJson('/api/v1/admin/integrations/'.IntegrationProvider::SENTRY.'/enabled', ['is_enabled' => true])
            ->assertStatus(422)
            ->assertJsonPath('problems', ['nothing_configured']);
    }

    #[Test]
    public function verification_sends_a_test_event_that_carries_no_business_data(): void
    {
        /*
         * A handshake that carried this platform's data would be the first leak rather than the
         * proof that leaks are controlled.
         */
        Http::fake(['*' => Http::response(['id' => 'abc'], 200)]);

        $this->configureSentry();

        $response = $this->actingAs($this->admin())
            ->postJson('/api/v1/admin/integrations/'.IntegrationProvider::SENTRY.'/verify');

        $response->assertOk()->assertJsonPath('meta.verified', true);

        self::assertTrue($response->json('data.test_event_sent'));

        Http::assertSent(function (Request $request): bool {
            $body = json_encode($request->data()) ?: '';

            self::assertStringContainsString('No business data is included', $body);
            self::assertArrayNotHasKey('exception', $request->data());
            self::assertArrayNotHasKey('user', $request->data());

            return true;
        });

        // And the row is verified only now, by a round trip.
        self::assertNotNull(PlatformIntegration::forProvider(IntegrationProvider::SENTRY)->verified_at);
    }

    #[Test]
    public function a_redirect_is_reported_as_a_redirect_and_not_as_a_bad_key(): void
    {
        /*
         * The owner's own instruction from the Odoo work: *"Do not assume HTTP 303 conclusively
         * means an invalid API key."* Different causes have different fixes.
         */
        // A sequence rather than two `fake()` calls: the second registration queues behind the
        // first stub instead of replacing it.
        Http::fakeSequence()
            ->push('', 303, ['Location' => 'https://elsewhere.example.test/'])
            ->push('', 401);

        $this->configureSentry();

        $this->actingAs($this->admin())
            ->postJson('/api/v1/admin/integrations/'.IntegrationProvider::SENTRY.'/verify')
            ->assertStatus(422)
            ->assertJsonPath('data.code', 'redirected')
            ->assertJsonPath('meta.verified', false);

        $this->actingAs($this->admin())
            ->postJson('/api/v1/admin/integrations/'.IntegrationProvider::SENTRY.'/verify')
            ->assertStatus(422)
            ->assertJsonPath('data.code', 'rejected');
    }

    #[Test]
    public function a_sign_in_provider_says_it_cannot_be_verified_rather_than_passing(): void
    {
        // Answering "verified" because nothing failed would be the green tick this platform refuses
        // to draw.
        $this->actingAs($this->admin())
            ->postJson('/api/v1/admin/integrations/'.IntegrationProvider::GOOGLE_SIGN_IN.'/verify')
            ->assertStatus(422)
            ->assertJsonPath('problems', ['verification_needs_a_real_sign_in']);
    }

    #[Test]
    public function the_explorer_lists_faults_grouped_with_the_counts_that_matter(): void
    {
        $capture = app(ErrorCapture::class);
        $one = $this->someone();
        $another = $this->someone();

        $capture->fromClient('web', 'TypeError', 'Broke in finance', user: $one);
        $capture->fromClient('web', 'TypeError', 'Broke in finance', user: $another);
        $capture->fromClient('api', 'QueryException', 'Timed out', user: $one);

        $response = $this->actingAs($this->admin())->getJson('/api/v1/admin/errors');

        $response->assertOk()->assertJsonCount(2, 'data');

        self::assertSame(2, $response->json('meta.open_total'));
        self::assertSame(0, $response->json('meta.regressed_total'));

        $widespread = collect($response->json('data'))->firstWhere('kind', 'TypeError');

        self::assertSame(2, $widespread['occurrences']);
        self::assertSame(2, $widespread['affected_users']);
        self::assertTrue($widespread['is_widespread']);
        self::assertFalse($widespread['forwarded']);
    }

    #[Test]
    public function reading_faults_and_triaging_them_are_two_permissions(): void
    {
        /*
         * Moving a fault to `ignored` is how a live problem stops appearing on the screen that is
         * meant to show live problems.
         */
        app(ErrorCapture::class)->fromClient('web', 'TypeError', 'Broke');
        $id = (int) PlatformErrorGroup::query()->firstOrFail()->id;

        $this->seedPermissions();
        $reader = $this->userWith([Permissions::ADMIN_VIEW, Permissions::ADMIN_VIEW_ERRORS]);

        $this->actingAs($reader)->getJson('/api/v1/admin/errors/'.$id)->assertOk();
        $this->actingAs($reader)
            ->putJson('/api/v1/admin/errors/'.$id.'/state', ['state' => 'acknowledged'])
            ->assertForbidden();
    }

    #[Test]
    public function ignoring_a_fault_needs_a_reason(): void
    {
        // The one move that silences something nobody has fixed.
        app(ErrorCapture::class)->fromClient('web', 'TypeError', 'Broke');
        $id = (int) PlatformErrorGroup::query()->firstOrFail()->id;

        $this->actingAs($this->admin())
            ->putJson('/api/v1/admin/errors/'.$id.'/state', ['state' => 'ignored'])
            ->assertStatus(422)
            ->assertJsonPath('problems', ['ignoring_needs_a_reason']);

        $this->actingAs($this->admin())
            ->putJson('/api/v1/admin/errors/'.$id.'/state', [
                'state' => 'ignored',
                'note' => 'A browser extension injects this; not ours.',
            ])
            ->assertOk()
            ->assertJsonPath('data.state', 'ignored')
            ->assertJsonPath('data.state_note', 'A browser extension injects this; not ours.');

        // And it leaves the open list.
        $this->actingAs($this->admin())
            ->getJson('/api/v1/admin/errors')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    #[Test]
    public function any_signed_in_user_may_report_their_own_crash(): void
    {
        /*
         * Requiring a permission would mean the faults that go unreported are exactly the ones
         * hitting people with the least access.
         */
        $this->seedPermissions();
        $nobody = $this->userWith([]);

        $this->actingAs($nobody)
            ->postJson('/api/v1/client-errors', [
                'surface' => 'mobile',
                'kind' => 'StateError',
                'message' => 'No element for invoice INV/2099/00017 of 12,000.00',
                'trace' => ['lib/screens/finance.dart:88 FinanceScreen.build'],
                'release' => 'build-137',
            ])
            ->assertStatus(202)
            ->assertJsonPath('accepted', true);

        $group = PlatformErrorGroup::query()->firstOrFail();

        // Scrubbed server-side, whatever the client sent.
        self::assertStringNotContainsString('INV/2099/00017', (string) $group->title);
        self::assertStringNotContainsString('12,000.00', (string) $group->title);
        self::assertSame('mobile', $group->surface);
        self::assertSame('build-137', $group->last_seen_release);

        // And the reporter cannot read the explorer they just wrote to.
        $this->actingAs($nobody)->getJson('/api/v1/admin/errors')->assertForbidden();
    }

    // ── fixtures ──────────────────────────────────────────────────────────────────────────────

    private function configureSentry(): void
    {
        PlatformIntegration::forgetCachedSentry();

        $this->actingAs($this->admin())
            ->putJson('/api/v1/admin/integrations/'.IntegrationProvider::SENTRY, [
                'public_config' => ['dsn' => 'https://abc123@o1.ingest.example.test/42'],
            ])
            ->assertOk();

        PlatformIntegration::forgetCachedSentry();
    }

    private function someone(): User
    {
        $this->seedPermissions();

        return $this->userWith([]);
    }

    private function admin(): User
    {
        if ($this->admin !== null) {
            return $this->admin;
        }

        $this->seedPermissions();

        return $this->admin = $this->userWith([
            Permissions::ADMIN_VIEW,
            Permissions::ADMIN_MANAGE_INTEGRATIONS,
            Permissions::ADMIN_VIEW_ERRORS,
            Permissions::ADMIN_TRIAGE_ERRORS,
        ]);
    }
}
