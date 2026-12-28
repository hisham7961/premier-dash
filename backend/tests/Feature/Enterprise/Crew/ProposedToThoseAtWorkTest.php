<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Crew;

use App\Domain\Access\Permissions as P;
use App\Domain\Workforce\Skills\Ability;
use App\Domain\Workforce\Skills\Library\Connected;
use App\Domain\Workforce\Staff\TemplateCatalogue;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceDeploymentVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\CrewWorld;
use Tests\TestCase;

/** An employee who is at work gets its part of the center as a proposed version, and works by its old terms until a person has approved it. */
final class ProposedToThoseAtWorkTest extends TestCase
{
    use CrewWorld;
    use RefreshDatabase;

    private WorkforceDeployment $cmo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheCrew();
        // Written down by the first version of its role, as every employee of the present release is.
        $this->cmo = $this->employeeAsOf('cmo', ['reputation', 'open_task'], [P::STRATEGY_VIEW, P::WORKFORCE_ASSIGN]);
    }

    #[Test]
    public function the_studio_proposes_what_the_role_has_learned_and_gives_nothing_by_that(): void
    {
        $one = $this->renewal();
        $this->assertSame(['campaign_diagnosis'], array_values(array_intersect(array_column($one['skills'], 'key'), ['campaign_diagnosis'])));
        $this->assertSame('role_has_grown', $one['reasons'][0]['key']);
        $this->assertContains('renew', $one['may']);
        $this->assertStringNotContainsString('workforce_studio', (string) json_encode($one, JSON_UNESCAPED_UNICODE));
        $this->assertNotContains('campaign_diagnosis', array_column($this->terms()['skills'], 'key'));

        // Where the center is off there is nothing to work with, and nothing is proposed for it.
        $this->turnTheEnterprise(false, $this->ours);
        $this->assertNotContains('campaign_diagnosis', array_column($this->renewal()['skills'] ?? [], 'key'));
    }

    /** The role had seven skills in its first version, and this one was given two of them. That stays as somebody wanted it. */
    #[Test]
    public function only_what_came_to_the_role_since_is_proposed_and_only_the_rights_of_that(): void
    {
        $one = $this->renewal();
        $this->assertSame(['campaign_diagnosis', 'change_tried'], array_column($one['skills'], 'key'));
        $this->assertStringContainsString('2', $one['reasons'][0]['name']);
        $this->sent('renew', ['key' => $one['key']])->assertOk();
        $draft = $this->pastTheDoors(fn () => WorkforceDeploymentVersion::query()->where('deployment_id', $this->cmo->id)->latest('number')->firstOrFail());
        $this->assertSame([], array_intersect([P::STRATEGY_USE_AI, P::WORKFORCE_USE_AI, P::REPORTS_EXPORT], $draft->terms['permissions']));
    }

    #[Test]
    public function what_an_employee_held_and_was_relieved_of_is_not_proposed_again(): void
    {
        $this->pastTheDoors(function (): void {
            $was = $this->cmo->version->replicate();
            $was->forceFill(['number' => 90, 'state' => WorkforceDeploymentVersion::REPLACED, 'terms' => ['skills' => [['key' => 'campaign_diagnosis', 'version' => 1]]] + $was->terms])->save();
        });
        $this->assertSame(['change_tried'], array_column($this->renewal()['skills'], 'key'));
    }

    /** Somebody new, of the role as it is today, who was given less than all of it while the center was on. */
    #[Test]
    public function who_was_given_less_of_todays_role_is_proposed_nothing(): void
    {
        $this->travel(1)->minutes();
        $this->pastTheDoors(function (): void {
            $this->cmo->employee->forceFill(['template_version' => TemplateCatalogue::get('cmo')->version])->save();
            $this->cmo->forceFill(['created_at' => now()])->save();
        });
        $this->assertNull($this->renewal());
    }

    #[Test]
    public function a_role_says_of_each_skill_that_came_later_by_which_version(): void
    {
        $ofTheCenter = array_map(static fn (Ability $one): string => $one->definition()->key, Connected::skills());

        foreach (TemplateCatalogue::all() as $role) {
            $learned = array_merge(...array_values($role->learned));
            $this->assertSame([], array_diff($learned, $role->skills), $role->key);
            $this->assertSame([], array_diff(array_intersect($role->skills, $ofTheCenter), $learned), $role->key);
            $this->assertSame([], array_filter(array_keys($role->learned), static fn (int $one): bool => $one < 2 || $one > $role->version), $role->key);
            $this->assertSame([], $role->learnedSince($role->version), $role->key);
        }
    }

    /** Off, a role is what it was before there was a center: somebody new is not held to what nobody could try there. */
    #[Test]
    public function who_came_while_the_center_was_off_is_a_whole_employee_and_is_proposed_the_rest_once_it_is_on(): void
    {
        $here = function (): array {
            $this->app->forgetScopedInstances();
            $roles = $this->actingAs($this->insider->fresh())->getJson("/api/v1/workforce/offices/{$this->oursOffice->id}/studio/roles")->assertOk()->json('data.roles');

            return array_column($roles, 'here', 'key')['cmo']['skills'];
        };
        $with = $here()['of'];
        $this->pastTheDoors(fn () => $this->cmo->employee->forceFill(['template_version' => TemplateCatalogue::get('cmo')->version])->save());
        $this->turnTheEnterprise(false, $this->ours);
        $without = $here();
        $its = array_filter(Connected::skills(), static fn (Ability $one): bool => in_array($one->definition()->key, TemplateCatalogue::get('cmo')->skills, true));
        $this->assertNotSame([], $its);
        $this->assertSame($with - count($its), $without['of']);
        $this->assertSame([], array_intersect(array_map(static fn (Ability $one): string => $one->definition()->key, $its), array_column($without['not_ready'], 'key')));
        $this->assertNull($this->renewal());

        $this->turnTheEnterprise(true, $this->ours);
        $this->assertContains('campaign_diagnosis', array_column($this->renewal()['skills'] ?? [], 'key'));
    }

    #[Test]
    public function a_person_has_it_drafted_and_the_employee_works_by_its_old_terms_until_it_is_approved(): void
    {
        $before = $this->terms();
        $key = $this->renewal()['key'];
        $this->sent('renew', ['key' => $key])->assertOk();

        [$draft, $now] = $this->pastTheDoors(fn (): array => [WorkforceDeploymentVersion::query()->where('deployment_id', $this->cmo->id)->latest('number')->firstOrFail(), $this->cmo->fresh()]);
        $this->assertSame(WorkforceDeploymentVersion::DRAFT, $draft->state);
        $this->assertNotSame((int) $draft->id, (int) $now->version_id);
        $this->assertSame($before, $this->terms());
        $this->assertContains('campaign_diagnosis', array_column($draft->terms['skills'], 'key'));
        $this->assertContains('reputation', array_column($draft->terms['skills'], 'key'));

        // It gets the rights those skills need out of those its role has, and none the role does not have.
        $new = array_values(array_diff($draft->terms['permissions'], $before['permissions']));
        $this->assertContains(P::ENTERPRISE_VIEW_MARKETING, $new);
        $this->assertSame([], array_diff($new, TemplateCatalogue::get('cmo')->permissions));
        $this->assertNotContains(P::ENTERPRISE_VIEW_TREASURY, $draft->terms['permissions']);

        // One draft is enough, and a second hand finds the proposal gone.
        $this->assertNull($this->renewal());
        $this->sent('renew', ['key' => $key])->assertUnprocessable()->assertJsonPath('problems', ['proposal_is_gone']);
    }

    #[Test]
    public function who_may_not_write_staff_drafts_nothing_and_another_office_is_not_reached(): void
    {
        $key = $this->renewal()['key'];
        $this->takeAway(P::WORKFORCE_STAFF);
        $this->sent('renew', ['key' => $key])->assertForbidden();
        $this->app->forgetScopedInstances();
        $status = $this->actingAs($this->stranger)->postJson("/api/v1/workforce/offices/{$this->oursOffice->id}/studio/proposals/renew", ['key' => $key])->status();
        $this->assertContains($status, [403, 404]);
        $this->assertSame(1, $this->pastTheDoors(fn (): int => WorkforceDeploymentVersion::query()->where('deployment_id', $this->cmo->id)->count()));
    }

    /** @return array<string, mixed>|null */
    private function renewal(): ?array
    {
        $this->app->forgetScopedInstances();
        $told = $this->actingAs($this->insider->fresh())->getJson("/api/v1/workforce/offices/{$this->oursOffice->id}/studio/proposals")->assertOk()->json('data.proposals');

        return array_find($told, fn (array $one): bool => $one['kind']['key'] === 'renew' && $one['employees'][0]['id'] === (int) $this->cmo->id);
    }

    /** @param  array<string, mixed>  $body */
    private function sent(string $what, array $body): TestResponse
    {
        $this->app->forgetScopedInstances();

        return $this->actingAs($this->insider->fresh())->postJson("/api/v1/workforce/offices/{$this->oursOffice->id}/studio/proposals/{$what}", $body);
    }

    /** @return array<string, mixed> what it works by */
    private function terms(): array
    {
        return $this->pastTheDoors(fn (): array => (array) $this->cmo->fresh(['version'])->version->terms);
    }
}
