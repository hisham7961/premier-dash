<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Life;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Connect\Life\Moves;
use App\Domain\Connect\Life\NotSo;
use App\Domain\Connect\Runs\Due;
use App\Domain\Fabric\Contracts\Covered;
use App\Domain\Fabric\Contracts\TellsHowFarASourceGoes;
use App\Domain\Fabric\Events\EventType;
use App\Models\ConnectAccount;
use App\Models\ConnectRun;
use App\Models\ConnectSecret;
use App\Models\FabricEvent;
use App\Models\FabricOrder;
use App\Models\Task;
use App\Models\User;
use App\Providers\Enterprise\Life\RightToRenew;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\LivesWithAnAccount;
use Tests\TestCase;

/**
 * A token ends. The account stands still and says so, what depends on it says that it is not known, one piece of work and
 * one event tell of it, and with a new right reading goes on where it was and takes nothing in twice.
 */
final class ARightThatEndsAndComesBackTest extends TestCase
{
    use LivesWithAnAccount;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheLife();
    }

    #[Test]
    public function a_token_that_ends_between_two_pages_stops_all_of_it_and_a_new_one_restores_it_without_doubles(): void
    {
        [$account, $source, $stream] = $this->shopThatIsRead();
        $isOver = true;
        $of = static fn (int $page): \Closure => static fn () => self::fromFile(base_path('tests/Fixtures/connect/_shape/shape_shop'), 'orders', $page);
        $gone = static fn () => Http::response(['errors' => ['code' => 'token_revoked']]);
        $this->provider($this->shape('shape_shop'), ['orders' => [$of(1), static function () use (&$isOver, $gone, $of) {
            return $isOver ? $gone() : $of(1)();
        }, $of(2)]]);
        $run = $this->readNow($stream);
        self::assertSame([ConnectRun::STOPPED, 'state_needs_authority', 1], [$run->state, $run->why, $run->pages]);
        $before = $this->orders();
        self::assertGreaterThan(0, $before);

        // Whatever asks after it finds the same end, and makes nothing of it a second time.
        app(Due::class)->work();
        app(Due::class)->work();
        $this->artisan('premier:connect-rights')->assertSuccessful();
        self::assertSame([ConnectAccount::NEEDS_AUTHORITY, 'authority_ended'], [$this->again($account)->state, $this->again($account)->state_why]);
        self::assertSame(1, FabricEvent::query()->withoutLegalEntityScope()->where('type', EventType::AUTHORITY_ENDED)->count());
        $task = Task::query()->withoutGlobalScopes()->where('kind', RightToRenew::KIND)->sole();
        self::assertSame([Task::OPEN, (int) $this->ours->id], [$task->state, (int) $task->legal_entity_id]);

        // Nobody says that the shop is down, and nobody says that nothing was sold: how far it was read is told, and why no further.
        self::assertSame(0, FabricEvent::query()->withoutLegalEntityScope()->whereIn('type', ['service.down', 'service.unreachable'])->count());
        $covered = $this->covered((int) $source->id);
        self::assertNotSame(Covered::WHOLE, $covered->state);
        $health = $this->say('get', "accounts/{$account->id}/health")->assertOk()->json('data');
        self::assertSame('failing', $health['state']['code']);
        $this->travel(26)->hours();
        self::assertNotSame(Covered::WHOLE, $this->covered((int) $source->id)->state);

        // The new right is looked into and tried, and the account is read as it was before.
        $isOver = false;
        $told = $this->say('post', "accounts/{$account->id}/right", ['secrets' => ['token' => self::NEW_KEY], 'lock_version' => $this->again($account)->lock_version])->assertOk()->json();
        self::assertSame([null, ConnectAccount::ACTIVE], [$told['stopped'], $told['data']['state']]);
        self::assertSame(Task::DONE, $task->refresh()->state);
        self::assertSame(1, FabricEvent::query()->withoutLegalEntityScope()->where('type', EventType::SOURCE_RECOVERED)->count());

        app(Due::class)->work();
        $this->workOffReadings();
        self::assertSame(ConnectRun::WHOLE, ConnectRun::query()->withoutLegalEntityScope()->findOrFail($run->id)->state);
        self::assertGreaterThan($before, $this->orders());
        self::assertSame($this->orders(), FabricOrder::query()->withoutLegalEntityScope()->distinct()->count('key'));
        $this->readNow($stream);
        self::assertSame($this->orders(), FabricOrder::query()->withoutLegalEntityScope()->distinct()->count('key'), 'read once more, and nothing is there twice');
        self::assertSame(1, Task::query()->withoutGlobalScopes()->where('kind', RightToRenew::KIND)->count());
    }

    #[Test]
    public function of_two_people_who_renew_at_the_same_moment_one_is_told_that_somebody_was_faster(): void
    {
        [$account] = $this->shopThatIsRead();
        $this->provider($this->shape('shape_shop'));
        $account->forceFill(['state' => ConnectAccount::NEEDS_AUTHORITY, 'state_why' => 'authority_ended'])->save();
        $seen = $this->again($account)->lock_version;
        $this->say('post', "accounts/{$account->id}/right", ['secrets' => ['token' => self::NEW_KEY], 'lock_version' => $seen])->assertOk()->assertJsonPath('data.state', ConnectAccount::ACTIVE);
        $this->say('post', "accounts/{$account->id}/right", ['secrets' => ['token' => 'shp_invented_third_11aa'], 'lock_version' => $seen], as: $this->insider)->assertStatus(422)->assertJsonPath('problems', ['right_holds']);
        $this->say('put', "accounts/{$account->id}/right", ['secrets' => ['token' => 'shp_invented_third_11aa'], 'lock_version' => $seen], as: $this->insider)->assertStatus(409);
        self::assertSame(self::NEW_KEY, $this->keyOf($account));
    }

    /** Whoever had the row when the other came in is told so, and not only whoever read an old number. */
    #[Test]
    public function the_row_is_compared_while_it_is_held(): void
    {
        [$account] = $this->shopThatIsRead();
        $moves = app(Moves::class);
        $stale = $this->again($account);
        app(LegalEntityContext::class)->runOnly((int) $this->ours->id, function () use ($moves, $account, $stale): void {
            $moves->pause($this->again($account), 'The shop is moving', $stale->lock_version, $this->owner);

            try {
                $moves->disconnect($stale, 'The shop was closed', $stale->lock_version, $this->owner);
                self::fail('Two people did two things with one account.');
            } catch (NotSo $not) {
                self::assertSame(['changed_meanwhile'], $not->problems);
            }
        });
        self::assertSame(ConnectAccount::PAUSED, $this->again($account)->state);
        self::assertNotNull($this->keyOf($account));
    }

    #[Test]
    public function a_new_right_that_does_not_read_is_kept_and_the_account_waits_with_the_reason(): void
    {
        [$account] = $this->shopThatIsRead();
        $this->provider($this->shape('shape_shop'), ['orders' => [Http::response([], 503)]]);
        $told = $this->say('put', "accounts/{$account->id}/right", ['secrets' => ['token' => self::NEW_KEY], 'lock_version' => $account->lock_version])->assertOk()->json();
        self::assertNotNull($told['stopped']['en']);
        self::assertNotSame($told['stopped']['en'], $told['stopped']['ar']);
        self::assertSame(ConnectAccount::AUTHORISED, $told['data']['state']);
        self::assertSame(self::NEW_KEY, $this->keyOf($account));
        $this->say('post', "accounts/{$account->id}/activate", ['lock_version' => $told['data']['lock_version']])->assertStatus(422)->assertJsonPath('problems', ['test_first']);
    }

    #[Test]
    public function a_right_that_reaches_further_than_agreed_waits_for_whoever_approves_connectors(): void
    {
        [$account] = $this->shopThatIsRead();
        $rights = static fn (string ...$all) => Http::response(['rights' => array_map(static fn (string $one): array => ['name' => $one], $all)]);
        $this->provider($this->shape('shape_shop'), ['granted' => [$rights('read_orders', 'read_products')]]);
        $told = $this->say('put', "accounts/{$account->id}/right", ['secrets' => ['token' => self::NEW_KEY], 'lock_version' => $account->lock_version])->assertOk()->assertJsonPath('data.state', ConnectAccount::ACTIVE)->json('data');

        $this->provider($this->shape('shape_shop'), ['granted' => [$rights('read_orders', 'read_products', 'read_customers', 'read_payouts')]]);
        $more = $this->say('put', "accounts/{$account->id}/right", ['secrets' => ['token' => 'shp_invented_third_11aa'], 'lock_version' => $told['lock_version']])->assertOk()->json();
        self::assertSame([ConnectAccount::NEEDS_AUTHORITY, 'right_beyond'], [$more['data']['state'], $more['stopped']['code']]);
        self::assertArrayNotHasKey('orders', $this->played, 'nothing is read with a right nobody agreed to');
        $life = $this->say('get', "accounts/{$account->id}/life")->assertOk()->json('data');
        self::assertSame(['read_customers', 'read_payouts'], $life['rights_beyond']);

        $may = ['lock_version' => $more['data']['lock_version']];
        $this->say('post', "accounts/{$account->id}/rights", ['rights' => ['read_customers']] + $may)->assertStatus(409);
        $this->say('post', "accounts/{$account->id}/rights", ['rights' => $life['rights_beyond']] + $may, isFresh: false)->assertForbidden();
        $this->say('post', "accounts/{$account->id}/rights", ['rights' => $life['rights_beyond']] + $may, as: $this->onlyConnects())->assertForbidden();
        $this->say('post', "accounts/{$account->id}/rights", ['rights' => $life['rights_beyond']] + $may)->assertOk()->assertJsonPath('data.state', ConnectAccount::AUTHORISED);
        // The same rights once more bring nobody to a halt.
        $this->say('post', "accounts/{$account->id}/right", ['lock_version' => $this->again($account)->lock_version])->assertOk()->assertJsonPath('data.state', ConnectAccount::ACTIVE);
    }

    #[Test]
    public function a_right_whose_day_is_known_is_told_a_month_a_week_and_a_day_before_and_then_stops(): void
    {
        [$account] = $this->shopThatIsRead();
        ConnectSecret::query()->withoutLegalEntityScope()->where('connect_account_id', $account->id)->update(['ends_at' => now()->addDays(29)]);
        $told = fn (User $who): int => DB::table('notifications')->where('user_id', $who->id)->where('type', 'enterprise_source')->count();
        $look = fn () => $this->artisan('premier:connect-rights')->assertSuccessful();
        $look();
        $look();
        self::assertSame([1, 0], [$told($this->owner), $told($this->stranger)]);
        $this->travel(23)->days();
        $look();
        $look();
        self::assertSame(2, $told($this->owner));
        $this->travel(5)->days();
        $look();
        self::assertSame(3, $told($this->owner));
        self::assertSame(ConnectAccount::ACTIVE, $this->again($account)->state);
        $this->travel(2)->days();
        $look();
        $look();
        self::assertSame(ConnectAccount::NEEDS_AUTHORITY, $this->again($account)->state);
        self::assertSame(1, Task::query()->withoutGlobalScopes()->where('kind', RightToRenew::KIND)->count());
    }

    private function covered(int $source): Covered
    {
        return app(LegalEntityContext::class)->runOnly((int) $this->ours->id, static fn (): Covered => app(TellsHowFarASourceGoes::class)->of($source, 'orders'));
    }

    private function keyOf(ConnectAccount $account): ?string
    {
        return ConnectSecret::query()->withoutLegalEntityScope()->where('connect_account_id', $account->id)->whereNull('ended_at')->sole()->sealed;
    }
}
