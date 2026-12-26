<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Academy;

use App\Domain\Access\Permissions as P;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Workforce\Academy\Answer;
use App\Domain\Workforce\Academy\Examiner;
use App\Domain\Workforce\Academy\Exercise;
use App\Domain\Workforce\Academy\ExerciseKind;
use App\Domain\Workforce\Academy\Exercises;
use App\Domain\Workforce\Academy\Place\PlaceOfPractice;
use App\Domain\Workforce\Academy\Place\Practice;
use App\Domain\Workforce\Academy\Place\TakenBack;
use App\Domain\Workforce\Contracts\Skill;
use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Domain\Workforce\Contracts\Trials;
use App\Domain\Workforce\Skills\SkillRegister;
use App\Domain\Workforce\Staff\TemplateCatalogue;
use App\Models\Jurisdiction;
use App\Models\WorkforceDeploymentVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsAnApprovedRule;
use Tests\Support\WorkforceWorld;
use Tests\TestCase;

/**
 * Every exercise that comes with the product, worked by the real skills in the invented office: one that nobody could
 * get right, or that is right on some days alone, says nothing of the employee that is tried on it.
 */
final class EveryExerciseIsWorkedTest extends TestCase
{
    use BuildsAnApprovedRule;
    use RefreshDatabase;
    use WorkforceWorld;

    /** @var array<string, mixed>|null */
    private ?array $terms = null;

    /** What cannot be worked without something nobody connected here, each with what it says of itself. */
    private const NEEDS_SOMETHING = ['it_needs_a_model', 'something_is_missing', 'its_piece_is_not_there', 'level_too_low', 'needs_approval'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-07-06 08:00:00');
        $this->openTheOffices([P::WORKFORCE_STAFF, P::WORKFORCE_REVIEW, P::WORKFORCE_TRAIN]);
        app(SkillRegister::class)->review(array_map(static fn (Skill $one): int => $one->definition()->version, app(SkillCatalogue::class)->all()), 'Invented', $this->owner);
    }

    #[Test]
    public function every_exercise_can_be_passed_and_every_role_can_begin_with_some_of_its_skills(): void
    {
        $all = array_merge(...array_values(Exercises::bySkill()));
        $came = $this->worked($all, array_keys(array_filter(Exercises::bySkill())));
        $this->assertSame([], array_filter($came, static fn (string $said, string $key): bool => $said !== 'right' && ! in_array($said, array_map(static fn (string $why): string => 'not_run '.$why, self::NEEDS_SOMETHING), true), ARRAY_FILTER_USE_BOTH));

        foreach (['review_work.1', 'model_benchmark.1', 'own_figures_check.1', 'cash_forecast.1'] as $key) {
            $this->assertSame('right', $came[$key], $key);
        }

        $skills = app(SkillCatalogue::class);

        foreach (TemplateCatalogue::all() as $role) {
            // The protections are tried with a skill that only reads and asks for a right. A role without one never begins.
            $samples = array_filter($role->skills, static function (string $key) use ($skills, $came): bool {
                $its = $skills->get($key)?->definition();

                return $its !== null && $its->cost === 'none' && $its->effect === 'none' && $its->permissions !== [] && ($came[$key.'.1'] ?? null) === 'right';
            });
            $this->assertNotSame([], $samples, $role->key);
        }
    }

    #[Test]
    public function what_is_right_in_the_money_does_not_hang_on_the_day_of_the_month(): void
    {
        $skills = [...array_unique(array_map(static fn (Exercise $one): string => (string) $one->skill, array_filter(array_merge(...array_values(Exercises::bySkill())), static fn (Exercise $one): bool => $one->kind === ExerciseKind::Arithmetic))), 'own_figures_check', 'business_signals'];
        $these = array_merge(...array_map(Exercises::of(...), $skills));
        $this->assertGreaterThan(12, count($these));

        // The first, the middle and the last day of a month of 31 days, and the end of the shortest.
        foreach (['2026-08-01', '2026-08-15', '2026-08-31', '2027-02-28'] as $day) {
            $this->travelTo($day.' 08:00:00');
            $this->assertSame([], array_filter($this->worked($these, $skills), static fn (string $said): bool => $said !== 'right' && ! str_starts_with($said, 'not_run')), $day);
        }
    }

    #[Test]
    public function a_reviewer_and_whoever_compares_models_pass_what_they_are_there_for(): void
    {
        foreach (['chief_auditor' => 'review_work', 'model_manager' => 'model_benchmark', 'ai_cost_monitor' => 'model_benchmark'] as $role => $skill) {
            $version = $this->draft($role);
            $came = app(Trials::class)->run($version, [], $this->owner);
            $this->assertContains($skill, $came->covers, $role);
            $this->assertSame([], array_diff(array_intersect(['review_work', 'model_benchmark'], array_column($version->terms['skills'], 'key')), $came->covers), $role);
        }
    }

    #[Test]
    public function what_the_owner_approves_for_a_real_country_makes_no_answer_wrong(): void
    {
        $kuwait = Jurisdiction::query()->firstOrCreate(['code' => 'KW'], ['country_code' => 'KW', 'level' => 'country', 'name' => 'Kuwait', 'name_ar' => 'الكويت']);
        $this->approvedRule($kuwait, RuleOutcome::RATE, ['rate' => '0', 'unit' => 'percent', 'tax' => 'vat']);
        $law = array_values(array_filter(array_merge(...array_values(Exercises::bySkill())), static fn (Exercise $one): bool => $one->kind === ExerciseKind::Law));
        $this->assertGreaterThan(5, count($law));

        $came = $this->worked($law, array_unique(array_map(static fn (Exercise $one): string => (string) $one->skill, $law)));
        $this->assertSame('right', $came['new_country_rules.1']);
        $this->assertSame([], array_filter($came, static fn (string $said): bool => $said !== 'right' && ! str_starts_with($said, 'not_run')));
    }

    /**
     * @param  list<Exercise>  $these
     * @param  list<string>  $skills
     * @return array<string, string> how each ended, and why where it was not right
     */
    private function worked(array $these, array $skills): array
    {
        $versions = array_map(static fn (string $key): array => ['key' => $key, 'version' => app(SkillCatalogue::class)->get($key)?->definition()->version], array_values($skills));
        $terms = ['skills' => $versions, 'permissions' => P::all()] + $this->terms();
        $told = static fn (Answer $one): string => trim($one->state.' '.($one->state === Answer::RIGHT ? '' : $one->why.($one->state === Answer::WRONG ? ' '.json_encode(array_values(array_filter($one->points, static fn (array $its): bool => ! $its['right']))) : '')));

        return app(PlaceOfPractice::class)->with($terms, false, static function (Practice $at, TakenBack $back) use ($these, $told): array {
            $came = [];

            foreach (app(Examiner::class)->examine($these, $at, $back) as $one) {
                $came[$one->exercise->key] = $told($one);
            }

            return $came;
        });
    }

    /** @return array<string, mixed> terms as the desk writes them */
    private function terms(): array
    {
        return $this->terms ??= $this->draft('financial_analyst')->terms;
    }

    private function draft(string $role): WorkforceDeploymentVersion
    {
        $this->asks('POST', 'departments', ['keys' => [TemplateCatalogue::all()[$role]->department]])->assertSuccessful();
        $made = $this->asks('POST', 'employees', ['role' => $role, 'place' => ['reviewer_user_id' => $this->insider->id, 'manager_user_id' => $this->owner->id]])->assertCreated()->json('data');
        $this->asks('POST', "deployments/{$made['id']}/moves", ['to' => 'testing', 'lock_version' => $made['lock_version']])->assertOk();

        return $this->pastTheDoors(static fn (): WorkforceDeploymentVersion => WorkforceDeploymentVersion::query()->findOrFail($made['open_version']['id']));
    }

    /** @param  array<string, mixed>  $with */
    private function asks(string $how, string $where, array $with = []): TestResponse
    {
        return $this->callAs($this->owner, $how, "/api/v1/workforce/offices/{$this->oursOffice->id}/{$where}", $with);
    }
}
