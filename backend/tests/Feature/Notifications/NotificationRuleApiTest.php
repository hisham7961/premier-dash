<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Domain\Access\Permissions;
use App\Domain\Notifications\Channels\Channels;
use App\Domain\Notifications\NotificationTypes;
use App\Models\NotificationRule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * What a person may choose about being interrupted.
 */
final class NotificationRuleApiTest extends TestCase
{
    use RefreshDatabase;

    private User $reader;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();
        [, $company] = $this->seedCompanies();
        $this->reader = $this->userWith([Permissions::LEGAL_VIEW], [$company->id]);
    }

    #[Test]
    public function a_legal_alert_is_configured_like_any_other(): void
    {
        $this->actingAs($this->reader)->putJson('/api/v1/notifications/rules', [
            'type' => NotificationTypes::LEGAL_RENEWAL_DUE,
            'enabled' => true,
            'threshold_days' => 45,
        ])->assertOk()->assertJsonPath('data.threshold_days', 45);

        $listed = collect($this->getJson('/api/v1/notifications/rules')->assertOk()->json('data'))->keyBy('type');

        self::assertSame(45, $listed[NotificationTypes::LEGAL_RENEWAL_DUE]['rule']['threshold_days']);
        self::assertMatchesRegularExpression('/\p{Arabic}/u', $listed[NotificationTypes::LEGAL_RENEWAL_DUE]['description_ar']);

        // The curator's alert is not offered to somebody who could never receive it.
        self::assertArrayNotHasKey(NotificationTypes::LEGAL_SOURCE_UNREACHABLE, $listed->all());
        $this->putJson('/api/v1/notifications/rules', [
            'type' => NotificationTypes::LEGAL_SOURCE_UNREACHABLE, 'enabled' => true,
        ])->assertForbidden();
    }

    #[Test]
    public function a_channel_nothing_stands_behind_is_refused_with_the_reason(): void
    {
        foreach ([Channels::WHATSAPP, Channels::EMAIL, Channels::PUSH] as $channel) {
            $this->actingAs($this->reader)->putJson('/api/v1/notifications/rules', [
                'type' => NotificationTypes::LEGAL_RENEWAL_DUE,
                'enabled' => true,
                'channels' => [Channels::IN_APP, $channel],
            ])->assertStatus(422)->assertJsonPath('error', 'channel_unavailable');
        }

        self::assertSame(0, NotificationRule::query()->count(), 'a refused rule was saved');

        $channels = collect($this->getJson('/api/v1/notifications/rules')->json('meta.channels'))->keyBy('key');
        self::assertSame(Channels::ALL, $channels->keys()->all());
        self::assertTrue($channels[Channels::IN_APP]['available']);
        self::assertFalse($channels[Channels::WHATSAPP]['available']);
        self::assertNotSame('', $channels[Channels::WHATSAPP]['reason']);
    }

    /**
     * A rule saved before a push service existed must not keep its owner off the push for ever.
     */
    #[Test]
    public function a_rule_that_names_no_channel_follows_the_defaults_and_does_not_freeze_them(): void
    {
        $this->actingAs($this->reader)->putJson('/api/v1/notifications/rules', [
            'type' => NotificationTypes::LEGAL_RENEWAL_DUE,
            'enabled' => true,
        ])->assertOk()
            ->assertJsonPath('data.channels', Channels::DEFAULTS)
            ->assertJsonPath('data.channels_chosen', false);

        self::assertNull(NotificationRule::query()->sole()->channels);
    }

    #[Test]
    public function a_person_with_no_rule_is_shown_what_actually_happens_to_them(): void
    {
        $listed = collect($this->actingAs($this->reader)->getJson('/api/v1/notifications/rules')->json('data'))->keyBy('type');

        self::assertTrue($listed[NotificationTypes::LEGAL_DEADLINE_APPROACHING]['enabled']);
    }
}
