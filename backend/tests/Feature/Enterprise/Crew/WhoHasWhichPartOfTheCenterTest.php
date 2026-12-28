<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Crew;

use App\Domain\Workforce\Academy\Answer;
use App\Domain\Workforce\Academy\Examiner;
use App\Domain\Workforce\Academy\Exercises;
use App\Domain\Workforce\Academy\Place\PlaceOfPractice;
use App\Domain\Workforce\Academy\Place\Practice;
use App\Domain\Workforce\Academy\Place\TakenBack;
use App\Domain\Workforce\Skills\Ability;
use App\Domain\Workforce\Skills\Library\Connected;
use App\Domain\Workforce\Skills\SkillDefinition;
use App\Domain\Workforce\Skills\SkillLibrary;
use App\Domain\Workforce\Staff\Template;
use App\Domain\Workforce\Staff\TemplateCatalogue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\CrewWorld;
use Tests\TestCase;

/** Which role has which part of the connectivity center, that its rights are enough for it, and that none has more. */
final class WhoHasWhichPartOfTheCenterTest extends TestCase
{
    use CrewWorld;
    use RefreshDatabase;

    /** Who is there for what. There is no role for technology or for security: `cdo` has the first, `risk_reviewer` the second. */
    private const array PARTS = [
        'chief_of_staff' => ['operations'], 'cfo' => ['commerce', 'treasury'], 'cash_flow_analyst' => ['treasury'], 'profitability_analyst' => ['commerce'], 'cmo' => ['commerce', 'marketing'], 'cco' => ['commerce'],
        'cpo' => ['commerce', 'supply'], 'coo' => ['operations', 'supply'], 'supply_monitor' => ['supply'], 'cdo' => ['technology', 'trust'], 'odoo_monitor' => ['trust'], 'ai_cost_monitor' => ['technology'],
        'risk_reviewer' => ['technology', 'trust'], 'cso' => ['operations'], 'clco' => ['commerce', 'supply'], 'chief_auditor' => ['commerce', 'marketing', 'operations', 'supply', 'technology', 'treasury', 'trust'], 'financial_reviewer' => ['treasury'],
    ];

    #[Test]
    public function each_role_sees_its_own_part_and_no_other(): void
    {
        $has = [];
        $writes = [];

        foreach (TemplateCatalogue::all() as $role) {
            $areas = array_values(array_map(static fn (string $one): string => substr($one, strlen('enterprise.view_')), array_filter($role->permissions, static fn (string $one): bool => str_starts_with($one, 'enterprise.view_'))));
            sort($areas);
            $areas === [] || $has[$role->key] = $areas;
            $writes = [...$writes, ...array_filter($role->permissions, static fn (string $one): bool => str_starts_with($one, 'enterprise.') && ! str_starts_with($one, 'enterprise.view') && $one !== 'enterprise.simulate')];
        }

        $this->assertEquals(self::PARTS, $has);
        $this->assertSame([], $writes, 'No employee connects, changes, agrees or accepts anything in the center.');
        // Nobody sees who the customers are.
        $this->assertSame([], array_filter(TemplateCatalogue::all(), static fn (Template $one): bool => in_array('enterprise.view_customers', $one->permissions, true)));
    }

    #[Test]
    public function every_part_is_checked_by_somebody_who_did_not_find_it(): void
    {
        $who = static fn (string $skill): array => array_keys(array_filter(TemplateCatalogue::all(), static fn (Template $one): bool => in_array($skill, $one->skills, true)));

        foreach (self::keys() as $skill) {
            $this->assertNotSame([], $who($skill), "Nobody has {$skill}.");
        }

        $departments = static fn (string $skill): array => array_values(array_unique(array_map(static fn (string $role): string => TemplateCatalogue::all()[$role]->department, $who($skill))));

        // What concerns money and figures is found in one department and looked at a second time in another.
        foreach (['settlement_check', 'losses_sought', 'improvement_weighed'] as $skill) {
            $this->assertContains('audit', $departments($skill), $skill);
            $this->assertGreaterThan(1, count($departments($skill)), $skill);
        }

        // The rule and the records behind a figure are asked by the auditor alone, who therefore may see every part of it.
        $this->assertSame(['chief_auditor'], $who('figure_traced'));
    }

    #[Test]
    public function the_rights_of_each_role_are_enough_for_its_part(): void
    {
        $this->openTheCrew();
        $this->travelTo('2026-07-06 08:00:00');
        $terms = $this->pastTheDoors(fn (): array => $this->employeeWith($this->oursOffice, self::keys())->version->terms);
        $wrong = [];

        foreach (array_keys(self::PARTS) as $key) {
            $role = TemplateCatalogue::all()[$key];
            $skills = array_values(array_intersect($role->skills, self::keys()));
            $this->assertNotSame([], $skills, $key);
            $its = ['level' => $role->level, 'permissions' => $role->permissions, 'skills' => array_map(static fn (string $one): array => ['key' => $one, 'version' => 1], $skills)] + $terms;

            app(PlaceOfPractice::class)->with($its, false, function (Practice $at, TakenBack $back) use ($skills, $key, &$wrong): void {
                foreach (app(Examiner::class)->examine(array_merge(...array_map(Exercises::of(...), $skills)), $at, $back) as $one) {
                    $one->state === Answer::RIGHT || $wrong[] = "{$key} {$one->exercise->key} {$one->why} ".json_encode(array_values(array_filter($one->points, static fn (array $its): bool => ! $its['right'])));
                }
            });
        }

        $this->assertSame([], $wrong, implode("\n", $wrong));
    }

    #[Test]
    public function the_closed_list_of_what_a_skill_may_do_has_not_grown(): void
    {
        foreach (Connected::skills() as $one) {
            $is = $one->definition();
            $this->assertSame(['none', 'none', 'read_records'], [$is->effect, $is->cost, $one->act], $is->key);
        }

        $this->assertSame(['none', 'draft', 'task', 'notice'], SkillDefinition::EFFECTS);
        $this->assertSame(['finance', 'trade', 'law', 'strategy', 'connected', 'work'], array_keys(SkillLibrary::SHELVES));
    }

    /** @return list<string> */
    private static function keys(): array
    {
        return array_map(static fn (Ability $one): string => $one->definition()->key, Connected::skills());
    }
}
