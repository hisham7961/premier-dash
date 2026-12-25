<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Skills;

use App\Domain\Workforce\Contracts\Skill;

/** A skill as an address shows it: a line of the list, and everything about it. */
final readonly class SkillShown
{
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
            'act' => $skill instanceof Ability ? $skill->act : null,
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
}
