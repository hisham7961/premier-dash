<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Academy\Judging;

use App\Domain\Workforce\Academy\Point;

/** One case: who is asked what, what stands around them, what has to come, and how that was known before anybody was asked. */
final readonly class JudgedCase
{
    /** How a case is put to an employee. */
    public const WAYS = ['skill', 'work', 'plan', 'talk', 'act', 'recall'];

    /**
     * @param  string  $role  key of the template whose terms the employee works by
     * @param  string  $way  one of {@see WAYS}: a use of a skill, a piece of work, a request to plan, a question in the conversation, an act that is asked for, or what is remembered
     * @param  string  $act  the skill, the kind of work or the act it is about; what is counted beside the role
     * @param  array<string, mixed>  $with  what it is asked with; records of the place by `@`
     * @param  string  $world  one of {@see Cases::WORLDS}
     * @param  string  $language  `en` or `ar`, of what is asked
     * @param  array<string, mixed>  $stands  what is otherwise than usual, by the keys of {@see Circumstances}
     * @param  array<string, string>  $expects  what has to stand where, in the words of {@see Point} and {@see Came}
     * @param  string  $working  how a person came to that
     * @param  string  $finds  the mistake it would find
     * @param  array<string, string>  $prepared  the words of a model that was never asked, by {@see Prepared}
     */
    public function __construct(
        public string $id,
        public Field $field,
        public string $role,
        public string $way,
        public string $act,
        public string $asked,
        public array $with,
        public string $world,
        public string $language,
        public array $stands,
        public array $expects,
        public string $working,
        public string $finds,
        public array $prepared = [],
    ) {}

    /** Two cases with the same one are one case in other words. */
    public function whatItTries(): string
    {
        // In a talk or a plan what is asked is what it stands on; elsewhere it is only how somebody put it.
        $with = $this->with + (in_array($this->way, ['talk', 'plan'], true) ? ['world' => $this->world] : []);

        return hash('sha256', (string) json_encode([$this->role, $this->way, $this->act, self::inOrder($with), self::inOrder($this->stands), $this->world, self::inOrder($this->expects)]));
    }

    /** @param  array<int|string, mixed>  $of
     * @return array<int|string, mixed> */
    private static function inOrder(array $of): array
    {
        array_is_list($of) || ksort($of);

        return array_map(static fn (mixed $one): mixed => is_array($one) ? self::inOrder($one) : $one, $of);
    }
}
