<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Staff;

/**
 * One role of the catalogue, as it comes with the product: what an employee of that role is for and what it begins
 * with. It is no employee, no proof that its data is there, and gives no right.
 */
final readonly class Template
{
    /**
     * @param  array{en: string, ar: string}  $title  what the role is called
     * @param  array{en: string, ar: string}  $about
     * @param  array{en: string, ar: string, title_ar: string}  $name  a name to begin with, and the title that agrees with it
     * @param  list<array{en: string, ar: string}>  $duties
     * @param  list<array{en: string, ar: string, measure: string}>  $goals
     * @param  string  $specialist  key of the specialist of the assistant it works through, one that exists
     * @param  string|null  $officer  `legal` or `strategy`: it is the officer of that center and no second one
     * @param  list<string>  $skills
     * @param  list<string>  $permissions  the most it asks for; whoever it works for may hold less
     * @param  list<string>  $fits  activities of a company it is for; none named fits every company
     * @param  list<string>  $needs  data it can do little without, as keys of `workforce_staff.needs`
     * @param  array{cast: string, cloth: string, accent: string}  $look
     * @param  array<int, list<string>>  $learned  skills by the version that brought them; the others are there from the first
     */
    public function __construct(
        public string $key,
        public int $version,
        public string $department,
        public bool $executive,
        public bool $forOnePerson,
        public array $title,
        public array $about,
        public array $name,
        public array $duties,
        public array $goals,
        public string $specialist,
        public ?string $officer,
        public array $skills,
        public array $permissions,
        public int $level,
        public array $fits,
        public array $needs,
        public string $rhythm,
        public string $risk,
        public array $look,
        public array $learned = [],
    ) {}

    /** @return list<string> what came to it after this version of it */
    public function learnedSince(int $version): array
    {
        return array_merge(...array_values(array_filter($this->learned, static fn (int $one): bool => $one > $version, ARRAY_FILTER_USE_KEY)));
    }

    /**
     * Whether it is for a company that does these things. Null where nobody has said what the company does.
     *
     * @param  list<string>  $activities
     */
    public function fitsA(array $activities): ?bool
    {
        return match (true) {
            $this->fits === [] => true,
            $activities === [] => null,
            default => array_intersect($this->fits, $activities) !== [],
        };
    }

    /** @return list<string> the measures it is judged by, as keys of `workforce_staff.measures` */
    public function measures(): array
    {
        return array_values(array_unique(array_column($this->goals, 'measure')));
    }

    /**
     * The terms its first version begins with. Nothing in it costs money until somebody sets a budget.
     *
     * @return array<string, mixed>
     */
    public function terms(): array
    {
        return [
            'duties' => $this->duties,
            'goals' => array_map(static fn (array $goal): array => $goal + ['target' => null], $this->goals),
            'skills' => array_map(static fn (string $key): array => ['key' => $key, 'version' => null], $this->skills),
            'permissions' => $this->permissions,
            'level' => $this->level,
            'may_begin' => $this->level >= Terms::BEGINS_FROM ? ['open_task', 'notify'] : [],
            'schedules' => $this->level > 1 && in_array($this->rhythm, Terms::RHYTHMS, true)
                ? [['key' => 'usual', 'every' => $this->rhythm, 'at' => '08:00', 'on' => $this->rhythm === 'workday' ? null : 1, 'skill' => $this->skills[0]]] : [],
            'results' => [['kind' => 'report', 'to' => 'asker']],
            'review' => $this->risk === 'sensitive'
                ? ['routine' => 'reviewer', 'moderate' => 'person', 'sensitive' => 'qualified']
                : ['routine' => 'checks', 'moderate' => 'reviewer', 'sensitive' => 'person'],
            'training' => ['curriculum' => $this->key, 'required' => []],
            'activities' => [],
        ];
    }
}
