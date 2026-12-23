<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Domain\Access\Permissions;
use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\DetectionWindow;
use App\Domain\Notifications\LegalNotices;
use App\Domain\Notifications\NoticeEscalation;
use App\Domain\Notifications\NotificationDispatcher;
use App\Domain\Notifications\NotificationTypes;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\Notification;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\LinksALegalEntity;
use Tests\TestCase;

/**
 * A legal notice is somebody's to take on, and is said again higher up when nobody does.
 */
final class NoticeEscalationTest extends TestCase
{
    use LinksALegalEntity;
    use RefreshDatabase;

    private Company $company;

    private LegalEntity $entity;

    private User $clerk;

    private User $officer;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2027-03-01 09:00:00', 'Asia/Kuwait'));

        $this->seedPermissions();
        [, $this->company] = $this->seedCompanies();
        $this->entity = $this->legalEntity($this->company);

        $this->clerk = $this->userWith([Permissions::LEGAL_VIEW], [$this->company->id]);
        $this->officer = $this->userWith(
            [Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_OBLIGATIONS],
            [$this->company->id],
        );
        $this->owner = $this->userWith([], [], isOwner: true);

        Queue::fake();
        $this->matterStands(true);
    }

    #[Test]
    public function an_unanswered_notice_is_raised_once_more_to_the_people_who_can_act(): void
    {
        $this->raise();
        self::assertSame(3, Notification::query()->where('level', 1)->count());

        // One minute short of the window: nothing.
        $this->travel(47)->hours();
        $this->travel(59)->minutes();
        $this->artisan('notifications:escalate')->assertSuccessful();
        self::assertSame(0, Notification::query()->where('level', 2)->count());

        $this->travel(1)->minutes();
        $this->artisan('notifications:escalate')->assertSuccessful();

        $second = Notification::query()->where('level', 2)->get();

        self::assertEqualsCanonicalizing([$this->officer->id, $this->owner->id], $second->pluck('user_id')->all());
        self::assertSame(['legal_event:7:30'.NoticeEscalation::SUFFIX], $second->pluck('dedupe_key')->unique()->values()->all());
        self::assertSame(['danger'], $second->pluck('severity')->unique()->values()->all());

        // Again and again, and it is still one second-level row each and no new first-level one.
        $this->travel(3)->days();
        $this->artisan('notifications:escalate')->assertSuccessful();
        $this->artisan('notifications:escalate')->assertSuccessful();

        self::assertSame(3, Notification::query()->where('level', 1)->count());
        self::assertSame(2, Notification::query()->where('level', 2)->count());
    }

    /** What was settled is not marked, so a list cut short would hold the same settled ones every hour. */
    #[Test]
    public function every_unanswered_notice_is_looked_at_however_many_there_are(): void
    {
        config(['premier.notifications.detector_row_limit' => 1]);
        $this->raise('legal_event:7:30');
        $this->raise('legal_event:8:30');
        $this->raise('legal_event:9:30');

        $this->travel(49)->hours();
        $this->artisan('notifications:escalate')->assertSuccessful();

        self::assertEqualsCanonicalizing(
            array_map(static fn (int $n): string => "legal_event:{$n}:30".NoticeEscalation::SUFFIX, [7, 8, 9]),
            Notification::query()->where('level', 2)->pluck('dedupe_key')->unique()->values()->all(),
        );
    }

    #[Test]
    public function answering_it_stops_the_escalation_for_everybody_who_was_told(): void
    {
        $this->raise();
        $mine = Notification::query()->where('user_id', $this->clerk->id)->sole();

        $this->actingAs($this->clerk)
            ->postJson("/api/v1/notifications/{$mine->id}/acknowledge")
            ->assertOk()
            ->assertJsonPath('data.acknowledged_by', $this->clerk->name)
            ->assertJsonPath('data.already_answered', false)
            // Their own, and not the copies of the two others who were told.
            ->assertJsonPath('data.notices', [$mine->id]);

        self::assertSame(3, Notification::query()->whereNotNull('acknowledged_at')
            ->where('acknowledged_by', $this->clerk->id)->count());

        $this->travel(5)->days();
        $this->artisan('notifications:escalate')->assertSuccessful();

        self::assertSame(0, Notification::query()->where('level', 2)->count());

        $trail = AuditLog::query()->where('action', 'legal.notice_acknowledged')->sole();
        self::assertSame($this->clerk->id, $trail->user_id);
        self::assertSame($this->company->id, $trail->company_id);
    }

    #[Test]
    public function reading_a_notice_is_not_answering_it(): void
    {
        $this->raise();

        foreach ([$this->clerk, $this->officer, $this->owner] as $reader) {
            $this->actingAs($reader)->postJson('/api/v1/notifications/read', ['all' => true])->assertOk();
        }

        $this->travel(3)->days();
        $this->artisan('notifications:escalate')->assertSuccessful();

        self::assertSame(2, Notification::query()->where('level', 2)->count());
    }

    #[Test]
    public function a_matter_that_was_settled_is_not_escalated_because_nobody_pressed_a_button(): void
    {
        $this->raise();
        $this->matterStands(false);

        $this->travel(3)->days();
        $this->artisan('notifications:escalate')->assertSuccessful();

        self::assertSame(0, Notification::query()->where('level', 2)->count());
    }

    #[Test]
    public function the_trail_outlives_the_notices_it_is_about(): void
    {
        $this->raise();
        $mine = Notification::query()->where('user_id', $this->officer->id)->sole();
        $this->actingAs($this->officer)->postJson("/api/v1/notifications/{$mine->id}/acknowledge")->assertOk();

        $this->travel(400)->days();
        $this->artisan('premier:prune-notifications')->assertSuccessful();

        self::assertSame(0, Notification::query()->count());
        self::assertSame(
            ['legal.notice_raised', 'legal.notice_acknowledged'],
            AuditLog::query()->where('action', 'like', 'legal.notice_%')->orderBy('id')->pluck('action')->all(),
        );
        self::assertSame([$this->company->id], AuditLog::query()->where('action', 'like', 'legal.notice_%')
            ->distinct()->pluck('company_id')->all());
    }

    #[Test]
    public function a_notice_nobody_has_to_take_on_cannot_be_answered(): void
    {
        $news = Notification::query()->create([
            'user_id' => $this->owner->id,
            'type' => NotificationTypes::DAILY_SUMMARY,
            'title' => 'Yesterday',
            'dedupe_key' => 'daily:1',
        ]);

        $this->actingAs($this->owner)
            ->postJson("/api/v1/notifications/{$news->id}/acknowledge")
            ->assertStatus(422)
            ->assertJsonPath('error', 'nothing_to_answer');

        self::assertNull($news->refresh()->acknowledged_at);
    }

    #[Test]
    public function nobody_can_answer_a_notice_that_is_not_theirs_or_that_they_may_no_longer_read(): void
    {
        $this->raise();
        $clerks = Notification::query()->where('user_id', $this->clerk->id)->sole();

        $this->actingAs($this->officer)->postJson("/api/v1/notifications/{$clerks->id}/acknowledge")->assertNotFound();

        $this->unlinkCompany($this->entity, $this->company);

        $this->actingAs(User::query()->findOrFail($this->clerk->id))
            ->postJson("/api/v1/notifications/{$clerks->id}/acknowledge")
            ->assertNotFound();

        self::assertNull($clerks->refresh()->acknowledged_at);
    }

    private function raise(string $key = 'legal_event:7:30'): void
    {
        app(NotificationDispatcher::class)->dispatch(new Candidate(
            type: NotificationTypes::LEGAL_DEADLINE_APPROACHING,
            companyId: $this->company->id,
            dedupeKey: $key,
            severity: 'warning',
            title: 'A filing falls due in 30 days',
            titleAr: 'يحل موعد تقديم خلال 30 يومًا',
            ageExempt: true,
            legalEntityId: $this->entity->id,
        ), new DetectionWindow(CarbonImmutable::now()->subDay(), CarbonImmutable::now()));
    }

    private function matterStands(bool $stands): void
    {
        $this->app->bind(LegalNotices::class, fn () => new class($stands) implements LegalNotices
        {
            public function __construct(private readonly bool $stands) {}

            public function candidates(string $type, DetectionWindow $window): iterable
            {
                return [];
            }

            public function stillStands(string $type, ?int $legalEntityId, array $data): bool
            {
                return $this->stands;
            }
        });
    }
}
