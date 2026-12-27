<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Guard;

use App\Domain\Analytics\Support\DateRange;
use App\Domain\Strategy\Contracts\BriefAsk;
use App\Domain\Strategy\Contracts\BriefFact;
use App\Domain\Strategy\Contracts\BriefPart;
use App\Domain\Strategy\Contracts\Severity;
use App\Domain\Strategy\Contracts\SpeaksInABrief;
use App\Domain\Strategy\Contracts\TellsWhatStands;
use App\Domain\Strategy\Profile\Knowledge;
use Throwable;

/**
 * What the other parts of the center tell of the world outside: competitors, offers, markets, reputation, presence.
 *
 * They say it once, in what they add to a brief, and it is taken from there, with what still stands. Nothing is
 * fetched here. Two parts that read the same page tell one matter, and it is one finding.
 */
final readonly class OtherParts
{
    /** What is about the company itself has guardians of its own, and what was planned or decided is no news from outside. */
    private const FROM_OUTSIDE = ['look', 'markets', 'presence', 'rivals'];

    /** What these tell rests on pages that have to be read. Where they are silent, nobody knows whether something changed. */
    private const HAVE_TO_READ = ['look', 'presence', 'rivals'];

    /**
     * @param  iterable<SpeaksInABrief>  $parts
     * @param  iterable<TellsWhatStands>  $standing
     */
    public function __construct(private iterable $parts, private iterable $standing = []) {}

    public function findings(Knowledge $who, Question $question, DateRange $days): ToldFromOutside
    {
        [$told, $still] = [[], []];
        $heard = [];
        $isWhole = true;
        $ask = static function (callable $speaks) use (&$isWhole): mixed {
            try {
                return $speaks();
            } catch (Throwable $e) {
                // One part that cannot answer keeps no other from being heard, and is not taken for silence.
                report($e);
                $isWhole = false;

                return null;
            }
        };

        foreach ($this->parts as $speaks) {
            $part = $speaks instanceof WhatTheGuardiansTell ? null : $ask(static fn (): ?BriefPart => $speaks->part(new BriefAsk($who, $days, wantsAll: true)));

            if ($part !== null && in_array($part->section, self::FROM_OUTSIDE, true)) {
                // One thing it tells of vouches for nothing else: heard is who read everything in these days.
                if ($part->isAllRead) {
                    $heard[] = $part->section;
                }

                $told = [...$told, ...array_map(static fn (BriefFact $fact): array => [$part->section, $fact], $part->facts)];
            }
        }

        foreach ($this->standing as $stands) {
            $still = [...$still, ...array_map(static fn (BriefFact $fact): array => [$stands->section(), $fact], $ask(static fn (): array => $stands->standing($who)) ?? [])];
        }

        $found = [];

        // What stands goes first: its sentence is as true in half a year as it is today.
        foreach ([...$still, ...$told] as [$section, $fact]) {
            // That something is not known is no finding.
            if (! $fact->isUnknown && Watching::rank($fact->severity) < Watching::rank(Severity::LOW)) {
                $one = self::finding($question, $section, $fact, $days);
                // One time of one matter, in a brief and among what stands, is said once.
                $found[$one->subject.'|'.($one->events[0]['id'] ?? $one->titled['en'])] ??= $one;
            }
        }

        return new ToldFromOutside(array_values($found), $isWhole, array_values(array_diff(self::HAVE_TO_READ, $heard)));
    }

    private static function finding(Question $question, string $section, BriefFact $fact, DateRange $days): Finding
    {
        $said = ['en' => $fact->said->in('en'), 'ar' => $fact->said->in('ar')];
        $in = static fn (string $line, string $locale): string => (string) __('strategy_guard.outside.'.$line, [], $locale);

        return new Finding(
            $question, $fact->severity, 'flat', $said, ['en' => $in('body', 'en'), 'ar' => $in('body', 'ar')], ['en' => $in('method', 'en'), 'ar' => $in('method', 'ar')],
            $fact->link === null ? null : ['said' => null, 'where' => self::where($fact->link)], array_filter(['section' => $section, 'on' => $fact->on, 'link' => $fact->link, 'evidence_ids' => $fact->evidenceIds]), [], [], $fact->needs,
            self::knownBy($section, $fact), $days,
            events: $fact->matter === null || $fact->event() === null ? [] : [['id' => $fact->event(), 'part' => $section, 'on' => $fact->on, 'came_to' => $fact->cameTo]],
        );
    }

    /**
     * The page and what it is opened on, each by itself, as every finding names the place to look.
     *
     * @return array{route: string, query?: array<string, mixed>}
     */
    private static function where(string $link): array
    {
        parse_str((string) parse_url($link, PHP_URL_QUERY), $query);

        return ['route' => (string) parse_url($link, PHP_URL_PATH), ...($query === [] ? [] : ['query' => $query])];
    }

    /**
     * By its matter, which lasts from one time to the next. A part that has no name for the matter and says
     * which thing it speaks of is taken at its word: two things under one sentence on one page are two. The
     * sentence without its figures is what is left where a part says neither.
     */
    private static function knownBy(string $section, BriefFact $fact): string
    {
        $of = $fact->about === null ? [self::shape($fact->said->toKept()), $fact->link] : ['about', $fact->about];

        return $fact->matter ?? $section.':'.substr(hash('sha256', json_encode($of, JSON_THROW_ON_ERROR)), 0, 24);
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
