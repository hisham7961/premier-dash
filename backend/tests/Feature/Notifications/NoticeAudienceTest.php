<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Domain\Access\Permissions;
use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\DetectionWindow;
use App\Domain\Notifications\NotificationDispatcher;
use App\Domain\Notifications\NotificationTypes;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\Notification;
use App\Models\Permission;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\LinksALegalEntity;
use Tests\TestCase;

/**
 * Who hears of a legal matter, asked when it is written and again when it is opened.
 */
final class NoticeAudienceTest extends TestCase
{
    use LinksALegalEntity;
    use RefreshDatabase;

    private Company $kuwait;

    private Company $emirates;

    private LegalEntity $entity;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2027-03-01 09:00:00', 'Asia/Kuwait'));
        $this->seedPermissions();
        [, $this->kuwait, $this->emirates] = $this->seedCompanies();
        $this->entity = $this->legalEntity($this->kuwait);
        Queue::fake();
    }

    /** @return iterable<string, array{string}> */
    public static function legalTypes(): iterable
    {
        foreach (NotificationTypes::keys() as $type) {
            if (str_starts_with($type, 'legal_')) {
                yield $type => [$type];
            }
        }
    }

    #[Test]
    #[DataProvider('legalTypes')]
    public function every_legal_type_costs_a_legal_permission_and_speaks_both_languages(string $type): void
    {
        $meta = NotificationTypes::catalogue()[$type];

        self::assertLessThanOrEqual(48, strlen($type));
        // How the work of the centre itself is getting on is for whoever runs the platform.
        self::assertStringStartsWith($type === NotificationTypes::LEGAL_WORK_HEALTH ? 'admin.' : 'legal.', (string) $meta['permission']);

        foreach (['name_ar', 'description_ar', 'push_body_ar'] as $arabic) {
            self::assertMatchesRegularExpression('/\p{Arabic}/u', $meta[$arabic], $arabic);
        }

        // The lock screen says what kind of thing it is. No digits is the strongest form of "no
        // figure and no date", and no type here needs one.
        self::assertDoesNotMatchRegularExpression('/\d/', $meta['push_body'].$meta['push_body_ar']);
    }

    #[Test]
    #[DataProvider('legalTypes')]
    public function a_person_without_the_permission_or_without_the_entity_hears_nothing(string $type): void
    {
        $permission = (string) NotificationTypes::permissionFor($type);

        $needed = array_values(array_unique([Permissions::LEGAL_VIEW, $permission]));

        $entitled = $this->userWith($needed, [$this->kuwait->id]);
        $this->userWith([Permissions::SALES_VIEW], [$this->kuwait->id]);
        $elsewhere = $this->userWith($needed, [$this->emirates->id]);

        $this->raise(type: $type);

        self::assertSame([$entitled->id], Notification::query()->pluck('user_id')->all());
        self::assertSame(0, Notification::query()->where('user_id', $elsewhere->id)->count());
    }

    #[Test]
    public function a_notice_that_names_no_entity_is_refused_and_not_delivered_widely(): void
    {
        $this->userWith([Permissions::LEGAL_VIEW], [$this->kuwait->id]);
        $dispatcher = app(NotificationDispatcher::class);

        $dispatcher->dispatch($this->candidate(entityId: null, companyId: null), $this->window());
        $dispatcher->dispatch($this->candidate(entityId: null, companyId: $this->kuwait->id, key: 'b'), $this->window());

        self::assertSame(0, Notification::query()->count());
        self::assertSame(2, $dispatcher->outcomes()['unscoped']);
    }

    /**
     * A standalone entity has no company, so nothing about a company can decide who hears of it.
     */
    #[Test]
    public function a_standalone_entity_reaches_its_own_readers_and_nobody_else(): void
    {
        $standalone = $this->legalEntity();
        $granted = $this->userWith([Permissions::LEGAL_VIEW]);
        DB::table('user_legal_entity_access')->insert([
            'user_id' => $granted->id, 'legal_entity_id' => $standalone->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $bystander = $this->userWith([Permissions::LEGAL_VIEW], [$this->kuwait->id, $this->emirates->id]);

        app(NotificationDispatcher::class)->dispatch(
            $this->candidate(entityId: $standalone->id, companyId: null),
            $this->window(),
        );

        self::assertSame([$granted->id], Notification::query()->pluck('user_id')->all());
        $this->actingAs($granted)->getJson('/api/v1/notifications')->assertOk()->assertJsonPath('meta.total', 1);

        // Were the row to reach the wrong inbox by any other road, it would still not be shown.
        Notification::query()->update(['user_id' => $bystander->id]);
        $this->actingAs($bystander)->getJson('/api/v1/notifications')->assertOk()
            ->assertJsonPath('meta.total', 0)
            ->assertJsonPath('meta.unread', 0);
    }

    /** An entity with two companies: a reader of the second is as entitled as a reader of the first. */
    #[Test]
    public function a_reader_of_the_entitys_other_company_is_told_and_is_not_shown_the_first_one(): void
    {
        $this->linkCompany($this->entity, $this->emirates);
        $reader = $this->userWith([Permissions::LEGAL_VIEW], [$this->emirates->id]);

        $this->raise();

        $notice = Notification::query()->where('user_id', $reader->id)->sole();
        self::assertSame($this->entity->id, $notice->legal_entity_id);
        self::assertNull($notice->company_id, 'the notice names a company this reader does not hold');
    }

    /** A page shows one selection of companies, and a notice can be about another. */
    #[Test]
    public function a_notice_says_which_of_the_readers_companies_show_what_it_is_about(): void
    {
        $this->linkCompany($this->entity, $this->emirates);
        $both = $this->userWith([Permissions::LEGAL_VIEW], [$this->kuwait->id, $this->emirates->id]);
        $one = $this->userWith([Permissions::LEGAL_VIEW, Permissions::SALES_VIEW], [$this->emirates->id]);
        $this->raise();

        $companies = fn (User $reader): array => $this->actingAs($reader)->getJson('/api/v1/notifications')
            ->assertOk()->json('data.*.companies');

        self::assertSame([[$this->kuwait->id, $this->emirates->id]], $companies($both));
        self::assertSame([[$this->emirates->id]], $companies($one), 'a company this reader does not hold was named');

        // An alert about a company alone, and one about nobody's.
        Notification::query()->where('user_id', $one->id)->delete();
        foreach ([$this->emirates->id, null] as $company) {
            Notification::query()->create([
                'user_id' => $one->id, 'company_id' => $company, 'type' => NotificationTypes::LARGE_ORDER,
                'severity' => 'info', 'title' => 'An order', 'body' => 'An order', 'dedupe_key' => 'order-'.$company,
            ]);
        }

        self::assertSame([[], [$this->emirates->id]], $companies($one));
    }

    /** What a title is about has a name, and a name may be as long as it likes. */
    #[Test]
    public function a_title_longer_than_its_place_is_told_as_far_as_it_goes(): void
    {
        $this->userWith([Permissions::LEGAL_VIEW], [$this->kuwait->id]);
        app(NotificationDispatcher::class)->dispatch(new Candidate(
            type: NotificationTypes::LEGAL_DEADLINE_APPROACHING, companyId: null, dedupeKey: 'legal_event:long', severity: 'warning',
            title: str_repeat('Name ', 80), titleAr: str_repeat('كلمة ', 80), ageExempt: true, legalEntityId: $this->entity->id,
        ), $this->window());

        $told = Notification::query()->sole();
        $this->assertSame(255, mb_strlen($told->title));
        $this->assertStringEndsWith('…', $told->title);
        $this->assertLessThanOrEqual(255, mb_strlen($told->title_ar));
        $this->assertStringStartsWith('كلمة كلمة', $told->title_ar);
    }

    #[Test]
    public function a_permission_taken_away_takes_the_notice_with_it(): void
    {
        $reader = $this->userWith([Permissions::LEGAL_VIEW], [$this->kuwait->id]);
        $this->raise();

        $this->actingAs($reader)->getJson('/api/v1/notifications')->assertJsonPath('meta.total', 1);

        $reader->permissionOverrides()->syncWithoutDetaching([
            Permission::query()->where('key', Permissions::LEGAL_VIEW)->value('id') => ['granted' => false],
        ]);

        $this->actingAs(User::query()->findOrFail($reader->id))
            ->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonPath('meta.total', 0)
            ->assertJsonPath('meta.unread', 0)
            ->assertJsonPath('data', []);

        // Marking everything read must not touch, or count, what the list does not show.
        $this->postJson('/api/v1/notifications/read', ['all' => true])->assertJsonPath('data.marked_read', 0);
    }

    #[Test]
    public function an_entity_taken_away_takes_the_notice_with_it(): void
    {
        $reader = $this->userWith([Permissions::LEGAL_VIEW], [$this->kuwait->id]);
        $this->raise();
        $this->unlinkCompany($this->entity, $this->kuwait);

        $this->actingAs($reader)->getJson('/api/v1/notifications')->assertOk()->assertJsonPath('meta.total', 0);
    }

    #[Test]
    public function only_the_people_who_can_decide_hear_of_a_decision_that_waits(): void
    {
        $approver = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_APPROVE_ACTIONS], [$this->kuwait->id]);
        $this->userWith([Permissions::LEGAL_VIEW], [$this->kuwait->id]);

        app(NotificationDispatcher::class)->dispatch(
            $this->candidate(alsoRequires: [Permissions::LEGAL_APPROVE_ACTIONS]),
            $this->window(),
        );

        self::assertSame([$approver->id], Notification::query()->pluck('user_id')->all());
    }

    private function raise(string $type = NotificationTypes::LEGAL_DEADLINE_APPROACHING): void
    {
        app(NotificationDispatcher::class)->dispatch(
            $this->candidate(type: $type, entityId: $this->entity->id, companyId: $this->kuwait->id),
            $this->window(),
        );
    }

    private function candidate(
        string $type = NotificationTypes::LEGAL_DEADLINE_APPROACHING,
        ?int $entityId = 0,
        ?int $companyId = null,
        string $key = 'a',
        array $alsoRequires = [],
    ): Candidate {
        return new Candidate(
            type: $type,
            companyId: $companyId,
            dedupeKey: 'legal_event:'.$key,
            severity: 'warning',
            title: 'A filing falls due in 30 days',
            titleAr: 'يحل موعد تقديم خلال 30 يوماً',
            ageExempt: true,
            legalEntityId: $entityId === 0 ? $this->entity->id : $entityId,
            alsoRequires: $alsoRequires,
        );
    }

    private function window(): DetectionWindow
    {
        return new DetectionWindow(CarbonImmutable::now()->subDay(), CarbonImmutable::now());
    }
}
