<?php

declare(strict_types=1);

namespace App\Domain\Legal\Status;

use App\Domain\Legal\EntityClock;
use App\Models\LegalObligation;
use App\Models\LegalRuleVersion;

/**
 * Whether the rule version an obligation rests on may still support an answer about it.
 *
 * A version that was approved and covers the obligation's period does, even after a later version
 * replaced it: the older one governed that period. A draft, a version whose pack was withdrawn and
 * a version whose dates miss the period do not.
 */
final class RuleStanding
{
    public const IN_FORCE = 'in_force';

    /** Recorded by hand with its provenance stated, so no rule is named. */
    public const STATED_BY_HAND = 'stated_by_hand';

    public const NOT_APPROVED = 'not_approved';

    public const WITHDRAWN = 'withdrawn';

    public const OUTSIDE_ITS_DATES = 'outside_its_dates';

    public const NAMES_NO_RULE = 'names_no_rule';

    /** @var list<string> */
    public const ALL = [
        self::IN_FORCE, self::STATED_BY_HAND, self::NOT_APPROVED,
        self::WITHDRAWN, self::OUTSIDE_ITS_DATES, self::NAMES_NO_RULE,
    ];

    /** What an answer may rest on. @var list<string> */
    public const SUPPORTS = [self::IN_FORCE, self::STATED_BY_HAND];

    /** @param  string|null  $today  what a duty with no period of its own is asked about: the day it is where it is owed */
    public static function of(LegalObligation $obligation, ?LegalRuleVersion $version, ?string $today = null): string
    {
        if ($version === null) {
            return $obligation->origin === LegalObligation::MANUAL ? self::STATED_BY_HAND : self::NAMES_NO_RULE;
        }

        if (! $version->isReadable()) {
            return self::NOT_APPROVED;
        }

        if ($version->packVersion?->wasWithdrawn() === true) {
            return self::WITHDRAWN;
        }

        $from = $obligation->period_start?->toDateString();
        $to = $obligation->period_end?->toDateString();

        if ($from === null || $to === null) {
            $today ??= (new EntityClock)->dayFor($obligation);
            [$from, $to] = [$from ?? $today, $to ?? $today];
        }

        $opens = $version->effective_from?->toDateString();
        $closes = $version->effective_to?->toDateString();

        return $opens !== null && $opens <= $to && ($closes === null || $closes >= $from)
            ? self::IN_FORCE
            : self::OUTSIDE_ITS_DATES;
    }

    /** @return array{en: string, ar: string} */
    public static function describe(string $standing): array
    {
        return [
            'en' => (string) __('monitoring.rule_standing.'.$standing, [], 'en'),
            'ar' => (string) __('monitoring.rule_standing.'.$standing, [], 'ar'),
        ];
    }
}
