<?php

declare(strict_types=1);

namespace Tests\Feature\Platform;

use App\Domain\Platform\IntegrationProvider;
use App\Domain\Platform\IntegrationVault;
use App\Models\AuditLog;
use App\Models\PlatformIntegration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A key the owner types never lives in a file, and never comes back out.
 *
 * The owner asked to paste a Sentry key into the dashboard and have it work. The alternative is a
 * line in a `.env` on the server, which they have already ruled out. These cases hold the three
 * properties that make the dashboard route safe to prefer: the secret is encrypted at rest and
 * absent from every serialisation; stored, enabled and verified stay three separate states; and a
 * value posted into the wrong box is refused rather than stored in the clear.
 */
final class IntegrationVaultTest extends TestCase
{
    use RefreshDatabase;

    private ?User $owner = null;

    #[Test]
    public function a_secret_is_encrypted_at_rest_and_never_serialised(): void
    {
        /*
         * This repository is PUBLIC and this platform's own audit screens render model payloads. A
         * model that serialises a secret is one `dd()` away from a key in a screenshot, so the
         * guarantee is tested at the column and at every serialisation, not at the controller.
         */
        [$row, $problems] = $this->vault()->save(
            IntegrationProvider::SENTRY,
            ['dsn' => 'https://abc123@o1.ingest.example.test/42'],
            'sntrys_a_synthetic_token_1234',
            $this->owner(),
        );

        self::assertSame([], $problems);
        self::assertInstanceOf(PlatformIntegration::class, $row);

        // Not in the clear in the column.
        $stored = (string) DB::table('platform_integrations')->where('id', $row->id)->value('secret_encrypted');

        self::assertNotSame('', $stored);
        self::assertStringNotContainsString('sntrys_a_synthetic_token_1234', $stored);

        // Not in any serialisation.
        foreach ([json_encode($row->toArray()), json_encode($row->fresh()?->jsonSerialize()), var_export($row->attributesToArray(), true)] as $rendered) {
            self::assertStringNotContainsString('sntrys_a_synthetic_token_1234', (string) $rendered);
            self::assertStringNotContainsString($stored, (string) $rendered);
        }

        // Readable only by asking for it on purpose.
        self::assertSame('sntrys_a_synthetic_token_1234', $row->fresh()?->secret());

        // And the last four travel, because the owner needs to tell which key is stored from the
        // one they rotated without being read the whole thing back.
        self::assertSame('1234', $row->fresh()?->secret_last_four);
    }

    #[Test]
    public function the_audit_trail_records_the_field_names_and_never_their_values(): void
    {
        // An audit row holding a `public_config` is a client id and a redirect in a table built to
        // be read by people.
        $this->vault()->save(
            IntegrationProvider::GOOGLE_SIGN_IN,
            [
                'client_id' => '1234567890-synthetic.apps.googleusercontent.test',
                'redirect_uri' => 'https://dash.example.test/auth/google/callback',
            ],
            'GOCSPX-a-synthetic-secret',
            $this->owner(),
        );

        $entry = AuditLog::query()->where('action', IntegrationVault::CONFIGURED)->firstOrFail();
        $rendered = json_encode($entry->toArray(), JSON_UNESCAPED_SLASHES) ?: '';

        self::assertStringContainsString('client_id', $rendered, 'the field names are the useful part');
        self::assertStringNotContainsString('googleusercontent.test', $rendered);
        self::assertStringNotContainsString('GOCSPX', $rendered);
    }

    #[Test]
    public function a_value_posted_into_a_field_the_provider_never_declared_is_refused(): void
    {
        /*
         * The refusal that matters most. A client secret pasted into the box above the one it
         * belonged in looks exactly like a typo — and lands in the half that is not encrypted.
         */
        [$row, $problems] = $this->vault()->save(
            IntegrationProvider::SENTRY,
            [
                'dsn' => 'https://abc123@o1.ingest.example.test/42',
                'auth_token' => 'sntrys_pasted_into_the_wrong_box',
            ],
            null,
            $this->owner(),
        );

        self::assertNull($row);
        self::assertSame(['unknown_field:auth_token'], $problems);

        // Nothing was written at all, so there is no row holding it in the clear.
        self::assertSame(0, PlatformIntegration::query()->count());
    }

    #[Test]
    public function a_required_field_is_named_when_it_is_missing(): void
    {
        [$row, $problems] = $this->vault()->save(
            IntegrationProvider::GOOGLE_SIGN_IN,
            ['client_id' => '1234567890-synthetic.apps.googleusercontent.test'],
            'GOCSPX-a-synthetic-secret',
            $this->owner(),
        );

        self::assertNull($row);
        self::assertSame(['missing:redirect_uri'], $problems);
    }

    #[Test]
    public function pasting_a_key_is_not_consenting_to_data_leaving_the_building(): void
    {
        /*
         * Three states, and this is the one a two-state design loses. The owner configuring Sentry
         * has not thereby agreed that this platform's error reports — which carry customer names,
         * invoice numbers and the hostname of a production Odoo — start going to somebody else's
         * service.
         */
        [$row] = $this->vault()->save(
            IntegrationProvider::SENTRY,
            ['dsn' => 'https://abc123@o1.ingest.example.test/42'],
            null,
            $this->owner(),
        );

        self::assertInstanceOf(PlatformIntegration::class, $row);
        self::assertTrue($row->isConfigured(), 'it has what it needs');
        self::assertFalse($row->is_enabled, 'and it is still off');
        self::assertFalse($row->isLive());
        self::assertNull(PlatformIntegration::live(IntegrationProvider::SENTRY));

        // Enabling is its own act, with a person and a time on it.
        [$enabled, $problems] = $this->vault()->enable(IntegrationProvider::SENTRY, $this->owner());

        self::assertSame([], $problems);
        self::assertTrue($enabled?->is_enabled);
        self::assertSame((int) $this->owner()->id, (int) $enabled?->enabled_by);
        self::assertNotNull($enabled?->enabled_at);
        self::assertNotNull(PlatformIntegration::live(IntegrationProvider::SENTRY));
    }

    #[Test]
    public function a_provider_that_is_not_configured_cannot_be_turned_on_and_is_told_what_is_missing(): void
    {
        /*
         * An enabled Sentry row with an empty DSN sends every report into nothing while the screen
         * says monitoring is on. The owner has already been shown one connection that reported
         * itself healthy while every dataset under it failed; this is that failure a layer up.
         */
        PlatformIntegration::query()->create([
            'provider' => IntegrationProvider::GOOGLE_SIGN_IN,
            'public_config' => ['client_id' => 'synthetic'],
            'privacy_policy' => [],
            'is_enabled' => false,
        ]);

        [$row, $problems] = $this->vault()->enable(IntegrationProvider::GOOGLE_SIGN_IN, $this->owner());

        self::assertNull($row);
        self::assertContains('missing:redirect_uri', $problems);
        self::assertContains('missing:client_secret', $problems);
    }

    #[Test]
    public function turning_a_provider_off_keeps_the_key(): void
    {
        // An owner who had to paste the DSN again every time they paused reporting would stop
        // pausing it.
        [$row] = $this->vault()->save(
            IntegrationProvider::SENTRY,
            ['dsn' => 'https://abc123@o1.ingest.example.test/42'],
            'sntrys_a_synthetic_token_1234',
            $this->owner(),
        );
        $this->vault()->enable(IntegrationProvider::SENTRY, $this->owner());

        [$off] = $this->vault()->disable(IntegrationProvider::SENTRY, $this->owner());

        self::assertFalse($off?->is_enabled);
        self::assertTrue($off?->hasSecret());
        self::assertSame('https://abc123@o1.ingest.example.test/42', $off?->publicValue('dsn'));

        // And who turned it on is no longer claimed on the row, because the row now describes a
        // thing that is off. The history is in the audit trail, which is where a history belongs.
        self::assertNull($off?->enabled_by);
        self::assertSame(
            2,
            AuditLog::query()->whereIn('action', [IntegrationVault::ENABLED, IntegrationVault::DISABLED])->count(),
        );
    }

    #[Test]
    public function a_new_key_is_an_unverified_key(): void
    {
        /*
         * Keeping the old `verified_at` would leave a row saying a round trip succeeded — about a
         * secret that is no longer the one stored.
         */
        [$row] = $this->vault()->save(
            IntegrationProvider::SENTRY,
            ['dsn' => 'https://abc123@o1.ingest.example.test/42'],
            'sntrys_first_key_1111',
            $this->owner(),
        );

        $this->vault()->recordCheck(IntegrationProvider::SENTRY, true, null, null, $this->owner());

        self::assertNotNull(PlatformIntegration::forProvider(IntegrationProvider::SENTRY)->verified_at);

        $this->vault()->save(
            IntegrationProvider::SENTRY,
            ['dsn' => 'https://abc123@o1.ingest.example.test/42'],
            'sntrys_second_key_2222',
            $this->owner(),
        );

        self::assertNull(PlatformIntegration::forProvider(IntegrationProvider::SENTRY)->verified_at);
        self::assertSame('2222', PlatformIntegration::forProvider(IntegrationProvider::SENTRY)->secret_last_four);
    }

    #[Test]
    public function a_failed_check_does_not_erase_an_earlier_success(): void
    {
        // A provider that is briefly unreachable has not become misconfigured, and blanking
        // `verified_at` on a timeout would tell the owner to re-enter a key that is perfectly good.
        $this->vault()->save(
            IntegrationProvider::SENTRY,
            ['dsn' => 'https://abc123@o1.ingest.example.test/42'],
            null,
            $this->owner(),
        );

        $this->vault()->recordCheck(IntegrationProvider::SENTRY, true, null, null, $this->owner());
        $verifiedAt = PlatformIntegration::forProvider(IntegrationProvider::SENTRY)->verified_at;

        $this->vault()->recordCheck(IntegrationProvider::SENTRY, false, 'timeout', 'No response in 5s.', $this->owner());

        $row = PlatformIntegration::forProvider(IntegrationProvider::SENTRY);

        self::assertEquals($verifiedAt, $row->verified_at);
        self::assertSame('timeout', $row->last_error_code);
        self::assertNotNull($row->last_checked_at);
    }

    #[Test]
    public function the_privacy_policy_defaults_to_sending_the_fault_and_nothing_around_it(): void
    {
        /*
         * An error report carries whatever was in scope when it was raised, and on this platform
         * that is customer names, invoice numbers, commercial figures and a production hostname.
         */
        [$row] = $this->vault()->save(
            IntegrationProvider::SENTRY,
            ['dsn' => 'https://abc123@o1.ingest.example.test/42'],
            null,
            $this->owner(),
        );

        self::assertInstanceOf(PlatformIntegration::class, $row);

        foreach (['send_request_body', 'send_query_string', 'send_headers', 'send_cookies', 'send_user_identity', 'send_sql'] as $what) {
            self::assertFalse($row->mayShare($what), $what.' is on by default');
        }

        foreach (['scrub_money', 'scrub_hostnames'] as $what) {
            self::assertTrue($row->mayShare($what), $what.' is off by default');
        }

        // A key nothing declared answers false rather than true, so a policy written before a field
        // existed does not silently permit it.
        self::assertFalse($row->mayShare('send_something_invented_later'));
    }

    #[Test]
    public function a_privacy_change_is_recorded_with_what_changed(): void
    {
        // The one audit payload where the values matter and are safe: booleans about categories,
        // never the data itself.
        $this->vault()->save(
            IntegrationProvider::SENTRY,
            ['dsn' => 'https://abc123@o1.ingest.example.test/42'],
            null,
            $this->owner(),
        );

        [$row, $problems] = $this->vault()->setPrivacy(
            IntegrationProvider::SENTRY,
            ['send_query_string' => true],
            $this->owner(),
        );

        self::assertSame([], $problems);
        self::assertTrue($row?->mayShare('send_query_string'));
        self::assertFalse($row?->mayShare('send_request_body'), 'the rest are untouched');

        $entry = AuditLog::query()->where('action', IntegrationVault::PRIVACY_CHANGED)->firstOrFail();
        $payload = json_encode($entry->toArray()) ?: '';

        self::assertStringContainsString('send_query_string', $payload);
    }

    #[Test]
    public function a_policy_key_nothing_reads_is_refused(): void
    {
        // A switch in the UI that does nothing is one the owner cannot tell apart from one that
        // works.
        $this->vault()->save(
            IntegrationProvider::SENTRY,
            ['dsn' => 'https://abc123@o1.ingest.example.test/42'],
            null,
            $this->owner(),
        );

        [$row, $problems] = $this->vault()->setPrivacy(
            IntegrationProvider::SENTRY,
            ['send_everything' => true],
            $this->owner(),
        );

        self::assertNull($row);
        self::assertSame(['unknown_policy:send_everything'], $problems);
    }

    #[Test]
    public function reading_a_provider_never_creates_a_row(): void
    {
        // A row written by a page load is a row whose `created_at` says the owner configured
        // something on a day they only looked at the screen.
        PlatformIntegration::forProvider(IntegrationProvider::SENTRY);
        PlatformIntegration::live(IntegrationProvider::APPLE_SIGN_IN);

        self::assertSame(0, PlatformIntegration::query()->count());
    }

    private function vault(): IntegrationVault
    {
        return app(IntegrationVault::class);
    }

    private function owner(): User
    {
        if ($this->owner !== null) {
            return $this->owner;
        }

        $this->seedPermissions();

        return $this->owner = $this->userWith([], [], true);
    }
}
