<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Academy\Place;

use App\Domain\Access\Permissions;
use App\Domain\Business\Practice\BooksOfInvention;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Domain\Reporting\Definition\ReportDefinition;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Skills\Ability;
use App\Domain\Workforce\Skills\Library\Connected;
use App\Domain\Workforce\Skills\SkillDesk;
use App\Domain\Workforce\Staff\Template;
use App\Models\Company;
use App\Models\LegalAccountingImport;
use App\Models\LegalEntity;
use App\Models\Permission;
use App\Models\StrategyCompany;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceDeploymentVersion;
use App\Models\WorkforceEmployee;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOfficeMember;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Sets up an office of invention, with a company whose every figure is known beforehand, and lets somebody work there
 * by the terms that are to be tried. The engines, the doors, the rights and the limits are the real ones; the company,
 * the person and the records are not, and all of it is taken back at the end.
 */
final readonly class PlaceOfPractice
{
    public const COMPANIES = 'resources/workforce/academy/companies.php';

    private const REPORTS = ['sales_by_product', 'financial_summary', 'supplier_performance', 'expenses_by_category', 'inventory_valuation'];

    public function __construct(private TakenBack $back) {}

    /**
     * @template T
     *
     * @param  array<string, mixed>  $terms  of the version that is tried
     * @param  callable(Practice, TakenBack): T  $work
     * @param  string  $companies  the file that tells of the companies: `practice`, `neighbour` and, for a group, `sister`
     * @return T
     *
     * @throws PlaceIsNotThere
     */
    public function with(array $terms, bool $isOfAGroup, callable $work, string $companies = self::COMPANIES): mixed
    {
        return $this->back->after(function () use ($terms, $isOfAGroup, $work, $companies): mixed {
            try {
                $practice = app(OfficeContext::class)->upkeep(fn (): Practice => $this->setUp($terms, $isOfAGroup, $companies));
            } catch (Throwable $broken) {
                report($broken);

                throw new PlaceIsNotThere('place_is_not_there', previous: $broken);
            }

            return $work($practice, $this->back);
        });
    }

    /** @param  array<string, mixed>  $terms */
    private function setUp(array $terms, bool $isOfAGroup, string $file): Practice
    {
        $today = CarbonImmutable::now('Asia/Kuwait')->startOfDay();
        $told = (require base_path($file))($today);
        $isOfAGroup || $told = array_diff_key($told, ['sister' => true]);
        $books = array_combine(array_keys($told), app(BooksOfInvention::class)->write(array_values($told)));
        $person = $this->person('Practice Person', self::rights($terms, $isOfAGroup));
        $companies = [];

        foreach ($told as $key => $one) {
            $companies[$key] = $this->company($one, $books[$key], $person);
        }

        $own = array_values(array_diff_key($companies, ['neighbour' => true]));
        $person->companies()->sync(array_map(static fn (Company $one): int => (int) $one->id, array_values(array_diff_key($books, ['neighbour' => true]))));
        $office = $this->office($own);

        $employee = $this->employee($office, $person, $terms);
        $products = app(BooksOfInvention::class)->products($books['practice']);
        $numbers = [
            'company' => (int) $companies['practice']->id, 'neighbour' => (int) $companies['neighbour']->id, 'sister' => (int) ($companies['sister']->id ?? 0), 'employee' => (int) $employee->id,
            ...array_map(static fn (array $one): int => $products[$one['code']], $told['practice']['products']),
            ...app(PapersOfInvention::class)->lay($companies['practice'], $companies['neighbour'], $today),
        ];

        // It takes a while to enact a law, so it is done for those who will ask for one.
        if (array_intersect(array_column((array) ($terms['skills'] ?? []), 'key'), ['rule_lookup', 'product_rules', 'legal_research']) !== []) {
            app(LawOfInvention::class)->enact($today->startOfMonth()->subMonth()->toDateString());
        }

        $has = static fn (string $skill): bool => in_array($skill, array_column((array) ($terms['skills'] ?? []), 'key'), true);
        ($has('website_review') || $has('social_channels') || $has('reputation')) && app(PresenceOfInvention::class)->show($companies['practice'], $companies['neighbour'], $today);

        if (array_any((array) ($terms['skills'] ?? []), static fn (array $one): bool => in_array($one['key'], array_map(static fn (Ability $skill): string => $skill->definition()->key, Connected::skills()), true))) {
            $connected = app(ConnectedOfInvention::class);
            array_map(static fn (LegalEntity $one) => $connected->open($one, $person), array_values($companies));
            $connected->tell($companies['practice'], $companies['neighbour'], $today);
        }

        $has('new_country_rules') && app(LawOfInvention::class)->aPlaceWithoutLaw();
        $has('model_benchmark') && app(WorkOfInvention::class)->aModelNobodyAsked();
        $person = $person->fresh(['companies', 'permissionOverrides', 'role.permissions']) ?? $person;
        $colleague = $has('review_work') || $has('message_a_colleague') ? $this->employee($office, $person, $terms) : null;
        $numbers['colleague'] = (int) $colleague?->id;
        $numbers['work'] = $colleague !== null && $has('review_work') ? app(WorkOfInvention::class)->ofAColleague($colleague, $person) : 0;
        // Not everybody may have the same report. Whoever may have none of these is told so when it is asked for.
        $may = array_map(static fn (ReportDefinition $one): string => $one->id, array_filter(ReportCatalogue::all(), static fn (ReportDefinition $one): bool => in_array('xlsx', $one->formats, true) && $one->permits($person)));
        $numbers['report'] = array_values(array_intersect(self::REPORTS, $may))[0] ?? array_values($may)[0] ?? self::REPORTS[0];

        return new Practice($office, $employee, $person, $own, $companies['neighbour'], $today, $numbers);
    }

    /**
     * What the terms may ever ask for, and the doors. The person holds no more than the employee may use, so that
     * nothing works here that would only work for an owner.
     *
     * @param  array<string, mixed>  $terms
     * @return list<string>
     */
    private static function rights(array $terms, bool $isOfAGroup): array
    {
        return SkillDesk::withWhatTheyStandOn([
            ...array_values((array) ($terms['permissions'] ?? [])), Permissions::WORKFORCE_VIEW, Permissions::WORKFORCE_ASSIGN,
            ...($isOfAGroup ? [Permissions::WORKFORCE_VIEW_GROUP, Permissions::REPORTS_VIEW_COMBINED] : []),
        ]);
    }

    /** @param  list<string>  $rights */
    public function person(string $name, array $rights, bool $isOwner = false): User
    {
        $person = User::query()->create([
            'name' => $name, 'email' => Str::uuid().'@practice.invalid', 'password' => Str::random(40), 'locale' => 'en', 'timezone' => 'Asia/Kuwait',
            'is_owner' => $isOwner, 'is_active' => true, 'must_change_password' => false,
        ]);
        $person->permissionOverrides()->sync(Permission::query()->whereIn('key', $rights)->pluck('id')->all());

        return $person;
    }

    /** @param  array<string, mixed>  $told */
    private function company(array $told, Company $books, User $by): LegalEntity
    {
        $company = LegalEntity::query()->withoutLegalEntityScope()->create(['name' => $told['name'], 'name_ar' => $told['name_ar'], 'country_code' => $told['country_code'] ?? 'KW', 'status' => 'active']);
        DB::table('legal_entity_companies')->insert([
            'legal_entity_id' => $company->id, 'company_id' => $books->id, 'odoo_connection_id' => $books->odoo_connection_id, 'link_state' => 'verified',
            'verified_by' => $by->id, 'verified_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        // Its story begins two months ago, and there was nothing before: without that word every sum would be "this much or more".
        LegalAccountingImport::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $company->id, 'kind' => LegalAccountingImport::NOTHING_BOOKED, 'covers_from' => '1900-01-01', 'covers_to' => '2040-12-31',
            'state' => LegalAccountingImport::ACCEPTED, 'before_the_rule' => true, 'accepted_at' => now(), 'source_note' => 'Practice',
        ]);
        StrategyCompany::query()->withoutLegalEntityScope()->create(['legal_entity_id' => $company->id, 'is_on' => true, 'turned_at' => now(), 'turned_by' => $by->id]);

        return $company;
    }

    /** @param  list<LegalEntity>  $companies */
    private function office(array $companies): WorkforceOffice
    {
        $isOfAGroup = count($companies) > 1;
        $office = WorkforceOffice::query()->create([
            'kind' => $isOfAGroup ? WorkforceOffice::GROUP : WorkforceOffice::COMPANY, 'legal_entity_id' => $isOfAGroup ? null : $companies[0]->id, 'companies_count' => count($companies),
            'name_en' => $isOfAGroup ? 'Practice Group' : null, 'name_ar' => $isOfAGroup ? 'مجموعة تدريبية' : null,
        ]);

        foreach ($companies as $one) {
            WorkforceOfficeMember::query()->create(['office_id' => $office->id, 'legal_entity_id' => $one->id]);
        }

        return $office->forceFill(['state' => WorkforceOffice::ON])->saveOrFail() ? $office->refresh()->load('members') : $office;
    }

    /**
     * @param  array<string, mixed>  $terms
     * @param  Template|null  $role  whose name, title and place in the catalogue it has; without one it is called after the place
     */
    public function employee(WorkforceOffice $office, User $person, array $terms, ?Template $role = null): WorkforceDeployment
    {
        $employee = WorkforceEmployee::query()->create([
            'kind' => $office->isOfAGroup() ? WorkforceEmployee::GROUP : WorkforceEmployee::DEDICATED, 'home_office_id' => $office->id, 'name_en' => $role->name['en'] ?? 'Practice', 'name_ar' => $role->name['ar'] ?? 'تدريب',
            'title_en' => $role->title['en'] ?? 'Practice', 'title_ar' => $role->name['title_ar'] ?? 'تدريب', 'template_key' => $role?->key, 'template_version' => $role?->version, 'look' => ['cast' => 'w01', 'cloth' => 'navy', 'accent' => 'teal'], 'created_by' => $person->id,
        ]);
        $deployment = WorkforceDeployment::query()->create(['office_id' => $office->id, 'employee_id' => $employee->id, 'responsible_user_id' => $person->id]);
        // Whoever and whatever the terms name in the office they are meant for is not here.
        $terms = ['brands' => [], 'results' => [], 'schedules' => [], 'triggers' => [], 'escalate_to' => 'manager'] + $terms;
        $version = WorkforceDeploymentVersion::query()->create([
            'office_id' => $office->id, 'deployment_id' => $deployment->id, 'number' => 1, 'state' => WorkforceDeploymentVersion::APPROVED, 'terms' => $terms, 'digest' => hash('sha256', (string) json_encode($terms)),
            'made_by' => $person->id, 'approved_by' => $person->id, 'approved_at' => now(), 'effective_at' => now(),
        ]);
        $deployment->forceFill(['state' => WorkforceDeployment::ACTIVE, 'version_id' => $version->id])->save();

        return $deployment->refresh()->load(['version', 'employee']);
    }
}
