<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Chances\Finders;

use App\Domain\Analytics\Support\DateRange;
use App\Domain\Strategy\Chances\ChanceType;
use App\Domain\Strategy\Contracts\BriefAsk;
use App\Domain\Strategy\Contracts\BriefFact;
use App\Domain\Strategy\Contracts\Severity;
use App\Domain\Strategy\Contracts\SpeaksInABrief;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Models\StrategyOpportunitySign;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * What the parts of the center that look outside have found and kept: markets and gaps, what others changed, how we
 * are found online, what the followed pages say. No page is asked here.
 *
 * Each day since the last answer is asked by itself, so that a day on which nobody looked is made up for.
 */
final readonly class WhatThePartsFound implements Finder
{
    /** What a part speaks of, and from which weight on it is something to act on. */
    private const SECTIONS = [
        'markets' => ['idea' => 'use_a_market', 'type' => ChanceType::MARKET, 'scope' => 'market', 'from' => Severity::LOW],
        'rivals' => ['idea' => 'answer_a_rival', 'type' => ChanceType::COMPETITIVE_GAP, 'scope' => 'market', 'from' => Severity::MEDIUM],
        'presence' => ['idea' => 'be_found_better', 'type' => ChanceType::DIGITAL, 'scope' => 'channel', 'from' => Severity::MEDIUM],
        'look' => ['idea' => 'use_a_change', 'type' => ChanceType::COMPETITIVE_GAP, 'scope' => 'market', 'from' => Severity::MEDIUM],
    ];

    /** Kinds of sentence that name a thing of their own among the facts of a part. */
    private const OF_ITS_OWN = [
        'strategy_markets.brief.gap' => ['idea' => 'fill_a_gap', 'type' => ChanceType::COMPETITIVE_GAP, 'scope' => 'offer'],
        // Somebody works on it already, and it is decided where it stands.
        'strategy_markets.brief.entry' => null,
    ];

    private const DAYS_BACK_AT_MOST = 30;

    /** @param  iterable<SpeaksInABrief>  $parts */
    public function __construct(private iterable $parts) {}

    public function questions(Knowledge $who): array
    {
        // What a reader needs stands at each finding; that somebody looked is told to everybody.
        return array_fill_keys(array_map(static fn (string $one): string => 'outside_'.$one, array_keys(self::SECTIONS)), []);
    }

    public function ask(string $question, Knowledge $who, CarbonImmutable $today, ?string $since): Answer
    {
        $section = substr($question, 8);
        $last = $today->subDay();
        $from = $since === null ? $last->subDays(self::DAYS_BACK_AT_MOST - 1) : max(CarbonImmutable::parse($since, $today->getTimezone())->addDay(), $last->subDays(self::DAYS_BACK_AT_MOST - 1));
        $signs = [];
        $isThere = false;
        $silent = $broken = null;

        foreach ($this->parts as $speaks) {
            [$isIts, $kept, $firstSilent, $error] = $this->heard($speaks, $section, $who, $from, $last);
            $broken ??= $error;

            if ($isIts) {
                [$isThere, $signs, $silent] = [true, [...$signs, ...$kept], $firstSilent];
            }
        }

        if (! $isThere && $from->lessThanOrEqualTo($last)) {
            // A part that kept silent did not say that there was nothing.
            return $broken === null ? Answer::none(Answer::UNAVAILABLE, Said::of('strategy_chances.looked.nobody_told')) : Answer::none(Answer::FAILED);
        }

        // A day the part could not speak of yet is asked for again, and what came after it is not found twice.
        $until = ($silent === null ? $last : $silent->subDay())->toDateString();

        return $signs === [] && $silent !== null ? Answer::none(Answer::UNAVAILABLE, Said::of('strategy_chances.looked.nobody_told')) : Answer::of($signs, $until);
    }

    /**
     * What one part says day by day. A part that breaks is as silent as one that does not know, and the others are heard.
     *
     * @return array{0: bool, 1: list<Sign>, 2: CarbonImmutable|null, 3: Throwable|null} whether it speaks of this, what it said, the first day it could not speak of, what broke
     */
    private function heard(SpeaksInABrief $speaks, string $section, Knowledge $who, CarbonImmutable $from, CarbonImmutable $last): array
    {
        $signs = [];
        $isIts = false;
        $silent = null;

        for ($day = $from; $day->lessThanOrEqualTo($last); $day = $day->addDay()) {
            try {
                $part = $speaks->part(new BriefAsk($who, DateRange::of($day->toDateString(), $day->toDateString())));
            } catch (Throwable $e) {
                report($e);

                return [$isIts, $signs, $silent ?? $day, $e];
            }

            if ($part === null) {
                $silent ??= $day;

                continue;
            }

            if ($part->section !== $section) {
                // A part speaks of one thing.
                return [false, [], null, null];
            }

            $isIts = true;
            $signs = [...$signs, ...array_values(array_filter(array_map(static fn (BriefFact $fact): ?Sign => self::sign($section, $fact, $day->toDateString()), $part->facts)))];
        }

        return [$isIts, $signs, $silent, null];
    }

    private static function sign(string $section, BriefFact $fact, string $day): ?Sign
    {
        $of = array_key_exists($fact->said->key, self::OF_ITS_OWN) ? self::OF_ITS_OWN[$fact->said->key] : self::SECTIONS[$section];

        if ($of === null || array_search($fact->severity, Severity::ALL, true) > array_search(self::SECTIONS[$section]['from'], Severity::ALL, true)) {
            return null;
        }

        $said = ['en' => $fact->said->read('en'), 'ar' => $fact->said->read('ar')];
        $method = Said::of('strategy_chances.outside.method.'.$section);
        $about = $fact->link ?? json_encode($fact->said->toKept(), JSON_THROW_ON_ERROR);

        return new Sign(
            'outside_'.$section, $of['type'], $of['scope'], $of['idea'], $section.':'.(mb_strlen($about) <= 120 && $fact->link !== null ? $about : substr(hash('sha256', $about), 0, 32)),
            $said, $said, $said, ['en' => $method->in('en'), 'ar' => $method->in('ar')], strength: match ($fact->severity) {
                Severity::CRITICAL, Severity::HIGH => StrategyOpportunitySign::STRONG,
                Severity::MEDIUM => StrategyOpportunitySign::FAIR,
                default => StrategyOpportunitySign::FAINT,
            }, days: [$fact->on ?? $day, $fact->on ?? $day], link: $fact->link, evidenceIds: $fact->evidenceIds, needs: $fact->needs,
            firstStep: Said::of('strategy_chances.first_steps.'.$of['idea']),
        );
    }
}
