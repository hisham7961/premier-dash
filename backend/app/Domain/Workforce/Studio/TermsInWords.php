<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Studio;

use App\Domain\Business\Profiles\ActivityRegistry;
use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Domain\Workforce\Rhythm\TriggerCatalogue;
use App\Domain\Workforce\Skills\SkillStandings;
use App\Models\StrategyBrand;
use App\Models\User;

/** One word of the terms of an employee as somebody reads it, in both languages. */
final readonly class TermsInWords
{
    /** Where the words of a term stand that is one of a closed list. */
    private const GROUPS = [
        'sources' => 'workforce_studio.sources', 'may_begin' => 'workforce_gov.acts', 'language' => 'workforce_studio.languages', 'tone' => 'workforce_studio.tones',
        'model' => 'workforce_studio.models', 'results' => 'workforce_studio.results', 'recipients' => 'workforce_studio.recipients', 'review' => 'workforce_studio.reviews',
        'rhythms' => 'workforce_studio.rhythms', 'limits' => 'workforce_studio.limits', 'budget' => 'workforce_studio.budget', 'risks' => 'workforce_studio.risks', 'terms' => 'workforce_studio.terms',
    ];

    public function __construct(private SkillCatalogue $skills) {}

    /** @return array{key: string, name: string, name_ar: string} */
    public static function word(string $group, string $key): array
    {
        return ['key' => $key, 'name' => (string) __(self::GROUPS[$group].'.'.$key, [], 'en'), 'name_ar' => (string) __(self::GROUPS[$group].'.'.$key, [], 'ar')];
    }

    /**
     * @param  mixed  $one  an entry of the list `$term`
     * @return array{key: int|string, name: string|null, name_ar: string|null}
     */
    public function entry(string $term, mixed $one): array
    {
        $both = static fn (int|string $key, ?string $en, ?string $ar): array => ['key' => $key, 'name' => $en ?? $ar, 'name_ar' => $ar ?? $en];

        return match ($term) {
            'skills' => $both($one['key'], ($names = $this->skills->get($one['key'])?->definition()->names)['en'] ?? null, $names['ar'] ?? null),
            'permissions' => SkillStandings::right($one),
            'sources', 'may_begin' => self::word($term, $one),
            'activities' => $both($one, ActivityRegistry::get($one)?->label, ActivityRegistry::get($one)?->labelAr),
            'brands' => $both($one, ($brand = StrategyBrand::query()->find($one))?->name, $brand?->name_ar),
            'duties', 'goals' => $both((string) ($one['en'] ?? $one['ar']), $one['en'], $one['ar']),
            'schedules' => $both($one['key'], self::when($one, 'en'), self::when($one, 'ar')),
            'results' => $both($one['kind'].':'.$one['to'], self::result($one, 'name'), self::result($one, 'name_ar')),
            'triggers' => $both((string) $one, ($names = TriggerCatalogue::isKnown((string) $one) ? TriggerCatalogue::names((string) $one) : null)['en'] ?? (string) $one, $names['ar'] ?? (string) $one),
            default => $both((string) $one, (string) $one, (string) $one),
        };
    }

    /** @param  array{every: string, at: string, on: int|null}  $one */
    private static function when(array $one, string $language): string
    {
        $on = match ($one['every']) {
            'week' => (string) __('workforce_studio.weekdays.'.$one['on'], [], $language),
            default => (string) $one['on'],
        };

        return (string) __('workforce_studio.when.'.$one['every'], ['at' => $one['at'], 'on' => $on], $language);
    }

    /** @param  array{kind: string, to: string|int}  $one */
    private static function result(array $one, string $name): string
    {
        $to = is_int($one['to']) ? User::query()->withTrashed()->find($one['to'])?->name : self::word('recipients', $one['to'])[$name];

        return self::word('results', $one['kind'])[$name].': '.$to;
    }
}
