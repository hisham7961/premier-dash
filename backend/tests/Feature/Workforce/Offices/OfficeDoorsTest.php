<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Offices;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions as P;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\WorkforceWorld;
use Tests\TestCase;

/** What stands in front of an office, and what is in scope behind it. */
final class OfficeDoorsTest extends TestCase
{
    use RefreshDatabase;
    use WorkforceWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheOffices();

        // Every piece puts its addresses behind these doors. Here is one behind each.
        Route::prefix('api/v1/workforce/offices/{office}')->whereNumber('office')->middleware(['api', 'auth:sanctum', 'workforce.office', 'permission:'.P::WORKFORCE_VIEW])
            ->group(static function (): void {
                Route::get('probe', static fn (WorkforceOffice $office) => [
                    'office' => $office->id, 'offices' => app(OfficeContext::class)->ids(), 'entities' => app(LegalEntityContext::class)->ids(), 'companies' => app(CompanyContext::class)->ids(),
                ]);
                Route::get('probe/deployments/{deployment}', static fn (WorkforceOffice $office, WorkforceDeployment $deployment) => ['deployment' => $deployment->id]);
            });
        Route::get('api/v1/workforce/mine/probe', static fn () => ['offices' => app(OfficeContext::class)->ids(), 'deployments' => WorkforceDeployment::query()->orderBy('id')->pluck('id')])
            ->middleware(['api', 'auth:sanctum', 'workforce.mine', 'permission:'.P::WORKFORCE_VIEW]);
        Route::get('api/v1/workforce/center/probe', static fn () => ['offices' => WorkforceOffice::query()->count(), 'deployments' => WorkforceDeployment::query()->count()])
            ->middleware(['api', 'auth:sanctum', 'permission:'.P::WORKFORCE_VIEW]);
    }

    #[Test]
    public function an_office_of_another_owner_is_answered_as_one_that_never_was_before_anything_else(): void
    {
        $none = $this->probe($this->insider, 999_999)->assertNotFound()->json();
        $this->assertSame($none, $this->probe($this->insider, (int) $this->theirsOffice->id)->assertNotFound()->json());

        $this->putOffice($this->theirsOffice, WorkforceOffice::OFF);
        $this->assertSame($none, $this->probe($this->insider, (int) $this->theirsOffice->id)->assertNotFound()->json());
        $this->assertSame($none, $this->probe($this->userWith([], [$this->books['ours']->id]), (int) $this->theirsOffice->id)->assertNotFound()->json());
    }

    #[Test]
    public function an_adviser_from_outside_reaches_no_office_also_that_of_the_company_they_are_engaged_for(): void
    {
        // They are turned away before the door, in the words they are given for every number.
        $none = $this->probe($this->adviser, 999_999)->assertForbidden()->json();

        foreach ([$this->oursOffice, $this->groupOffice] as $office) {
            $this->assertSame($none, $this->probe($this->adviser, (int) $office->id)->assertForbidden()->json());
            $this->assertSame(OfficesInReach::NOT_THERE, OfficesInReach::whyNot($this->adviser, (int) $office->id));
        }

        $this->assertSame([], OfficesInReach::known($this->adviser));
    }

    #[Test]
    public function whoever_may_not_open_the_center_is_told_that_and_not_whether_the_office_is_on(): void
    {
        $this->putOffice($this->oursOffice, WorkforceOffice::OFF);
        $answer = $this->probe($this->userWith([P::FINANCE_VIEW], [$this->books['ours']->id]), (int) $this->oursOffice->id)->assertForbidden();

        $this->assertNotSame('workforce_is_off', $answer->json('error'));
        $this->assertStringContainsString('View the workforce center', (string) $answer->json('message'));
    }

    #[Test]
    public function half_of_a_company_opens_nothing_also_not_the_group_it_is_in_and_is_told_why(): void
    {
        $this->probe($this->half, (int) $this->oursOffice->id)->assertOk();

        foreach ([$this->twoBooksOffice, $this->groupOffice] as $office) {
            $this->probe($this->half, (int) $office->id)->assertForbidden()->assertJsonPath('error', 'part_of_the_books');
        }

        // Also while it is off, and also to somebody let into the legal person by name.
        $this->putOffice($this->twoBooksOffice, WorkforceOffice::OFF);
        $this->letInto($this->half, $this->twoBooks);
        $this->probe($this->half, (int) $this->twoBooksOffice->id)->assertForbidden()->assertJsonPath('error', 'part_of_the_books');
    }

    #[Test]
    public function the_office_of_a_group_needs_every_company_of_it_and_both_permissions(): void
    {
        $this->probe($this->insider, (int) $this->groupOffice->id)->assertOk();
        $held = [$this->books['ours']->id, $this->books['gulf']->id, $this->books['riyadh']->id];

        foreach ([[P::WORKFORCE_VIEW, P::WORKFORCE_VIEW_GROUP], [P::WORKFORCE_VIEW, P::REPORTS_VIEW_COMBINED]] as $oneOfTwo) {
            $this->probe($this->userWith($oneOfTwo, $held), (int) $this->groupOffice->id)->assertForbidden();
        }

        // One company of the two, whole: there is no such group.
        $this->probe($this->userWith([P::WORKFORCE_VIEW, P::WORKFORCE_VIEW_GROUP, P::REPORTS_VIEW_COMBINED], [$this->books['ours']->id]), (int) $this->groupOffice->id)->assertNotFound();
    }

    #[Test]
    public function an_office_that_is_off_says_so_in_both_languages_to_the_owner_as_well_and_one_at_rest_is_still_read(): void
    {
        $this->putOffice($this->oursOffice, WorkforceOffice::OFF);

        foreach ([$this->insider, $this->owner] as $reader) {
            $answer = $this->probe($reader, (int) $this->oursOffice->id)->assertForbidden()->assertJsonPath('error', 'workforce_is_off');
            $this->assertMatchesRegularExpression('/\p{Arabic}/u', (string) $answer->json('message_ar'));
        }

        foreach ([WorkforceOffice::PAUSED, WorkforceOffice::STOPPED] as $rest) {
            $this->putOffice($this->twoBooksOffice, $rest);
            $this->probe($this->insider, (int) $this->twoBooksOffice->id)->assertOk();
        }

        $this->turnTheWorkforce(false);
        $this->probe($this->insider, (int) $this->twoBooksOffice->id)->assertForbidden()->assertJsonPath('error', 'workforce_is_off');
    }

    #[Test]
    public function behind_the_door_one_office_and_its_companies_are_in_scope_whatever_was_chosen_elsewhere(): void
    {
        $chosen = '?companies='.$this->books['gulf']->id;

        $this->probe($this->insider, (int) $this->oursOffice->id, $chosen)->assertOk()->assertExactJson([
            'office' => $this->oursOffice->id, 'offices' => [$this->oursOffice->id], 'entities' => [$this->ours->id], 'companies' => [$this->books['ours']->id],
        ]);

        foreach ([[$this->ownBooksOffice, $this->ownBooks], [$this->plannedOffice, $this->planned]] as [$office, $company]) {
            $this->probe($this->insider, (int) $office->id, $chosen)->assertOk()->assertJsonPath('entities', [$company->id])->assertJsonPath('companies', []);
        }

        $group = $this->probe($this->insider, (int) $this->groupOffice->id, $chosen)->assertOk();
        $this->assertEqualsCanonicalizing([$this->ours->id, $this->twoBooks->id], $group->json('entities'));
        $this->assertEqualsCanonicalizing([$this->books['ours']->id, $this->books['gulf']->id, $this->books['riyadh']->id], $group->json('companies'));
    }

    #[Test]
    public function a_record_of_another_office_is_not_there_whether_it_is_a_strangers_a_sisters_or_the_groups(): void
    {
        $mine = $this->employ($this->oursOffice);
        $this->probe($this->insider, (int) $this->oursOffice->id, "/deployments/{$mine->id}")->assertOk();
        $none = $this->probe($this->insider, (int) $this->oursOffice->id, '/deployments/999999')->assertNotFound()->json();

        foreach ([$this->theirsOffice, $this->twoBooksOffice, $this->groupOffice] as $elsewhere) {
            $this->assertSame($none, $this->probe($this->insider, (int) $this->oursOffice->id, '/deployments/'.$this->employ($elsewhere)->id)->assertNotFound()->json());
        }

        // And the other way round: the group does not hold what each of its companies has.
        $this->probe($this->insider, (int) $this->groupOffice->id, "/deployments/{$mine->id}")->assertNotFound();
    }

    #[Test]
    public function what_is_about_a_person_reaches_the_offices_open_to_them_and_the_installation_none(): void
    {
        $here = $this->employ($this->oursOffice);
        $this->employ($this->theirsOffice);
        $this->employ($this->twoBooksOffice);

        $this->callAs($this->half, 'GET', '/api/v1/workforce/mine/probe')->assertOk()->assertExactJson(['offices' => [$this->oursOffice->id], 'deployments' => [$here->id]]);
        $this->callAs($this->adviser, 'GET', '/api/v1/workforce/mine/probe')->assertForbidden();
        // A request begins with nothing in scope; the one before it in this test left its own.
        $this->app->forgetScopedInstances();
        $this->callAs($this->owner, 'GET', '/api/v1/workforce/center/probe')->assertOk()->assertExactJson(['offices' => 0, 'deployments' => 0]);

        $this->putOffice($this->oursOffice, WorkforceOffice::OFF);
        $this->callAs($this->half, 'GET', '/api/v1/workforce/mine/probe')->assertOk()->assertExactJson(['offices' => [], 'deployments' => []]);
    }

    #[Test]
    public function the_audit_trail_tells_of_an_office_only_to_those_it_is_open_to(): void
    {
        $trail = [P::ADMIN_VIEW, P::ADMIN_VIEW_AUDIT_LOG];
        $view = [P::WORKFORCE_VIEW, P::WORKFORCE_VIEW_GROUP, P::REPORTS_VIEW_COMBINED];
        $all = array_map(fn (string $one): int => (int) $this->books[$one]->id, ['ours', 'gulf', 'riyadh']);
        $readers = [
            'half of the books' => [$this->userWith([...$trail, ...$view], [$all[0], $all[1]]), [$this->oursOffice->id]],
            'no right to the center' => [$this->userWith($trail, $all), []],
            'no right to a group' => [$this->userWith([...$trail, P::WORKFORCE_VIEW], $all), [$this->oursOffice->id, $this->twoBooksOffice->id]],
            'all of it' => [$this->userWith([...$trail, ...$view], $all), [$this->oursOffice->id, $this->twoBooksOffice->id, $this->groupOffice->id]],
        ];
        $told = fn (User $reader): array => collect($this->callAs($reader, 'GET', '/api/v1/admin/audit-log?per_page=200&action=workforce.office.')->assertOk()->json('data'))
            ->pluck('context.workforce_office_id')->unique()->sort()->values()->all();

        foreach ($readers as $who => [$reader, $offices]) {
            $this->assertSame(array_map(intval(...), $offices), $told($reader), $who);
        }

        // Off, an office is still read by the same people.
        $this->turnTheWorkforce(false);
        $this->assertSame([(int) $this->oursOffice->id], $told($readers['half of the books'][0]));
    }

    private function probe(User $reader, int $office, string $further = ''): TestResponse
    {
        [$path, $query] = str_starts_with($further, '?') ? ['', $further] : [$further, ''];

        return $this->callAs($reader, 'GET', "/api/v1/workforce/offices/{$office}/probe{$path}{$query}");
    }
}
