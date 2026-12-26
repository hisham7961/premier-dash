<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Studio;

use App\Domain\Access\Permissions as P;
use App\Domain\Support\CanonicalJson;
use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Staff\TemplateCatalogue;
use App\Domain\Workforce\Staff\Terms;
use App\Models\User;
use App\Models\WorkforceOffice;

/**
 * Two versions of an employee beside each other, or a version beside nothing: each term that differs, with what came and
 * what went, and whether it is of those that are tested and approved anew. Which they are is said by {@see Terms::between()}.
 */
final readonly class Comparison
{
    private const PARTS = ['limits', 'budget', 'model', 'review', 'training'];

    public function __construct(private TermsInWords $words, private SkillCatalogue $skills) {}

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return array{material: bool, changes: list<array<string, mixed>>}
     */
    public function of(array $before, array $after, WorkforceOffice $office, User $reader): array
    {
        [$before, $after] = [$this->ofToday(Terms::whole($before)), $this->ofToday(Terms::whole($after))];
        $between = Terms::between($before, $after);

        return [
            'material' => $between['material'] !== [],
            'changes' => array_map(fn (string $term): array => ['step' => Steps::ofTerm($term), 'material' => in_array($term, $between['material'], true)]
                + ['what' => TermsInWords::word('terms', $term)] + $this->change($term, $before[$term], $after[$term], $office, $reader), $between['changed']),
        ];
    }

    /** Instructions are read by whoever writes, approves or governs. Everybody else is told that they changed. */
    public static function readsInstructions(WorkforceOffice $office, User $reader): bool
    {
        return array_any([P::WORKFORCE_STAFF, P::WORKFORCE_APPOINT, P::WORKFORCE_GOVERN], static fn (string $one): bool => OfficesInReach::holdsFor($reader, $one, $office));
    }

    /**
     * A draft names no version of a skill until it is handed in, and then takes the one of today: this is what it changes.
     *
     * @param  array<string, mixed>  $terms
     * @return array<string, mixed>
     */
    private function ofToday(array $terms): array
    {
        return ['skills' => array_map(fn (array $one): array => ['key' => $one['key'], 'version' => $one['version'] ?? $this->skills->get($one['key'])?->definition()->version], $terms['skills'])] + $terms;
    }

    /** @return array<string, mixed> */
    private function change(string $term, mixed $before, mixed $after, WorkforceOffice $office, User $reader): array
    {
        if ($term === 'instructions') {
            $reads = self::readsInstructions($office, $reader);

            return ['from' => $reads ? $before : null, 'to' => $reads ? $after : null, 'kept_from_you' => ! $reads];
        }

        if (in_array($term, self::PARTS, true)) {
            return ['parts' => array_values(array_map(fn (string $part): array => $this->part($term, $part, $before[$part], $after[$part]), array_filter(array_keys($after), static fn (string $part): bool => $before[$part] !== $after[$part])))];
        }

        if (is_array($after)) {
            $same = static fn (mixed $one): string => CanonicalJson::encode(['one' => $one]);
            $only = static fn (array $these, array $others): array => array_values(array_filter($these, static fn (mixed $one): bool => ! in_array($same($one), array_map($same, $others), true)));
            [$added, $gone] = [$only($after, $before), $only($before, $after)];
            // The same skill in another version is said with its version, or it would read as added and taken away.
            $both = $term === 'skills' ? array_intersect(array_column($added, 'key'), array_column($gone, 'key')) : [];
            $entry = function (mixed $one) use ($term, $both): array {
                $said = $this->words->entry($term, $one);

                return $term === 'skills' && in_array($one['key'], $both, true) && $one['version'] !== null
                    ? ['name' => __('workforce_studio.skill_version', ['name' => $said['name'], 'n' => $one['version']], 'en'), 'name_ar' => __('workforce_studio.skill_version', ['name' => $said['name_ar'], 'n' => $one['version']], 'ar')] + $said
                    : $said;
            };

            return ['added' => array_map($entry, $added), 'taken_away' => array_map($entry, $gone)];
        }

        $named = static fn (mixed $one): mixed => in_array($term, ['language', 'tone'], true) ? TermsInWords::word($term, $one) : $one;

        return ['from' => $named($before), 'to' => $named($after)];
    }

    /** @return array<string, mixed> */
    private function part(string $term, string $part, mixed $before, mixed $after): array
    {
        $said = static fn (mixed $one): mixed => match (true) {
            $term === 'review' => TermsInWords::word('review', $one),
            $term === 'model' && $part === 'policy' => TermsInWords::word('model', $one),
            // What is taught goes by the role it is taught for.
            $term === 'training' && $part === 'curriculum' && ($role = TemplateCatalogue::get($one)) !== null => ['key' => $one, 'name' => $role->title['en'], 'name_ar' => $role->title['ar']],
            default => $one,
        };
        $name = match ($term) {
            'limits', 'budget' => TermsInWords::word($term, $part),
            'review' => TermsInWords::word('risks', $part),
            default => TermsInWords::word('terms', $term.'_'.$part),
        };

        return ['part' => $name, 'from' => $said($before), 'to' => $said($after)];
    }
}
