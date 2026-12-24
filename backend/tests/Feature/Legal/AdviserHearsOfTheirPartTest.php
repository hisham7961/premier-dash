<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Engagement;
use App\Domain\Access\Permissions;
use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\DetectionWindow;
use App\Domain\Notifications\LegalNotices;
use App\Domain\Notifications\NoticeAccess;
use App\Domain\Notifications\NotificationDispatcher;
use App\Domain\Notifications\NotificationTypes;
use App\Jobs\SendPushNotification;
use App\Models\AdviserAssignment;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\Notification;
use App\Models\Task;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EngagesAnAdviser;
use Tests\Support\LinksALegalEntity;
use Tests\Support\SignsInAfresh;
use Tests\Support\WritesDatedLegalRecords;
use Tests\TestCase;

/**
 * An adviser hears of what was given to them and of the days in the parts they may open, and answers for nobody.
 */
final class AdviserHearsOfTheirPartTest extends TestCase
{
    use EngagesAnAdviser;
    use LinksALegalEntity;
    use RefreshDatabase;
    use SignsInAfresh;
    use WritesDatedLegalRecords;

    /** Everything an engagement can let somebody read, so that only the parts it names are left to decide. */
    private const EVERYTHING = ['opens_accounting' => true, 'opens_payroll' => true, 'opens_owners' => true, 'opens_privileged' => true];

    private Company $company;

    private LegalEntity $entity;

    private User $adviser;

    private UserLegalEntityAccess $engagement;

    /** @var array<string, int> the number of the record of each kind that was given */
    private array $numbers = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-20 09:00:00', 'Asia/Kuwait'));
        $this->seedPermissions();
        [, $this->company] = $this->seedCompanies();
        $this->entity = $this->legalEntity($this->company, ['name' => 'Lantern Holding', 'name_ar' => 'لانترن القابضة']);
        $this->adviser = $this->adviserFromOutside();
        $this->engagement = $this->engage($this->adviser, $this->entity, ['areas' => ['tax']] + self::EVERYTHING);
        Queue::fake();
    }

    /** The records themselves, looked at by the schedule: each adviser hears of the parts they were let into. */
    #[Test]
    public function the_days_of_a_part_reach_whoever_may_open_it_and_nobody_else_from_outside(): void
    {
        $place = Jurisdiction::query()->create(['code' => 'ZY', 'level' => 'country', 'country_code' => 'ZY', 'name' => 'Synthetic Place', 'name_ar' => 'مكان تجريبي', 'timezone' => 'Asia/Kuwait', 'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN]);
        $soon = CarbonImmutable::parse('2027-01-19')->toDateString();
        $paper = $this->paper($this->entity, $soon);
        $given = [
            'obligation' => $this->duty($this->entity, $place, null, $soon, ['due_document_id' => $paper->id]),
            'risk' => $this->risk($this->entity, $soon),
            'case' => $this->matter($this->entity, ['action_deadline' => $soon]),
            'registration' => $this->registration($this->entity, $soon),
            'document' => $paper,
        ];
        $clerk = $this->userWith([Permissions::LEGAL_VIEW], [(int) $this->company->id]);
        $parts = [];
        // Engaged for a part and given nothing of it: there is no day to tell them of.
        $waits = $this->adviserFromOutside(name: 'Lantern waits');
        $this->engage($waits, $this->entity, ['areas' => Engagement::AREAS] + self::EVERYTHING);

        foreach (['obligations', 'cases', 'documents', 'corporate', 'filings', 'reports'] as $area) {
            $parts[$area] = $this->adviserFromOutside(name: 'Lantern '.$area);
            $engagement = $this->engage($parts[$area], $this->entity, ['areas' => [$area]] + self::EVERYTHING);

            foreach ($given as $kind => $record) {
                if (AdviserAssignment::AREA_OF[$kind] === $area) {
                    $this->assign($engagement, $kind, (int) $record->id);
                }
            }
        }

        $this->artisan('notifications:evaluate')->assertSuccessful();

        self::assertEqualsCanonicalizing(['duty', 'risk', 'case', 'document', 'registration'], $this->daysToldTo($clerk));
        self::assertSame([], Notification::query()->where('user_id', $this->adviser->id)->pluck('type')->all(), 'let into the tax pages and told of another part');
        self::assertSame(['duty'], $this->daysToldTo($parts['obligations']));
        self::assertEqualsCanonicalizing(['risk', 'case'], $this->daysToldTo($parts['cases']));
        self::assertSame(['document'], $this->daysToldTo($parts['documents']));
        self::assertSame(['registration'], $this->daysToldTo($parts['corporate']));
        self::assertSame([], $this->daysToldTo($waits));
        self::assertSame([], $this->daysToldTo($parts['filings']));
        self::assertSame([], $this->daysToldTo($parts['reports']));
    }

    /** Every kind there is, handed out and kept: what is written down for an adviser and what they may read are one answer. */
    #[Test]
    public function what_is_handed_out_and_what_is_read_are_the_same_answer(): void
    {
        $records = [null, 'closing', 'approval', Engagement::WORK, ...Engagement::daysUnder(Engagement::AREAS)];

        $this->gives($this->engagement);

        foreach ([['tax'], ['documents', 'cases'], Engagement::AREAS] as $areas) {
            $this->engagement->update(['areas' => $areas]);
            Notification::query()->delete();
            $expected = [];
            $dispatcher = app(NotificationDispatcher::class);

            foreach (NotificationTypes::keys() as $type) {
                foreach ($records as $record) {
                    foreach ([true, false] as $theirs) {
                        $key = $type.'|'.$record.'|'.($theirs ? 'theirs' : 'everybodys');
                        $dispatcher->dispatch($this->said($type, $record, $key, $theirs ? (int) $this->adviser->id : null), $this->window());

                        if (Engagement::tells($type, $record, $areas, $theirs)) {
                            $expected[] = $key;
                        }
                    }
                }
            }

            self::assertNotSame([], $expected);
            self::assertEqualsCanonicalizing($expected, Notification::query()->where('user_id', $this->adviser->id)->pluck('dedupe_key')->all());
            self::assertEqualsCanonicalizing($expected, $this->readableByThem(), 'something was written down for them that they may not read');

            // Were a row to stand under their name by any other road, it would still not be shown.
            Notification::query()->delete();
            foreach (NotificationTypes::keys() as $type) {
                foreach ($records as $record) {
                    $this->kept($type, $record, $type.'|'.$record.'|theirs');
                }
            }
            self::assertEqualsCanonicalizing(
                array_values(array_filter($expected, static fn (string $key): bool => str_ends_with($key, '|theirs'))),
                array_values(array_filter($this->readableByThem(), static fn (string $key): bool => Engagement::tells(explode('|', $key)[0], explode('|', $key)[1] ?: null, $areas, true))),
            );
            self::assertSame([], array_values(array_filter($this->readableByThem(), static fn (string $key): bool => ! Engagement::tells(explode('|', $key)[0], explode('|', $key)[1] ?: null, $areas, true))));
        }
    }

    /** Two businesses of one owner engage the same adviser for different things. */
    #[Test]
    public function what_one_business_opens_says_nothing_about_the_other(): void
    {
        $sister = $this->legalEntity(null, ['name' => 'Harbour Holding', 'name_ar' => 'هاربر القابضة']);
        $this->engagement->update(['areas' => ['documents']]);
        $theirs = $this->engage($this->adviser, $sister, ['areas' => ['cases']]);

        foreach ([[$this->entity, $this->engagement], [$sister, $theirs]] as [$entity, $engagement]) {
            $this->gives($engagement);

            foreach (['document', 'case'] as $record) {
                app(NotificationDispatcher::class)->dispatch($this->said(NotificationTypes::LEGAL_DEADLINE_APPROACHING, $record, $entity->id.':'.$record, null, (int) $entity->id), $this->window());
            }
        }

        self::assertEqualsCanonicalizing([$this->entity->id.':document', $sister->id.':case'], $this->readableByThem());
    }

    /** What was opened and is shut again is gone from the list, from the count and from the phone. */
    #[Test]
    public function a_part_that_is_shut_takes_its_notices_with_it(): void
    {
        $this->engagement->update(['areas' => ['cases', 'documents']]);
        $this->gives($this->engagement);
        foreach (['case', 'document'] as $record) {
            app(NotificationDispatcher::class)->dispatch($this->said(NotificationTypes::LEGAL_DEADLINE_APPROACHING, $record, $record), $this->window());
        }
        self::assertSame(2, $this->callAs($this->adviser, 'GET', '/api/v1/notifications')->assertOk()->json('meta.total'));

        $this->engagement->update(['areas' => ['documents']]);

        $list = $this->callAs($this->adviser, 'GET', '/api/v1/notifications')->assertOk();
        self::assertSame(['document'], array_column(array_column($list->json('data'), 'data'), 'kind'));
        self::assertSame([1, 1], [$list->json('meta.total'), $list->json('meta.unread')]);

        $of = Notification::query()->where('data->kind', 'case')->sole();
        app()->call([new SendPushNotification((int) $of->id), 'handle']);
        self::assertSame('no_longer_permitted', $of->fresh()->push_result);
    }

    /** A question that was put to them, and an answer to theirs, whatever part it is about. */
    #[Test]
    public function what_was_given_to_them_reaches_them(): void
    {
        $clerk = $this->userWith([Permissions::LEGAL_VIEW], [(int) $this->company->id]);

        foreach ([$this->adviser, $clerk] as $n => $holder) {
            Task::query()->create([
                'scope_kind' => Task::SCOPE_LEGAL_ENTITY, 'legal_entity_id' => $this->entity->id, 'kind' => Task::ADVISER_REVIEW, 'title' => 'Give your verdict '.$n,
                'state' => Task::OPEN, 'origin' => Task::BY_A_PERSON, 'assigned_to' => $holder->id, 'assigned_by' => $this->userWith([])->id, 'assigned_at' => now(), 'target_on' => '2026-12-27',
            ]);
        }

        $this->artisan('notifications:evaluate')->assertSuccessful();

        self::assertEqualsCanonicalizing(
            [NotificationTypes::LEGAL_WORK_GIVEN, NotificationTypes::LEGAL_DEADLINE_APPROACHING],
            Notification::query()->where('user_id', $this->adviser->id)->pluck('type')->all(),
        );
        self::assertCount(2, $this->readableByThem());
        self::assertStringNotContainsString('verdict 1', (string) json_encode(Notification::query()->where('user_id', $this->adviser->id)->pluck('body')->all()));
    }

    /** Whoever is from outside takes nothing on for the business, so silence goes on being silence. */
    #[Test]
    public function taking_a_matter_on_is_for_the_business(): void
    {
        $this->engagement->update(['areas' => ['obligations']]);
        $this->gives($this->engagement);
        $officer = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_OBLIGATIONS], [(int) $this->company->id]);
        $this->app->instance(LegalNotices::class, new class implements LegalNotices
        {
            public function candidates(string $type, DetectionWindow $window): iterable
            {
                return [];
            }

            public function stillStands(string $type, ?int $legalEntityId, array $data): bool
            {
                return true;
            }
        });
        app(NotificationDispatcher::class)->dispatch($this->said(NotificationTypes::LEGAL_DEADLINE_APPROACHING, 'duty', 'a-duty'), $this->window());
        $theirs = Notification::query()->where('user_id', $this->adviser->id)->sole();

        $list = $this->callAs($this->adviser, 'GET', '/api/v1/notifications')->assertOk();
        self::assertSame([false], array_column($list->json('data'), 'needs_answer'), 'a button was offered that nothing answers');
        self::assertSame([true], array_column($this->callAs($officer, 'GET', '/api/v1/notifications')->assertOk()->json('data'), 'needs_answer'));

        $this->callAs($this->adviser, 'POST', "/api/v1/notifications/{$theirs->id}/acknowledge")
            ->assertForbidden()->assertJsonPath('error', 'outside_engagement');
        self::assertSame(0, Notification::query()->whereNotNull('acknowledged_at')->count());

        // Reading it is theirs, and answers nothing.
        $this->callAs($this->adviser, 'POST', '/api/v1/notifications/read', ['all' => true])->assertOk()->assertJsonPath('data.marked_read', 1);

        $this->travel(3)->days();
        $this->artisan('notifications:escalate')->assertSuccessful();
        self::assertSame([(int) $officer->id], Notification::query()->where('level', 2)->pluck('user_id')->map(intval(...))->all());
        self::assertSame(['a-duty'], $this->readableByThem());
    }

    /** What an adviser had taken on before is a question for the business again, and what a colleague took on is not. */
    #[Test]
    public function the_upgrade_asks_again_about_what_only_an_adviser_took_on(): void
    {
        $clerk = $this->userWith([Permissions::LEGAL_VIEW], [(int) $this->company->id]);

        foreach (['theirs' => $this->adviser, 'ours' => $clerk] as $key => $by) {
            $this->kept(NotificationTypes::LEGAL_DEADLINE_APPROACHING, 'duty', $key, ['user_id' => $clerk->id, 'acknowledged_at' => now(), 'acknowledged_by' => $by->id]);
        }

        (require database_path('migrations/2027_04_15_090000_what_an_adviser_took_on_waits_for_an_answer.php'))->up();

        $kept = Notification::query()->orderBy('id')->get()->keyBy('dedupe_key');
        self::assertSame([null, null], [$kept['theirs']->acknowledged_at, $kept['theirs']->acknowledged_by]);
        self::assertNotNull($kept['ours']->acknowledged_at);
        self::assertSame((int) $clerk->id, (int) $kept['ours']->acknowledged_by);
    }

    /** @return list<string> the kinds of record this person was told a day of */
    private function daysToldTo(User $person): array
    {
        return array_values(Notification::query()->where('user_id', $person->id)->orderBy('id')->get()->map(static fn (Notification $one): string => (string) ($one->data['kind'] ?? $one->type))->all());
    }

    /**
     * One record of each kind that has a day, and each page about the whole entity that has some. What the
     * engagement does not name stays closed, given or not.
     */
    private function gives(UserLegalEntityAccess $engagement): void
    {
        $entity = LegalEntity::query()->withoutGlobalScopes()->findOrFail($engagement->legal_entity_id);
        $duty = $this->dutyOf($entity);
        $this->numbers = ['duty' => (int) $duty->id, 'document' => (int) $this->paper($entity, null)->id, 'letter' => 72, 'case' => 73, 'risk' => 74, 'registration' => 75, 'act' => 76, 'dividend' => 77, 'agreement' => 78, 'rule' => 79, 'change' => 80, 'evidence' => DB::table('legal_obligation_evidence')->insertGetId([
            'legal_obligation_id' => $duty->id, 'legal_entity_id' => $engagement->legal_entity_id, 'kind' => 'document', 'reference' => 'Receipt', 'recorded_at' => now(),
        ])];

        foreach (['obligation' => 'duty', 'document' => 'document', 'letter' => 'letter', 'case' => 'case', 'risk' => 'risk', 'registration' => 'registration'] as $kind => $day) {
            $this->assign($engagement, $kind, $this->numbers[$day]);
        }

        foreach (['governance', 'corporate_file', 'law'] as $page) {
            $this->assign($engagement, AdviserAssignment::REGISTER, $page);
        }
    }

    /** @return list<string> */
    private function readableByThem(): array
    {
        $reader = User::query()->findOrFail($this->adviser->id);

        return array_values(NoticeAccess::readableBy($reader, [(int) $this->company->id])->orderBy('id')->pluck('dedupe_key')->all());
    }

    /** @param  array<string, mixed>  $more */
    private function kept(string $type, ?string $record, string $key, array $more = []): void
    {
        Notification::query()->create($more + [
            'user_id' => $this->adviser->id, 'legal_entity_id' => $this->entity->id, 'company_id' => $this->company->id, 'type' => $type, 'severity' => 'info',
            'title' => 'Something', 'body' => 'Something', 'dedupe_key' => $key, 'data' => array_filter(['kind' => $record, 'record_id' => $this->numbers[$record] ?? null]),
        ]);
    }

    private function said(string $type, ?string $record, string $key, ?int $only = null, ?int $entity = null): Candidate
    {
        return new Candidate(
            type: $type,
            companyId: $entity === null ? (int) $this->company->id : null,
            dedupeKey: $key,
            severity: 'info',
            title: 'Something',
            titleAr: 'شيء ما',
            data: array_filter(['kind' => $record, 'record_id' => $this->numbers[$record] ?? null]),
            onlyForUserId: $only,
            ageExempt: true,
            announceOnFirstRun: true,
            legalEntityId: $entity ?? (int) $this->entity->id,
        );
    }

    private function window(): DetectionWindow
    {
        return new DetectionWindow(CarbonImmutable::now()->subDay(), CarbonImmutable::now());
    }
}
