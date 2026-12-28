<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Staff;

/**
 * The roles an employee can begin from: ten executives, the roles of nine departments and the assistant of one
 * person. The same for every office, by version, and written in `resources/workforce/roles`, a file for each
 * department.
 *
 * A role there is `title`, `about`, `name` and `look` to begin with, `duties` and `goals` in both languages with the
 * measure of each goal, the `specialist` and perhaps the `officer` it works through, `skills`, `permissions`, `level`,
 * `learned` with the skills each later version of it brought,
 * `needs`, `fits`, `rhythm` and `risk`. `her` is the Arabic title that agrees with the name of a woman.
 */
final class TemplateCatalogue
{
    /** Every department there can be from the start, in the order of an organisation. @var array<string, array{en: string, ar: string}> */
    public const DEPARTMENTS = [
        'direction' => ['en' => 'Executive office', 'ar' => 'المكتب التنفيذي'],
        'finance' => ['en' => 'Finance', 'ar' => 'المالية'],
        'strategy' => ['en' => 'Strategy', 'ar' => 'الاستراتيجية'],
        'law' => ['en' => 'Legal and compliance', 'ar' => 'الشؤون القانونية والامتثال'],
        'operations' => ['en' => 'Operations', 'ar' => 'العمليات'],
        'commerce' => ['en' => 'Commercial', 'ar' => 'التجارة'],
        'marketing' => ['en' => 'Marketing', 'ar' => 'التسويق'],
        'products' => ['en' => 'Products and procurement', 'ar' => 'المنتجات والمشتريات'],
        'data' => ['en' => 'Data and AI', 'ar' => 'البيانات والذكاء الاصطناعي'],
        'audit' => ['en' => 'Audit', 'ar' => 'التدقيق'],
    ];

    /** @var array<string, Template>|null */
    private static ?array $all = null;

    /** @var array<string, mixed>|null */
    private static ?array $cast = null;

    /** @return array<string, Template> by key */
    public static function all(): array
    {
        if (self::$all !== null) {
            return self::$all;
        }

        $all = [];

        foreach (array_keys(self::DEPARTMENTS) as $department) {
            foreach (require resource_path("workforce/roles/{$department}.php") as $key => $role) {
                $all[$key] = self::read($key, $department, $role);
            }
        }

        return self::$all = $all;
    }

    public static function get(?string $key): ?Template
    {
        return self::all()[$key ?? ''] ?? null;
    }

    /** @return list<Template> */
    public static function ofDepartment(string $department): array
    {
        return array_values(array_filter(self::all(), static fn (Template $one): bool => $one->department === $department));
    }

    /**
     * The departments with a role for a company that does these things. Where nobody has said what it does, all of
     * them: none is left out on a guess.
     *
     * @param  list<string>  $activities
     * @return list<string>
     */
    public static function departmentsFor(array $activities): array
    {
        return array_values(array_filter(array_keys(self::DEPARTMENTS), static fn (string $department): bool => array_any(
            self::ofDepartment($department), static fn (Template $one): bool => ! $one->executive && ! $one->forOnePerson && $one->fitsA($activities) !== false,
        ) || $department === 'direction'));
    }

    /** Whether somebody can look like this: the three keys of `resources/office/cast.json`. */
    public static function isALook(mixed $look): bool
    {
        $cast = self::$cast ??= json_decode((string) file_get_contents(resource_path('office/cast.json')), true, flags: JSON_THROW_ON_ERROR);

        return is_array($look) && array_diff(array_keys($look), ['cast', 'cloth', 'accent']) === []
            && is_string($look['cast'] ?? null) && isset($cast['cast'][$look['cast']])
            && in_array($look['cloth'] ?? null, $cast['cloths'], true) && in_array($look['accent'] ?? null, $cast['accents'], true);
    }

    /** What a figure of the cast usually wears. @return array{cast: string, cloth: string, accent: string} */
    private static function usual(string $figure): array
    {
        self::isALook([]);

        return ['cast' => $figure, 'cloth' => self::$cast['cast'][$figure]['usual'][0], 'accent' => self::$cast['cast'][$figure]['usual'][1]];
    }

    /** @param  array<string, mixed>  $role */
    private static function read(string $key, string $department, array $role): Template
    {
        $both = static fn (array $said): array => ['en' => $said[0], 'ar' => $said[1]];

        return new Template(
            key: $key,
            version: $role['version'] ?? 1,
            department: $department,
            executive: $role['executive'] ?? false,
            forOnePerson: $role['for_one_person'] ?? false,
            title: $both($role['title']),
            about: $both($role['about']),
            name: $both($role['name']) + ['title_ar' => $role['her'] ?? $role['title'][1]],
            duties: array_map($both, $role['duties']),
            goals: array_map(static fn (array $goal): array => $both($goal) + ['measure' => $goal[2]], $role['goals']),
            specialist: $role['specialist'],
            officer: $role['officer'] ?? null,
            skills: $role['skills'],
            permissions: $role['permissions'],
            level: $role['level'],
            fits: $role['fits'] ?? [],
            needs: $role['needs'],
            rhythm: $role['rhythm'],
            risk: $role['risk'],
            look: self::usual($role['look']),
            learned: $role['learned'] ?? [],
        );
    }
}
