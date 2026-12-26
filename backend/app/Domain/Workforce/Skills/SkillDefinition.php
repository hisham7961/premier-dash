<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Skills;

use App\Domain\Access\Permissions;
use InvalidArgumentException;

/**
 * What a skill is, before anybody uses it: what it takes in, what it gives back, which permissions the data behind
 * it cost, how far it reaches, what it leaves behind and who has to look at the result. The same in every office.
 */
final readonly class SkillDefinition
{
    /** @var list<string> */
    public const REACHES = ['company', 'group', 'public'];

    /** What it leaves behind inside the platform. Nothing leaves the house by any of them. @var list<string> */
    public const EFFECTS = ['none', 'draft', 'task', 'notice'];

    /** @var list<string> */
    public const REVIEWS = ['none', 'checks', 'person', 'qualified'];

    /** @var list<string> */
    public const COSTS = ['none', 'model', 'research'];

    /**
     * @param  array{en: string, ar: string}  $names
     * @param  array{en: string, ar: string}  $purpose
     * @param  list<string>  $domains  departments it is for, by key
     * @param  list<string>  $fits  activity profiles; none named fits all
     * @param  array<string, mixed>  $input  JSON schema
     * @param  array<string, mixed>  $output  JSON schema
     * @param  list<string>  $permissions  each of them is asked for at every call
     * @param  string  $data  class of the data it reads, in the words of `Ai\Privacy`
     * @param  list<string>  $needs  what has to be there before it is ready, by key
     * @param  list<string>  $tests  exercises an employee passes before it holds the skill, by key
     */
    public function __construct(
        public string $key,
        public int $version,
        public array $names,
        public array $purpose,
        public array $domains,
        public array $input,
        public array $output,
        public array $permissions,
        public string $data,
        public string $reach = 'company',
        public string $effect = 'none',
        public string $review = 'checks',
        public string $cost = 'none',
        public array $fits = [],
        public array $needs = [],
        public array $tests = [],
    ) {
        $wrong = array_keys(array_filter([
            'reach' => ! in_array($reach, self::REACHES, true),
            'effect' => ! in_array($effect, self::EFFECTS, true),
            'review' => ! in_array($review, self::REVIEWS, true),
            'cost' => ! in_array($cost, self::COSTS, true),
            'permissions' => array_diff($permissions, Permissions::all()) !== [] || ($permissions === [] && $reach !== 'public'),
            'version' => $version < 1,
        ]));

        if ($wrong !== []) {
            throw new InvalidArgumentException("The skill {$key} does not say its ".implode(', ', $wrong));
        }
    }

    /** What is there in no office of one company, whatever is connected to it one day. */
    public function isOnlyForAGroup(): bool
    {
        return in_array(OfficeNeeds::A_GROUP, $this->needs, true);
    }
}
