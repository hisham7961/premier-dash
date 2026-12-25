<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Studio;

use App\Domain\Access\Permissions as P;
use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Domain\Workforce\Skills\SkillLibrary;
use App\Domain\Workforce\Staff\TemplateCatalogue;
use App\Domain\Workforce\Staff\Terms;
use App\Domain\Workforce\Studio\Approvers;
use App\Models\User;
use App\Models\WorkforceDepartment;
use App\Models\WorkforceDeployment as D;
use App\Models\WorkforceDeploymentVersion as V;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Who may approve an employee: nobody their own words, nobody past whoever was named, and nobody what they did not read. */
final class WhoSaysYesToWhatTest extends TestCase
{
    use RefreshDatabase;
    use WritesInAStudio;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheStudio();
    }

    #[Test]
    public function whoever_has_terms_in_force_comes_into_a_field_only_by_who_approves_for_it(): void
    {
        $lawyer = $this->named('law');
        $one = $this->toReview($this->made(['name_en' => 'Dana', 'title_en' => 'Reader of law', 'terms' => $this->terms(), 'in' => 'law']));
        $this->assertSame(['approved_by_who_was_named_for_it'], $this->approved($one, $this->appoints));

        // Written for figures it is approved for figures, and that is all it is approved for.
        $this->assertSame([200, null], $this->movedTo($one, $this->writes, 'finance'));
        $this->assertSame([], $this->approved($one, $this->appoints));
        $this->assertSame([422, ['approved_by_who_was_named_for_it']], $this->movedTo($one, $this->appoints, 'law'));
        $this->assertSame([], $this->moved($one, D::ACTIVE, $this->appoints));
        $this->assertSame([422, ['approved_by_who_was_named_for_it']], $this->movedTo($one, $this->appoints, 'law'));
        $this->assertSame([422, ['approved_by_who_governs_or_is_named']], $this->movedTo($one, $this->appoints, 'audit'));
        $this->assertSame([200, null], $this->movedTo($one, $this->appoints, 'sales'));

        // The same where a whole department goes there.
        $this->assertSame(['approved_by_who_was_named_for_it'], $this->closes('sales', 'law')->assertUnprocessable()->json('problems'));
        $this->closes('sales', 'finance')->assertSuccessful();

        $this->assertSame([200, null], $this->movedTo($one, $lawyer, 'law'));
        $this->assertSame([200, null], $this->movedTo($one, $this->appoints, 'finance'), 'out of a field it goes like anybody');
    }

    #[Test]
    public function nobody_takes_what_they_wrote_themselves_into_a_field(): void
    {
        $both = $this->userWith([P::WORKFORCE_VIEW, P::WORKFORCE_STAFF, P::WORKFORCE_APPOINT], [$this->books['ours']->id]);
        $this->named('law', $both);
        $one = $this->toReview($this->made(['name_en' => 'Dana', 'title_en' => 'Reader', 'terms' => $this->terms()], $both));
        $this->assertSame([], $this->approved($one, $this->appoints));

        $this->assertSame([422, ['not_ones_own']], $this->movedTo($one, $both, 'law'));
    }

    #[Test]
    public function every_sensitive_role_has_its_approver_whatever_it_is_called(): void
    {
        $this->app->instance(SkillCatalogue::class, app(SkillLibrary::class));
        $approvers = app(Approvers::class);
        $told = [];

        foreach (array_filter(TemplateCatalogue::all(), static fn ($one): bool => $one->risk === 'sensitive') as $role) {
            $terms = Terms::whole($role->terms());
            $less = ['skills' => array_values(array_filter($terms['skills'], static fn (array $one): bool => ! in_array($one['key'], ['report_file', 'find_evidence', 'notify'], true)))] + $terms;
            $told[$role->key] = array_unique([$approvers->fieldFor(true, $role->department, $role->department, $terms), $approvers->fieldFor(false, null, 'finance', $terms), $approvers->fieldFor(false, null, null, $less)]);
        }

        $this->assertEquals([
            'reporting_accountant' => ['law'], 'investment_analyst' => ['finance'], 'clco' => ['law'], 'legal_analyst' => ['law'], 'tax_monitor' => ['law'], 'contract_reviewer' => ['law'],
            'compliance_monitor' => ['law'], 'product_regulation_reviewer' => ['law'], 'chief_auditor' => ['law'], 'financial_reviewer' => ['audit'], 'risk_reviewer' => ['law'], 'ai_reviewer' => ['audit'],
        ], $told);

        $plain = static fn (string $key): ?string => $approvers->fieldFor(false, ($role = TemplateCatalogue::get($key))->department, $role->department, Terms::whole($role->terms()));
        $this->assertSame([null, null, null, null], array_map($plain, ['financial_analyst', 'cash_flow_analyst', 'cso', 'data_quality_monitor']));
    }

    #[Test]
    public function whoever_wrote_words_that_nobody_approved_does_not_approve_them_in_a_copy_or_from_a_template(): void
    {
        $both = $this->userWith([P::WORKFORCE_VIEW, P::WORKFORCE_STAFF, P::WORKFORCE_APPOINT], [$this->books['ours']->id]);
        $first = $this->made(['name_en' => 'Dana', 'title_en' => 'Reader', 'terms' => $this->terms(['instructions' => 'Say first what is missing.'])], $both);
        $copy = $this->toReview($this->made(['copy_of_deployment_id' => (int) $first->id, 'name_en' => 'Omar'], $this->writes));
        $this->assertSame(['not_ones_own'], $this->approved($copy, $both));

        // Through a template somebody else made of it, also after another one wrote on in that.
        $template = $this->asks($this->writes, 'POST', 'studio/templates', ['title_en' => 'Readers', 'deployment_id' => (int) $first->id])->assertCreated();
        $this->asks($this->owner, 'PUT', 'studio/templates/'.$template->json('data.id'), ['lock_version' => $template->json('data.lock_version'), 'terms' => ['level' => 2, 'permissions' => [P::DASHBOARD_VIEW]]])->assertOk();
        $from = $this->toReview($this->made(['template_id' => $template->json('data.id'), 'name_en' => 'Rana'], $this->writes));
        $this->assertSame([['not_ones_own'], ['not_ones_own']], [$this->approved($from, $both), $this->approved($from, $this->owner)]);
        $this->assertSame([], $this->approved($from, $this->appoints));

        // What was approved is the office's.
        $second = $this->toReview($this->made(['copy_of_deployment_id' => (int) $from->id, 'name_en' => 'Hala'], $this->writes));
        $this->assertSame([], $this->approved($second, $both));
    }

    #[Test]
    public function an_approval_is_of_the_name_and_the_place_that_were_read(): void
    {
        $one = $this->toReview($this->made(['role' => 'financial_analyst', 'name_en' => 'Dana']));
        $read = $this->waiting();
        $lock = fn (): int => $this->pastTheDoors(static fn (): int => D::query()->find($one->id)->lock_version);
        $yes = fn (array $to) => $this->asks($this->appoints, 'POST', "approvals/{$to['id']}/approve", ['digest' => $to['digest'], 'note' => 'Yes']);

        // How it looks is not decided on.
        $this->asks($this->writes, 'PUT', "deployments/{$one->id}", ['lock_version' => $lock(), 'look' => TemplateCatalogue::get('cfo')->look])->assertOk();
        $this->assertSame($read['id'], $this->waiting()['id']);

        $this->asks($this->writes, 'PUT', "deployments/{$one->id}", ['lock_version' => $lock(), 'name_en' => 'Omar', 'title_en' => 'Payments'])->assertOk();
        $this->assertGreaterThanOrEqual(400, $yes($read)->status());
        $this->assertSame(V::IN_REVIEW, $this->last($one)->state);

        $renamed = $this->waiting();
        $this->assertSame([200, null], $this->movedTo($one, $this->writes, 'sales'));
        $this->assertGreaterThanOrEqual(400, $yes($renamed)->status());
        $placed = $this->waiting();
        $this->closes('sales', 'finance')->assertSuccessful();
        $this->assertGreaterThanOrEqual(400, $yes($placed)->status());
        $this->assertSame(V::IN_REVIEW, $this->last($one)->state);

        $yes($this->waiting())->assertOk();
        $this->assertSame(V::APPROVED, $this->last($one)->state);
    }

    #[Test]
    public function whoever_was_named_and_can_approve_no_more_is_not_told_as_the_one_who_does(): void
    {
        $lawyer = $this->named('law');
        $version = $this->last($this->toReview($this->made(['role' => 'legal_analyst', 'name_en' => 'Dana', 'in' => 'law'])));
        $told = fn (): array => array_column($this->asks($this->writes, 'GET', "versions/{$version->id}/builder")->assertOk()->json('data.approved_by.named'), 'id');
        $this->assertSame([(int) $lawyer->id], $told());

        $lawyer->forceFill(['is_active' => false])->save();
        $this->assertSame([], $told());
        $this->assertSame([], $this->asks($this->governs, 'GET', "versions/{$version->id}/builder")->json('data.next.in_the_way'));
    }

    #[Test]
    public function a_budget_is_read_with_the_terms_and_what_was_spent_by_who_sees_costs(): void
    {
        $version = $this->last($this->made(['role' => 'financial_analyst', 'name_en' => 'Dana', 'terms' => ['budget' => ['month' => '40', 'currency' => 'USD']]]));
        $looks = $this->userWith([P::WORKFORCE_VIEW], [$this->books['ours']->id]);
        $costs = $this->asks($looks, 'GET', "versions/{$version->id}/preview")->assertOk()->json('data.costs');

        $this->assertSame([false, '40', []], [$costs['shown'], $costs['budget']['month'], array_filter(array_column($costs['paid_skills'], 'so_far'))]);
        $this->assertSame($costs['budget'], $this->asks($looks, 'GET', "versions/{$version->id}")->assertOk()->json('data.terms.budget'));
    }

    /** @param  array<string, mixed>  $more */
    private function terms(array $more = []): array
    {
        return $more + ['duties' => [['en' => 'Look at the figures', 'ar' => null]], 'skills' => [['key' => 'financial_analysis', 'version' => null]], 'level' => 1];
    }

    private function named(string $field, ?User $who = null): User
    {
        $who ??= $this->userWith([P::WORKFORCE_VIEW, P::WORKFORCE_APPOINT], [$this->books['ours']->id]);
        $this->asks($this->governs, 'POST', 'studio/approvers', ['field' => $field, 'user_id' => (int) $who->id, 'because' => 'Invented reason'])->assertCreated();

        return $who;
    }

    /** @return array{0: int, 1: list<string>|null} */
    private function movedTo(D $one, User $by, string $department): array
    {
        $said = $this->asks($by, 'PUT', "deployments/{$one->id}/place", ['lock_version' => $this->pastTheDoors(static fn (): int => D::query()->find($one->id)->lock_version), 'department_id' => $this->department($department)]);

        return [$said->status(), $said->json('problems')];
    }

    private function closes(string $department, string $to): TestResponse
    {
        $designs = $this->userWith([P::WORKFORCE_VIEW, P::WORKFORCE_STAFF, P::WORKFORCE_APPOINT, P::WORKFORCE_DESIGN_OFFICE], [$this->books['ours']->id]);
        $id = $this->department($department);

        return $this->asks($designs, 'POST', "departments/{$id}/close", ['lock_version' => $this->pastTheDoors(static fn (): int => WorkforceDepartment::query()->find($id)->lock_version), 'to_department_id' => $this->department($to)]);
    }

    /** @return array<string, mixed> the one request that waits */
    private function waiting(): array
    {
        $told = $this->asks($this->appoints, 'GET', 'approvals')->assertOk()->json('data');
        $all = array_values(array_filter($told['approvals'] ?? $told, static fn (array $one): bool => $one['status'] === 'pending'));
        $this->assertCount(1, $all);

        return $all[0];
    }
}
