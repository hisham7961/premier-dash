<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Capabilities\CapabilityStates;
use App\Domain\Notifications\PartsAtRest;
use App\Jobs\WatchLegalEntity;
use App\Models\Approval;
use App\Models\AuditLog;
use App\Models\LegalEntity;
use App\Models\Permission;
use App\Models\LegalRisk;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\HoldsTwoEntities;
use Tests\Support\SignsInAfresh;
use Tests\TestCase;

/**
 * A part of the centre that is turned off: not offered, said to be off, silent, and kept.
 */
final class CapabilitySwitchTest extends TestCase
{
    use HoldsTwoEntities;
    use RefreshDatabase;
    use SignsInAfresh;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->startWithTwoEntities();
        $this->manager = $this->userWith(
            [Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_SETTINGS],
            [(int) $this->company->id, (int) $this->otherCompany->id],
        );
        // The list of both in one answer is a combined view.
        $this->both->permissionOverrides()->syncWithoutDetaching(Permission::query()->where('key', Permissions::REPORTS_VIEW_COMBINED)->pluck('id')->all());
        $this->both = $this->both->fresh();
    }

    #[Test]
    public function a_part_that_is_off_says_so_and_a_company_out_of_reach_still_does_not_exist(): void
    {
        $stranger = LegalEntity::query()->withoutLegalEntityScope()->create(['name' => 'Synthetic Stranger', 'country_code' => 'KW', 'jurisdiction_id' => $this->here->id]);
        $this->ask($this->both, 'GET', $this->risksOf($this->entity))->assertOk();

        $this->turn('risks', ['on' => false])->assertOk();

        $this->ask($this->both, 'GET', $this->risksOf($this->entity))->assertForbidden()
            ->assertJsonPath('error', 'not_turned_on')->assertJsonPath('module', 'risks')->assertJsonStructure(['message', 'message_ar']);
        // The same as for a company that is on no list at all, or the answer would say that it is on one.
        $this->ask($this->both, 'GET', $this->risksOf($stranger))->assertNotFound();
        $this->ask($this->both, 'GET', 'entities/999999/risks')->assertNotFound();

        // Without the permission it is a refusal like any other, whether the part is on or off.
        $outsider = $this->userWith([Permissions::DASHBOARD_VIEW], [(int) $this->company->id]);
        $this->ask($outsider, 'GET', $this->risksOf($this->entity))->assertForbidden()->assertJsonMissing(['error' => 'not_turned_on']);
    }

    #[Test]
    public function the_nearest_decision_holds_and_both_clients_are_told(): void
    {
        $this->turn('risks', ['on' => false])->assertOk();
        $this->turn('risks', ['on' => true, 'jurisdiction_id' => $this->there->id])->assertOk();
        $this->ask($this->both, 'GET', $this->risksOf($this->entity))->assertForbidden();
        $this->ask($this->both, 'GET', $this->risksOf($this->sister))->assertOk();

        $this->turn('risks', ['on' => false, 'legal_entity_id' => $this->sister->id])->assertOk();
        $this->ask($this->both, 'GET', $this->risksOf($this->sister))->assertForbidden();
        self::assertSame(['risks'], $this->partsOff($this->both));

        // Taking the nearest decision back leaves it to the next one.
        $this->turn('risks', ['on' => null, 'legal_entity_id' => $this->sister->id])->assertOk();
        self::assertSame([], $this->partsOff($this->both));

        $rows = collect($this->ask($this->both, 'GET', 'entities?companies='.$this->company->id.','.$this->otherCompany->id)->assertOk()->json('data'))->pluck('parts_off', 'id');
        self::assertSame(['risks'], $rows[$this->entity->id]);
        self::assertSame([], $rows[$this->sister->id]);
    }

    #[Test]
    public function what_was_recorded_stays_and_is_there_again(): void
    {
        $this->risk();

        $this->turn('risks', ['on' => false])->assertOk();
        self::assertSame(1, LegalRisk::query()->withoutLegalEntityScope()->count());

        $this->turn('risks', ['on' => null])->assertOk();
        $this->ask($this->both, 'GET', $this->risksOf($this->entity))->assertOk()->assertJsonCount(1, 'data');
    }

    /** Its pages are not there, so a list may not send anybody to one, and the menu does not count it. */
    #[Test]
    public function what_waits_in_a_part_that_is_off_waits_for_nobody_until_it_is_on_again(): void
    {
        $decider = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_APPROVE_ACTIONS], [(int) $this->company->id]);
        DB::table('approvals')->insert([
            'operation' => ApprovalOperation::STATUS_OVERRIDE, 'scope_kind' => 'legal_entity', 'legal_entity_id' => $this->entity->id,
            'subject_type' => LegalRisk::class, 'subject_id' => $this->risk()->id,
            'status' => Approval::PENDING, 'payload' => '{"why":"fixture"}', 'payload_digest' => str_repeat('a', 64),
            'requested_by' => $this->manager->id, 'requested_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $waiting = fn (): int => $this->ask($decider, 'GET', 'inbox')->assertOk()->json('meta.waiting');

        self::assertSame(1, $waiting());
        $this->turn('risks', ['on' => false])->assertOk();
        self::assertSame(0, $waiting());
        $this->turn('risks', ['on' => null])->assertOk();
        self::assertSame(1, $waiting());
    }

    #[Test]
    public function nothing_works_by_itself_for_a_company_its_part_is_off_for(): void
    {
        $this->turn('monitoring', ['on' => false, 'legal_entity_id' => $this->entity->id])->assertOk();

        $states = app(CapabilityStates::class);
        self::assertSame([(int) $this->sister->id], $states->awake('monitoring', [(int) $this->entity->id, (int) $this->sister->id]));
        self::assertSame([(int) $this->otherCompany->id], $states->awakeCompanies('monitoring', [(int) $this->company->id, (int) $this->otherCompany->id]));

        $rest = app(PartsAtRest::class);
        self::assertTrue($rest->silences('legal_monitoring', (int) $this->entity->id, null));
        self::assertFalse($rest->silences('legal_monitoring', (int) $this->sister->id, null));
        // A deadline belongs to a part that cannot be turned off, and is told whatever is off.
        self::assertFalse($rest->silences('legal_deadline_approaching', (int) $this->entity->id, null));

        Queue::fake();
        $this->artisan('premier:watch-legal-entities', ['--cadence' => 'daily'])->assertSuccessful();
        Queue::assertPushed(WatchLegalEntity::class, 1);
        Queue::assertPushed(WatchLegalEntity::class, fn (WatchLegalEntity $job): bool => $job->legalEntityId === (int) $this->sister->id);
    }

    #[Test]
    public function turning_one_on_or_off_takes_the_permission_and_a_recent_password_and_leaves_a_trail(): void
    {
        $body = ['on' => false, 'legal_entity_id' => $this->entity->id];

        $this->callAs($this->both, 'PUT', '/api/v1/legal/modules/risks', $body)->assertForbidden();
        $this->callAs($this->manager, 'PUT', '/api/v1/legal/modules/risks', $body, freshPassword: false)
            ->assertForbidden()->assertJsonPath('error', 'reauth_required');
        self::assertDatabaseCount('legal_entity_module_switches', 0);

        $this->callAs($this->manager, 'PUT', '/api/v1/legal/modules/risks', $body)->assertOk();
        $line = AuditLog::query()->where('action', 'legal.module.turned_off')->sole();
        self::assertSame((int) $this->manager->id, (int) $line->user_id);
        self::assertStringContainsString('risks', json_encode($line->getAttributes(), JSON_THROW_ON_ERROR));

        // Who decided what is for those who may decide it, and what a part needs is for everybody.
        self::assertNull($this->ask($this->both, 'GET', 'modules')->assertOk()->json('data.0.decided'));
        self::assertNotNull($this->ask($this->manager, 'GET', 'modules')->assertOk()->json('data.0.decided'));
    }

    #[Test]
    public function what_other_parts_stand_on_cannot_be_turned_off(): void
    {
        $this->turn('entities', ['on' => false])->assertUnprocessable()->assertJsonPath('problems.0', 'always_on');
        $this->turn('nowhere', ['on' => false])->assertUnprocessable()->assertJsonPath('problems.0', 'unknown_part');
        $this->turn('risks', ['on' => false, 'legal_entity_id' => 999_999])->assertNotFound();
    }

    /** @param  array<string, mixed>  $body */
    private function turn(string $part, array $body): TestResponse
    {
        // What is decided for one entity is asked for with the company whose entity it is, as its page does.
        $of = ($body['legal_entity_id'] ?? null) === $this->sister->id ? '?companies='.$this->otherCompany->id : '';

        return $this->callAs($this->manager, 'PUT', '/api/v1/legal/modules/'.$part.$of, $body);
    }

    private function risk(): LegalRisk
    {
        return LegalRisk::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity->id, 'title' => 'Synthetic risk', 'title_ar' => 'مخاطرة مخترعة',
            'description' => 'Invented for a test.', 'description_ar' => 'مخترعة لاختبار.',
            'severity' => 'high', 'likelihood' => 'possible', 'provenance' => 'asserted', 'detected_on' => '2026-12-01', 'recorded_at' => now(),
        ]);
    }

    private function risksOf(LegalEntity $entity): string
    {
        $company = $entity->is($this->sister) ? $this->otherCompany : $this->company;

        return "entities/{$entity->id}/risks?companies={$company->id}";
    }

    /** @return list<string> */
    private function partsOff(User $reader): array
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($reader, 'sanctum')->getJson('/api/v1/auth/me')->assertOk()->json('user.legal_parts_off');
    }
}
