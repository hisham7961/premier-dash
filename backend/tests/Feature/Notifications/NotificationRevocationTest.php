<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Domain\Notifications\NotificationTypes;
use App\Models\Company;
use App\Models\Notification;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A notification keeps a figure and a name for as long as the row exists.
 *
 * `NotificationDispatcher` asks `canAccessCompany()` once, when it works out who to deliver
 * to. After that the row sits in a feed carrying an amount, a counterparty and a deep link
 * straight to the record behind them — and every read path asked only whose row it was. A
 * company grant withdrawn afterwards changed nothing: the feed went on paying out, and the
 * unread badge went on counting.
 *
 * §31 names exactly this: revoked access must not be recoverable *"through old conversations,
 * summaries, attachments, embeddings, cached responses, or reports."* A notification is the
 * same kind of keepsake, and nothing deleted them either, which §44's retention requirement
 * covers and `premier:prune-notifications` now does.
 */
final class NotificationRevocationTest extends TestCase
{
    use RefreshDatabase;

    private Company $alpha;

    private Company $beta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();

        [, $this->alpha, $this->beta] = $this->seedCompanies();
    }

    private function notify(
        User $user,
        ?Company $company,
        string $title,
        array $extra = [],
        string $amount = '48,000.000',
    ): Notification {
        static $n = 0;
        $n++;

        return Notification::query()->create([
            'user_id' => $user->id,
            'company_id' => $company?->id,
            'type' => NotificationTypes::LARGE_ORDER,
            'severity' => 'info',
            'title' => $title,
            'title_ar' => $title,
            'body' => $title.' — '.$amount.' KWD',
            'body_ar' => $title,
            'data' => ['amount' => $amount],
            'deep_link' => '/orders/9001',
            'dedupe_key' => 'test-'.$n,
            ...$extra,
        ]);
    }

    #[Test]
    public function the_feed_drops_a_notification_for_a_company_the_reader_has_lost(): void
    {
        $user = $this->userWithEverything([$this->alpha->id, $this->beta->id]);

        // Distinct figures, so the assertion below tests the one that should be gone rather
        // than matching a string the surviving notification also happens to carry.
        $this->notify($user, $this->alpha, 'Large order at the first company', amount: '12,000.000');
        $this->notify(
            $user,
            $this->beta,
            'Al-Faisal Trading ordered from the second company',
            amount: '48,000.000',
        );

        $both = $this->actingAs($user)->getJson('/api/v1/notifications')->assertOk();
        $this->assertSame(2, $both->json('meta.total'));
        $this->assertSame(2, $both->json('meta.unread'));

        $user->companies()->sync([$this->alpha->id]);

        $after = $this->actingAs(User::query()->findOrFail($user->id))
            ->getJson('/api/v1/notifications')
            ->assertOk();

        $this->assertSame(1, $after->json('meta.total'));
        // The badge too. A count of two over a list of one is both a disclosure and a lie.
        $this->assertSame(1, $after->json('meta.unread'));
        $this->assertStringNotContainsString('Al-Faisal Trading', $after->getContent());
        $this->assertStringNotContainsString('48,000.000', $after->getContent());
        // And the one they still hold is genuinely there, so this is a filter and not a wipe.
        $this->assertStringContainsString('12,000.000', $after->getContent());
    }

    #[Test]
    public function a_platform_notification_belongs_to_nobody_in_particular_and_stays(): void
    {
        $user = $this->userWithEverything([$this->alpha->id]);

        // No company: an expiring API key, a sync that stopped. It is about the installation,
        // not about a business, so narrowing company access must not hide it.
        $this->notify($user, null, 'The Odoo API key expires in seven days');

        $user->companies()->sync([]);

        $response = $this->actingAs(User::query()->findOrFail($user->id))
            ->getJson('/api/v1/notifications')
            ->assertOk();

        $this->assertSame(1, $response->json('meta.total'));
        $this->assertSame('The Odoo API key expires in seven days', $response->json('data.0.title'));
    }

    #[Test]
    public function marking_all_read_clears_only_what_the_reader_can_see(): void
    {
        $user = $this->userWithEverything([$this->alpha->id, $this->beta->id]);

        $mine = $this->notify($user, $this->alpha, 'First company');
        $lost = $this->notify($user, $this->beta, 'Second company');

        $user->companies()->sync([$this->alpha->id]);

        $response = $this->actingAs(User::query()->findOrFail($user->id))
            ->postJson('/api/v1/notifications/read', ['all' => true])
            ->assertOk();

        // One, not two: the count returned has to match what actually disappeared from view.
        $this->assertSame(1, $response->json('data.marked_read'));
        $this->assertNotNull($mine->fresh()->read_at);
        // And the one they cannot see is left exactly as it was, for the day access returns.
        $this->assertNull($lost->fresh()->read_at);
    }

    #[Test]
    public function access_that_did_not_change_still_sees_everything(): void
    {
        $user = $this->userWithEverything([$this->alpha->id, $this->beta->id]);

        $this->notify($user, $this->alpha, 'First company');
        $this->notify($user, $this->beta, 'Second company');

        // The control: the gate must not be quietly refusing everything.
        $user->companies()->sync([$this->alpha->id, $this->beta->id]);

        $response = $this->actingAs(User::query()->findOrFail($user->id))
            ->getJson('/api/v1/notifications')
            ->assertOk();

        $this->assertSame(2, $response->json('meta.total'));
        $this->assertSame(2, $response->json('meta.unread'));
    }

    #[Test]
    public function the_prune_keeps_an_unread_notification_four_times_as_long(): void
    {
        $user = $this->userWithEverything([$this->alpha->id]);
        $days = (int) config('premier.notifications.retention_days', 90);

        $recent = $this->notify($user, $this->alpha, 'Recent, read', [
            'read_at' => CarbonImmutable::now()->subDay(),
            'created_at' => CarbonImmutable::now()->subDays(2),
        ]);
        $oldRead = $this->notify($user, $this->alpha, 'Old, read', [
            'read_at' => CarbonImmutable::now()->subDays($days + 2),
            'created_at' => CarbonImmutable::now()->subDays($days + 5),
        ]);
        $oldUnread = $this->notify($user, $this->alpha, 'Old, never read', [
            'created_at' => CarbonImmutable::now()->subDays($days + 5),
        ]);
        $ancientUnread = $this->notify($user, $this->alpha, 'Ancient, never read', [
            'created_at' => CarbonImmutable::now()->subDays(($days * 4) + 5),
        ]);

        $this->artisan('premier:prune-notifications')->assertSuccessful();

        $this->assertNotNull($recent->fresh(), 'a recent notification was pruned');
        $this->assertNull($oldRead->fresh(), 'a read notification past retention was kept');
        // Read and unread are not the same promise: an owner back from a month away should
        // still find what happened while they were gone.
        $this->assertNotNull($oldUnread->fresh(), 'an unread notification was pruned too early');
        $this->assertNull($ancientUnread->fresh(), 'an unread notification was kept for ever');
    }

    #[Test]
    public function retention_set_to_zero_prunes_nothing(): void
    {
        config(['premier.notifications.retention_days' => 0]);

        $user = $this->userWithEverything([$this->alpha->id]);
        $ancient = $this->notify($user, $this->alpha, 'Ancient', [
            'created_at' => CarbonImmutable::now()->subYears(5),
            'read_at' => CarbonImmutable::now()->subYears(5),
        ]);

        $this->artisan('premier:prune-notifications')->assertSuccessful();

        $this->assertNotNull($ancient->fresh(), 'retention off still deleted a row');
    }
}
