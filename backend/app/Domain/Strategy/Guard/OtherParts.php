<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Guard;

use App\Domain\Analytics\Support\DateRange;
use App\Domain\Strategy\Contracts\BriefAsk;
use App\Domain\Strategy\Contracts\BriefFact;
use App\Domain\Strategy\Contracts\Severity;
use App\Domain\Strategy\Contracts\SpeaksInABrief;
use App\Domain\Strategy\Profile\Knowledge;
use Throwable;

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

    /** @return array{0: list<Finding>, 1: bool} what was found, and whether every part could be asked */
    public function findings(Knowledge $who, Question $question, DateRange $days): array
    {
        $found = [];
        $isWhole = true;

        foreach ($this->parts as $speaks) {
            if ($speaks instanceof WhatTheGuardiansTell) {
                continue;
            }

            try {
                $part = $speaks->part(new BriefAsk($who, $days));
            } catch (Throwable $e) {
                // One part that cannot answer keeps no other from being heard, and is not taken for silence.
                report($e);
                $isWhole = false;

                continue;
            }

            if ($part === null || in_array($part->section, self::NOT_FROM_OUTSIDE, true)) {
                continue;
            }

            foreach ($part->facts as $fact) {
                if (Watching::rank($fact->severity) < Watching::rank(Severity::LOW)) {
                    $found[] = self::finding($question, $part->section, $fact, $days);
                }
            }
        }

        return [$found, $isWhole];
    }

    private static function finding(Question $question, string $section, BriefFact $fact, DateRange $days): Finding
    {
        $said = ['en' => $fact->said->in('en'), 'ar' => $fact->said->in('ar')];
        $in = static fn (string $line, string $locale): string => (string) __('strategy_guard.outside.'.$line, [], $locale);

        return new Finding(
            $question, $fact->severity, 'flat', $said, ['en' => $in('body', 'en'), 'ar' => $in('body', 'ar')], ['en' => $in('method', 'en'), 'ar' => $in('method', 'ar')],
            $fact->link === null ? null : ['said' => null, 'where' => ['route' => $fact->link]], array_filter(['section' => $section, 'on' => $fact->on, 'link' => $fact->link, 'evidence_ids' => $fact->evidenceIds]), [], [], $fact->needs,
            $section.':'.substr(hash('sha256', json_encode([self::shape($fact->said->toKept()), $fact->link], JSON_THROW_ON_ERROR)), 0, 24), $days,
        );
    }

    /** What a sentence is about, without its figures: two more reviews are the same story, another rival is another one. */
    private static function shape(mixed $said): mixed
    {
        return match (true) {
            is_array($said) => array_map(self::shape(...), $said),
            is_string($said) => trim((string) preg_replace('/[\p{Nd}][\p{Nd}.,:%\/-]*/u', '#', $said)),
            is_int($said), is_float($said) => '#',
            default => $said,
        };
    }
}
