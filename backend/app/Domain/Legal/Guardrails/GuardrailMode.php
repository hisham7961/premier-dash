<?php

declare(strict_types=1);

namespace App\Domain\Legal\Guardrails;

/**
 * How firmly a policy speaks: it advises, it asks for a person, or it refuses.
 *
 * Three modes and one refinement. An advisory policy either watches (`observe`) or tells the person
 * acting (`warn`); neither ever stops the operation. The four postures a reader meets on screen are
 * those three modes with that refinement spelled out, so there is one ladder and one word for each
 * rung: observe, warn, hold, block.
 *
 * Where nobody has written a policy the platform advises, which is {@see self::DEFAULT_POSTURE}: it
 * tells whoever acts over a confirmed breach what is on record and what to do, tells the people who
 * look after it once, and stops nothing. Anything firmer has to be written and agreed to, so a fresh
 * installation can refuse nothing. Watching in silence has to be written as well.
 */
final class GuardrailMode
{
    public const ADVISORY = 'advisory';

    public const APPROVAL = 'approval';

    public const ENFORCEMENT = 'enforcement';

    /** @var list<string> Gentlest first. */
    public const ALL = [self::ADVISORY, self::APPROVAL, self::ENFORCEMENT];

    /** Watch and record. The person acting sees nothing. */
    public const OBSERVE = 'observe';

    /** Record, and tell the person acting. */
    public const WARN = 'warn';

    /** @var list<string> */
    public const ADVICE = [self::OBSERVE, self::WARN];

    /** What an advisory policy does when it does not say which of the two. */
    public const DEFAULT_ADVICE = self::WARN;

    /** The operation waits for a person who may release it. */
    public const HOLD = 'hold';

    /** The operation is refused. */
    public const BLOCK = 'block';

    /** @var list<string> Gentlest first, which is the order {@see self::rank()} reads. */
    public const POSTURES = [self::OBSERVE, self::WARN, self::HOLD, self::BLOCK];

    public const DEFAULT_POSTURE = self::WARN;

    /** The one word for a mode and its advice. */
    public static function posture(string $mode, ?string $advice): string
    {
        return match ($mode) {
            self::ENFORCEMENT => self::BLOCK,
            self::APPROVAL => self::HOLD,
            default => $advice === self::WARN ? self::WARN : self::OBSERVE,
        };
    }

    /** How firm a posture is. An unknown word ranks lowest: it may never become a reason to refuse. */
    public static function rank(string $posture): int
    {
        $rank = array_search($posture, self::POSTURES, true);

        return $rank === false ? -1 : $rank;
    }

    /**
     * Whether moving from one posture to another asks more of the person acting.
     *
     * What separates a change that needs an ordinary approval from one that needs enforcement's own.
     */
    public static function isFirmer(string $from, string $to): bool
    {
        return self::rank($to) > self::rank($from);
    }

    /** The gentler of two postures. */
    public static function gentler(string $a, string $b): string
    {
        return self::rank($a) <= self::rank($b) ? $a : $b;
    }
}
