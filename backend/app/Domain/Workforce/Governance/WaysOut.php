<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Governance;

use App\Domain\Access\Permissions;
use App\Domain\Workforce\Contracts\Skill;
use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Orders\OrderStanding;
use App\Domain\Workforce\Skills\Ability;
use App\Domain\Workforce\Skills\OfficeNeeds;
use App\Domain\Workforce\Skills\SkillDesk;
use App\Domain\Workforce\Skills\SkillStandings;
use App\Domain\Workforce\Skills\Told;
use App\Domain\Workforce\Staff\Terms;
use App\Domain\Workforce\Who;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;

/**
 * What stands in the way of work by its name, and where it is given: which right and whose, what a skill needs and the
 * office has not, a budget, a model. Looked up when it is asked, so what was given meanwhile is not named any more.
 */
final readonly class WaysOut
{
    /** Where what a skill needs is given. What has no page here has a name all the same. */
    private const GIVES = [
        OfficeNeeds::BOOKS => '/admin/odoo', OfficeNeeds::BOOKS_IN_ODOO => '/admin/odoo', OfficeNeeds::STRATEGY => '/strategy/settings', OfficeNeeds::A_GROUP => '/workforce/settings',
        OfficeNeeds::VOICE => '/admin/ai', 'budget' => self::BUDGETS, 'activity' => '/admin/companies',
    ];

    private const BUDGETS = '/workforce/costs/budgets';

    /** What is told in full by its sentence and only lacks the way: what the page there is called, and its address. */
    private const LEADS = [
        'no_budget' => ['budgets', self::BUDGETS], 'no_budget_covers_it' => ['budgets', self::BUDGETS], 'budget' => ['budgets', self::BUDGETS],
        'the_office_has_no_budget_for_it' => ['budgets', self::BUDGETS], 'office_limit' => ['budgets', self::BUDGETS], 'department_limit' => ['budgets', self::BUDGETS],
        'role_limit' => ['budgets', self::BUDGETS], 'employee_limit' => ['budgets', self::BUDGETS], 'project_limit' => ['budgets', self::BUDGETS],
        'no_model_is_there' => ['models', '/admin/ai'], 'no_model_it_may_use' => ['models', '/admin/ai'], 'provider_does_not_answer' => ['models', '/admin/ai'], 'its_names_may_not_leave' => ['models', '/admin/ai'],
        'strategy_is_off' => ['strategy', '/strategy/settings'], 'no_books_in_odoo' => ['books', '/admin/odoo'], 'research_is_paused' => ['sources', '/strategy/sources'],
        OrderStanding::HELD => ['holds', self::HOLDS], 'held' => ['holds', self::HOLDS], 'money_is_stopped' => ['holds', self::HOLDS],
    ];

    public const HOLDS = '/workforce/emergency';

    /** Reasons that say of a right that it is missing: one of the person behind the work, or one its terms do not name. */
    private const OF_THE_PERSON = ['not_permitted', 'not_yours_to_give'];

    private const OF_THE_TERMS = 'beyond_its_terms';

    public function __construct(private SkillCatalogue $skills, private OfficeNeeds $needs) {}

    /**
     * @param  WorkforceDeployment|null  $who  the employee the work is given to
     * @param  int|null  $person  whoever it is done for
     * @param  list<string>  $skills  what it uses, by key
     * @return list<array{key: string, text: string|null, text_ar: string|null, open: string|null, open_ar: string|null, to: string|null}>
     */
    public function of(?string $reason, WorkforceOffice $office, User $reader, ?WorkforceDeployment $who = null, ?int $person = null, array $skills = []): array
    {
        $key = $reason === null ? null : explode(':', $reason)[0];
        $known = array_values(array_filter(array_map($this->skills->get(...), array_values(array_unique($skills)))));

        return match (true) {
            $key === null => [],
            $key === 'something_is_missing' => array_map(self::need(...), $this->needs->missing(array_values(array_unique(array_merge(...[[], ...array_map(static fn (Skill $one): array => $one->definition()->needs, $known)]))), $office)),
            in_array($key, self::OF_THE_PERSON, true) => $this->rightsOfThePerson($key, $office, $reader, $person, $known),
            $key === self::OF_THE_TERMS => $this->rightsOfTheTerms($office, $reader, $who, $person, $known),
            isset(self::LEADS[$key]) => [self::way($key, null, self::LEADS[$key][0], self::LEADS[$key][1])],
            default => [],
        };
    }

    /** What a skill needs and the office has not. @return array{key: string, text: string|null, text_ar: string|null, open: string|null, open_ar: string|null, to: string|null} */
    public static function need(string $need): array
    {
        $kind = explode(':', $need)[0];
        $to = self::GIVES[$kind] ?? null;

        return self::way($need, Told::missing($need), $to === null ? null : 'there', $to);
    }

    /**
     * @param  list<Skill>  $skills
     * @return list<array<string, string|null>>
     */
    private function rightsOfThePerson(string $reason, WorkforceOffice $office, User $reader, ?int $person, array $skills): array
    {
        $for = $person === null || ! self::mayBeTold($reader, $person, $office) ? null : OfficesInReach::person($person, (int) $office->id);

        if ($for === null) {
            return [];
        }

        // A right within another counts for nothing without that one, so both are told, the wider first.
        $within = Permissions::refinements();
        $lacks = static fn (array $rights): array => array_values(array_filter(array_unique(array_merge(...[[], ...array_map(static fn (string $one): array => array_filter([$within[$one] ?? null, $one]), array_values($rights))])),
            static fn (string $one): bool => ! OfficesInReach::holdsFor($for, $one, $office)));
        $wanted = $reason === 'not_yours_to_give' ? [Permissions::WORKFORCE_ASSIGN]
            : ($skills === [] ? array_filter([Acts::takes('read_records')]) : array_merge(...array_map(SkillDesk::takes(...), $skills)));
        // A skill that begins with the rights it always takes may still find every part of its answer closed.
        $rights = $lacks($wanted) ?: ($reason === 'not_yours_to_give' ? [] : $lacks(array_merge(...[[], ...array_map(static fn (Skill $one): array => $one instanceof Ability ? $one->mayUse() : [], $skills)])));

        return $this->named($rights, (int) $for->id === (int) $reader->id ? 'you_lack' : 'person_lacks', ['en' => (string) $for->name, 'ar' => (string) $for->name], '/admin/users', 'users');
    }

    /**
     * @param  list<Skill>  $skills
     * @return list<array<string, string|null>>
     */
    private function rightsOfTheTerms(WorkforceOffice $office, User $reader, ?WorkforceDeployment $who, ?int $person, array $skills): array
    {
        if ($who?->version === null || $who->employee === null || ! self::mayBeTold($reader, $person, $office)) {
            return [];
        }

        $rights = array_values(array_diff(array_unique(array_merge(...[[], ...array_map(SkillDesk::takes(...), $skills)])), Terms::read($who->version->terms)->permissions));

        return $this->named($rights, 'terms_lack', ['en' => (string) $who->employee->name_en, 'ar' => (string) $who->employee->name_ar], Who::pageOfEmployee($who), 'terms');
    }

    /** Whoever governs or appoints here, and the person themselves. Anybody else reads that a right is missing and no more. */
    public static function mayBeTold(User $reader, ?int $person, WorkforceOffice $office): bool
    {
        return $person === (int) $reader->id || OfficesInReach::holdsFor($reader, Permissions::WORKFORCE_GOVERN, $office) || OfficesInReach::holdsFor($reader, Permissions::WORKFORCE_APPOINT, $office);
    }

    /**
     * @param  list<string>  $rights
     * @param  array{en: string, ar: string}  $whose
     * @return list<array<string, string|null>>
     */
    private function named(array $rights, string $as, array $whose, string $to, string $open): array
    {
        return array_map(static function (string $right) use ($as, $whose, $to, $open): array {
            $is = SkillStandings::right($right);

            return self::way('right:'.$right, [
                'en' => (string) __('workforce_work.ways.'.$as, ['who' => $whose['en'], 'right' => $is['name']], 'en'), 'ar' => (string) __('workforce_work.ways.'.$as, ['who' => $whose['ar'], 'right' => $is['name_ar']], 'ar'),
            ], $open, $to);
        }, $rights);
    }

    /**
     * @param  array{en: string, ar: string}|null  $says
     * @return array{key: string, text: string|null, text_ar: string|null, open: string|null, open_ar: string|null, to: string|null}
     */
    private static function way(string $key, ?array $says, ?string $open, ?string $to): array
    {
        $said = static fn (string $locale): ?string => $open === null ? null : (string) __('workforce_work.ways.open.'.$open, [], $locale);

        return ['key' => $key, 'text' => $says['en'] ?? null, 'text_ar' => $says['ar'] ?? null, 'open' => $said('en'), 'open_ar' => $said('ar'), 'to' => $to];
    }
}
