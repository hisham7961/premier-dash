<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Builder;

use App\Domain\Access\Permissions as P;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Connect\Build\Builder;
use App\Domain\Connect\Build\NotBuilt;
use App\Domain\Connect\Build\WrittenManifests;
use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Manifest\Manifests;
use App\Http\Middleware\EnsureRecentAuthentication;
use App\Models\ConnectAccount;
use App\Models\ConnectManifest;
use App\Models\ConnectProposal;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EnterpriseWorld;
use Tests\Support\PlaysAProvider;
use Tests\Support\WritesConnectors;
use Tests\TestCase;

final class FromAFirstWordToAVersionInForceTest extends TestCase
{
    use EnterpriseWorld;
    use PlaysAProvider;
    use RefreshDatabase;
    use WritesConnectors;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheBuilder();
    }

    #[Test]
    public function a_connector_is_written_step_by_step_and_each_step_tells_its_own_faults(): void
    {
        $this->actingAs($this->insider);
        $begun = $this->postJson($this->at('proposals'), ['name' => 'desk', 'names' => ['en' => 'Invented desk', 'ar' => 'مكتب مخترع']])->assertCreated();
        $id = $begun->json('data.id');
        $this->assertGreaterThan(5, $begun->json('data.problems'));
        $told = self::small();
        $seen = $begun->json('data.lock_version');
        $steps = [
            'host' => ['settings' => $told['settings'], 'hosts' => ['desk']], 'sign_in' => ['auth' => $told['auth']], 'account' => ['probe' => $told['probe'], 'sources' => $told['sources']],
            'questions' => ['datasets' => ['orders' => array_intersect_key($told['datasets']['orders'], ['ask' => 1, 'rows' => 1])]], 'pages' => ['datasets' => ['orders' => ['pages' => $told['datasets']['orders']['pages']]]],
            'fields' => ['datasets' => ['orders' => ['map' => $told['datasets']['orders']['map']]]], 'changes' => ['datasets' => ['orders' => array_intersect_key($told['datasets']['orders'], ['by' => 1, 'days' => 1])]],
            'rhythm' => ['limits' => $told['limits'], 'datasets' => ['orders' => ['every_minutes' => $told['datasets']['orders']['every_minutes']]]], 'system' => array_intersect_key($told, ['names' => 1, 'area' => 1, 'api' => 1]),
        ];

        foreach ($steps as $step => $part) {
            $answer = $this->putJson($this->at("proposals/{$id}/steps/{$step}"), ['part' => json_encode($part), 'lock_version' => $seen])->assertOk();
            $seen = $answer->json('data.lock_version');
        }

        $byStep = array_column($answer->json('data.steps'), null, 'key');
        // The one fault that is left is told in its step, at its place and in both languages.
        $this->assertSame(1, $answer->json('data.problems'));
        $this->assertSame('not_a_host', $byStep['host']['problems'][0]['why']);
        $this->assertStringContainsString('exact name', $byStep['host']['problems'][0]['says']['text']);
        $this->postJson($this->at("proposals/{$id}/version"), ['because' => 'For the test', 'lock_version' => $seen])->assertStatus(422)->assertJsonPath('details.0.step', 'host');

        $seen = $this->putJson($this->at("proposals/{$id}/steps/host"), ['part' => json_encode(['hosts' => $told['hosts']]), 'lock_version' => $seen])->assertOk()->assertJsonPath('data.problems', 0)->json('data.lock_version');
        $this->putJson($this->at("proposals/{$id}/steps/host"), ['part' => '{}', 'lock_version' => $seen - 1])->assertStatus(409);
        $version = $this->postJson($this->at("proposals/{$id}/version"), ['because' => 'For the test', 'lock_version' => $seen])->assertCreated()->json('data');
        $this->assertSame(['waiting', ['api.desk.example'], ['orders.read']], [$version['state'], $version['asks']['hosts'], $version['asks']['rights']]);
        $this->assertSame('host', $version['difference'][0]['what']);
    }

    #[Test]
    public function whoever_wrote_any_of_it_cannot_approve_it_and_somebody_else_can(): void
    {
        $one = $this->written();
        $this->inCompany($this->ours, $this->secondWriter, fn () => app(Builder::class)->put($one, 'rhythm', ['limits' => ['every_ms' => 200], 'datasets' => ['orders' => ['every_minutes' => ['least' => 30, 'usual' => 60]]]], $one->lock_version, $this->secondWriter));
        $version = $this->handedIn($one->refresh());

        [$row, $problems] = $this->inCompany($this->ours, $this->secondWriter, fn () => app(ApprovalGate::class)->approve((int) $version->approval_id, $this->secondWriter, (string) $version->approval->payload_digest));
        $this->assertNull($row);
        $this->assertSame(['you_prepared_it'], $problems);
        $this->assertNull(app(Manifests::class)->newest('written', $version->key, (int) $this->ours->id));

        $this->assertSame(ConnectManifest::IN_FORCE, $this->approved($version)->state);
        $this->assertSame(1, app(Manifests::class)->newest('written', $version->key, (int) $this->ours->id)?->version);
        // Not even the database lets a writer stand as the one who decided.
        $this->expectException(QueryException::class);
        $version->update(['decided_by' => $this->insider->id]);
    }

    #[Test]
    public function a_version_never_changes_and_one_changed_behind_the_door_is_read_by_nobody(): void
    {
        $version = $this->inForce();
        $told = ['hosts' => ['api.other.example']] + $version->told;

        try {
            DB::transaction(static fn () => $version->fill(['told' => $told])->save());
            $this->fail('A version was changed.');
        } catch (QueryException) {
            $version->refresh();
        }

        DB::statement('ALTER TABLE connect_manifests DISABLE TRIGGER USER');
        DB::table('connect_manifests')->where('id', $version->id)->update(['told' => json_encode($told)]);
        DB::statement('ALTER TABLE connect_manifests ENABLE TRIGGER USER');
        $this->assertNull(app(Manifests::class)->newest('written', $version->key, (int) $this->ours->id));
        $account = $this->accountOf($this->ours, $version->key, ['origin' => ConnectAccount::WRITTEN]);
        $this->expectException(Refused::class);
        (new Manifests([app(WrittenManifests::class)]))->of($account);
    }

    #[Test]
    public function what_was_changed_between_the_question_and_the_answer_is_not_approved(): void
    {
        $version = $this->handedIn($this->written());
        DB::statement('ALTER TABLE connect_manifests DISABLE TRIGGER USER');
        DB::table('connect_manifests')->where('id', $version->id)->update(['told' => json_encode(['hosts' => ['api.other.example']] + $version->told)]);
        DB::statement('ALTER TABLE connect_manifests ENABLE TRIGGER USER');
        [$row, $problems] = $this->inCompany($this->ours, $this->approver, fn () => app(ApprovalGate::class)->approve((int) $version->approval_id, $this->approver, (string) $version->approval->payload_digest));
        $this->assertNull($row);
        $this->assertSame(['changed_since_it_was_asked'], $problems);
    }

    #[Test]
    public function the_next_version_takes_over_only_when_it_is_approved_and_going_back_is_one_step(): void
    {
        $first = $this->inForce();
        $next = $this->inCompany($this->ours, $this->insider, fn (): ConnectProposal => app(Builder::class)->goOnFrom($first, $this->insider));
        $this->assertNotBuilt('nothing_changed', fn () => $this->handedIn($next));
        $next = $this->inCompany($this->ours, $this->insider, fn () => app(Builder::class)->put($next, 'host', ['hosts' => ['api.desk.example', 'files.desk.example']], $next->lock_version, $this->insider));
        $second = $this->handedIn($next);
        $asked = $this->inCompany($this->ours, $this->insider, static fn () => $second->refresh()->approval->payload);
        $this->assertSame([1, ['host' => 1]], [$asked['follows'], $asked['new']]);
        $newest = fn (): ?int => app(Manifests::class)->newest('written', $first->key, (int) $this->ours->id)?->version;
        $this->assertSame(1, $newest());
        $this->approved($second);
        $this->assertSame([2, ConnectManifest::REPLACED], [$newest(), $first->refresh()->state]);

        $this->withoutMiddleware(EnsureRecentAuthentication::class);
        $this->actingAs($this->approver)->postJson($this->at("versions/{$second->id}/back"))->assertOk()->assertJsonPath('data.version', 1)->assertJsonPath('data.state', 'in_force');
        $this->assertSame([1, ConnectManifest::LEFT], [$newest(), $second->refresh()->state]);
        // An account that runs on it goes on: it is moved by somebody and not by this.
        $this->assertSame(2, app(Manifests::class)->of($this->accountOf($this->ours, $first->key, ['origin' => ConnectAccount::WRITTEN, 'manifest_version' => 2]))->version);
        $this->postJson($this->at("versions/{$second->id}/stop"))->assertOk()->assertJsonPath('data.state', 'stopped');
        $this->expectException(Refused::class);
        app(Manifests::class)->of($this->accountOf($this->ours, $first->key, ['origin' => ConnectAccount::WRITTEN, 'manifest_version' => 2]));
    }

    #[Test]
    public function another_company_reads_by_it_only_once_whoever_runs_the_center_shares_it(): void
    {
        $version = $this->inForce();
        $newest = fn (): ?int => app(Manifests::class)->newest('written', $version->key, (int) $this->theirs->id)?->version;
        $this->assertNull($newest());
        $this->actingAs($this->stranger)->getJson($this->at("versions/{$version->id}", $this->theirs))->assertNotFound();
        $this->actingAs($this->insider)->putJson($this->at("versions/{$version->id}/share"))->assertForbidden();

        $this->withoutMiddleware(EnsureRecentAuthentication::class);
        $this->actingAs($this->approver)->putJson($this->at("versions/{$version->id}/share"))->assertOk()->assertJsonPath('data.is_shared', true);
        $this->assertSame(1, $newest());
        // Who wrote it and why stays with the company it is from.
        $this->actingAs($this->stranger)->getJson($this->at("versions/{$version->id}", $this->theirs))->assertOk()->assertJsonPath('data.is_own', false)->assertJsonPath('data.written_by', null)->assertJsonPath('data.may', []);
        $this->actingAs($this->stranger)->postJson("/api/v1/enterprise/companies/{$this->theirs->id}/accounts", ['provider' => $version->key, 'name' => 'Their desk'])->assertCreated();
        $this->actingAs($this->approver)->deleteJson($this->at("versions/{$version->id}/share"))->assertOk();
        $this->assertNull($newest());
    }

    #[Test]
    public function one_that_waits_can_be_taken_back_and_a_second_one_cannot_wait_beside_it(): void
    {
        $version = $this->handedIn($this->written());
        $this->assertNotBuilt('name_taken', fn () => $this->written());
        $this->actingAs($this->approver)->deleteJson($this->at("versions/{$version->id}/request"))->assertForbidden();
        $this->actingAs($this->insider)->deleteJson($this->at("versions/{$version->id}/request"))->assertOk()->assertJsonPath('data.state', 'withdrawn');
        $this->assertSame('withdrawn', $version->approval->refresh()->status);
    }

    #[Test]
    public function writing_and_reading_what_is_written_needs_its_own_right(): void
    {
        $one = $this->written();
        $plain = $this->userWith([P::STRATEGY_VIEW, P::ENTERPRISE_VIEW], [$this->books['ours']->id]);
        $this->actingAs($plain)->getJson($this->at('versions'))->assertOk();
        $this->getJson($this->at("proposals/{$one->id}"))->assertForbidden();
        $this->postJson($this->at('proposals'), ['name' => 'other', 'names' => ['en' => 'Other', 'ar' => 'آخر']])->assertForbidden();
        $this->actingAs($this->approver)->getJson($this->at("proposals/{$one->id}"))->assertOk();
        $this->deleteJson($this->at("proposals/{$one->id}"))->assertForbidden();
        $this->actingAs($this->stranger)->getJson($this->at("proposals/{$one->id}", $this->theirs))->assertNotFound();
    }

    private function assertNotBuilt(string $why, \Closure $does): void
    {
        try {
            $does();
            $this->fail("It was not refused: {$why}");
        } catch (NotBuilt $not) {
            $this->assertSame([$why], $not->problems);
        }
    }
}
