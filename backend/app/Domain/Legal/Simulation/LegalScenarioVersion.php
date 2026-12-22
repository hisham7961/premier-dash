<?php

declare(strict_types=1);

namespace App\Domain\Legal\Simulation;

/**
 * Which generation of §20's catalogue a stored legal supposition was written against — V4 R20.17.
 *
 * A legal scenario holds a question and no answer, and the question is replayed against
 * {@see LegalScenarioType} as it now stands. When the catalogue changes — a type withdrawn, a type
 * that stops being modelled because the rules behind it were found wanting — a scenario written
 * against the old one must be reported **unrunnable with the reason named** rather than run with a
 * quiet hole. `ScenarioDefinition::fromRow()` (in `Domain\Intelligence\WhatIf`) draws that line for
 * the financial half and `ExpansionStudyVersion` draws it for §19; this is the same line for §20,
 * named in prose rather than in an `@see` tag because pint's `fully_qualified_strict_types` fixer
 * turns a tag's class path into a real `use` statement, and `ARCHITECTURE.md` §2 gives Legal no
 * dependency on Intelligence.
 *
 * Its own class rather than a constant on the model, for the reason `ExpansionStudyVersion` is one:
 * the schema's own CHECK depends on it, and a constraint cannot read a model. One number, in one
 * place, that both the table and the replay read.
 */
final class LegalScenarioVersion
{
    /** Version 1: §20's twelve scenario types as the owner enumerated them. */
    public const CURRENT = 1;

    /**
     * Every version this platform can still replay.
     *
     * One, today. The list exists so that the day a second appears nobody has to decide what
     * "supported" means under time pressure. A scenario outside it is unrunnable, not broken: the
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
