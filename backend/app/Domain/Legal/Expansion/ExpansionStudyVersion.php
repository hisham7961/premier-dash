<?php

declare(strict_types=1);

namespace App\Domain\Legal\Expansion;

/**
 * Which generation of §19's catalogue a stored study was written against — V4 R19.1.
 *
 * A study holds a question and no answer, and the question is replayed against
 * {@see ExpansionDimension} as it stands now. When the catalogue changes — a dimension withdrawn, a
 * shape altered — a study written against the old one must be reported **unrunnable with the reason
 * named** rather than run with a quiet hole, which is the line
 * `ScenarioDefinition::fromRow()` draws one module over — named in prose rather than in an `@see`
 * tag, because pint's `fully_qualified_strict_types` fixer turns a tag's class path into a real
 * `use` statement, and `ARCHITECTURE.md` §2 gives Legal no dependency on Intelligence.
 *
 * Its own class rather than a constant on the model, because the schema's own CHECK depends on it:
 * a version the application does not know must not be storable, and a constraint cannot read a
 * model. One number, in one place, that both the table and the replay read.
 */
final class ExpansionStudyVersion
{
    /** Version 1: §19's sixteen dimensions as the owner enumerated them. */
    public const CURRENT = 1;

    /**
     * Every version this platform can still replay.
     *
     * One, today, and the list exists so that the day a second appears nobody has to decide what
     * "supported" means under time pressure. A study outside it is unrunnable, not broken: the
     * question it holds is still readable, and that is what the owner typed.
     *
     * @var list<int>
     */
    public const REPLAYABLE = [1];

    public static function replayable(int $version): bool
    {
        return in_array($version, self::REPLAYABLE, true);
    }
}
