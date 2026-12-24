<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Guard;

use App\Domain\Analytics\Support\DateRange;
use App\Domain\Strategy\Contracts\BriefAsk;
use App\Domain\Strategy\Contracts\BriefFact;
use App\Domain\Strategy\Contracts\Severity;
use App\Domain\Strategy\Contracts\SpeaksInABrief;
use App\Domain\Strategy\Profile\Knowledge;

/**
 * What the other parts of the center tell of the world outside: competitors, offers, reputation, presence.
 *
 * They say it once, in what they add to a brief, and it is taken from there. Nothing is fetched here, and a
 * part that is not there adds nothing.
 */
final readonly class OtherParts
{
    /** What is about the company itself has its own guardian. */
    private const NOT_FROM_OUTSIDE = ['guard', 'core', 'bridges', 'books', 'law'];

    /** @param  iterable<SpeaksInABrief>  $parts */
    public function __construct(private iterable $parts) {}

    /** @return list<Finding> */
    public function findings(Knowledge $who, Question $question, DateRange $days): array
    {
        $found = [];

        foreach ($this->parts as $speaks) {
            if ($speaks instanceof WhatTheGuardiansTell) {
                continue;
            }

            $part = $speaks->part(new BriefAsk($who, $days));

            if ($part === null || in_array($part->section, self::NOT_FROM_OUTSIDE, true)) {
                continue;
            }

            foreach ($part->facts as $fact) {
                if (Watching::rank($fact->severity) < Watching::rank(Severity::LOW)) {
                    $found[] = self::finding($question, $part->section, $fact, $days);
                }
            }
        }

        return $found;
    }

    private static function finding(Question $question, string $section, BriefFact $fact, DateRange $days): Finding
    {
        $said = ['en' => $fact->said->in('en'), 'ar' => $fact->said->in('ar')];
        $in = static fn (string $line, string $locale): string => (string) __('strategy_guard.outside.'.$line, [], $locale);

        return new Finding(
            $question, $fact->severity, 'flat', $said, ['en' => $in('body', 'en'), 'ar' => $in('body', 'ar')], ['en' => $in('method', 'en'), 'ar' => $in('method', 'ar')],
            $fact->link === null ? null : ['said' => null, 'where' => ['route' => $fact->link]], array_filter(['section' => $section, 'on' => $fact->on, 'link' => $fact->link, 'evidence_ids' => $fact->evidenceIds]), [], [], $fact->needs,
            $section.':'.substr(hash('sha256', json_encode($fact->said->toKept(), JSON_THROW_ON_ERROR)), 0, 24), $days,
        );
    }
}
