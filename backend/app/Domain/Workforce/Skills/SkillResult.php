<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Skills;

use InvalidArgumentException;

/**
 * What came of a use of a skill. `done` has a result; the others say why there is none, by a key. What was read
 * names its sources and the permissions it rests on, and whoever keeps it keeps those with it.
 */
final readonly class SkillResult
{
    public const DONE = 'done';

    /** It looked, and there was nothing. */
    public const NOTHING_FOUND = 'nothing_found';

    public const NEEDS_INPUT = 'needs_input';

    /** It was not let. */
    public const REFUSED = 'refused';

    public const FAILED = 'failed';

    /** @var list<string> */
    public const STATES = [self::DONE, self::NOTHING_FOUND, self::NEEDS_INPUT, self::REFUSED, self::FAILED];

    /**
     * @param  list<Figure>  $figures
     * @param  list<array{key: string, title: array{en: string, ar: string}, columns: list<array<string, mixed>>, rows: list<array<string, mixed>>}>  $tables
     * @param  list<array{key: string, words: array{en: string, ar: string}, severity: string|null, rests_on: list<string>}>  $findings
     * @param  list<array{kind: string, id: int|string, title: string|null, as_of: string|null}>  $sources
     * @param  array{covered: int, of: int, what: string}|null  $coverage  how much of what was to be read was read
     * @param  list<string>  $unknown  reasons of what is not known, by key
     * @param  list<string>  $restsOn  permissions its reader has to hold
     * @param  list<array{kind: string, id: int}>  $made  records it created
     * @param  array{en: string|null, ar: string|null}|null  $words  a wording by a model, with no figure that is not above
     */
    public function __construct(
        public string $state,
        public ?string $why = null,
        public array $figures = [],
        public array $tables = [],
        public array $findings = [],
        public array $sources = [],
        public ?array $coverage = null,
        public array $unknown = [],
        public array $restsOn = [],
        public array $made = [],
        public ?array $words = null,
    ) {
        if (! in_array($state, self::STATES, true) || ($state !== self::DONE && $why === null)) {
            throw new InvalidArgumentException('A result is done, or says why it is not.');
        }
    }

    public static function without(string $state, string $why): self
    {
        return new self($state, $why);
    }

    public function isDone(): bool
    {
        return $this->state === self::DONE;
    }
}
