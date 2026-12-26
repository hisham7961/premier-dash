<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Staff;

use App\Domain\Access\Permissions as P;
use App\Domain\Workforce\Offices\OfficeDesk;
use App\Models\User;
use App\Models\WorkforceDepartment;
use App\Models\WorkforceDeployment as D;
use App\Models\WorkforceDeploymentVersion as V;
use App\Models\WorkforceEmployee;
use App\Models\WorkforceOffice;
use App\Models\WorkforcePerson;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\WorkforceWorld;
use Tests\TestCase;

/** The staff over its addresses: from a role to an employee at work, what each reader finds, and what nobody else does. */
final class StaffAddressesTest extends TestCase
{
    use RefreshDatabase;
    use WorkforceWorld;

    protected function setUp(): void
    {
        parent::setUp();

        $this->openTheOffices([P::WORKFORCE_STAFF, P::WORKFORCE_REVIEW]);
        $this->skillsAreThere();
        $this->testsSay(true);
    }

    #[Test]
    public function from_a_role_of_the_catalogue_to_an_employee_at_work_over_the_addresses_alone(): void
    {
        $chair = $this->userWith([P::WORKFORCE_VIEW, P::WORKFORCE_APPOINT], [$this->books['ours']->id]);
        $this->asks($this->insider, 'POST', 'departments', ['keys' => ['finance']])->assertCreated()->assertJsonPath('data.departments.0.key', 'finance');
        $finance = $this->asks($this->insider, 'GET', 'choices')->assertOk()->json('data.department.0');
        $this->assertSame(['value', 'name', 'name_ar'], array_keys($finance));

        $one = $this->asks($this->insider, 'POST', 'employees', ['role' => 'financial_analyst', 'place' => ['reviewer_user_id' => $this->insider->id, 'manager_user_id' => $this->owner->id]])->assertCreated()
            ->assertJsonPath('data.department.id', $finance['value'])->assertJsonPath('data.state', 'draft')->assertJsonPath('data.version', null)->json('data');
        $this->assertSame([], $one['open_version']['missing']);
        $at = 'deployments/'.$one['id'];
        $version = 'versions/'.$one['open_version']['id'];

        $one = $this->asks($this->insider, 'PUT', $version, ['lock_version' => $one['lock_version'], 'terms' => ['tone' => 'brief']])->assertOk()->assertJsonPath('data.terms.tone', 'brief')->json('data') + $one;
        $this->asks($this->insider, 'PUT', $version, ['lock_version' => $one['lock_version'], 'terms' => ['permissions' => ['workforce.appoint']]])->assertUnprocessable();

        foreach (['testing', 'in_review'] as $to) {
            $stands = $this->asks($this->insider, 'GET', $at)->json('data');
            $this->assertContains($to, $stands['may']);
            $this->asks($this->insider, 'POST', "{$at}/moves", ['to' => $to, 'lock_version' => $stands['lock_version']])->assertOk()->assertJsonPath('data.state', $to);
        }

        // The approval is of the version that was read, by somebody else, and has an address of its own.
        $this->asks($chair, 'POST', "{$at}/moves", ['to' => 'approved', 'lock_version' => $stands['lock_version'] + 1])->assertUnprocessable()->assertJsonPath('problems', ['approve_the_version']);
        $read = $this->asks($chair, 'GET', $version)->assertOk()->json('data');
        $this->assertContains('approved', $read['may']);
        $this->asks($this->insider, 'POST', "{$version}/approve", ['digest' => $read['digest'], 'lock_version' => $read['lock_version']])->assertForbidden();
        $this->asks($chair, 'POST', "{$version}/approve", ['digest' => str_repeat('0', 64), 'lock_version' => $read['lock_version']])->assertUnprocessable()->assertJsonPath('problems', ['version_is_another']);
        $lock = $this->asks($chair, 'POST', "{$version}/approve", ['digest' => $read['digest'], 'lock_version' => $read['lock_version']])->assertOk()->json('data.lock_version');
        $this->asks($chair, 'POST', "{$at}/moves", ['to' => 'active', 'lock_version' => $lock])->assertOk()->assertJsonPath('data.version', 1)->assertJsonPath('data.open_version', null);

        // Somebody who looked at it before is told so, and nothing happens.
        $late = $this->asks($chair, 'POST', "{$at}/moves", ['to' => 'suspended', 'reason' => 'Invented', 'lock_version' => $lock])->assertConflict()->assertJsonPath('problems', ['changed_meanwhile']);
        $this->assertMatchesRegularExpression('/\p{Arabic}/u', (string) $late->json('details.0.ar'));

        $told = $this->asks($chair, 'GET', "{$at}/foreseen?to=retired")->assertOk()->json('data');
        $this->assertContains('state', array_column($told['changes'], 'what'));
        $this->asks($chair, 'GET', $at)->assertJsonPath('data.state', 'active');
    }

    #[Test]
    public function a_list_is_narrowed_sorted_and_paged_and_costs_the_same_however_long_it_is(): void
    {
        $this->employ($this->oursOffice, as: ['template_key' => 'financial_analyst', 'template_version' => 1]);
        $this->employ($this->oursOffice, as: ['name_en' => 'Salma', 'name_ar' => 'سلمى'], state: D::DRAFT);
        $this->employ($this->oursOffice, as: ['name_en' => 'Mansour', 'name_ar' => 'منصور'], state: D::RETIRED);
        $names = fn (string $with): array => array_column($this->asks($this->insider, 'GET', 'employees'.$with)->assertOk()->json('data'), 'name');

        $this->assertSame(['Layla', 'Salma'], $names('?sort=state'));
        $this->assertSame(['Mansour'], $names('?state[]=retired'));
        $this->assertSame(['Layla'], $names('?role=financial_analyst'));
        $this->assertSame(['Salma'], $names('?role=own'));
        // As somebody types it, without the last letter as it is written.
        $this->assertSame(['Salma'], $names('?q='.rawurlencode('سلمي')));
        $this->assertSame([], $names('?q=nobody'));
        $this->asks($this->insider, 'GET', 'employees?per_page=1&page=2')->assertJsonPath('meta', ['total' => 2, 'current_page' => 2, 'per_page' => 1, 'last_page' => 2])->assertJsonCount(1, 'data');
        $this->asks($this->insider, 'GET', 'employees?sort=salary')->assertUnprocessable();

        // What the platform keeps for some seconds must not run out between the two countings.
        $this->freezeTime();
        $asked = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->asks($this->insider, 'GET', 'employees')->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $few = $asked();

        foreach (range(1, 12) as $i) {
            $this->employ($this->oursOffice, as: ['name_en' => 'N'.$i, 'name_ar' => 'ن'.$i]);
        }

        $this->assertLessThanOrEqual($few + 2, $asked());
    }

    #[Test]
    public function nothing_of_another_office_is_there_at_any_address(): void
    {
        $theirs = $this->employ($this->theirsOffice);
        $sister = $this->employ($this->twoBooksOffice);
        [$department, $person] = $this->pastTheDoors(fn (): array => [
            WorkforceDepartment::query()->create(['office_id' => $this->theirsOffice->id, 'key' => 'law', 'name_en' => 'Law', 'name_ar' => 'القانون']),
            WorkforcePerson::query()->create(['office_id' => $this->theirsOffice->id, 'user_id' => $this->stranger->id, 'part' => 'member']),
        ]);

        foreach ([$theirs, $sister] as $other) {
            foreach ([['GET', ''], ['PUT', ''], ['PUT', '/place'], ['GET', '/foreseen'], ['POST', '/moves'], ['GET', '/versions'], ['POST', '/versions']] as [$how, $where]) {
                $this->asks($this->owner, $how, 'deployments/'.$other->id.$where)->assertNotFound();
            }

            foreach ([['GET', ''], ['PUT', ''], ['DELETE', ''], ['POST', '/moves'], ['POST', '/approve']] as [$how, $where]) {
                $this->asks($this->owner, $how, 'versions/'.$other->version_id.$where)->assertNotFound();
            }
        }

        foreach ([['PUT', 'departments/'.$department->id], ['POST', 'departments/'.$department->id.'/close'], ['GET', 'people/'.$person->id], ['PUT', 'people/'.$person->id.'/standing'], ['POST', 'people/'.$person->id.'/leave']] as [$how, $where]) {
            $this->asks($this->owner, $how, $where)->assertNotFound();
        }

        // The door itself: a stranger finds no office, and somebody with half of the books opens nothing.
        foreach (['employees', 'departments', 'people', 'choices'] as $list) {
            $this->asks($this->stranger, 'GET', $list)->assertNotFound();
            $this->callAs($this->half, 'GET', "/api/v1/workforce/offices/{$this->twoBooksOffice->id}/{$list}")->assertForbidden();
            $this->assertStringNotContainsString('Law', (string) $this->asks($this->insider, 'GET', $list)->assertOk()->getContent());
        }

        // A successor from elsewhere is as nobody.
        $mine = $this->employ($this->oursOffice);
        $this->asks($this->owner, 'POST', "deployments/{$mine->id}/moves", ['to' => 'retired', 'reason' => 'Invented', 'lock_version' => $mine->lock_version, 'successor_deployment_id' => $theirs->id])->assertUnprocessable()->assertJsonPath('problems', ['successor_is_not_here']);
    }

    #[Test]
    public function whoever_only_views_reads_and_does_nothing_and_does_not_read_the_instructions(): void
    {
        $viewer = $this->userWith([P::WORKFORCE_VIEW], [$this->books['ours']->id]);
        $one = $this->employ($this->oursOffice, ['instructions' => 'Look twice at the margin']);

        $this->asks($viewer, 'GET', 'deployments/'.$one->id)->assertOk()->assertJsonPath('data.may', [])->assertJsonPath('data.in_force.terms.instructions', null)->assertJsonPath('data.in_force.terms.has_instructions', true);
        $this->asks($this->insider, 'GET', 'deployments/'.$one->id)->assertJsonPath('data.in_force.terms.instructions', 'Look twice at the margin');

        foreach ([['POST', 'departments', ['keys' => ['law']]], ['POST', 'employees', ['role' => 'cfo']], ['GET', 'employees/pool', []], ['GET', 'people/candidates', []], ['POST', 'people', ['user_id' => $viewer->id]],
            ['PUT', 'deployments/'.$one->id, ['lock_version' => $one->lock_version, 'name_en' => 'Rana']], ['PUT', 'deployments/'.$one->id.'/place', ['lock_version' => $one->lock_version, 'responsible_user_id' => $viewer->id]],
            ['POST', 'deployments/'.$one->id.'/moves', ['lock_version' => $one->lock_version, 'to' => 'suspended', 'reason' => 'Invented']], ['POST', 'versions/'.$one->version_id.'/approve', ['lock_version' => 1, 'digest' => str_repeat('0', 64)]],
        ] as [$how, $where, $with]) {
            $this->asks($viewer, $how, $where, $with)->assertForbidden();
        }

        $this->assertSame('Layla', $this->pastTheDoors(static fn (): string => WorkforceEmployee::query()->findOrFail($one->employee_id)->name_en));
    }

    #[Test]
    public function colleagues_are_named_say_how_they_stand_and_hand_over(): void
    {
        $colleague = $this->userWith([P::WORKFORCE_VIEW], [$this->books['ours']->id]);
        $candidates = $this->asks($this->insider, 'GET', 'people/candidates')->assertOk()->json('data');
        $this->assertContains((int) $colleague->id, array_column($candidates, 'id'));
        $this->assertNotContains((int) $this->stranger->id, array_column($candidates, 'id'));

        $id = $this->asks($this->insider, 'POST', 'people', ['user_id' => $colleague->id, 'part' => 'expert', 'title_en' => 'Adviser'])->assertCreated()->assertJsonPath('data.standing', null)->json('data.id');
        $this->asks($this->insider, 'PUT', "people/{$id}/standing", ['standing' => 'busy'])->assertUnprocessable()->assertJsonPath('problems', ['only_they_say_how_they_stand']);
        $this->asks($colleague, 'PUT', "people/{$id}/standing", ['standing' => 'busy'])->assertOk()->assertJsonPath('data.standing', 'busy');
        $this->asks($this->insider, 'POST', 'people', ['user_id' => $this->stranger->id])->assertUnprocessable()->assertJsonPath('problems', ['person_is_not_here']);
        $this->asks($this->insider, 'GET', 'people')->assertJsonPath('data.people.0.person.id', $colleague->id)->assertJsonPath('data.people.0.part', 'expert');
        $this->asks($this->owner, 'POST', "people/{$id}/leave", ['lock_version' => 1])->assertOk();
    }

    #[Test]
    public function a_form_that_was_opened_before_somebody_else_changed_it_is_refused_and_changes_nothing(): void
    {
        $this->asks($this->insider, 'POST', 'departments', ['keys' => ['finance', 'law']])->assertCreated();
        $department = fn (): array => $this->asks($this->insider, 'GET', 'departments')->json('data.departments.0');
        $old = $department();
        $at = 'departments/'.$old['id'];
        $this->asks($this->insider, 'PUT', $at, ['name_en' => 'Treasury'])->assertUnprocessable();
        $this->asks($this->insider, 'PUT', $at, ['lock_version' => $old['lock_version'], 'name_en' => 'Treasury', 'manager_user_id' => $this->insider->id])->assertOk();

        foreach ([['PUT', '', ['name_en' => $old['name'], 'manager_user_id' => null]], ['POST', '/close', []], ['POST', '/reopen', []]] as [$how, $act, $with]) {
            $this->asks($this->owner, $how, $at.$act, $with + ['lock_version' => $old['lock_version']])->assertConflict()->assertJsonPath('problems', ['changed_meanwhile']);
        }

        $this->assertSame(['Treasury', (int) $this->insider->id, null], [$department()['name'], $department()['manager']['id'], $department()['closed_at']]);

        $old = $this->asks($this->insider, 'POST', 'people', ['user_id' => $this->insider->id, 'part' => 'member'])->assertCreated()->json('data');
        $at = 'people/'.$old['id'];
        $this->asks($this->insider, 'PUT', $at, ['lock_version' => $old['lock_version'], 'part' => 'reviewer', 'department_id' => $department()['id']])->assertOk();
        // What they say of themselves is on no form of anybody else.
        $now = $this->asks($this->insider, 'PUT', $at.'/standing', ['standing' => 'busy'])->assertOk()->json('data.lock_version');
        $this->asks($this->owner, 'PUT', $at, ['lock_version' => $old['lock_version'], 'part' => 'member', 'department_id' => null])->assertConflict();
        $this->asks($this->owner, 'POST', $at.'/leave', ['lock_version' => $old['lock_version'], 'successor_user_id' => $this->owner->id])->assertConflict();
        $this->asks($this->owner, 'GET', $at)->assertJsonPath('data.part', 'reviewer')->assertJsonPath('data.lock_version', $now);

        // Changed in passing, it is another one as well: the department goes, and they go with it.
        $law = $this->asks($this->insider, 'GET', 'departments')->json('data.departments.1.id');
        $this->asks($this->owner, 'POST', 'departments/'.$department()['id'].'/close', ['lock_version' => $department()['lock_version'], 'to_department_id' => $law])->assertOk();
        $this->asks($this->owner, 'PUT', $at, ['lock_version' => $now, 'title_en' => 'Clerk'])->assertConflict();
    }

    #[Test]
    public function the_catalogue_is_read_in_the_center_with_the_terms_a_role_begins_with(): void
    {
        $all = $this->callAs($this->insider, 'GET', '/api/v1/workforce/center/templates')->assertOk()->json('data');
        $this->assertGreaterThanOrEqual(50, count($all));
        $this->callAs($this->insider, 'GET', '/api/v1/workforce/center/templates/cfo')->assertOk()->assertJsonPath('data.executive', true)->assertJsonPath('data.terms.level', $all[array_search('cfo', array_column($all, 'key'), true)]['level']);
        $this->callAs($this->insider, 'GET', '/api/v1/workforce/center/templates/emperor')->assertNotFound();
    }

    #[Test]
    public function off_the_staff_is_kept_and_no_address_of_it_answers(): void
    {
        $one = $this->employ($this->oursOffice);
        $this->assertSame([], app(OfficeDesk::class)->put($this->oursOffice, WorkforceOffice::OFF, $this->owner));

        foreach (['employees', 'departments', 'people', 'choices', 'deployments/'.$one->id, 'versions/'.$one->version_id] as $where) {
            $this->asks($this->owner, 'GET', $where)->assertForbidden()->assertJsonPath('error', 'workforce_is_off');
        }

        $this->assertSame(D::ACTIVE, $one->refresh()->state);
        $this->assertSame(1, $this->pastTheDoors(static fn (): int => V::query()->where('deployment_id', $one->id)->count()));
    }

    /** @param  array<string, mixed>  $with */
    private function asks(User $who, string $how, string $where, array $with = []): TestResponse
    {
        return $this->callAs($who, $how, "/api/v1/workforce/offices/{$this->oursOffice->id}/{$where}", $with);
    }
}
