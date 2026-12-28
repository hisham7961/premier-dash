<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Runbooks;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Connect\Runs\Stops;
use App\Models\ConnectAccount;
use App\Models\ConnectRun;
use App\Models\ConnectSource;
use App\Models\ConnectStream;
use App\Models\Task;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\LivesWithAnAccount;
use Tests\TestCase;

/**
 * What docs/v7/RUNBOOKS.md says to do about reading, done as it is written there: by the addresses its pages ask and the
 * commands it names, over an invented shop. Each method is one part of that page.
 */
final class WhatToDoAboutAReadingTest extends TestCase
{
    use LivesWithAnAccount;
    use RefreshDatabase;

    private ConnectAccount $account;

    private ConnectSource $source;

    private ConnectStream $stream;

    private string $shop = 'well';

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheLife();
        [$this->account, $this->source, $this->stream] = $this->shopThatIsRead();
        $page = fn (int $of): \Closure => fn () => match ($this->shop) {
            'down' => Http::response('', 503),
            'ended' => Http::response(['errors' => ['code' => 'token_revoked']]),
            'half' => Http::response(['orders' => [['id' => 503, 'name' => '1003', 'created_at' => '2026-12-22T09:00:00Z', 'updated_at' => '2026-12-22T09:05:00Z', 'state' => 'open', 'paid' => 'paid', 'currency' => 'KWD', 'test' => false]]]),
            default => self::fromFile(base_path('tests/Fixtures/connect/_shape/shape_shop'), 'orders', $of),
        };
        $this->provider($this->shape('shape_shop'), ['orders' => [$page(1), $page(2)]]);
    }

    public function test_a_reading_that_fails(): void
    {
        $this->shop = 'down';
        $this->lookedAt();
        $health = $this->health();
        self::assertSame(['Failing', 'The provider is at fault or does not answer.', 'Nothing to do. It is tried again by itself.'], [$health['state']['en'], $health['why']['en'], $health['next']['en']]);
        $run = $this->say('get', 'runs')->assertOk()->json('data.0');
        self::assertSame(['Waits for its turn', 0], [$run['state']['en'], $run['pages']]);
        self::assertGreaterThan(0, $run['tries']);
        self::assertNotNull($run['next_at']);

        $this->shop = 'well';
        $this->lookedAt();
        self::assertSame('Healthy', $this->health()['state']['en']);
        self::assertSame('whole', $this->say('get', "runs/{$run['id']}")->json('data.state.code'));

        // Days that are still missing are asked for by hand.
        $read = $this->orders();
        $this->say('post', "sources/{$this->source->id}/streams/orders/runs", ['mode' => 'backfill', 'from' => '2026-12-20', 'to' => '2026-12-22'])->assertStatus(202);
        $this->workOffReadings();
        self::assertSame(ConnectRun::WHOLE, ConnectRun::query()->withoutLegalEntityScope()->latest('id')->first()->state);
        self::assertSame($read, $this->orders(), 'What was there already is not there twice.');
    }

    public function test_a_right_that_ends(): void
    {
        $this->shop = 'ended';
        $this->lookedAt();
        $health = $this->health();
        self::assertSame(['Failing', 'The right has ended', 'Give the right to read again.'], [$health['state']['en'], $health['why']['en'], $health['next']['en']]);
        $task = Task::query()->withoutGlobalScopes()->where('kind', 'enterprise.renew_right')->sole();
        self::assertSame(Task::OPEN, $task->state);

        $this->shop = 'well';
        $now = $this->say('get', "accounts/{$this->account->id}")->assertOk()->json('data.lock_version');
        $this->say('post', "accounts/{$this->account->id}/right", ['secrets' => ['token' => self::NEW_KEY], 'lock_version' => $now])->assertOk()->assertJsonPath('stopped', null)->assertJsonPath('data.state', 'active');
        self::assertSame(Task::DONE, $task->refresh()->state);
        $this->lookedAt();
        self::assertSame('Healthy', $this->health()['state']['en']);
        self::assertGreaterThan(0, $this->orders());
    }

    public function test_playing_again(): void
    {
        $this->lookedAt();
        $before = DB::table('fabric_orders')->orderBy('id')->get(['key', 'total', 'state'])->all();
        $play = $this->say('post', "sources/{$this->source->id}/streams/orders/replay")->assertStatus(202)->assertJsonPath('data.mode.code', 'replay')->json('data.id');
        $this->workOffReadings();
        $told = $this->say('get', "runs/{$play}")->assertOk()->json('data');
        self::assertSame(['whole', 0], [$told['state']['code'], $told['rows']['fresh']]);
        self::assertEquals($before, DB::table('fabric_orders')->orderBy('id')->get(['key', 'total', 'state'])->all());
        // Without the right for it nobody plays anything again.
        $this->say('post', "sources/{$this->source->id}/streams/orders/replay", as: $this->onlyConnects())->assertForbidden();
    }

    public function test_rows_that_were_set_aside(): void
    {
        $this->shop = 'half';
        $this->lookedAt();
        $aside = $this->say('get', 'refused-rows')->assertOk()->json('data');
        self::assertNotSame([], $aside);
        self::assertSame('Look at the rows that were not taken in.', $this->health()['next']['en']);
        self::assertNotSame('', $aside[0]['why']['en']);
        $this->say('post', 'refused-rows/play', ['ids' => [$aside[0]['id']]])->assertStatus(202);
        $this->workOffReadings();
        $still = array_column($this->say('get', 'refused-rows')->json('data'), null, 'id')[$aside[0]['id']] ?? null;
        self::assertNotNull($still, 'It is refused for the same reason until the shop says it otherwise.');
        $this->say('post', "refused-rows/{$aside[0]['id']}/give-up", ['why' => 'A test order of the shop'])->assertOk()->assertJsonPath('data.state.en', 'Left out on purpose');
    }

    public function test_a_report_that_is_old(): void
    {
        $this->lookedAt();
        $this->shop = 'down';
        $this->travel(3)->days();
        $this->lookedAt();
        $told = $this->sourcesToday();
        self::assertSame(['stale', 'It is not being read just now, so what it says is of an earlier moment.', '2026-12-23'], [$told['state'], $told['why']['text'], substr($told['seen_at'], 0, 10)]);

        $this->shop = 'well';
        $this->say('post', "sources/{$this->source->id}/streams/orders/runs", ['mode' => 'incremental'])->assertStatus(202);
        $this->workOffReadings();
        $told = $this->sourcesToday();
        self::assertSame([now()->toDateString(), false], [substr($told['seen_at'], 0, 10), $told['state'] === 'stale']);
    }

    public function test_something_that_may_have_got_out(): void
    {
        $this->lookedAt();
        $asked = count($this->sent);
        $all = $this->say('post', 'reading-stops', ['scope' => 'company', 'why' => 'A key may be known to somebody'])->assertCreated()->json('data.id');
        $this->lookedAt();
        self::assertCount($asked, $this->sent, 'From here on nobody is asked anything.');
        self::assertSame('Not being read', $this->health()['state']['en']);

        $now = $this->say('get', "accounts/{$this->account->id}")->json('data.lock_version');
        $this->say('post', "accounts/{$this->account->id}/disconnect", ['lock_version' => $now, 'why' => 'The key may be known to somebody'])->assertOk();
        self::assertSame(0, DB::table('connect_secrets')->whereNotNull('sealed')->count(), 'The key is gone from here. At the shop somebody has to take it back.');
        $trail = $this->callAs($this->owner, 'GET', '/api/v1/admin/audit-log?action=enterprise.')->assertOk()->json('data');
        self::assertNotSame([], $trail);
        $sessions = $this->callAs($this->owner, 'GET', '/api/v1/auth/sessions')->assertOk()->json('data');
        self::assertNotSame([], $sessions);
        $told = $this->say('get', "reading-stops/{$all}/look")->assertOk()->json('data');
        self::assertNotSame([], $told);
        $this->say('post', "reading-stops/{$all}/end", ['why' => 'A new key was made'])->assertOk();
        self::assertGreaterThan(0, $this->orders(), 'What was read stays.');
    }

    public function test_whom_to_call(): void
    {
        $told = $this->say('get', 'holders')->assertOk()->json('data');
        self::assertContains((int) $this->owner->id, array_column($told['owners'], 'id'));
        $connect = array_column($told['rights'], null, 'key')['enterprise.connect'];
        self::assertContains((int) $this->insider->id, array_column($connect['people'], 'id'));
        self::assertNotContains((int) $this->stranger->id, array_merge(...array_map(static fn (array $right): array => array_column($right['people'], 'id'), $told['rights'])), 'Nobody of another company is named.');
    }

    public function test_the_switch(): void
    {
        $this->lookedAt();
        $read = $this->orders();
        $asked = count($this->sent);
        $this->callAs($this->owner, 'PUT', '/api/v1/enterprise/center/switch', ['on' => false, 'reason' => 'Something is wrong'])->assertOk()->assertJsonPath('data.on', false);
        $this->say('get', 'accounts')->assertForbidden();
        $this->lookedAt();
        self::assertCount($asked, $this->sent);

        $this->callAs($this->owner, 'PUT', '/api/v1/enterprise/center/switch', ['on' => true, 'reason' => 'It is put right'])->assertOk();
        $this->say('get', 'accounts')->assertOk();
        self::assertSame($read, $this->orders());
        $this->lookedAt();
        self::assertGreaterThan($asked, count($this->sent));
    }

    /** A restored backup brings back what was on when it was taken, so the command says to look before the workers start. */
    public function test_after_a_restore_it_says_what_stands_still(): void
    {
        app(LegalEntityContext::class)->runOnly((int) $this->ours->id, fn () => app(Stops::class)->stop($this->ours, null, 'Something was wrong', null, $this->owner));
        $this->artisan('premier:after-restore')->expectsOutputToContain('The connectivity center is on, with 1 stops in force')->assertSuccessful();

        $this->callAs($this->owner, 'PUT', '/api/v1/enterprise/center/switch', ['on' => false, 'reason' => 'Something is wrong'])->assertOk();
        $this->artisan('premier:after-restore')->doesntExpectOutputToContain('The connectivity center is on')->assertSuccessful();
    }

    /** What is due is read, as the line does it every minute. */
    private function lookedAt(): void
    {
        $this->travel(61)->minutes();
        $this->artisan('premier:connect-due')->assertSuccessful();
        $this->workOffReadings();
    }

    /** What the page of the sources says of the shop. @return array<string, mixed> */
    private function sourcesToday(): array
    {
        $told = $this->callAs($this->owner, 'GET', "/api/v1/enterprise/views/integrations.sources_today?companies[]={$this->ours->id}")->assertOk()->json('data.coverage');

        return array_column($told, null, 'source')[$this->source->id];
    }

    /** @return array<string, mixed> */
    private function health(): array
    {
        return $this->say('get', "accounts/{$this->account->id}/health")->assertOk()->json('data');
    }
}
