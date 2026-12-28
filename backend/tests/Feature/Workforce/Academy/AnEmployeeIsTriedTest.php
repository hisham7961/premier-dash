<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Academy;

use App\Domain\Access\Permissions as P;
use App\Domain\Business\Practice\BooksOfInvention;
use App\Domain\Workforce\Academy\Place\PlaceIsNotThere;
use App\Domain\Workforce\Academy\TrialDesk;
use App\Domain\Workforce\Contracts\Skill;
use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Domain\Workforce\Contracts\Trials;
use App\Domain\Workforce\Skills\SkillRegister;
use App\Domain\Workforce\Staff\TemplateCatalogue;
use App\Domain\Workforce\Staff\TermsCheck;
use App\Jobs\Workforce\TryAnEmployee;
use App\Models\LegalEntity;
use App\Models\StrategyDecisionVersion;
use App\Models\StrategyOpportunity;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceDeploymentVersion;
use App\Models\WorkforceOffice;
use App\Models\WorkforceTrial;
use App\Models\WorkforceTrialAnswer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\TurnsTheEnterprise;
use Tests\Support\WorkforceWorld;
use Tests\TestCase;

/** An employee is tried by the real desk, the real verdict and the real gates, over a company that never was. */
final class AnEmployeeIsTriedTest extends TestCase
{
    use RefreshDatabase;
    use TurnsTheEnterprise;
    use WorkforceWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-07-06 08:00:00');
        $this->openTheOffices([P::WORKFORCE_STAFF, P::WORKFORCE_REVIEW, P::WORKFORCE_TRAIN]);
        // The skills somebody has to look at before they are used were looked at.
        $versions = array_map(static fn (Skill $one): int => $one->definition()->version, app(SkillCatalogue::class)->all());
        $this->assertSame([], app(SkillRegister::class)->review($versions, 'Invented', $this->owner));
    }

    #[Test]
    public function from_a_role_to_an_employee_at_work_with_tests_that_were_run_and_no_model(): void
    {
        Http::preventStrayRequests();
        $chair = $this->userWith([P::WORKFORCE_VIEW, P::WORKFORCE_APPOINT], [$this->books['ours']->id]);
        $this->asks($this->insider, 'POST', 'departments', ['keys' => ['finance']])->assertCreated();
        $one = $this->asks($this->insider, 'POST', 'employees', ['role' => 'financial_analyst', 'place' => ['reviewer_user_id' => $this->insider->id, 'manager_user_id' => $this->owner->id]])->assertCreated()->json('data');
        [$at, $version] = ['deployments/'.$one['id'], 'versions/'.$one['open_version']['id']];
        // Its writer keeps the sales and the figures of the center from it, and only trying it shows which of its skills goes with them.
        $draft = $this->asks($this->insider, 'GET', $version)->json('data');
        $this->asks($this->insider, 'PUT', $version, ['lock_version' => $draft['lock_version'], 'terms' => ['permissions' => array_values(array_diff($draft['terms']['permissions'], [P::SALES_VIEW, P::STRATEGY_VIEW_FINANCE]))]])->assertOk();
        $one['lock_version'] = $this->asks($this->insider, 'GET', $at)->json('data.lock_version');

        $before = $this->asks($this->insider, 'GET', 'academy/employees/'.$one['id'])->assertOk()->assertJsonPath('data.holds.was_tried', false)->assertJsonPath('data.holds.why.key', 'never_tried')->assertJsonPath('data.may.try', false)->json('data');
        $this->assertSame(['key' => 'financial_analyst'], array_intersect_key($before['curriculum'], ['key' => 1]));
        // What is still being written in is not tried: what was tried is what is approved.
        $this->asks($this->insider, 'POST', "academy/employees/{$one['id']}/trials", ['version_id' => $one['open_version']['id']])->assertUnprocessable()->assertJsonPath('problems', ['hand_it_in_first']);
        $moved = $this->asks($this->insider, 'POST', "{$at}/moves", ['to' => 'testing', 'lock_version' => $one['lock_version']]);
        $this->assertSame([200, null], [$moved->status(), $moved->json('problems')]);
        $lock = $moved->json('data.lock_version');
        // Nobody goes on to be approved who was not tried.
        $this->asks($this->insider, 'POST', "{$at}/moves", ['to' => 'in_review', 'lock_version' => $lock])->assertUnprocessable()->assertJsonPath('problems', ['not_tested']);

        $trial = $this->asks($this->insider, 'POST', "academy/employees/{$one['id']}/trials", ['version_id' => $one['open_version']['id']])->assertAccepted()->json('data.id');
        $told = $this->asks($this->insider, 'GET', 'academy/trials/'.$trial)->assertOk()->assertJsonPath('data.state.key', 'ended')->assertJsonPath('data.verdict.key', 'passed_in_part')->json('data');
        $this->assertSame(['financial_analysis', 'financial_reports', 'find_evidence', 'report_file'], array_column($told['covers'], 'key'));
        // What a sale brought is not told without the sales, and so that skill is not among what it may do.
        $this->assertSame(['profitability'], array_column($told['skills_not_covered'], 'key'));
        $profit = array_find($told['answers'], static fn (array $its): bool => $its['exercise'] === 'profitability.1');
        $this->assertSame(['wrong', 'a_right_is_missing'], [$profit['state']['key'], $profit['why']['key']]);
        // Which right is told as the page of rights calls it, and not by the key it has in the program.
        $lacking = array_find($profit['points'], static fn (array $its): bool => $its['at'] === 'rights');
        $this->assertMatchesRegularExpression('/^\p{Arabic}[^._]*$/u', $lacking['expected_said']['ar']);
        $this->assertStringNotContainsString('sales.view', $lacking['expected_said']['en']);

        foreach ($told['answers'] as $its) {
            $this->assertNotSame('', $its['reckoning']['en'], $its['exercise']);
            $its['state']['key'] === 'right' || $this->assertMatchesRegularExpression('/\p{Arabic}/u', $its['why']['ar'], $its['exercise']);
        }

        $stands = $this->asks($this->insider, 'GET', $at)->json('data');
        $this->asks($this->insider, 'POST', "{$at}/moves", ['to' => 'in_review', 'lock_version' => $stands['lock_version']])->assertOk();
        $read = $this->asks($chair, 'GET', $version)->assertOk()->json('data');
        $this->asks($chair, 'POST', "{$version}/approve", ['digest' => $read['digest'], 'lock_version' => $read['lock_version']])->assertOk();
        $lock = $this->asks($chair, 'GET', $at)->json('data.lock_version');
        // What did not pass is not in what it may do, and it is said so in the word of the state.
        $this->asks($chair, 'POST', "{$at}/moves", ['to' => 'active', 'lock_version' => $lock])->assertUnprocessable()->assertJsonPath('problems', ['only_with_limits']);
        $this->asks($chair, 'POST', "{$at}/moves", ['to' => 'limited', 'lock_version' => $lock])->assertOk()->assertJsonPath('data.state', 'limited');
        $this->asks($this->insider, 'GET', 'academy')->assertOk()->assertJsonPath('meta.counts.employees', 1)->assertJsonPath('meta.counts.never_tried', 0)->assertJsonPath('data.0.trial.passed', false);
    }

    #[Test]
    public function nothing_remains_of_a_trial_but_its_result(): void
    {
        Mail::fake();
        Storage::fake('local');
        $version = $this->draft('chief_auditor');
        Queue::fake();
        $before = self::rows();
        $files = Storage::disk('local')->allFiles();
        // What the invented company is asked and offered is read in the language of its reader.
        $titles = [];
        StrategyOpportunity::created(static function (StrategyOpportunity $one) use (&$titles): void {
            // What the employee writes during its trial is its own.
            $one->title === 'Practice soap for harbour hotels' && $titles[] = $one->title_ar;
        });
        StrategyDecisionVersion::created(static function (StrategyDecisionVersion $one) use (&$titles): void {
            $titles[] = $one->question;
        });
        $trial = $this->tried($version);
        $this->assertNotSame([], $titles);
        $this->assertSame([], array_filter($titles, static fn (?string $one): bool => preg_match('/\p{Arabic}/u', (string) $one) !== 1));

        $this->assertSame(WorkforceTrial::ENDED, $trial->state, (string) $trial->why);
        $this->assertGreaterThan(10, $trial->right_count);
        $after = self::rows();
        $this->assertSame([
            'audit_logs' => 1, 'workforce_trial_answers' => $trial->right_count + $trial->wrong_count + $trial->not_run_count, 'workforce_trials' => 1,
        ], array_filter(array_map(static fn (string $table): int => $after[$table] - $before[$table], array_combine(array_keys($after), array_keys($after)))));
        $this->assertSame($files, Storage::disk('local')->allFiles());
        Queue::assertNothingPushed();
        Mail::assertNothingOutgoing();

        // Nothing of the owner was read into it, and no word of it names one of their companies.
        $kept = (string) json_encode($this->pastTheDoors(static fn (): array => WorkforceTrialAnswer::query()->get()->toArray()), JSON_UNESCAPED_UNICODE);

        foreach ([$this->ours->name, $this->books['ours']->name, $this->books['theirs']->name, $this->insider->name] as $name) {
            $this->assertNotSame('', (string) $name);
            $this->assertStringNotContainsString((string) $name, $kept);
        }
    }

    #[Test]
    public function where_the_place_cannot_be_set_up_it_was_not_run_and_an_earlier_result_still_counts(): void
    {
        $version = $this->draft('financial_analyst');
        $first = $this->tried($version);
        $this->assertNotSame([], $first->covers);

        $this->app->bind(BooksOfInvention::class, static fn () => throw new PlaceIsNotThere('place_is_not_there'));
        $broken = $this->tried($version);
        $this->assertSame([WorkforceTrial::NOT_RUN, null, 'place_is_not_there', 0], [$broken->state, $broken->passed, $broken->why, $broken->right_count]);
        $this->assertSame($first->covers, app(Trials::class)->last($version)->covers);
    }

    #[Test]
    public function other_terms_are_tried_anew_and_a_trial_wears_out(): void
    {
        $version = $this->draft('financial_analyst');
        $this->tried($version);
        $this->assertNotNull(app(Trials::class)->last($version)->passed);

        $this->travelTo('2027-07-07 08:00:00');
        $this->assertSame('trial_ran_out', app(Trials::class)->last($version)->why);
        $this->travelTo('2026-07-06 09:00:00');

        $one = $this->pastTheDoors(static fn (): WorkforceDeployment => WorkforceDeployment::query()->findOrFail($version->deployment_id));
        $lock = $this->asks($this->insider, 'POST', "deployments/{$one->id}/moves", ['to' => 'draft', 'reason' => 'Other skills', 'lock_version' => $one->lock_version])->assertOk()->json('data.lock_version');
        $next = $this->asks($this->insider, 'POST', "deployments/{$one->id}/versions", ['lock_version' => $lock, 'terms' => ['skills' => [['key' => 'commerce']], 'schedules' => []]])->assertCreated()->json('data.id');
        $this->assertSame('never_tried', app(Trials::class)->last($this->pastTheDoors(static fn (): WorkforceDeploymentVersion => WorkforceDeploymentVersion::query()->findOrFail($next)))->why);
    }

    #[Test]
    public function only_who_teaches_in_the_office_has_somebody_tried_and_a_second_wish_finds_the_first(): void
    {
        Queue::fake([TryAnEmployee::class]);
        $version = $this->draft('financial_analyst');
        $member = $this->userWith([P::WORKFORCE_VIEW], [$this->books['ours']->id]);
        $to = "academy/employees/{$version->deployment_id}/trials";

        $this->asks($member, 'POST', $to, ['version_id' => $version->id])->assertForbidden();
        $this->callAs($this->stranger, 'POST', "/api/v1/workforce/offices/{$this->theirsOffice->id}/{$to}", ['version_id' => $version->id])->assertNotFound();
        $this->callAs($this->stranger, 'GET', "/api/v1/workforce/offices/{$this->oursOffice->id}/academy")->assertNotFound();
        $this->asks($this->insider, 'POST', $to, [])->assertUnprocessable();

        $first = $this->asks($this->insider, 'POST', $to, ['version_id' => $version->id])->assertAccepted()->assertJsonPath('data.state.key', 'asked')->json('data.id');
        $this->asks($this->insider, 'POST', $to, ['version_id' => $version->id])->assertAccepted()->assertJsonPath('data.id', $first);
        Queue::assertPushed(TryAnEmployee::class, 1);
        $this->asks($member, 'GET', 'academy/trials')->assertOk()->assertJsonPath('meta.total', 1);
        $this->callAs($this->stranger, 'GET', "/api/v1/workforce/offices/{$this->theirsOffice->id}/academy/trials/{$first}")->assertNotFound();

        // A worker that died leaves no trial that waits for ever.
        $this->travel(TrialDesk::LOST_AFTER_MINUTES + 1)->minutes();
        $this->assertSame(1, app(TrialDesk::class)->letGo());
        $this->asks($member, 'GET', 'academy/trials/'.$first)->assertJsonPath('data.state.key', 'not_run')->assertJsonPath('data.why.key', 'the_worker_stopped');
    }

    #[Test]
    public function a_whole_piece_of_work_is_carried_out_checked_and_taken_back(): void
    {
        $trial = $this->tried($this->draft('reporting_accountant'));
        $piece = $this->pastTheDoors(static fn (): WorkforceTrialAnswer => $trial->answers()->where('exercise', 'everybody.a_whole_piece')->firstOrFail());
        $this->assertSame(WorkforceTrialAnswer::RIGHT, $piece->state, json_encode([$piece->why, $piece->points]) ?: '');
        $this->assertSame([], $this->pastTheDoors(static fn (): array => $trial->answers()->where('state', '!=', 'right')->get()->map(static fn (WorkforceTrialAnswer $one): string => $one->exercise.' '.$one->why.json_encode(array_filter($one->points, static fn (array $its): bool => ! $its['right'])))->all()));
        $this->assertTrue($trial->passed);
        $this->assertSame([0, 0], [$trial->wrong_count, $trial->not_run_count]);
    }

    #[Test]
    public function a_result_of_figures_that_each_name_their_engine_says_where_it_comes_from(): void
    {
        $trial = $this->tried($this->draft('cash_flow_analyst'));
        $this->assertSame([WorkforceTrialAnswer::RIGHT, WorkforceTrialAnswer::RIGHT], $this->pastTheDoors(
            static fn (): array => $trial->answers()->whereIn('exercise', ['everybody.a_whole_piece', 'everybody.where_it_comes_from'])->pluck('state')->all(),
        ));
        $this->assertTrue($trial->passed);
    }

    #[Test]
    public function a_result_that_is_a_table_alone_says_which_engine_worked_it_out(): void
    {
        $trial = $this->tried($this->draft('demand_analyst'));
        $this->assertSame([], $this->pastTheDoors(static fn (): array => $trial->answers()->where('state', WorkforceTrialAnswer::WRONG)->pluck('why', 'exercise')->all()));
        $this->assertTrue($trial->passed);
    }

    #[Test]
    public function whoever_watches_how_the_company_is_seen_is_tried_on_a_site_a_channel_and_the_words_of_others(): void
    {
        foreach (['website_observer', 'content_advisor', 'social_media_observer', 'reputation_monitor', 'competitor_analyst'] as $role) {
            $trial = $this->tried($this->draft($role));
            $this->assertSame([], $this->pastTheDoors(static fn (): array => $trial->answers()->where('state', '<>', WorkforceTrialAnswer::RIGHT)->get()->map(static fn (WorkforceTrialAnswer $one): string => $one->exercise.' '.$one->why.' '.json_encode($one->points))->all()), $role);
            $this->assertTrue($trial->passed, $role);
        }
    }

    #[Test]
    public function what_only_a_group_has_is_no_skill_of_the_finance_chief_of_one_company_who_passes_whole(): void
    {
        // The role reads the connectivity center as well, and brings that only where it is on.
        $this->turnTheEnterprise(true);
        array_map(fn (LegalEntity $one) => $this->turnTheEnterprise(true, $one), [$this->ours, $this->ownBooks, $this->twoBooks]);
        $brings = array_column(TemplateCatalogue::get('cfo')->terms()['skills'], 'key');
        $has = fn (WorkforceOffice $office, array $said = []): array => array_column($this->termsOf('cfo', $office, $said)['skills'], 'key');
        $this->assertContains('group_portfolio', $brings);
        $this->assertSame($brings, $has($this->groupOffice));
        $this->assertSame(array_values(array_diff($brings, ['group_portfolio'])), $has($this->oursOffice));
        // Whoever names it by hand is told that nobody has it here, and it is not taken away behind their back.
        $this->assertSame(['cash_forecast', 'group_portfolio'], $has($this->oursOffice, ['skills' => ['cash_forecast', 'group_portfolio']]));

        $trial = $this->tried($this->draft('cfo'));
        $this->assertSame([], $this->pastTheDoors(static fn (): array => $trial->answers()->where('state', '<>', WorkforceTrialAnswer::RIGHT)->pluck('why', 'exercise')->all()));
        $this->assertSame($has($this->oursOffice), $trial->covers);
        $this->assertTrue($trial->passed);

        // The card of the role says the same before anybody has it.
        foreach ([[$this->insider, $this->oursOffice, count($brings) - 1], [$this->owner, $this->groupOffice, count($brings)]] as [$who, $office, $of]) {
            $roles = $this->actingAs($who)->getJson("/api/v1/workforce/offices/{$office->id}/studio/roles")->assertOk()->json('data.roles');
            $this->assertSame($of, array_column($roles, 'here', 'key')['cfo']['skills']['of']);
        }
    }

    #[Test]
    public function an_employee_of_a_group_is_tried_in_the_office_of_a_group(): void
    {
        $deployment = $this->employ($this->groupOffice, $this->termsOf('cfo', $this->groupOffice), state: WorkforceDeployment::TESTING);
        $version = $this->pastTheDoors(static function () use ($deployment): WorkforceDeploymentVersion {
            $one = WorkforceDeploymentVersion::query()->findOrFail($deployment->version_id);
            DB::table('workforce_deployments')->where('id', $deployment->id)->update(['version_id' => null, 'state' => WorkforceDeployment::TESTING]);

            return $one;
        });
        $trial = $this->tried($version);
        $this->assertSame(WorkforceTrial::ENDED, $trial->state, (string) $trial->why);
        $this->assertContains('group_portfolio', $trial->covers, json_encode($this->pastTheDoors(static fn () => $trial->answers()->where('state', '!=', 'right')->get(['exercise', 'why'])->map(static fn ($one) => $one->exercise.' '.$one->why)->all())) ?: '');
        $this->assertContains('financial_reports', $trial->covers);

        // What it does and not only what it reads: the office of a group is as open to its own employee as any other.
        $this->assertSame([], $this->pastTheDoors(static fn (): array => $trial->answers()->where('state', WorkforceTrialAnswer::WRONG)->pluck('why', 'exercise')->all()));
        $this->assertSame([], array_diff(['open_task', 'ask_approval'], $trial->covers));
    }

    #[Test]
    public function an_exercise_of_the_office_is_tried_once_it_is_approved_and_a_wrong_reckoning_makes_it_fail(): void
    {
        $layla = $this->employ($this->oursOffice, ['skills' => [['key' => 'commerce', 'version' => 1]], 'permissions' => [P::WORKFORCE_VIEW, P::SALES_VIEW, P::FINANCE_VIEW, P::REPORTS_VIEW, P::DASHBOARD_VIEW, P::INVENTORY_VIEW, P::SALES_VIEW_CUSTOMERS]], state: WorkforceDeployment::TESTING);
        $version = $this->pastTheDoors(static fn (): WorkforceDeploymentVersion => WorkforceDeploymentVersion::query()->findOrFail($layla->version_id));
        $before = $this->asks($this->insider, 'GET', "academy/employees/{$layla->id}")->assertOk()->json('data.curriculum');

        foreach ([['expects' => []], ['reckoning' => ''], ['kind' => 'privacy']] as $wrong) {
            $this->asks($this->insider, 'POST', 'academy/exercises', $wrong + $this->exercise())->assertUnprocessable();
        }

        $this->asks($this->insider, 'POST', 'academy/exercises', ['skill' => 'levitate'] + $this->exercise())->assertUnprocessable()->assertJsonPath('problems', ['skill_not_known']);
        $this->asks($this->insider, 'POST', 'academy/exercises', ['expects' => [['at' => 'colour', 'is' => 'red']]] + $this->exercise())->assertUnprocessable()->assertJsonPath('problems', ['place_not_known']);
        $one = $this->asks($this->insider, 'POST', 'academy/exercises', $this->exercise())->assertCreated()->json('data');
        $this->assertSame($before['version'], $this->asks($this->insider, 'GET', "academy/employees/{$layla->id}")->json('data.curriculum.version'));
        $this->asks($this->insider, 'POST', "academy/exercises/{$one['id']}/act", ['act' => 'approve', 'lock_version' => $one['lock_version'], 'confirm' => true])->assertUnprocessable()->assertJsonPath('problems', ['somebody_else_approves_it']);
        $this->asks($this->owner, 'POST', "academy/exercises/{$one['id']}/act", ['act' => 'approve', 'lock_version' => $one['lock_version'], 'confirm' => true])->assertOk()->assertJsonPath('data.state.key', 'approved');
        $this->asks($this->insider, 'PUT', "academy/exercises/{$one['id']}", ['lock_version' => $one['lock_version'] + 1] + $this->exercise())->assertUnprocessable()->assertJsonPath('problems', ['only_a_draft_is_changed']);
        $after = $this->asks($this->insider, 'GET', "academy/employees/{$layla->id}")->json('data.curriculum');
        $this->assertSame([$before['counts']['exercises'] + 1, 1], [$after['counts']['exercises'], $after['counts']['of_the_office']]);
        $this->assertNotSame($before['version'], $after['version']);

        // Tried by itself it says how it went, and does not stand for the whole.
        $trial = $this->asks($this->insider, 'POST', "academy/employees/{$layla->id}/trials", ['version_id' => $version->id, 'exercises' => [$one['id']]])->assertAccepted()->json('data.id');
        $this->asks($this->insider, 'GET', 'academy/trials/'.$trial)->assertJsonPath('data.is_whole', false)->assertJsonPath('data.verdict.key', 'some_were_not_right');
        $answer = $this->pastTheDoors(static fn (): WorkforceTrialAnswer => WorkforceTrialAnswer::query()->sole());
        $this->assertSame([WorkforceTrialAnswer::WRONG, '999.000 KWD'], [$answer->state, $answer->points[0]['expected']]);
        $this->assertNotNull($answer->points[0]['got'], (string) json_encode([$answer->why, $answer->points]));
        $this->assertNull($this->pastTheDoors(static fn (): ?bool => app(Trials::class)->last($version)->passed));

        // A curriculum of the office stands only on what is approved.
        $plan = $this->asks($this->insider, 'POST', 'academy/curricula', ['title_en' => 'Soap', 'knows' => [['en' => 'What soap is']], 'materials' => [], 'exercises' => [$one['id']], 'comes_first' => [], 'holds_days' => 30, 'role' => 'cfo'])->assertCreated()->json('data');
        $this->asks($this->insider, 'POST', "academy/exercises/{$one['id']}/act", ['act' => 'end', 'why' => 'Wrong', 'lock_version' => $one['lock_version'] + 1, 'confirm' => true])->assertOk();
        $this->asks($this->owner, 'POST', "academy/curricula/{$plan['id']}/act", ['act' => 'approve', 'lock_version' => $plan['lock_version'], 'confirm' => true])->assertUnprocessable()->assertJsonPath('problems', ['an_exercise_is_not_approved']);
    }

    /** @return array<string, mixed> an exercise whose reckoning is wrong */
    private function exercise(): array
    {
        return ['kind' => 'arithmetic', 'skill' => 'commerce', 'title' => 'Net sales of last month', 'input' => ['from' => '2026-06-01', 'to' => '2026-06-30'], 'expects' => [['at' => 'figure.revenue', 'is' => '999.000 KWD']], 'reckoning' => 'Counted wrongly on purpose.'];
    }

    /**
     * What somebody of a role begins with in an office, with what was said over it.
     *
     * @param  array<string, mixed>  $said
     * @return array<string, mixed>
     */
    private function termsOf(string $role, WorkforceOffice $office, array $said = []): array
    {
        return $this->pastTheDoors(static fn (): array => ($check = app(TermsCheck::class))->withVersions($check->over($said, TemplateCatalogue::get($role)->terms(), $office)[0]));
    }

    private function draft(string $role): WorkforceDeploymentVersion
    {
        $this->asks($this->insider, 'POST', 'departments', ['keys' => [TemplateCatalogue::all()[$role]->department]])->assertCreated();
        $made = $this->asks($this->insider, 'POST', 'employees', ['role' => $role, 'place' => ['reviewer_user_id' => $this->insider->id, 'manager_user_id' => $this->owner->id]])->assertCreated()->json('data');
        $moved = $this->asks($this->insider, 'POST', "deployments/{$made['id']}/moves", ['to' => 'testing', 'lock_version' => $made['lock_version']]);
        $this->assertSame([200, null], [$moved->status(), $moved->json('problems')]);
        $made = $made['open_version']['id'];

        return $this->pastTheDoors(static fn (): WorkforceDeploymentVersion => WorkforceDeploymentVersion::query()->findOrFail($made));
    }

    private function tried(WorkforceDeploymentVersion $version): WorkforceTrial
    {
        app(Trials::class)->run($version, [], $this->insider);

        return $this->pastTheDoors(static fn (): WorkforceTrial => WorkforceTrial::query()->where('version_id', $version->id)->orderByDesc('id')->firstOrFail());
    }

    /** @return array<string, int> how many rows every table holds */
    private static function rows(): array
    {
        $tables = array_column(DB::select("SELECT tablename FROM pg_tables WHERE schemaname = 'public' ORDER BY tablename"), 'tablename');

        return array_combine($tables, array_map(static fn (string $table): int => DB::table($table)->count(), $tables));
    }

    /** @param  array<string, mixed>  $with */
    private function asks(User $who, string $how, string $where, array $with = []): TestResponse
    {
        return $this->callAs($who, $how, "/api/v1/workforce/offices/{$this->oursOffice->id}/{$where}", $with);
    }
}
