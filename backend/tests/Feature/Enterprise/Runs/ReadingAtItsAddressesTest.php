<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Runs;

use App\Domain\Access\Permissions;
use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Runs\AccountState;
use App\Domain\Connect\Runs\Gone;
use App\Domain\Connect\Runs\InWords;
use App\Domain\Connect\Runs\RunDesk;
use App\Models\ConnectAccount;
use App\Models\ConnectRefused;
use App\Models\ConnectRun;
use App\Models\ConnectSource;
use App\Models\ConnectStop;
use App\Models\ConnectStream;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EnterpriseWorld;
use Tests\Support\PlaysAProvider;
use Tests\Support\PlaysReadings;
use Tests\Support\SignsInAfresh;
use Tests\TestCase;

/** What a page of the center asks and does about reading: with its right, in its company, and told what may be done. */
final class ReadingAtItsAddressesTest extends TestCase
{
    use EnterpriseWorld;
    use PlaysAProvider;
    use PlaysReadings;
    use RefreshDatabase;
    use SignsInAfresh;

    private ConnectSource $source;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-23 12:00:00');
        $this->openTheReadings([Permissions::ENTERPRISE_CONNECT]);
        [, $this->source] = $this->connected($this->shape('shape_shop'), $this->ours);
        $this->theProviderGives(static fn (): array => [self::page([self::order('1', '2026-12-23T11:10:00Z')], refused: [['key' => '2', 'why' => 'field_missing', 'field' => 'total', 'given' => null]])]);
    }

    #[Test]
    public function what_a_source_tells_is_chosen_read_and_told_with_how_far_it_came(): void
    {
        $streams = $this->at('GET', "sources/{$this->source->id}/streams")->assertOk();
        self::assertSame([['orders', false, 'not_read', ['choose']], ['returns', false, 'not_read', ['choose']]], array_map(static fn (array $one): array => [$one['dataset']['code'], $one['is_on'], $one['coverage']['state']['code'], $one['may']], $streams->json('data')));
        self::assertSame([10, 60, true], [$streams->json('data.0.offers.least_minutes'), $streams->json('data.0.offers.usual_minutes'), $streams->json('data.0.offers.is_by_days')]);

        $this->at('PUT', "sources/{$this->source->id}/streams/orders", ['is_on' => true, 'every_minutes' => 5])->assertUnprocessable()
            ->assertJsonPath('problems', ['too_often'])->assertJsonPath('details.0.en', 'The provider does not let this be read more often than every 10 minutes.');
        $this->at('PUT', "sources/{$this->source->id}/streams/orders", ['is_on' => true, 'from_day' => '2026-12-01'])->assertOk()
            ->assertJsonPath('data.is_on', true)->assertJsonPath('data.coverage.state.code', 'never')->assertJsonPath('data.may', ['choose', 'read_now', 'read_days', 'compare'])->assertJsonPath('data.runs.0.mode.code', 'full');
        $history = ConnectRun::query()->withoutLegalEntityScope()->sole();

        $this->at('POST', "sources/{$this->source->id}/streams/orders/runs", ['mode' => 'backfill', 'from' => '2026-12-02', 'to' => '2026-12-03'])->assertUnprocessable()->assertJsonPath('problems', ['another_one_reads']);
        $this->at('POST', "sources/{$this->source->id}/streams/orders/runs", ['mode' => 'replay'])->assertUnprocessable();
        $run = $this->at('POST', "sources/{$this->source->id}/streams/orders/runs", ['mode' => 'incremental'])->assertStatus(202)->assertJsonPath('data.asked_by.id', $this->insider->id)->assertJsonPath('data.may', ['stop'])->json('data.id');

        $this->at('PUT', "runs/{$run}/stop")->assertOk()->assertJsonPath('data.state.code', 'stopped')->assertJsonPath('data.why.code', 'by_a_person')->assertJsonPath('data.may', ['go_on']);
        $this->at('DELETE', "runs/{$run}/stop")->assertOk()->assertJsonPath('data.state.code', 'queued');
        $this->carry($this->runOf($run));
        $this->carry($history);
        $this->at('PUT', "runs/{$run}/stop")->assertUnprocessable()->assertJsonPath('problems', ['it_is_over']);

        $this->at('GET', "runs/{$run}")->assertOk()->assertJsonPath('data.state.code', 'whole')->assertJsonPath('data.rows.fresh', 1)->assertJsonPath('data.rows.refused', 1)->assertJsonPath('data.may', []);
        self::assertSame(2, $this->at('GET', 'runs?dataset=orders')->assertOk()->json('meta.total'));
        self::assertSame(0, $this->at('GET', 'runs?dataset=returns')->json('meta.total'));
        $this->at('GET', "sources/{$this->source->id}/streams")->assertJsonPath('data.0.coverage.state.code', 'whole')->assertJsonPath('data.0.coverage.kept_aside', 1);
        $this->at('GET', "accounts/{$this->source->connect_account_id}/health")->assertOk()->assertJsonPath('data.state.code', 'degraded')->assertJsonPath('data.next.en', 'Look at the rows that were not taken in.');
    }

    #[Test]
    public function what_its_connector_does_not_tell_any_more_is_still_seen_and_can_only_be_turned_off(): void
    {
        $stream = ConnectStream::query()->create(['legal_entity_id' => $this->ours->id, 'connect_source_id' => $this->source->id, 'dataset' => 'payouts', 'is_on' => true, 'every_minutes' => 60, 'on_since' => now(), 'mark_at' => now()->subHour(), 'next_at' => now()->addHour()])->refresh();
        $run = ConnectRun::query()->create(['legal_entity_id' => $this->ours->id, 'connect_source_id' => $this->source->id, 'connect_stream_id' => $stream->id, 'connect_account_id' => $this->source->connect_account_id, 'lane' => ConnectRun::NEWS, 'mode' => 'incremental', 'due_at' => now()]);
        $told = fn (): array => collect($this->at('GET', "sources/{$this->source->id}/streams")->assertOk()->json('data'))->firstWhere('dataset.code', 'payouts');
        self::assertSame([true, null, ['choose']], [$told()['is_on'], $told()['offers'], $told()['may']]);

        $address = "sources/{$this->source->id}/streams/payouts";
        $this->at('PUT', $address, ['is_on' => true, 'every_minutes' => 30])->assertUnprocessable()->assertJsonPath('problems', ['not_now']);
        self::assertSame([true, 60], [$stream->refresh()->is_on, $stream->every_minutes]);

        $this->at('PUT', $address, ['is_on' => false])->assertOk()->assertJsonPath('data.is_on', false)->assertJsonPath('data.offers', null)->assertJsonPath('data.may', []);
        self::assertSame([false, null, $this->insider->id], [$stream->refresh()->is_on, $stream->next_at, (int) $stream->set_by]);
        self::assertSame([ConnectRun::FAILED, 'turned_off'], [$run->refresh()->state, $run->why]);
        self::assertSame(1, DB::table('audit_logs')->where('action', 'enterprise.runs.stream_chosen')->count());

        // What was never read has nothing to turn off.
        $this->at('PUT', "sources/{$this->source->id}/streams/listings", ['is_on' => false])->assertUnprocessable()->assertJsonPath('problems', ['not_now']);
    }

    #[Test]
    public function a_row_that_was_turned_down_is_told_in_words_asked_for_again_or_left_out_with_a_reason(): void
    {
        $stream = $this->stream();
        $this->carry($this->runOf((int) $this->at('POST', "sources/{$this->source->id}/streams/orders/runs", ['mode' => 'incremental'])->json('data.id')));
        $rows = $this->at('GET', 'refused-rows')->assertOk();
        self::assertSame(['2', 'Something it cannot do without is not told.', 'total', []], [$rows->json('data.0.key'), $rows->json('data.0.why.en'), $rows->json('data.0.field'), $rows->json('data.0.may')]);
        $id = $rows->json('data.0.id');

        $this->at('POST', 'refused-rows/play', ['ids' => [$id]])->assertForbidden();
        $this->at('POST', "refused-rows/{$id}/give-up", ['why' => 'A test order'])->assertForbidden();
        $this->at('POST', "sources/{$this->source->id}/streams/orders/replay")->assertForbidden();

        $play = $this->callAs($this->owner, 'POST', $this->address('refused-rows/play'), ['ids' => [$id]])->assertStatus(202)->assertJsonPath('data.mode.code', 'replay')->json('data.id');
        self::assertSame(['keys' => ['2']], $this->runOf($play)->cursor);
        $this->callAs($this->owner, 'POST', $this->address('refused-rows/play'), ['ids' => [$id, 999_999]])->assertNotFound();
        $this->callAs($this->owner, 'POST', $this->address("refused-rows/{$id}/give-up"), ['why' => 'A test order'])->assertOk()->assertJsonPath('data.state.code', 'given_up')->assertJsonPath('data.ended_why', 'A test order');
        $this->callAs($this->owner, 'POST', $this->address("refused-rows/{$id}/give-up"), ['why' => 'A test order'])->assertUnprocessable()->assertJsonPath('problems', ['it_is_settled']);
        self::assertSame(ConnectRefused::GIVEN_UP, ConnectRefused::query()->withoutLegalEntityScope()->sole()->state);

        $this->carry($this->runOf($play));
        $this->callAs($this->owner, 'POST', $this->address("sources/{$this->source->id}/streams/orders/replay"), freshPassword: false)->assertForbidden();
        $this->callAs($this->owner, 'POST', $this->address("sources/{$this->source->id}/streams/orders/replay"))->assertStatus(202)->assertJsonPath('data.source.id', (int) $stream->connect_source_id);
    }

    #[Test]
    public function reading_is_stopped_for_a_company_by_whoever_connects_and_everywhere_by_whoever_administers(): void
    {
        $this->stream();
        $this->at('POST', 'reading-stops', ['scope' => 'account', 'why' => 'Being moved'])->assertUnprocessable();
        $this->at('POST', 'reading-stops', ['scope' => 'account', 'account_id' => 999_999, 'why' => 'Being moved'])->assertNotFound();
        $stop = $this->at('POST', 'reading-stops', ['scope' => 'account', 'account_id' => $this->source->connect_account_id, 'why' => 'Being moved', 'until' => '2026-12-24T09:00:00+03:00'])->assertCreated()
            ->assertJsonPath('data.until', '2026-12-24T06:00:00Z')->assertJsonPath('data.stopped_by.id', $this->insider->id)->json('data.id');
        $this->at('POST', "sources/{$this->source->id}/streams/orders/runs", ['mode' => 'incremental'])->assertUnprocessable()->assertJsonPath('details.0.en', 'Reading is stopped here.');
        $this->at('GET', "accounts/{$this->source->connect_account_id}/health")->assertJsonPath('data.state.code', 'halted')->assertJsonPath('data.next.code', 'let_go_on');
        $this->at('POST', "reading-stops/{$stop}/end", ['why' => 'It is moved'])->assertOk()->assertJsonPath('data.may', []);
        $told = $this->at('GET', 'reading-stops')->assertOk();
        self::assertSame([[], [$stop], []], [$told->json('data'), array_column($told->json('before'), 'id'), $told->json('everywhere')]);

        $everywhere = '/api/v1/enterprise/center/reading-stops';
        $this->callAs($this->insider, 'PUT', $everywhere, ['why' => 'A fault'])->assertForbidden();
        $this->callAs($this->owner, 'PUT', $everywhere, ['why' => 'A fault'], false)->assertForbidden();
        $this->callAs($this->owner, 'PUT', $everywhere, ['why' => 'A fault', 'provider' => 'shape_shop'])->assertOk()->assertJsonPath('data.0.provider', 'shape_shop');
        self::assertCount(1, $this->at('GET', 'reading-stops')->json('everywhere'));
        self::assertStringNotContainsString('A fault', (string) $this->at('GET', 'reading-stops')->getContent(), 'its words are for whoever administers the platform');
        $this->callAs($this->owner, 'DELETE', $everywhere, ['provider' => 'shape_shop'])->assertOk()->assertJsonPath('data', []);
    }

    #[Test]
    public function a_source_a_reading_and_a_stop_of_another_company_are_not_there(): void
    {
        [, $theirs] = $this->readFrom($this->theirs, key: 'store-7');
        $run = ConnectRun::query()->create(['legal_entity_id' => $this->theirs->id, 'connect_source_id' => $theirs->connect_source_id, 'connect_stream_id' => $theirs->id, 'connect_account_id' => ConnectSource::query()->withoutLegalEntityScope()->findOrFail($theirs->connect_source_id)->connect_account_id, 'lane' => 'news', 'mode' => 'incremental', 'due_at' => now()]);

        foreach ([['GET', "sources/{$theirs->connect_source_id}/streams"], ['PUT', "sources/{$theirs->connect_source_id}/streams/orders", ['is_on' => false]], ['POST', "sources/{$theirs->connect_source_id}/streams/orders/runs", ['mode' => 'incremental']],
            ['GET', "runs/{$run->id}"], ['PUT', "runs/{$run->id}/stop"], ['DELETE', "runs/{$run->id}/stop"], ['GET', "accounts/{$run->connect_account_id}/health"]] as $asked) {
            $this->at(...$asked)->assertNotFound();
        }

        self::assertSame(0, $this->at('GET', "runs?source={$theirs->connect_source_id}")->assertOk()->json('meta.total'));
        self::assertTrue(ConnectStream::query()->withoutLegalEntityScope()->findOrFail($theirs->id)->is_on);
    }

    #[Test]
    public function every_reason_a_reading_can_have_is_told_in_both_languages(): void
    {
        $codes = [Gone::NOT_BELIEVED, Gone::NOT_KNOWN, RunDesk::BY_A_PERSON, 'replaced', 'turned_off', 'the_worker_stopped', 'brought_by_hand', 'nothing_chosen', 'partial', 'never', 'late', 'holes', 'kept_aside', 'right_ends_soon',
            ...array_map(static fn (string $state): string => "state_{$state}", ConnectAccount::STATES), ...array_values((new \ReflectionClass(Refused::class))->getConstants())];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path('Domain/Connect'), \FilesystemIterator::SKIP_DOTS)) as $file) {
            preg_match_all("/Refused\\(Refused::([A-Z_]+), '([a-z_]+)'/", (string) file_get_contents($file->getPathname()), $found, PREG_SET_ORDER);
            array_push($codes, ...array_map(static fn (array $one): array => [constant(Refused::class.'::'.$one[1]), $one[2]], $found));
        }

        foreach ($codes as $code) {
            [$why, $detail] = is_array($code) ? $code : [$code, null];
            $said = InWords::why($why, $detail);
            self::assertNotSame('other', $said['code'], json_encode($code));
            self::assertDoesNotMatchRegularExpression('/:[a-z]/', $said['en'].$said['ar']);
            self::assertMatchesRegularExpression('/\p{Arabic}/u', $said['ar']);
        }

        foreach (['stream' => ConnectStream::STATES, 'run' => ConnectRun::STATES, 'mode' => ConnectRun::MODES, 'refused' => ConnectRefused::STATES, 'scope' => ConnectStop::SCOPES, 'health' => AccountState::STATES] as $list => $words) {
            foreach ($words as $word) {
                self::assertNotSame("enterprise_runs.{$list}.{$word}", InWords::of($list, $word)['ar']);
            }
        }
    }

    private function stream(): ConnectStream
    {
        return ConnectStream::query()->create(['legal_entity_id' => $this->ours->id, 'connect_source_id' => $this->source->id, 'dataset' => 'orders', 'is_on' => true, 'every_minutes' => 60, 'on_since' => now(), 'mark_at' => now()->subHour(), 'next_at' => now()->addHour()]);
    }

    private function runOf(int $id): ConnectRun
    {
        return ConnectRun::query()->withoutLegalEntityScope()->findOrFail($id);
    }

    /** @param  array<string, mixed>  $with */
    private function at(string $method, string $address, array $with = []): TestResponse
    {
        return $this->callAs($this->insider, $method, $this->address($address), $with);
    }

    private function address(string $of): string
    {
        return "/api/v1/enterprise/companies/{$this->ours->id}/{$of}";
    }
}
