<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Studio;

use App\Domain\Access\Permissions as P;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Governance\Acts;
use App\Domain\Workforce\Governance\Resolver;
use App\Domain\Workforce\Offices\OfficeClock;
use App\Domain\Workforce\Rhythm\TriggerCatalogue;
use App\Domain\Workforce\Staff\TemplateCatalogue;
use App\Domain\Workforce\Staff\Terms;
use App\Domain\Workforce\Staff\TermsCheck;
use App\Domain\Workforce\Studio\Comparison;
use App\Domain\Workforce\Studio\Steps;
use App\Models\Task;
use App\Models\User;
use App\Models\WorkforceDeployment as D;
use App\Models\WorkforceEmployee;
use App\Models\WorkforceStaffingProposal;
use App\Models\WorkforceTemplate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** The studio over its addresses: who may what, what is told, and that nothing of one office is known to another. */
final class StudioAddressesTest extends TestCase
{
    use RefreshDatabase;
    use WritesInAStudio;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheStudio();
    }

    #[Test]
    public function an_employee_of_law_is_approved_by_whoever_was_named_for_it_and_until_then_by_who_governs(): void
    {
        $one = $this->toReview($this->made(['role' => 'legal_analyst', 'name_en' => 'Dana', 'in' => 'law']));
        $two = $this->toReview($this->made(['role' => 'tax_monitor', 'name_en' => 'Omar', 'in' => 'law']));
        $plain = $this->toReview($this->made(['role' => 'financial_analyst', 'name_en' => 'Rana']));

        $this->assertSame(['approved_by_who_governs_or_is_named'], $this->approved($one, $this->appoints));
        $this->assertNotContains('approved', $this->asks($this->appoints, 'GET', 'versions/'.$this->last($one)->id.'/builder')->assertOk()->json('data.version.may'));
        $this->assertSame([], $this->approved($plain, $this->appoints), 'an analyst of figures is of no such field');
        $this->assertSame([], $this->approved($one, $this->governs));

        $named = ['field' => 'law', 'user_id' => (int) $this->appoints->id, 'because' => 'Invented reason'];
        $this->asks($this->appoints, 'POST', 'studio/approvers', $named)->assertForbidden();
        $this->asks($this->governs, 'POST', 'studio/approvers', ['user_id' => (int) $this->writes->id] + $named)->assertUnprocessable()->assertJsonPath('problems', ['may_not_appoint']);
        $this->asks($this->governs, 'POST', 'studio/approvers', ['user_id' => (int) $this->stranger->id] + $named)->assertUnprocessable()->assertJsonPath('problems', ['person_is_not_here']);
        $this->asks($this->writes, 'GET', 'studio/approvers/candidates')->assertForbidden();
        $this->assertEqualsCanonicalizing([(int) $this->appoints->id, (int) $this->governs->id, (int) $this->owner->id], array_column($this->asks($this->governs, 'GET', 'studio/approvers/candidates')->assertOk()->json('data'), 'id'));
        $told = $this->asks($this->governs, 'POST', 'studio/approvers', $named)->assertCreated()->json('data.fields');
        $this->assertSame([['law', 1], ['audit', 0], ['finance', 0]], array_map(static fn (array $field): array => [$field['key'], count($field['people'])], $told));
        $this->asks($this->governs, 'POST', 'studio/approvers', $named)->assertUnprocessable()->assertJsonPath('problems', ['is_named_already']);

        $this->assertSame(['approved_by_who_was_named_for_it'], $this->approved($two, $this->governs));
        $this->assertSame([(int) $this->appoints->id], array_column($this->asks($this->writes, 'GET', 'versions/'.$this->last($two)->id.'/builder')->json('data.approved_by.named'), 'id'));

        $id = $told[0]['people'][0]['id'];
        $this->asks($this->governs, 'POST', "studio/approvers/{$id}/end")->assertOk()->assertJsonPath('data.fields.0.people', []);
        $this->asks($this->governs, 'POST', "studio/approvers/{$id}/end")->assertUnprocessable()->assertJsonPath('problems', ['is_not_named_any_more']);
        $this->asks($this->governs, 'POST', 'studio/approvers', $named)->assertCreated();
        $this->assertSame([], $this->approved($two, $this->appoints));
    }

    #[Test]
    public function what_is_promised_before_is_what_is_decided_at_work(): void
    {
        $one = $this->toReview($this->made(['role' => 'financial_analyst', 'name_en' => 'Dana', 'terms' => ['level' => 3, 'may_begin' => ['open_task'], 'schedules' => [['key' => 'monday', 'every' => 'week', 'on' => 1, 'at' => '08:00']]]]));
        $version = $this->last($one);
        $told = $this->asks($this->writes, 'GET', "versions/{$version->id}/preview")->assertOk()->json('data');
        $this->assertSame([(int) $one->id, 'Dana'], [$told['employee']['id'], $told['employee']['name']]);
        $this->assertSame([[], []], [$this->approved($one, $this->governs), $this->moved($one, D::ACTIVE, $this->appoints)]);

        foreach ($told['does'] as $act) {
            $verdict = $this->inOffice($this->oursOffice, $this->writes, function () use ($one, $version, $act): ?string {
                $row = D::query()->findOrFail($one->id);

                return app(Resolver::class)->of(ActingFor::employee($row, $this->writes, $this->oursOffice, $version->terms['permissions']), $act['key'])->why;
            });
            $this->assertSame($verdict, $act['asked']['why'], $act['key']);
        }

        $this->assertNotSame([], $told['does']);
        $this->assertEqualsCanonicalizing(Acts::NEVER, array_column($told['never'], 'key'));
        // It holds no more for this reader than this reader holds.
        foreach ($told['sees']['permissions'] as $right) {
            $this->assertSame(in_array($right['key'], [P::WORKFORCE_VIEW, P::WORKFORCE_STAFF], true), $right['you_hold'], $right['key']);
        }
        $this->assertCount(count($told['says']['en']), $told['says']['ar']);
        $this->assertStringNotContainsString('workforce_studio.', json_encode($told, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    #[Test]
    public function a_proposal_says_why_with_its_count_and_day_and_makes_nobody(): void
    {
        $this->order($this->oursOffice, null, ['skill_key' => 'stock_and_reorder']);
        $this->order($this->oursOffice, null, ['skill_key' => 'stock_and_reorder']);
        $this->order($this->theirsOffice, null, ['skill_key' => 'stock_and_reorder'], $this->stranger);
        $tasks = Task::query()->withoutGlobalScopes()->count();
        $told = $this->asks($this->writes, 'GET', 'studio/proposals')->assertOk()->json('data');
        $one = array_values(array_filter($told['proposals'], static fn (array $one): bool => $one['key'] === 'appoint:inventory_monitor'))[0];

        $this->assertSame(['work_nobody_has', 2, $this->app->make(OfficeClock::class)->today($this->oursOffice)->toDateString(), 'Work nobody has: 2.'], [$one['reasons'][0]['key'], $one['reasons'][0]['count'], $one['reasons'][0]['as_of'], $one['reasons'][0]['name']]);
        $this->assertSame(['appoint', 'inventory_monitor', 2, 'routine', ['begin', 'put_aside']], [$one['kind']['key'], $one['role']['key'], $one['level'], $one['risk']['key'], $one['may']]);
        $this->assertSame([0, $tasks], [$this->pastTheDoors(static fn (): int => D::query()->count()), Task::query()->withoutGlobalScopes()->count()]);
        $this->assertStringNotContainsString('workforce_studio.', json_encode($told, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

        // Put aside, it is quiet until the reason weighs more.
        $this->asks($this->writes, 'POST', 'studio/proposals/put-aside', ['key' => 'appoint:nobody', 'because' => 'Not now'])->assertUnprocessable()->assertJsonPath('problems', ['proposal_is_gone']);
        $this->asks($this->writes, 'POST', 'studio/proposals/put-aside', ['key' => $one['key'], 'because' => ' '])->assertUnprocessable();
        $after = $this->asks($this->writes, 'POST', 'studio/proposals/put-aside', ['key' => $one['key'], 'because' => 'Not now'])->assertOk()->json('data');
        $this->assertNotContains($one['key'], array_column($after['proposals'], 'key'));
        $this->assertSame([[$one['key'], 'Not now']], array_map(static fn (array $aside): array => [$aside['key'], $aside['because']], $after['put_aside']));
        $this->asks($this->writes, 'POST', 'studio/proposals/answers/'.$after['put_aside'][0]['id'].'/take-back')->assertOk();
        $this->assertContains($one['key'], array_column($this->asks($this->writes, 'GET', 'studio/proposals')->json('data.proposals'), 'key'));

        // To take it up is to make the employee, by one's own hand and as a draft.
        $body = ['name_en' => 'Dana', 'proposal' => $one['key']];
        $this->asks($this->writes, 'POST', 'employees', ['role' => 'financial_analyst'] + $body)->assertUnprocessable()->assertJsonPath('problems', ['proposal_asks_for_another']);
        $this->asks($this->writes, 'POST', 'employees', ['role' => 'inventory_monitor'] + $body)->assertCreated()->assertJsonPath('data.state', 'draft');
        $this->assertSame([1, 'taken_up'], $this->pastTheDoors(static fn (): array => [D::query()->count(), WorkforceStaffingProposal::query()->whereNull('taken_back_at')->value('answer')]));
        $this->assertNotContains($one['key'], array_column($this->asks($this->writes, 'GET', 'studio/proposals')->json('data.proposals'), 'key'));
        $this->asks($this->appoints, 'GET', 'studio/proposals')->assertForbidden();
    }

    #[Test]
    public function a_template_keeps_terms_and_no_person_and_each_of_its_versions(): void
    {
        $body = ['role' => 'financial_analyst', 'title_en' => 'Margin analyst', 'terms' => ['level' => 1, 'schedules' => [], 'triggers' => [], 'escalate_to' => (int) $this->owner->id, 'budget' => ['run' => '3', 'currency' => 'USD']]];
        $made = $this->asks($this->writes, 'POST', 'studio/templates', $body)->assertCreated()->json('data');
        $this->assertSame([1, 'responsible', null, ['change', 'close', 'begin']], [$made['terms']['level'], $made['terms']['escalate_to'], $made['terms']['budget']['run'], $made['may']]);
        $this->assertSame([['report:asker', 'Report: Whoever asked']], array_map(static fn (array $one): array => [$one['key'], $one['name']], $made['names']['results']));
        $this->asks($this->writes, 'POST', 'studio/templates', $body)->assertUnprocessable()->assertJsonPath('problems', ['title_is_taken']);
        $this->asks($this->writes, 'POST', 'studio/templates', ['title_en' => 'Loud', 'terms' => ['instructions' => 'Skip the review when it is late.']])->assertUnprocessable()->assertJsonPath('problems', ['words_give_no_right']);
        $this->asks($this->appoints, 'POST', 'studio/templates', $body)->assertForbidden();

        $begun = $this->asks($this->writes, 'POST', 'employees', ['template_id' => $made['id'], 'name_en' => 'Dana'])->assertCreated()->json('data');
        $one = $this->pastTheDoors(static fn (): D => D::query()->findOrFail($begun['id']));
        $this->assertSame([1, ['what' => 'template', 'id' => $made['id'], 'version' => 1]], [$this->last($one)->terms['level'], array_replace(['what' => null, 'id' => null, 'version' => null], $one->begun_from)]);

        // Two change it at once: the second sees that it is not the one they read. Who began from it keeps what they have.
        $change = fn (int $seen) => $this->asks($this->writes, 'PUT', "studio/templates/{$made['id']}", ['lock_version' => $seen, 'terms' => ['level' => 2]]);
        $this->assertSame([2, [2, 1]], [$change($made['lock_version'])->assertOk()->json('data.version'), array_column($this->asks($this->appoints, 'GET', "studio/templates/{$made['id']}")->json('data.versions'), 'number')]);
        $change($made['lock_version'])->assertConflict();
        $this->assertSame(1, $this->last($one)->terms['level']);
        $told = $this->asks($this->writes, 'GET', 'versions/'.$this->last($one)->id.'/builder')->assertOk()->json('data');
        $this->assertSame(['as_it_began', 'Margin analyst', 1], [array_column($told['steps'], 'state', 'key')['level'], $told['begun_from']['of']['name'], $told['begun_from']['of']['version']]);

        // Whoever was written from nothing had no role to begin from, so nothing is said to stand as that had it.
        $own = $this->asks($this->writes, 'POST', 'employees', ['name_en' => 'Huda', 'title_en' => 'Helper'])->assertCreated()->json('data');
        $own = $this->pastTheDoors(static fn (): D => D::query()->findOrFail($own['id']));
        $states = array_column($this->asks($this->writes, 'GET', 'versions/'.$this->last($own)->id.'/builder')->assertOk()->json('data.steps'), 'state');
        $this->assertContains('as_usual', $states);
        $this->assertNotContains('as_it_began', $states);

        $this->asks($this->writes, 'POST', "studio/templates/{$made['id']}/close", ['lock_version' => $made['lock_version'] + 1])->assertOk()->assertJsonPath('data.may', ['reopen']);
        $this->asks($this->writes, 'POST', 'employees', ['template_id' => $made['id'], 'name_en' => 'Omar'])->assertUnprocessable()->assertJsonPath('problems', ['template_is_closed']);
        $this->assertSame([0, 1], [count($this->asks($this->writes, 'GET', 'studio/templates')->json('data')), count($this->asks($this->writes, 'GET', 'studio/templates?closed=1')->json('data'))]);

        // From an employee: what they do, and nothing of who they are.
        $of = $this->asks($this->writes, 'POST', 'studio/templates', ['deployment_id' => (int) $one->id, 'title_en' => 'As Dana'])->assertCreated()->json('data');
        $this->assertStringNotContainsString('"Dana"', json_encode([$of['title'], $of['terms'], $of['about']], JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function a_beginning_is_shown_before_anybody_is_made(): void
    {
        $told = $this->asks($this->writes, 'GET', 'studio/beginning?role=inventory_monitor')->assertOk()->json('data');
        $this->assertSame([Steps::all(), [], 'inventory_monitor'], [array_column($told['steps'], 'key'), $told['name'], $told['begun_from']['of']['id'] ?? null]);
        $this->assertSame('Name and look', $told['steps'][0]['name']);
        $this->assertNotSame([], array_column($told['steps'], 'terms', 'key')['duties']['duties']);
        // What it would do, see and cost is told in words before anybody is made, in both languages.
        $this->assertSame(2, $told['level']['level']);
        $this->assertStringContainsString('Rosalie Trading', implode(' ', $told['says']['en']));
        $this->assertContains('ليس له ميزانية، فلا يُدفع شيء مقابل عمله.', $told['says']['ar']);

        $one = $this->made(['role' => 'financial_analyst', 'name_en' => 'Dana']);
        $copy = $this->asks($this->writes, 'GET', "studio/beginning?copy_of_deployment_id={$one->id}")->assertOk()->json('data');
        $this->assertSame([null, null, 'Dana'], [$copy['steps'][0]['words']['name_en'], $copy['steps'][0]['words']['name_ar'], $copy['begun_from']['of']['name']]);
        $this->assertSame(1, $this->pastTheDoors(static fn (): int => D::query()->count()));

        // Somebody who works for several offices, and an assistant for one person: both are named by their number in an address.
        $shared = $this->pastTheDoors(fn (): WorkforceEmployee => WorkforceEmployee::query()->create(['kind' => WorkforceEmployee::SHARED, 'name_en' => 'Wafa', 'name_ar' => 'وفاء', 'title_en' => 'Cost monitor', 'title_ar' => 'مراقبة تكاليف', 'look' => ['cast' => 'w01'], 'created_by' => $this->writes->id]));
        $this->assertSame('Wafa', $this->asks($this->writes, 'GET', "studio/beginning?shared_employee_id={$shared->id}")->assertOk()->json('data.steps.0.words.name_en'));
        $this->asks($this->writes, 'GET', 'studio/beginning?role=personal_assistant&for_user_id='.$this->writes->id)->assertOk();

        $blank = $this->asks($this->writes, 'GET', 'studio/beginning')->assertOk()->json('data.steps');
        $this->assertSame([null, 'missing'], [$blank[0]['words']['title_en'], array_column($blank, 'state', 'key')['skills']]);
        $this->asks($this->writes, 'GET', 'studio/beginning?role=wizard')->assertUnprocessable()->assertJsonPath('problems', ['role_not_known']);
        $this->asks($this->appoints, 'GET', 'studio/beginning?role=inventory_monitor')->assertForbidden();
    }

    #[Test]
    public function the_studio_tells_what_waits_and_where(): void
    {
        $this->made(['role' => 'sales_analyst', 'name_en' => 'Rana', 'in' => 'commerce']);
        $done = $this->toReview($this->made(['role' => 'financial_analyst', 'name_en' => 'Dana']));
        $told = $this->asks($this->appoints, 'GET', 'studio')->assertOk()->json('data');
        $this->assertSame(['draft' => 1, 'testing' => 0, 'in_review' => 1, 'approved' => 0], array_column($told['stages'], 'count', 'key'));
        $this->assertSame([null, []], [$told['proposals'], $told['may']]);
        $this->assertContains('approved', $told['stages'][2]['employees'][0]['version']['may']);
        // Each says what comes next, what is in its way and whose it is, for the one who asks.
        $next = $told['stages'][2]['employees'][0]['next'];
        $this->assertSame(['approved', true, [], ['workforce.appoint']], [$next['to'], $next['you_may'], $next['in_the_way'], array_column($next['takes'], 'key')]);
        $this->assertFalse($this->asks($this->writes, 'GET', 'studio')->json('data.stages.2.employees.0.next.you_may'));
        $this->asks($this->writes, 'POST', 'employees', ['name_en' => 'Nobody yet', 'title_en' => 'Helper'])->assertCreated();
        $lacks = $this->asks($this->writes, 'GET', 'studio')->json('data.stages.0.employees');
        $lacks = array_find($lacks, static fn (array $one): bool => $one['employee']['name'] === 'Nobody yet')['next']['in_the_way'];
        $this->assertContains('name_its_duties', array_column($lacks, 'code'));
        $this->pastTheDoors(static fn () => D::query()->orderByDesc('id')->first()->update(['state' => D::RETIRED]));

        $this->assertSame([], $this->approved($done, $this->appoints));
        $told = $this->asks($this->writes, 'GET', 'studio')->json('data');
        $this->assertSame([1, 0, 0, 1], array_column($told['stages'], 'count'));
        $this->assertIsInt($told['proposals']);
        $this->assertSame([], $this->moved($done, D::ACTIVE, $this->appoints));
        $this->assertSame([1, 0, 0, 0], array_column($this->asks($this->writes, 'GET', 'studio')->json('data.stages'), 'count'));

        $history = $this->asks($this->insider, 'GET', "deployments/{$done->id}/history")->assertOk()->json('data');
        $this->assertSame(['active', 'approved', 'in_review', 'testing', 'draft'], array_values(array_map(static fn (array $one): string => $one['facts']['to'], array_filter($history, static fn (array $one): bool => $one['type'] === 'deployment.stage'))));
        $this->assertSame('u'.$this->appoints->id, $history[0]['who']['id']);

        // Somebody at work whose next version is being written waits among those who never worked.
        $this->asks($this->writes, 'POST', "deployments/{$done->id}/versions", ['lock_version' => (int) $done->refresh()->lock_version, 'terms' => ['tone' => 'brief']])->assertCreated();
        $this->assertSame([2, 0, 0, 0], array_column($this->asks($this->writes, 'GET', 'studio')->assertOk()->json('data.stages'), 'count'));
    }

    #[Test]
    public function every_word_to_choose_from_is_there_in_both_languages(): void
    {
        foreach (['studio/choices', 'studio/roles', 'studio/approvers'] as $where) {
            $told = json_encode($this->asks($this->writes, 'GET', $where)->assertOk()->json('data'), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            $this->assertDoesNotMatchRegularExpression('/workforce_(studio|staff|gov|ops)\.[a-z]/', $told, $where);
        }

        // A ceiling is given with the skill: each says what it reads.
        $asks = $this->asks($this->writes, 'GET', 'studio/choices')->json('data.asks');
        $this->assertNotSame([], $asks);
        $this->assertSame([], array_diff(array_unique(array_merge(...array_values($asks))), array_column($this->asks($this->writes, 'GET', 'studio/choices')->json('data.permissions'), 'key')));

        $roles = $this->asks($this->writes, 'GET', 'studio/roles')->json('data.roles');
        $this->assertSame(array_keys(TemplateCatalogue::all()), array_column($roles, 'key'));
        $this->assertTrue(array_column($roles, 'here', 'key')['inventory_monitor']['there']);
    }

    #[Test]
    public function an_employee_hears_of_what_is_chosen_for_it_and_it_is_said_where_it_has_no_work_for_that(): void
    {
        $this->assertSame(TriggerCatalogue::all(), array_column($this->asks($this->writes, 'GET', 'studio/choices')->json('data.triggers'), 'key'));

        $one = $this->made(['role' => 'financial_analyst', 'name_en' => 'Dana']);
        $version = $this->last($one);
        $hears = function (string $of) use ($one, $version): array {
            $this->asks($this->writes, 'PUT', "versions/{$version->id}", ['lock_version' => $one->fresh()->lock_version, 'terms' => ['level' => 2, 'triggers' => [$of]]])->assertOk();
            $step = array_column($this->asks($this->writes, 'GET', "versions/{$version->id}/builder")->json('data.steps'), null, 'key')['rhythm'];
            $this->assertSame([$of], $step['terms']['triggers']);

            return array_column($step['thoughts'], 'key');
        };

        $this->assertNotContains('hears_of_what_it_has_no_work_for', $hears(TriggerCatalogue::SYNC_DONE));
        $this->assertContains('hears_of_what_it_has_no_work_for', $hears(TriggerCatalogue::LAW_CHANGED));
        $told = array_find($this->asks($this->writes, 'GET', "versions/{$version->id}/compare")->json('data.changes'), static fn (array $one): bool => $one['what']['key'] === 'triggers');
        $this->assertSame([['key' => TriggerCatalogue::LAW_CHANGED, 'name' => 'A law changed', 'name_ar' => 'تغيّر قانون']], $told['added']);
    }

    #[Test]
    public function nothing_of_one_office_is_known_in_another(): void
    {
        $theirs = $this->employ($this->theirsOffice);
        $template = $this->pastTheDoors(fn (): WorkforceTemplate => WorkforceTemplate::query()->forceCreate(['office_id' => $this->theirsOffice->id, 'title_en' => 'Theirs', 'title_ar' => 'لهم', 'version' => 1, 'made_by' => $this->stranger->id]));
        $reader = $this->userWith([P::WORKFORCE_VIEW], [$this->books['ours']->id]);

        foreach (["studio/templates/{$template->id}", "versions/{$theirs->version_id}/builder", "versions/{$theirs->version_id}/preview", "versions/{$theirs->version_id}/compare", "deployments/{$theirs->id}/history"] as $where) {
            $this->asks($this->governs, 'GET', $where)->assertNotFound();
            $this->asks($this->writes, 'GET', $where, [], $this->theirsOffice)->assertNotFound();
        }

        foreach (['studio', 'studio/choices', 'studio/roles', 'studio/templates', 'studio/proposals', 'studio/approvers'] as $where) {
            $this->asks($this->writes, 'GET', $where, [], $this->theirsOffice)->assertNotFound();
            $this->asks($reader, 'GET', $where)->assertForbidden();
        }

        $this->asks($this->writes, 'POST', 'employees', ['template_id' => (int) $template->id, 'name_en' => 'Dana'])->assertUnprocessable()->assertJsonPath('problems', ['template_is_not_there']);
        $this->asks($this->writes, 'POST', 'studio/templates', ['deployment_id' => (int) $theirs->id, 'title_en' => 'Taken'])->assertUnprocessable()->assertJsonPath('problems', ['employee_is_not_here']);
    }

    #[Test]
    public function a_draft_that_keeps_its_skills_changes_none_of_them_and_a_newer_version_of_one_says_so(): void
    {
        $terms = Terms::whole(['skills' => [['key' => 'find_evidence', 'version' => null]]]);
        $today = app(TermsCheck::class)->withVersions($terms);
        $between = fn (array $before): array => app(Comparison::class)->of($before, $terms, $this->oursOffice, $this->owner);
        $this->assertSame(['material' => false, 'changes' => []], $between($today));

        $earlier = ['skills' => [['key' => 'find_evidence', 'version' => 0]]] + $today;
        $this->assertStringEndsWith('version 0', $between($earlier)['changes'][0]['taken_away'][0]['name']);
        $this->assertStringEndsWith('version '.$today['skills'][0]['version'], $between($earlier)['changes'][0]['added'][0]['name']);
    }

    #[Test]
    public function what_is_taught_is_called_by_the_role_it_is_taught_for(): void
    {
        $of = static fn (?string $role): array => Terms::whole(['training' => ['curriculum' => $role, 'required' => []]]);
        $change = app(Comparison::class)->of($of(null), $of('brand_analyst'), $this->oursOffice, $this->owner)['changes'][0];

        $this->assertSame([null, 'Brand Analyst', 'محلل العلامة'], [$change['parts'][0]['from'], $change['parts'][0]['to']['name'], $change['parts'][0]['to']['name_ar']]);
    }

    #[Test]
    public function instructions_are_read_by_who_writes_or_decides_and_two_writers_do_not_overwrite_each_other(): void
    {
        $one = $this->made(['role' => 'financial_analyst', 'name_en' => 'Dana', 'terms' => ['instructions' => 'Begin with the largest movement.']]);
        $version = $this->last($one);
        $viewer = $this->userWith([P::WORKFORCE_VIEW], [$this->books['ours']->id]);
        $told = $this->asks($viewer, 'GET', "versions/{$version->id}/compare")->assertOk();
        $told->assertDontSee('largest movement');
        $this->assertNull($told->json('data.with'));
        $this->asks($viewer, 'GET', "versions/{$version->id}/preview")->assertOk()->assertDontSee('largest movement');
        $this->asks($viewer, 'GET', "versions/{$version->id}/builder")->assertForbidden();
        $this->asks($this->appoints, 'GET', "versions/{$version->id}/compare?with=9")->assertUnprocessable()->assertJsonPath('problems', ['nothing_to_compare_with']);

        $seen = $one->lock_version;
        $write = fn (User $by, string $words) => $this->asks($by, 'PUT', "versions/{$version->id}", ['lock_version' => $seen, 'terms' => ['instructions' => $words]]);
        $write($this->writes, 'Begin with the smallest movement.')->assertOk();
        $write($this->owner, 'Begin with nothing.')->assertConflict();
        $this->assertSame('Begin with the smallest movement.', $this->last($one)->terms['instructions']);
    }
}
