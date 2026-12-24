<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Chances\Finders;

use App\Domain\Strategy\Said;

/** What one question came to. Only `NOTHING` says that somebody looked and there was nothing. */
final readonly class Answer
{
    public const FOUND = 'found';

    public const NOTHING = 'nothing';

    /** What it rests on was not read, not read far enough, or cannot be trusted now. */
    public const HELD = 'held';

    /** It was asked, and the books do not hold enough for an answer. */
    public const UNAVAILABLE = 'unavailable';

    /** The company does nothing of the kind, or keeps no such books. */
    public const DOES_NOT_APPLY = 'does_not_apply';

    public const FAILED = 'failed';

    public const STATES = [self::FOUND, self::NOTHING, self::HELD, self::UNAVAILABLE, self::DOES_NOT_APPLY, self::FAILED];

    /** An answer that holds until the days it was asked over: the next look begins there. */
    public const ANSWERED = [self::FOUND, self::NOTHING];

    /**
     * @param  list<Sign>  $signs
     * @param  Said|null  $why  why there is no answer
     * @param  string|null  $until  the last day it was asked over
     */
    private function __construct(public string $state, public array $signs = [], public ?Said $why = null, public ?string $until = null) {}

    /** @param  list<Sign>  $signs */
    public static function of(array $signs, string $until): self
    {
        return new self($signs === [] ? self::NOTHING : self::FOUND, $signs, null, $until);
    }

    public static function none(string $state, ?Said $why = null): self
    {
        return new self($state, [], $why);
    }
}
