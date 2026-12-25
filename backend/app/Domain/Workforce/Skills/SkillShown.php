<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Skills;

use App\Domain\Business\Profiles\ActivityRegistry;
use App\Domain\Workforce\Contracts\Skill;
use App\Domain\Workforce\Staff\TemplateCatalogue;

/** A skill as an address shows it: a line of the list, and everything about it. */
final readonly class SkillShown
{
    /** What a department of the library is called among those of an office, where the two are called differently. */
    private const DEPARTMENT_OF = ['legal' => 'law', 'commercial' => 'commerce'];

    /** A period is asked for in one of two ways, and is one thing to whoever asks. */
    private const PERIOD = ['range', 'from', 'to'];

    public function __construct(private SkillLibrary $library) {}

    /** @return array<string, mixed> */
    public function line(Skill $skill): array
    {
        $is = $skill->definition();

        return [
            'key' => $is->key, 'version' => $is->version, 'name' => $is->names['en'], 'name_ar' => $is->names['ar'], 'purpose' => $is->purpose['en'], 'purpose_ar' => $is->purpose['ar'],
            'shelf' => $this->library->shelfOf($is->key), 'departments' => $is->domains, 'fits' => $is->fits, 'effect' => $is->effect, 'review' => $is->review, 'cost' => $is->cost, 'reach' => $is->reach, 'data' => $is->data,
            'needs_a_review' => SkillRegister::needsAReview($skill),
        ];
    }

    /** @return array<string, mixed> */
    public function whole(Skill $skill): array
    {
        $is = $skill->definition();

        return $this->line($skill) + [
            'act' => $skill instanceof Ability ? $skill->act : null, 'takes' => self::takes($is), 'gives' => ['figures' => self::gives($is, 'figures'), 'tables' => self::gives($is, 'tables')],
            'works_for' => self::departments($is->domains), 'suits' => self::activities($is->fits),
            'input' => $is->input, 'output' => $is->output, 'tests' => $is->tests,
            'rights' => array_map(SkillStandings::right(...), $is->permissions),
            'more_with' => array_map(SkillStandings::right(...), $skill instanceof Ability ? array_values(array_diff($skill->opens, $is->permissions)) : []),
            'needs' => array_map(static fn (string $one): array => ['key' => $one, 'said' => Told::missing($one)], $is->needs),
            'instead' => $this->named($skill instanceof Ability ? $skill->instead : []),
        ];
    }

    /**
     * @param  list<string>  $keys
     * @return list<array{key: string, name: string, name_ar: string}>
     */
    public function named(array $keys): array
    {
        return array_values(array_map(fn (string $key): array => ['key' => $key, 'name' => $this->library->all()[$key]->definition()->names['en'], 'name_ar' => $this->library->all()[$key]->definition()->names['ar']], $keys));
    }

    /**
     * Departments by name, in the order of an organisation.
     *
     * @param  list<string>  $domains
     * @return list<array{key: string, name: string, name_ar: string}>
     */
    public static function departments(array $domains): array
    {
        $order = array_keys(TemplateCatalogue::DEPARTMENTS);
        $named = array_map(static fn (string $one): array => ['key' => $one] + self::twice(TemplateCatalogue::DEPARTMENTS[self::DEPARTMENT_OF[$one] ?? $one]), array_values(array_unique($domains)));
        usort($named, static fn (array $one, array $other): int => array_search(self::DEPARTMENT_OF[$one['key']] ?? $one['key'], $order, true) <=> array_search(self::DEPARTMENT_OF[$other['key']] ?? $other['key'], $order, true));

        return $named;
    }

    /**
     * What it is asked with, in words. The schema is what holds.
     *
     * @return list<array{key: string, name: string, name_ar: string, required: bool}>
     */
    private static function takes(SkillDefinition $is): array
    {
        $asked = array_keys($is->input['properties'] ?? []);
        $period = array_intersect(['range', 'from'], $asked) !== [];
        $required = $is->input['required'] ?? [];
        $named = [];

        foreach ($asked as $field) {
            $key = $period && in_array($field, self::PERIOD, true) ? 'period' : $field;
            $named[$key] = ['key' => $key] + self::twice(Words::both(Words::has("takes_in.{$is->key}.{$key}") ? "takes_in.{$is->key}.{$key}" : 'takes.'.$key))
                + ['required' => in_array($field, $required, true) || ($named[$key]['required'] ?? false)];
        }

        return array_values($named);
    }

    /** @return list<array{key: string, name: string, name_ar: string}>|null null where it gives what the data has, and names nothing before */
    private static function gives(SkillDefinition $is, string $what): ?array
    {
        $list = $is->output['properties'][$what] ?? ['maxItems' => 0];

        if (($list['maxItems'] ?? null) === 0) {
            return [];
        }

        if (preg_match('/^\^\((.+?)\)\(/', $list['items']['properties']['key']['pattern'] ?? '', $known) !== 1) {
            return null;
        }

        // A figure of the days before stands beside the one it is of, and is no other thing.
        $keys = array_filter(explode('|', stripslashes($known[1])), static fn (string $key): bool => ! str_contains($key, '.'));

        return array_values(array_map(static fn (string $key): array => ['key' => $key] + self::twice(Words::called($key)), $keys));
    }

    /**
     * @param  list<string>  $keys
     * @return list<array{key: string, name: string, name_ar: string}>
     */
    private static function activities(array $keys): array
    {
        return array_values(array_filter(array_map(static function (string $key): ?array {
            $one = app(ActivityRegistry::class)->get($key);

            return $one === null ? null : ['key' => $key, 'name' => $one->label, 'name_ar' => $one->labelAr];
        }, $keys)));
    }

    /**
     * @param  array{en: string, ar: string}  $said
     * @return array{name: string, name_ar: string}
     */
    private static function twice(array $said): array
    {
        return ['name' => $said['en'], 'name_ar' => $said['ar']];
    }
}
