<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Skills;

use App\Domain\Access\Permissions as P;
use App\Domain\Workforce\Contracts\Skill;
use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Domain\Workforce\Skills\Ability;
use App\Domain\Workforce\Skills\AnswersASkill;
use App\Domain\Workforce\Skills\SkillCall;
use App\Domain\Workforce\Skills\SkillDefinition;
use App\Domain\Workforce\Skills\SkillLibrary;
use App\Domain\Workforce\Skills\SkillRegister;
use App\Domain\Workforce\Skills\SkillResult;
use App\Domain\Workforce\Skills\Standing;
use App\Domain\Workforce\Talk\NotifiesItsPerson;
use App\Models\AuditLog;
use App\Models\WorkforceOffice;
use App\Models\WorkforceSkill;
use App\Models\WorkforceSkillUse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\SkillWorld;
use Tests\TestCase;

/** Which version of a skill is on, who put it there, and what turns it off by itself. */
final class SkillRegisterTest extends TestCase
{
    use RefreshDatabase;
    use SkillWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheOffices();
    }

    /** A catalogue of one skill that is another one than the one of the library, in the ways given. */
    private function another(string $key, array $with): Skill
    {
        $was = app(SkillLibrary::class)->get($key);
        $skill = new Ability(new SkillDefinition(...[...get_object_vars($was->definition()), ...$with]), $was->act, $was->ways, $was->opens, [], $was->piece);
        $this->app->instance(SkillCatalogue::class, new class($skill) implements SkillCatalogue
        {
            public function __construct(private readonly Skill $skill) {}

            public function all(): array
            {
                return [$this->skill->definition()->key => $this->skill];
            }

            public function get(string $key): ?Skill
            {
                return $this->all()[$key] ?? null;
            }

            public function has(string $key): bool
            {
                return $this->get($key) !== null;
            }
        });

        return $skill;
    }

    private function why(string $key): ?string
    {
        return app(SkillRegister::class)->whyOff(app(SkillCatalogue::class)->get($key));
    }

    #[Test]
    public function what_only_reads_the_own_books_is_on_and_everything_else_waits_for_a_person(): void
    {
        foreach (app(SkillRegister::class)->whyEachIsOff() as $key => $why) {
            $is = app(SkillCatalogue::class)->get($key)->definition();
            $quiet = $is->effect === 'none' && $is->cost === 'none' && $is->reach === 'company' && $is->data !== 'restricted' && $is->review !== 'qualified';
            $this->assertSame($quiet ? null : SkillRegister::WAITS, $why, $key);
        }

        $this->assertSame(SkillRegister::WAITS, $this->why('public_research'));
        $this->assertDatabaseCount('workforce_skills', 0);
    }

    #[Test]
    public function a_review_puts_all_of_them_on_or_none_and_is_on_the_trail(): void
    {
        $register = app(SkillRegister::class);
        $this->assertSame(['another_version:decision_draft', 'skill_not_known:fly'], $register->review(['plan_draft' => 1, 'decision_draft' => 9, 'fly' => 1], 'Invented', $this->owner));
        $this->assertSame(SkillRegister::WAITS, $this->why('plan_draft'));
        $this->assertDatabaseCount('workforce_skills', 0);

        $this->assertSame([], $register->review(['plan_draft' => 1, 'decision_draft' => 1], 'Read by an invented person', $this->owner));
        $this->assertNull($this->why('plan_draft'));
        $row = WorkforceSkill::query()->where('skill_key', 'plan_draft')->sole();
        $this->assertSame([(int) $this->owner->id, 'Read by an invented person', true], [(int) $row->reviewed_by, $row->review_note, $row->is_on]);
        $this->assertSame(2, AuditLog::query()->where('action', 'workforce.skill.reviewed')->count());
    }

    #[Test]
    public function a_new_version_waits_again_and_one_that_changed_under_its_number_is_off(): void
    {
        $this->assertSame([], app(SkillRegister::class)->review(['decision_draft' => 1], 'Invented', $this->owner));
        $this->another('decision_draft', ['version' => 2]);
        $this->assertSame(SkillRegister::WAITS, $this->why('decision_draft'));

        $this->app->forgetInstance(SkillCatalogue::class);
        $this->another('decision_draft', ['needs' => ['books']]);
        $this->app->forgetScopedInstances();
        $this->assertSame(SkillRegister::CHANGED, $this->why('decision_draft'));
    }

    #[Test]
    public function what_was_turned_off_stays_off_whatever_version_comes(): void
    {
        $register = app(SkillRegister::class);
        $register->turnOff(app(SkillCatalogue::class)->get('financial_analysis'), 'Invented', $this->owner);
        $this->assertSame(SkillRegister::IS_OFF, $this->why('financial_analysis'));
        $this->assertSame(0, $register->settle());
        $this->assertSame(SkillRegister::IS_OFF, $this->why('financial_analysis'));

        $this->another('financial_analysis', ['version' => 2]);
        $this->app->forgetScopedInstances();
        app(SkillRegister::class)->settle();
        $this->assertSame(SkillRegister::IS_OFF, $this->why('financial_analysis'));
        $this->assertSame([], app(SkillRegister::class)->review(['financial_analysis' => 2], 'Invented', $this->owner));
        $this->assertNull($this->why('financial_analysis'));
    }

    #[Test]
    public function the_daily_check_turns_off_what_breaks_its_contract_puts_nothing_on_that_waits_and_forgets_old_uses(): void
    {
        $this->artisan('premier:workforce-skills')->assertSuccessful();
        $this->assertDatabaseCount('workforce_skills', count(app(SkillCatalogue::class)->all()));
        $this->assertNull($this->why('financial_analysis'));
        $this->assertSame(SkillRegister::WAITS, $this->why('decision_draft'));

        $this->pastTheDoors(function (): void {
            foreach ([500, 10] as $days) {
                WorkforceSkillUse::query()->forceCreate(['office_id' => $this->oursOffice->id, 'skill_key' => 'financial_analysis', 'version' => 1, 'on_behalf_of' => $this->insider->id, 'state' => 'done', 'took_ms' => 5, 'used_at' => now()->subDays($days)]);
            }
        });
        $this->another('financial_analysis', ['data' => 'secret']);
        $this->app->forgetScopedInstances();
        $this->artisan('premier:workforce-skills')->assertSuccessful();
        $this->assertSame(1, $this->pastTheDoors(static fn (): int => WorkforceSkillUse::query()->count()));
        $this->assertSame(['does_not_know_its_data'], WorkforceSkill::query()->where('skill_key', 'financial_analysis')->sole()->found);
        $this->assertNotNull($this->why('financial_analysis'));
        $this->assertSame(1, AuditLog::query()->where('action', 'workforce.skill.did_not_pass')->count());
        $this->assertContains('found:does_not_know_its_data', app(SkillRegister::class)->review(['financial_analysis' => 1], 'Invented', $this->owner));
    }

    #[Test]
    public function another_part_answers_for_its_own_skill_and_the_desk_asks_all_the_same(): void
    {
        // It stands where the part that has come answers for this skill.
        $this->app->instance(NotifiesItsPerson::class, new class implements AnswersASkill
        {
            public function key(): string
            {
                return 'notify';
            }

            public function standing(WorkforceOffice $office): Standing
            {
                return Standing::ready();
            }

            public function run(SkillCall $call): SkillResult
            {
                return new SkillResult(SkillResult::DONE, words: ['en' => 'Said.', 'ar' => 'قيل.']);
            }
        });
        $input = self::somethingFor('notify');
        $this->letEveryActBeAsked();
        $this->insider = $this->userWith([P::WORKFORCE_VIEW, P::WORKFORCE_USE_AI], [$this->books['ours']->id]);
        $this->letInto($this->insider, $this->ours);
        $this->assertSame(SkillRegister::WAITS, $this->use($this->oursOffice, 'notify', $input)->why);

        app(SkillRegister::class)->review(['notify' => 1], 'Invented', $this->owner);
        $done = $this->use($this->oursOffice, 'notify', $input);
        $this->assertSame([SkillResult::DONE, null, 'Said.'], [$done->state, $done->why, $done->words['en'] ?? null]);
        $this->assertSame('say_first', $this->use($this->oursOffice, 'notify')->why);
    }
}
