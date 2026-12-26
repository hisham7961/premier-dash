<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce;

use App\Domain\Access\Permissions as P;
use App\Domain\Workforce\Offices\WorkforceSwitch;
use App\Domain\Workforce\Work\RunTurns;
use App\Models\AiSpend;
use App\Models\AppSetting;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceGrant;
use App\Models\WorkforceOffice;
use App\Models\WorkforceRun;
use App\Models\WorkforceTrial;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as Way;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\InventedWork;
use Tests\Support\WorkforceWorld;
use Tests\TestCase;

/** The center before anybody turned it on, turned off with work in it, on again, and after a backup was restored. */
final class OffAndOnAgainTest extends TestCase
{
    use InventedWork;
    use RefreshDatabase;
    use WorkforceWorld;

    /** What answers whoever may see the center while it is off: that it is, which kinds of employees there could be, and, for who may stop it, what is stopped. */
    private const THAT_IT_IS_OFF = ['api/v1/workforce/center/offices', 'api/v1/workforce/center/templates', 'api/v1/workforce/center/emergency'];

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->openTheOffices([P::FINANCE_VIEW, P::WORKFORCE_ASSIGN, P::WORKFORCE_STAFF, P::WORKFORCE_STOP, P::WORKFORCE_GOVERN, P::WORKFORCE_VIEW_COSTS, P::WORKFORCE_USE_AI]);
        $this->skillsDo(['sales' => self::found()]);
    }

    #[Test]
    public function an_installation_nobody_has_decided_for_is_off_and_nobody_is_shown_a_page(): void
    {
        AppSetting::query()->where('key', 'workforce.center')->delete();
        Cache::flush();
        self::assertFalse(app(WorkforceSwitch::class)->isOn());
        self::assertSame(['on' => false, 'since' => null, 'by' => null, 'reason' => null], app(WorkforceSwitch::class)->center());

        // An upgrade gives no role any of its permissions, so the menu of nobody but the owner names it.
        self::assertSame(0, DB::table('permission_role')->join('permissions', 'permissions.id', '=', 'permission_role.permission_id')->where('permissions.key', 'like', 'workforce.%')->count());
        self::assertSame(self::THAT_IT_IS_OFF, array_keys($this->opened($this->insider)));
        $this->actingAs($this->insider)->getJson('/api/v1/workforce/center/offices')->assertOk()->assertJsonPath('data.on', false)->assertJsonPath('data.may', []);
        self::assertNotSame([], $this->actingAs($this->owner)->getJson('/api/v1/workforce/center/offices')->assertOk()->json('data.may'));
    }

    #[Test]
    public function turned_off_with_work_in_it_nothing_moves_and_on_again_everything_goes_on(): void
    {
        $waits = $this->queued($this->oursOffice);
        $this->queued($this->twoBooksOffice);
        $before = $this->center();
        $this->turnTheWorkforce(false);

        $this->everybodyComes();
        self::assertSame($before, $this->center());
        self::assertSame(0, AiSpend::query()->count());
        self::assertSame(self::THAT_IT_IS_OFF, array_keys($this->opened($this->insider)));

        $this->turnTheWorkforce(true);
        self::assertSame($before, $this->center());
        self::assertSame([WorkforceOffice::ON], $this->pastTheDoors(static fn () => WorkforceOffice::query()->distinct()->pluck('state')->all()));
        $this->artisan('premier:workforce-turns')->assertSuccessful();
        $this->aWorkerComes();
        self::assertSame(WorkforceRun::COMPLETED, $this->lastRun($waits)?->outcome);
    }

    #[Test]
    public function what_was_under_way_when_the_backup_was_taken_goes_on_and_what_was_lent_is_lent_no_longer(): void
    {
        $order = $this->queued($this->oursOffice);
        $queue = Queue::getFacadeRoot();
        Queue::fake();
        $this->artisan('premier:workforce-turns')->assertSuccessful();
        $lease = app(RunTurns::class)->claim();
        self::assertNotNull($lease);
        Queue::swap($queue);
        config(['horizon.defaults' => ['one' => ['queue' => ['rehearsal_of_a_restore']]]]);
        $grant = $this->lent($this->pastTheDoors(fn (): WorkforceDeployment => WorkforceDeployment::query()->findOrFail($order->deployment_id)));
        $trial = $this->underTest();

        $this->artisan('premier:after-restore')->expectsOutputToContain('look at its emergency page before the workers start')->assertSuccessful();
        self::assertSame(WorkforceGrant::IN_FORCE, $this->pastTheDoors(static fn () => $grant->refresh()->state));
        self::assertSame(0, Artisan::call('premier:after-restore', ['--write' => true]));

        $this->pastTheDoors(static function () use ($grant, $trial): void {
            self::assertSame(WorkforceGrant::TAKEN_BACK, $grant->refresh()->state);
            self::assertSame(WorkforceTrial::NOT_RUN, $trial->refresh()->state);
        });
        self::assertSame($lease['run'], $this->lastRun($order)?->id);
        $this->aWorkerComes();
        self::assertSame(WorkforceRun::COMPLETED, $this->lastRun($order)?->outcome);
        self::assertCount(1, $this->results($order));
    }

    /** Whatever the center does by itself: its commands by the clock, and each kind of its jobs. */
    private function everybodyComes(): void
    {
        $names = array_filter(array_map(static fn (Event $one): string => (string) preg_replace('/^.*\bartisan\W+/', '', (string) $one->command), app(Schedule::class)->events()), static fn (string $name): bool => str_starts_with($name, 'premier:workforce-'));
        self::assertGreaterThan(8, count($names));

        foreach ($names as $name) {
            self::assertSame(0, Artisan::call($name), $name);
        }

        $this->aWorkerComes();
    }

    /** @return array<string, string> what each table of the center holds, as one number */
    private function center(): array
    {
        $holds = [];

        foreach (Schema::getTableListing(schemaQualified: false) as $table) {
            if (str_starts_with($table, 'workforce_') || $table === 'tasks') {
                $holds[$table] = DB::table($table)->selectRaw('count(*) || \' \' || coalesce(sum(hashtextextended("'.$table.'"::text, 0)::numeric), 0) as held')->value('held');
            }
        }

        self::assertGreaterThan(50, count($holds));

        return $holds;
    }

    /** @return array<string, string> the addresses that say something, apart from a person's own choices and own work, of which there is none */
    private function opened(User $as): array
    {
        $this->actingAs($as);
        $ways = array_filter(Route::getRoutes()->getRoutes(), static fn (Way $way): bool => str_starts_with($way->uri(), 'api/v1/workforce/') && in_array('GET', $way->methods(), true));
        self::assertGreaterThan(100, count($ways));
        $opened = [];

        foreach ($ways as $way) {
            $answer = $this->getJson('/'.preg_replace('/\{\w+\??\}/', '1', str_replace('{office}', (string) $this->oursOffice->id, $way->uri())));

            if (! str_contains($way->uri(), '/mine/') && $answer->isSuccessful() && ! in_array($answer->json('data'), [[], null], true)) {
                $opened[$way->uri()] = mb_substr((string) $answer->getContent(), 0, 160);
            }
        }

        self::assertSame(0, array_sum(array_column($this->getJson('/api/v1/workforce/mine/orders')->json('data.groups') ?? [], 'total')));

        return $opened;
    }

    private function lent(WorkforceDeployment $to): WorkforceGrant
    {
        return $this->pastTheDoors(fn (): WorkforceGrant => WorkforceGrant::query()->create([
            'office_id' => $to->office_id, 'deployment_id' => $to->id, 'permissions' => [P::FINANCE_VIEW], 'acts' => [], 'purpose' => 'Invented', 'because' => 'Invented',
            'state' => WorkforceGrant::IN_FORCE, 'ends_at' => now()->addDay(), 'asked_by' => $this->insider->id, 'asked_at' => now(), 'given_by' => $this->owner->id, 'given_at' => now(),
            'approval_id' => (int) DB::table('approvals')->insertGetId([
                'operation' => 'workforce.grant.give', 'scope_kind' => 'legal_entity', 'legal_entity_id' => $this->ours->id, 'payload' => '{"invented":true}', 'payload_digest' => str_repeat('a', 64),
                'status' => 'approved', 'requested_by' => $this->insider->id, 'requested_at' => now(), 'decided_by' => $this->owner->id, 'decided_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]),
        ]));
    }

    private function underTest(): WorkforceTrial
    {
        $one = $this->employ($this->oursOffice);

        return $this->pastTheDoors(fn (): WorkforceTrial => WorkforceTrial::query()->create([
            'office_id' => $one->office_id, 'deployment_id' => $one->id, 'version_id' => $one->version_id, 'digest' => str_repeat('a', 64), 'curriculum' => 'invented', 'curriculum_version' => 1,
            'state' => WorkforceTrial::RUNNING, 'asked_by' => $this->insider->id, 'asked_at' => now(), 'began_at' => now(),
        ]));
    }
}
