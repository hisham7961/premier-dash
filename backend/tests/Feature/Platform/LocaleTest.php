<?php

declare(strict_types=1);

namespace Tests\Feature\Platform;

use App\Domain\Access\Permissions;
use App\Domain\Platform\PlatformState;
use App\Models\Locale;
use App\Models\LocaleMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A language is data and not a release — V4-OPS.
 *
 * The owner asked that a language added in the dashboard appear in the apps and the websites. Today
 * that means a third 3,900-line dictionary in the web bundle, a third table in the handset's strings
 * file, and a release of both. These cases hold the three properties that make the data route safe:
 * the built-in text stays underneath as the floor, a key the clients do not know is refused by name,
 * and a half-translated language does not look finished.
 */
final class LocaleTest extends TestCase
{
    use RefreshDatabase;

    private ?User $admin = null;

    #[Test]
    public function the_two_built_in_languages_are_offered_and_cannot_be_withdrawn(): void
    {
        /*
         * `ar` and `en` are compiled into every client, so withdrawing one would leave the server
         * denying a language the screen is already rendering.
         */
        $response = $this->actingAs($this->reader())->getJson('/api/v1/platform/locales');

        $response->assertOk();

        self::assertSame(['ar', 'en'], array_column($response->json('data'), 'code'));
        self::assertSame('rtl', $response->json('data.0.direction'));
        self::assertTrue($response->json('data.0.is_built_in'));

        // And no coverage figure, because this server cannot see words compiled into a client.
        self::assertNull($response->json('data.0.coverage'));

        $arabic = Locale::query()->where('code', 'ar')->firstOrFail();

        $this->actingAs($this->admin())
            ->putJson('/api/v1/admin/locales/'.$arabic->id.'/offered', ['is_enabled' => false])
            ->assertStatus(422)
            ->assertJsonPath('problems', ['a_built_in_language_is_always_offered']);
    }

    #[Test]
    public function a_built_in_languages_bundle_is_empty_because_the_client_already_has_it(): void
    {
        // Sending them again would be sending the largest payload on the platform to say what the
        // client already knew.
        $response = $this->actingAs($this->reader())->getJson('/api/v1/platform/locales/ar');

        $response->assertOk();

        self::assertSame([], $response->json('data.messages'));
        self::assertSame('rtl', $response->json('data.direction'));
    }

    #[Test]
    public function a_new_language_arrives_switched_off(): void
    {
        /*
         * A language with no messages in it would otherwise appear in the menu the moment it is
         * created, and the first reader to pick it would get an entirely English screen under its
         * native name.
         */
        $this->actingAs($this->admin())
            ->postJson('/api/v1/admin/locales', [
                'code' => 'fa',
                'name' => 'Persian',
                'native_name' => 'فارسی',
                'direction' => 'rtl',
            ])
            ->assertOk();

        $farsi = Locale::query()->where('code', 'fa')->firstOrFail();

        self::assertFalse($farsi->is_enabled);
        self::assertFalse($farsi->isBuiltIn());

        // Not offered to a client yet.
        $this->actingAs($this->reader())
            ->getJson('/api/v1/platform/locales')
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    #[Test]
    public function a_language_with_nothing_in_it_cannot_be_offered(): void
    {
        $farsi = $this->addFarsi();

        $this->actingAs($this->admin())
            ->putJson('/api/v1/admin/locales/'.$farsi->id.'/offered', ['is_enabled' => true])
            ->assertStatus(422)
            ->assertJsonPath('problems', ['nothing_translated_yet']);
    }

    #[Test]
    public function a_key_the_clients_do_not_know_is_refused_by_name(): void
    {
        /*
         * Otherwise the owner translates something nothing reads, and discovers it as a label that
         * never changes however many times they correct it.
         */
        $farsi = $this->addFarsi();

        $this->actingAs($this->admin())
            ->putJson('/api/v1/admin/locales/'.$farsi->id.'/messages', [
                'messages' => [
                    'nav.dashboard' => 'داشبورد',
                    'nav.a_screen_that_does_not_exist' => 'چیزی',
                ],
            ])
            ->assertStatus(422)
            ->assertJsonPath('problems', ['unknown_key:nav.a_screen_that_does_not_exist']);

        // Nothing was written at all: a partial save would leave the owner unsure which half landed.
        self::assertSame(0, LocaleMessage::query()->count());
    }

    #[Test]
    public function a_half_translated_language_reports_how_far_it_has_got(): void
    {
        /*
         * A language at 60% is useful, and a screen that silently falls back to English under its
         * own heading is not — the reader cannot tell a translated label from an untranslated one.
         */
        $farsi = $this->addFarsi();

        $written = $this->actingAs($this->admin())
            ->putJson('/api/v1/admin/locales/'.$farsi->id.'/messages', [
                'messages' => ['nav.dashboard' => 'داشبورد', 'nav.settings' => 'تنظیمات'],
            ])
            ->assertOk();

        self::assertSame(2, $written->json('data.written'));
        self::assertSame(2, $written->json('data.coverage.translated'));
        self::assertGreaterThan(1000, $written->json('data.coverage.expected'));

        /*
         * Rounded DOWN. Two of three thousand is 0%, and a screen that rounded it to 1% would be
         * flattering a language nobody can read yet.
         */
        self::assertSame(0, $written->json('data.coverage.percent'));
        self::assertNotSame([], $written->json('data.coverage.missing_sample') ?? []);
    }

    #[Test]
    public function an_offered_language_reaches_a_client_as_a_layer_over_its_own_words(): void
    {
        // The whole point: the owner adds a language and a client picks it up.
        $farsi = $this->addFarsi();

        $this->actingAs($this->admin())
            ->putJson('/api/v1/admin/locales/'.$farsi->id.'/messages', [
                'messages' => ['nav.dashboard' => 'داشبورد'],
            ])
            ->assertOk();

        $this->actingAs($this->admin())
            ->putJson('/api/v1/admin/locales/'.$farsi->id.'/offered', ['is_enabled' => true])
            ->assertOk();

        $offered = $this->actingAs($this->reader())->getJson('/api/v1/platform/locales');

        $offered->assertOk()->assertJsonCount(3, 'data');

        $bundle = $this->actingAs($this->reader())->getJson('/api/v1/platform/locales/fa');

        $bundle->assertOk();

        self::assertSame(['nav.dashboard' => 'داشبورد'], $bundle->json('data.messages'));
        self::assertSame('rtl', $bundle->json('data.direction'));

        /*
         * One key, not three thousand. The client keeps its own dictionary as the floor, so a
         * language that is 0.03% written still renders a complete screen — in English under a
         * Persian heading, which the coverage figure is there to make visible.
         */
        self::assertCount(1, $bundle->json('data.messages'));
    }

    #[Test]
    public function a_client_that_already_holds_a_dictionary_spends_a_304(): void
    {
        /*
         * A dictionary is the largest thing either client fetches. A correction to one key would
         * otherwise cost every handset the whole file.
         */
        $farsi = $this->addFarsi();
        $this->write($farsi, ['nav.dashboard' => 'داشبورد']);
        $this->offer($farsi);

        $first = $this->actingAs($this->reader())->getJson('/api/v1/platform/locales/fa');
        $etag = $first->headers->get('ETag');

        self::assertNotNull($etag);

        $this->actingAs($this->reader())
            ->withHeaders(['If-None-Match' => $etag])
            ->getJson('/api/v1/platform/locales/fa')
            ->assertStatus(304);

        // And a change moves the tag.
        $this->write($farsi, ['nav.settings' => 'تنظیمات']);

        $second = $this->actingAs($this->reader())
            ->withHeaders(['If-None-Match' => $etag])
            ->getJson('/api/v1/platform/locales/fa');

        $second->assertOk();
        self::assertNotSame($etag, $second->headers->get('ETag'));
    }

    #[Test]
    public function a_built_in_language_is_written_in_the_code_and_not_in_this_table(): void
    {
        /*
         * A row here would create two sources for one string, with the server's copy silently
         * winning on a surface nobody tested. Correcting Arabic is a code change, which is also
         * where the review happens.
         */
        $arabic = Locale::query()->where('code', 'ar')->firstOrFail();

        $this->actingAs($this->admin())
            ->putJson('/api/v1/admin/locales/'.$arabic->id.'/messages', [
                'messages' => ['nav.dashboard' => 'شيء آخر'],
            ])
            ->assertStatus(422)
            ->assertJsonPath('problems', ['a_built_in_language_is_written_in_the_code']);
    }

    #[Test]
    public function an_empty_translation_removes_the_row_rather_than_blanking_the_label(): void
    {
        // An empty translation renders as an empty label; a missing one falls back to text that
        // reads.
        $farsi = $this->addFarsi();
        $this->write($farsi, ['nav.dashboard' => 'داشبورد']);

        self::assertSame(1, LocaleMessage::query()->count());

        $this->write($farsi, ['nav.dashboard' => '']);

        self::assertSame(0, LocaleMessage::query()->count());
    }

    #[Test]
    public function every_api_response_carries_the_state_version(): void
    {
        /*
         * This is how the clients hear what the dashboard changed without polling: a client being
         * used at all sees the new number on its next ordinary request.
         */
        $first = $this->actingAs($this->reader())->getJson('/api/v1/platform/locales');

        $before = $first->headers->get(PlatformState::HEADER);

        self::assertNotNull($before);

        // Even on a response that is an error — a client whose last request failed still learns.
        $this->actingAs($this->reader())
            ->getJson('/api/v1/platform/locales/nope')
            ->assertNotFound()
            ->assertHeader(PlatformState::HEADER, $before);

        // A change in the dashboard moves it.
        $farsi = $this->addFarsi();
        $this->write($farsi, ['nav.dashboard' => 'داشبورد']);
        $this->offer($farsi);

        $after = $this->actingAs($this->reader())
            ->getJson('/api/v1/platform/locales')
            ->headers->get(PlatformState::HEADER);

        self::assertNotSame($before, $after, 'adding a language changed nothing the clients can see');
    }

    #[Test]
    public function the_state_says_which_area_changed_so_a_client_refetches_only_that(): void
    {
        /*
         * A client holding the same locale hash re-downloads no dictionary. Without the per-area
         * hashes, turning on monitoring would cost every handset a megabyte of Persian.
         */
        $before = $this->actingAs($this->reader())->getJson('/api/v1/platform/state');

        $before->assertOk();

        self::assertArrayHasKey('locales', $before->json('data.areas'));
        self::assertArrayHasKey('integrations', $before->json('data.areas'));
        self::assertFalse($before->json('data.monitoring.enabled'));
        self::assertSame([], $before->json('data.sign_in_with'));

        $farsi = $this->addFarsi();
        $this->write($farsi, ['nav.dashboard' => 'داشبورد']);
        $this->offer($farsi);

        $after = $this->actingAs($this->reader())->getJson('/api/v1/platform/state');

        self::assertNotSame(
            $before->json('data.areas.locales'),
            $after->json('data.areas.locales'),
            'the locale hash did not move',
        );
        self::assertSame(
            $before->json('data.areas.integrations'),
            $after->json('data.areas.integrations'),
            'the integrations hash moved for a language change',
        );
    }

    #[Test]
    public function the_state_is_readable_by_any_signed_in_reader_and_hides_no_secret(): void
    {
        /*
         * Needing a permission to learn what language the interface is in would be a permission
         * check standing between a reader and the interface. And the monitoring DSN here is a
         * write-only ingest address, not a credential — the auth token is served nowhere.
         */
        $this->seedPermissions();
        $nobody = $this->userWith([]);

        $response = $this->actingAs($nobody)->getJson('/api/v1/platform/state');

        $response->assertOk();

        self::assertStringNotContainsString('auth_token', $response->getContent() ?: '');
        self::assertStringNotContainsString('secret', $response->getContent() ?: '');
    }

    #[Test]
    public function adding_a_language_is_not_a_reader_level_act(): void
    {
        $this->seedPermissions();
        $nobody = $this->userWith([]);

        $this->actingAs($nobody)->getJson('/api/v1/admin/locales')->assertForbidden();
        $this->actingAs($nobody)
            ->postJson('/api/v1/admin/locales', [
                'code' => 'fa',
                'name' => 'Persian',
                'native_name' => 'فارسی',
                'direction' => 'rtl',
            ])
            ->assertForbidden();
    }

    #[Test]
    public function a_code_that_is_not_a_language_tag_is_refused(): void
    {
        foreach (['Arabic', 'a', '12', 'ar_KW', 'ar kw'] as $code) {
            $this->actingAs($this->admin())
                ->postJson('/api/v1/admin/locales', [
                    'code' => $code,
                    'name' => 'Something',
                    'native_name' => 'شيء',
                    'direction' => 'rtl',
                ])
                ->assertStatus(422);
        }

        self::assertSame(2, Locale::query()->count(), 'only the two built-in languages exist');
    }

    // ── fixtures ──────────────────────────────────────────────────────────────────────────────

    private function addFarsi(): Locale
    {
        $this->actingAs($this->admin())
            ->postJson('/api/v1/admin/locales', [
                'code' => 'fa',
                'name' => 'Persian',
                'native_name' => 'فارسی',
                'direction' => 'rtl',
            ])
            ->assertOk();

        return Locale::query()->where('code', 'fa')->firstOrFail();
    }

    /** @param array<string, string> $messages */
    private function write(Locale $locale, array $messages): void
    {
        $this->actingAs($this->admin())
            ->putJson('/api/v1/admin/locales/'.$locale->id.'/messages', ['messages' => $messages])
            ->assertOk();
    }

    private function offer(Locale $locale): void
    {
        $this->actingAs($this->admin())
            ->putJson('/api/v1/admin/locales/'.$locale->id.'/offered', ['is_enabled' => true])
            ->assertOk();
    }

    private function reader(): User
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

        return $this->admin = $this->userWith([Permissions::ADMIN_VIEW, Permissions::ADMIN_MANAGE_SETTINGS]);
    }
}
