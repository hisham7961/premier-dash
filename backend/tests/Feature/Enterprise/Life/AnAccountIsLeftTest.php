<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Life;

use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Runs\Due;
use App\Domain\Connect\Runs\Runner;
use App\Domain\Fabric\Events\EventType;
use App\Models\ConnectAccount;
use App\Models\ConnectChange;
use App\Models\ConnectHook;
use App\Models\ConnectRun;
use App\Models\ConnectSecret;
use App\Models\ConnectSource;
use App\Models\ConnectStream;
use App\Models\FabricEvent;
use App\Models\Task;
use App\Providers\Enterprise\Life\RightToRenew;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\LivesWithAnAccount;
use Tests\TestCase;

/** An account is left while much of it waits: nothing more is asked, nothing is half done, and what was read is still there. */
final class AnAccountIsLeftTest extends TestCase
{
    use LivesWithAnAccount;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheLife();
        $this->provider($this->shape('shape_shop'));
    }

    #[Test]
    public function four_hundred_readings_in_the_line_end_at_once_and_none_of_them_asks_anything(): void
    {
        [$account, $source, $stream] = $this->shopThatIsRead();
        $this->readNow($stream);
        $read = $this->orders();
        $streams = [$stream->id];

        // Of each stream one is under way in a lane at a time, so there are many streams.
        for ($nth = 1; $nth < 200; $nth++) {
            [, $more] = $this->sourceMore($account, $nth);
            $streams[] = $more->id;
        }

        foreach (ConnectStream::query()->withoutLegalEntityScope()->whereKey($streams)->get() as $one) {
            foreach (['incremental', 'backfill'] as $lane => $mode) {
                DB::table('connect_runs')->insert([
                    'legal_entity_id' => $one->legal_entity_id, 'connect_source_id' => $one->connect_source_id, 'connect_stream_id' => $one->id, 'connect_account_id' => $account->id, 'lane' => ['news', 'past'][$lane], 'mode' => $mode,
                    'manifest_version' => 1, 'state' => ConnectRun::QUEUED, 'due_at' => now(), 'created_at' => now(), 'updated_at' => now(), 'read_at' => now(), ...($mode === 'backfill' ? ['from_day' => '2026-11-01', 'to_day' => '2026-11-30'] : ['since_at' => now()->subHour()]),
                ]);
            }
        }

        // One of them is under way with a worker at this very moment.
        ConnectRun::query()->withoutLegalEntityScope()->where('state', ConnectRun::QUEUED)->orderBy('id')->first()->update(['state' => ConnectRun::RUNNING, 'lease' => (string) str()->uuid(), 'lease_until' => now()->addMinutes(4), 'began_at' => now()]);
        self::assertSame(400, ConnectRun::query()->withoutLegalEntityScope()->whereIn('state', ConnectRun::LIVE)->count());
        $asked = count($this->sent);
        DB::enableQueryLog();
        $this->say('post', "accounts/{$account->id}/disconnect", ['lock_version' => $this->again($account)->lock_version, 'why' => 'The shop was closed'])->assertOk();
        self::assertLessThan(200, count(DB::getQueryLog()), 'the line ends as one and not one by one');

        self::assertSame(0, ConnectRun::query()->withoutLegalEntityScope()->whereIn('state', ConnectRun::LIVE)->count());
        self::assertSame(400, ConnectRun::query()->withoutLegalEntityScope()->where('why', 'account_is_over')->count());

        foreach (ConnectRun::query()->withoutLegalEntityScope()->where('why', 'account_is_over')->limit(20)->get() as $run) {
            self::assertNull(app(Runner::class)->take((int) $run->legal_entity_id, (int) $run->id));
        }

        $this->travel(2)->days();
        app(Due::class)->work();
        $this->workOffReadings();
        self::assertSame($asked, count($this->sent));
        self::assertSame($read, $this->orders());
        self::assertSame(0, ConnectSource::query()->withoutLegalEntityScope()->where('state', ConnectSource::GIVEN)->count());
        self::assertSame(ConnectSource::ENDED, ConnectSource::query()->withoutLegalEntityScope()->findOrFail($source->id)->state);
    }

    #[Test]
    public function what_waited_for_a_new_right_is_dropped_and_it_is_told_once_that_the_account_is_over(): void
    {
        [$account] = $this->shopThatIsRead();
        $this->provider($this->shape('shape_shop'), ['orders' => [Http::response(['errors' => ['code' => 'token_revoked']])]]);
        $this->say('post', "accounts/{$account->id}/test")->assertStatus(422)->assertJsonPath('problems', [Refused::AUTHORITY_ENDED]);
        $task = Task::query()->withoutGlobalScopes()->where('kind', RightToRenew::KIND)->sole();
        self::assertSame(Task::OPEN, $task->state);
        $this->say('post', "accounts/{$account->id}/disconnect", ['lock_version' => $this->again($account)->lock_version, 'why' => 'The shop was closed'])->assertOk();
        self::assertSame(Task::CANCELLED, $task->refresh()->state);
        self::assertSame(1, FabricEvent::query()->withoutLegalEntityScope()->where('type', EventType::AUTHORITY_ENDED)->count());
    }

    #[Test]
    public function the_messages_of_an_account_that_is_over_are_read_no_more(): void
    {
        [$account, $source] = $this->shopThatIsRead();
        $this->say('post', "sources/{$source->id}/hook", ['secret' => 'whsec_invented_0001'])->assertSuccessful();
        self::assertSame(1, ConnectHook::query()->withoutLegalEntityScope()->where('state', '<>', ConnectHook::CLOSED)->count());
        $this->say('post', "accounts/{$account->id}/disconnect", ['lock_version' => $this->again($account)->lock_version, 'why' => 'The shop was closed'])->assertOk();
        self::assertSame(0, ConnectHook::query()->withoutLegalEntityScope()->where('state', '<>', ConnectHook::CLOSED)->count());
    }

    /** What stands in the changes says what was done and by whom, and holds no value of a secret or a setting. */
    #[Test]
    public function every_move_leaves_a_line_with_who_did_it_and_no_secret(): void
    {
        [$account] = $this->shopThatIsRead();
        $this->say('put', "accounts/{$account->id}/right", ['secrets' => ['token' => self::NEW_KEY], 'lock_version' => $account->lock_version])->assertOk()->assertJsonPath('stopped', null);
        $this->say('post', "accounts/{$account->id}/pause", ['lock_version' => $this->again($account)->lock_version, 'why' => 'The shop is moving'])->assertOk();
        $this->say('post', "accounts/{$account->id}/disconnect", ['lock_version' => $this->again($account)->lock_version, 'why' => 'The shop was closed'])->assertOk();
        self::assertSame(['activated', 'secret_given', 'sources_looked_for', 'tested', 'activated', 'right_renewed', 'paused', 'disconnected'], $this->linesOf($account));
        $lines = ConnectChange::query()->withoutLegalEntityScope()->where('connect_account_id', $account->id)->get();
        self::assertSame([(int) $this->owner->id], $lines->pluck('by')->map(intval(...))->unique()->values()->all());
        $written = (string) json_encode([$lines, DB::table('audit_logs')->get(), DB::table('connect_accounts')->get(), ConnectSecret::query()->withoutLegalEntityScope()->get()]);
        self::assertStringNotContainsString(self::NEW_KEY, $written);
        self::assertStringNotContainsString("invented-token-of-{$account->id}", $written);

        // Both languages have a word for each.
        foreach ($this->say('get', "accounts/{$account->id}")->assertOk()->json('data.changes') as $one) {
            self::assertStringNotContainsString('enterprise_wire.', $one['label'].$one['label_ar']);
        }
    }

    /** @return array{0: ConnectSource, 1: ConnectStream} */
    private function sourceMore(ConnectAccount $account, int $nth): array
    {
        $source = $this->giveSource($account, $this->ours, key: "more-{$nth}");

        return [$source, ConnectStream::query()->create(['legal_entity_id' => $source->legal_entity_id, 'connect_source_id' => $source->id, 'dataset' => 'orders', 'is_on' => true, 'every_minutes' => 60, 'on_since' => now(), 'next_at' => now()->addHour()])];
    }
}
