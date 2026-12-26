<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Staff;

use App\Domain\Access\Permissions as P;
use App\Domain\Ai\Agents\AgentRegistry;
use App\Domain\Business\Profiles\ActivityRegistry;
use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Domain\Workforce\Skills\Ways\ReadsFigures;
use App\Domain\Workforce\Staff\EmployeeDraft;
use App\Domain\Workforce\Staff\RightsOfEmployees;
use App\Domain\Workforce\Staff\StaffDesk;
use App\Domain\Workforce\Staff\TemplateCatalogue;
use App\Domain\Workforce\Staff\Terms;
use App\Domain\Workforce\Staff\TermsCheck;
use App\Domain\Workforce\Work\Methods;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceDeploymentVersion;
use App\Models\WorkforceEmployee;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\WorkforceWorld;
use Tests\TestCase;

/** The roles that come with the product: all that were ordered, in both languages, over what exists. */
final class TemplateCatalogueTest extends TestCase
{
    use RefreshDatabase;
    use WorkforceWorld;

    /** Taken from the specification by hand, §4.1, §4.2 and A1, in its order. */
    private const ORDERED = [
        'direction' => ['chief_of_staff'],
        'finance' => ['cfo', 'financial_analyst', 'expense_controller', 'cash_flow_analyst', 'receivables_analyst', 'profitability_analyst', 'reporting_accountant'],
        'strategy' => ['cso', 'market_researcher', 'competitor_analyst', 'opportunity_scout', 'strategic_planner', 'investment_analyst'],
        'law' => ['clco', 'legal_analyst', 'tax_monitor', 'license_monitor', 'contract_reviewer', 'compliance_monitor', 'product_regulation_reviewer'],
        'operations' => ['coo', 'operations_analyst', 'inventory_monitor', 'demand_analyst', 'supply_monitor'],
        'commerce' => ['cco', 'sales_analyst', 'customer_analyst', 'retention_analyst', 'subscription_analyst'],
        'marketing' => ['cmo', 'social_media_observer', 'brand_analyst', 'reputation_monitor', 'website_observer', 'content_advisor'],
        'products' => ['cpo', 'product_analyst', 'pricing_analyst', 'supplier_monitor', 'purchase_planner'],
        'data' => ['cdo', 'odoo_monitor', 'data_quality_monitor', 'model_manager', 'ai_cost_monitor'],
        'audit' => ['chief_auditor', 'financial_reviewer', 'report_reviewer', 'risk_reviewer', 'ai_reviewer'],
    ];

    #[Test]
    public function every_role_that_was_ordered_is_there_in_its_department_and_ten_of_them_are_executives(): void
    {
        foreach (self::ORDERED as $department => $roles) {
            foreach ($roles as $role) {
                $this->assertSame($department, TemplateCatalogue::get($role)?->department, $role);
            }
        }

        $executives = array_keys(array_filter(TemplateCatalogue::all(), static fn ($one): bool => $one->executive));
        $this->assertEqualsCanonicalizing(['chief_of_staff', 'cfo', 'cso', 'clco', 'coo', 'cco', 'cmo', 'cpo', 'cdo', 'chief_auditor'], $executives);
        $this->assertSame(['legal' => 'clco', 'strategy' => 'cso'], [
            'legal' => collect(TemplateCatalogue::all())->where('officer', 'legal')->sole()->key, 'strategy' => collect(TemplateCatalogue::all())->where('officer', 'strategy')->sole()->key,
        ]);
    }

    #[Test]
    public function every_role_speaks_both_languages_and_stands_on_what_exists(): void
    {
        $this->openTheOffices([P::WORKFORCE_STAFF]);
        $this->skillsAreThere();
        $check = app(TermsCheck::class);

        foreach (TemplateCatalogue::all() as $key => $role) {
            foreach ([$role->title, $role->about, ...$role->duties, ...$role->goals, ['en' => $role->name['en'], 'ar' => $role->name['title_ar']]] as $said) {
                $this->assertMatchesRegularExpression('/[A-Za-z]/', $said['en'], $key);
                $this->assertMatchesRegularExpression('/\p{Arabic}/u', $said['ar'], $key);
                $this->assertDoesNotMatchRegularExpression('/\p{Arabic}/u', $said['en'], $key);
            }

            foreach ([...array_map(static fn (string $one): string => 'needs.'.$one, $role->needs), ...array_map(static fn (string $one): string => 'measures.'.$one, $role->measures())] as $word) {
                $this->assertTrue(trans()->hasForLocale('workforce_staff.'.$word, 'ar') && trans()->hasForLocale('workforce_staff.'.$word, 'en'), $key.' '.$word);
            }

            $this->assertTrue(AgentRegistry::has($role->specialist), $key);
            $this->assertSame([], array_diff($role->fits, ActivityRegistry::keys()), $key);
            $this->assertTrue(TemplateCatalogue::isALook($role->look), $key);
            $this->assertGreaterThanOrEqual(3, count($role->duties), $key);
            // What a person writes and what comes with the product pass the same check.
            $this->assertSame([], $this->inOffice($this->oursOffice, $this->insider, fn (): array => $check->over($role->terms(), [], $this->oursOffice)[1]), $key);
        }

        $this->assertCount(count(TemplateCatalogue::all()), array_unique(array_map(static fn ($one): string => $one->name['ar'], TemplateCatalogue::all())));
    }

    /**
     * A role is of use only with skills that exist, and a skill only where the role asks for every right it takes. What
     * a person alone may hold is not among them: the skill then runs for a person.
     */
    #[Test]
    public function every_skill_a_role_names_is_in_the_library_with_the_rights_it_takes_and_none_is_held_by_nobody(): void
    {
        $library = app(SkillCatalogue::class)->all();
        $held = [];

        foreach (TemplateCatalogue::all() as $key => $role) {
            $this->assertNotSame([], $role->skills, $key);

            foreach ($role->skills as $skill) {
                $this->assertArrayHasKey($skill, $library, $key.' names '.$skill);
                $takes = array_intersect($library[$skill]->definition()->permissions, RightsOfEmployees::MAY_HOLD);
                $this->assertSame([], array_values(array_diff($takes, $role->permissions)), $key.' cannot use '.$skill);
                // The figures of a company are read with this right beside their own. Without it the skill answers nothing.
                $readsFigures = array_any($library[$skill]->ways, static fn (object $way): bool => $way instanceof ReadsFigures);
                $readsFigures && $this->assertContains(P::STRATEGY_VIEW_FINANCE, $role->permissions, $key.' reads no figure with '.$skill);
                $held[$skill] = true;
            }

            $this->assertNotSame([], Methods::doneWith($role->skills, $key), $key.' has no method');
        }

        $this->assertSame([], array_keys(array_diff_key($library, $held)));
    }

    #[Test]
    public function every_role_can_be_drafted_in_every_kind_of_company_and_none_of_them_is_at_work_by_that(): void
    {
        $this->openTheOffices([P::WORKFORCE_STAFF]);

        foreach ([$this->oursOffice, $this->ownBooksOffice, $this->plannedOffice, $this->groupOffice] as $office) {
            $this->inOffice($office, $this->insider, function () use ($office): void {
                foreach (TemplateCatalogue::all() as $key => $role) {
                    $kind = $role->forOnePerson ? WorkforceEmployee::PERSONAL : ($office->isOfAGroup() ? WorkforceEmployee::GROUP : WorkforceEmployee::DEDICATED);
                    [$one, $problems] = app(StaffDesk::class)->draft($office, new EmployeeDraft($key, $kind, forUser: $role->forOnePerson ? (int) $this->insider->id : null), $this->insider);

                    $this->assertSame([], $problems, $key);
                    $this->assertSame(WorkforceDeployment::DRAFT, $one->state);
                    // Its duties and skills are all there. What it still lacks is its place, which a person has to say.
                    $this->assertEqualsCanonicalizing($role->forOnePerson ? ['name_a_reviewer'] : ['name_a_department', 'name_a_reviewer'], app(StaffDesk::class)->missing($one->versions()->sole()), $key);
                }
            });
        }

        $this->assertSame(0, $this->pastTheDoors(static fn (): int => WorkforceDeployment::query()->where('state', '<>', 'draft')->count() + WorkforceDeploymentVersion::query()->where('state', '<>', 'draft')->count()));
    }

    #[Test]
    public function a_role_that_is_for_a_trade_does_not_fit_a_company_of_services_and_nothing_is_guessed(): void
    {
        $stock = TemplateCatalogue::get('inventory_monitor');

        $this->assertTrue($stock->fitsA(['trading', 'services']));
        $this->assertFalse($stock->fitsA(['services']));
        $this->assertNull($stock->fitsA([]));
        $this->assertTrue(TemplateCatalogue::get('cfo')->fitsA([]));
        $this->assertSame(array_keys(TemplateCatalogue::DEPARTMENTS), TemplateCatalogue::departmentsFor([]));
    }

    #[Test]
    public function the_first_terms_of_a_role_cost_nothing_and_leave_sensitive_work_to_a_person(): void
    {
        foreach (TemplateCatalogue::all() as $key => $role) {
            $terms = Terms::read($role->terms());

            $this->assertSame(['run' => null, 'day' => null, 'month' => null, 'currency' => null], $terms->budget, $key);
            $this->assertContains($terms->review['sensitive'], ['person', 'qualified'], $key);
            $this->assertSame($role->level >= 3, $terms->mayBegin !== [], $key);
        }
    }
}
