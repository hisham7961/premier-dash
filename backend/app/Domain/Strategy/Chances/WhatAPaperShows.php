<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Chances;

use App\Domain\Access\Permissions;
use App\Domain\Intelligence\Feasibility\AmountBasis;
use App\Domain\Intelligence\Feasibility\ProjectEngine;
use App\Domain\Intelligence\Feasibility\ProjectFigures;
use App\Domain\Intelligence\Feasibility\ProjectPlan;
use App\Domain\Strategy\Ports\LegalStanding;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Models\StrategyOpportunity;

/**
 * What a feasibility paper comes to: the figures of every way in it, what it lacks, and whether its own conditions
 * are met. The figures come from the project engine; nothing is worked out a second time here.
 *
 * A paper that lacks something essential recommends nothing. One that lacks nothing says whether what the company
 * asked for is met, by the figures it was given: that is no promise that it will come true.
 */
final readonly class WhatAPaperShows
{
    public const DO_NOTHING = 'do_nothing';

    /** What somebody may ask of the figures of the chosen way, by its name in the engine. */
    public const CRITERIA = ['npv', 'irr', 'roi', 'payback_months', 'break_even_month', 'lowest_cash', 'net_cash', 'profit'];

    /** A line that rests on one of these says where it comes from. */
    private const NAMES_ITS_SOURCE = [AmountBasis::VERIFIED, AmountBasis::QUOTED, AmountBasis::OBSERVED];

    public const GO = 'go';

    public const NO_GO = 'no_go';

    /** Nothing is recommended. */
    public const OPEN = 'open';

    public function __construct(private ProjectEngine $engine) {}

    /**
     * The figures of every way that has a plan.
     *
     * @param  array<string, mixed>  $content
     * @return array{0: array<string, mixed>, 1: list<string>} and what is wrong with the plans
     */
    public function figures(array $content): array
    {
        $worked = [];
        $problems = [];

        foreach ($content['alternatives'] as $one) {
            if (($one['plan'] ?? null) === null) {
                continue;
            }

            foreach ($one['plan']['lines'] ?? [] as $line) {
                if (in_array($line['basis'] ?? null, self::NAMES_ITS_SOURCE, true) && trim((string) ($line['source'] ?? '')) === '') {
                    $problems[] = 'line_needs_a_source';
                }
            }

            if ($problems === []) {
                $worked[$one['key']] = $this->engine->work(ProjectPlan::of($one['plan']));
            }
        }

        if ($problems !== []) {
            return [[], array_values(array_unique($problems))];
        }

        $chosen = self::chosen($content);
        // Kept as it is answered, so that what was approved reads the same after the engine moved on.
        $kept = json_decode(json_encode(array_map(static fn (ProjectFigures $one): array => $one->jsonSerialize(), $worked), JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);

        return [['chosen' => $chosen, 'alternatives' => $kept, 'needed' => self::needed($kept[$chosen] ?? null)], []];
    }

    /** @param  array<string, mixed>  $content */
    public static function chosen(array $content): string
    {
        return array_values(array_filter($content['alternatives'], static fn (array $one): bool => $one['is_chosen'] ?? false))[0]['key'] ?? self::DO_NOTHING;
    }

    /** A figure of the chosen way as the engine told it, or null. */
    public static function value(array $figures, string $name, string $case = 'base'): ?string
    {
        $value = $figures['alternatives'][$figures['chosen'] ?? '']['cases'][$case]['figures'][$name]['value'] ?? null;

        return $value === null ? null : (string) $value;
    }

    /**
     * What is lacking before anybody can recommend something.
     *
     * @param  array<string, mixed>  $content
     * @param  array<string, mixed>  $figures
     * @return list<array{key: string, said: array<string, mixed>, needs: list<string>}>
     */
    public function gaps(array $content, array $figures, LegalStanding $law): array
    {
        $chosen = $figures['alternatives'][$figures['chosen']] ?? null;
        $rests = $chosen['rests_on'] ?? [];
        $needed = $figures['needed'] ?? null;
        $budget = $content['budget'] ?? null;
        $lacks = [
            'nothing_chosen' => $figures['chosen'] === self::DO_NOTHING,
            'no_figures' => $chosen === null && $figures['chosen'] !== self::DO_NOTHING,
            'counts_as_nought' => ($chosen['counts_as_nought'] ?? []) !== [],
            'no_worse_case' => $chosen !== null && ($chosen['cases']['worst'] ?? null) === null,
            'nothing_but_assumptions' => $rests !== [] && array_keys($rests) === [AmountBasis::ASSUMED],
            'no_evidence' => ($content['evidence_ids'] ?? []) === [],
            'capacity_not_known' => ($content['capacity'] ?? []) === [] || array_filter($content['capacity'], static fn (array $one): bool => ($one['is_enough'] ?? null) === null) !== [],
            'tax_not_settled' => ($content['tax']['is_settled'] ?? null) === null,
            'no_criteria' => ($content['criteria'] ?? []) === [],
            'criterion_without_figure' => $chosen !== null && array_filter($content['criteria'] ?? [], static fn (array $one): bool => self::value($figures, $one['measure']) === null && ! self::neverComes($figures, $one['measure'])) !== [],
            'no_risks' => ($content['risks'] ?? []) === [],
            'no_stops' => ($content['stops'] ?? []) === [],
            'no_roadmap' => ($content['roadmap'] ?? []) === [],
            'no_measures' => ($content['measures'] ?? []) === [],
            'nobody_answers' => ($content['responsible_id'] ?? null) === null,
            'no_budget' => $budget === null,
            'budget_below_need' => $budget !== null && $needed !== null && ($budget['currency'] !== $needed['currency'] || bccomp($budget['amount'], $needed['amount'], 3) < 0),
            'no_last_day' => ($content['until'] ?? null) === null,
        ];
        $gaps = array_map(static fn (string $key): array => self::said($key), array_keys(array_filter($lacks)));

        // Whoever wrote it may not read the law, which says nothing of whether somebody looked into it.
        if ($law->state === LegalStanding::NOT_PERMITTED) {
            return [...$gaps, self::said('law_not_the_writers')];
        }

        // Nobody can say that a thing may be done where the law was not read.
        return in_array($law->state, [LegalStanding::NOT_RESEARCHED, LegalStanding::OFF], true)
            ? [...$gaps, ['key' => 'law_not_known', 'said' => Said::of('strategy_chances.gaps.law_not_known')->toKept(), 'needs' => [Permissions::LEGAL_VIEW]]] : $gaps;
    }

    /**
     * Whether what was asked for is met. Nothing is recommended while something is lacking.
     *
     * @param  array<string, mixed>  $content
     * @param  array<string, mixed>  $figures
     * @param  list<array<string, mixed>>  $gaps
     * @return array{state: string, because: list<array{said: array<string, mixed>, needs: list<string>}>, criteria: list<array<string, mixed>>}
     */
    public function verdict(Knowledge $who, StrategyOpportunity $of, array $content, array $figures, array $gaps, LegalStanding $law): array
    {
        $criteria = array_map(static fn (array $one): array => [...$one, 'came_to' => self::value($figures, $one['measure']), 'is_met' => self::isMet($figures, $one)], $content['criteria'] ?? []);

        if ($gaps !== []) {
            return ['state' => self::OPEN, 'because' => [], 'criteria' => $criteria];
        }

        $against = array_map(static fn (array $one): array => ['said' => Said::of('strategy_chances.against.criterion', ['measure' => Said::of('strategy_chances.measures.'.$one['measure'])])->toKept(), 'needs' => []],
            array_values(array_filter($criteria, static fn (array $one): bool => $one['is_met'] === false)));
        $leftOut = WhyUs::leftOutBy($who, $of->country, $of->titled['en'] ?? '', $of->titled['ar'] ?? '');
        $isShort = array_filter($content['capacity'], static fn (array $one): bool => $one['is_enough'] === false) !== [];
        $against = [
            ...$against,
            ...($law->state === LegalStanding::BLOCKED ? [['said' => Said::of('strategy_chances.blockers.law')->toKept(), 'needs' => [Permissions::LEGAL_VIEW]]] : []),
            ...($leftOut === null ? [] : [['said' => Said::of('strategy_chances.blockers.left_out', ['name' => array_map(strval(...), WhyUs::named($leftOut))])->toKept(), 'needs' => $leftOut->needs]]),
            ...($isShort ? [['said' => Said::of('strategy_chances.against.capacity')->toKept(), 'needs' => []]] : []),
        ];

        return ['state' => $against === [] ? self::GO : self::NO_GO, 'because' => $against === [] ? [['said' => Said::of('strategy_chances.for.criteria', ['count' => count($criteria)])->toKept(), 'needs' => []]] : $against, 'criteria' => $criteria];
    }

    /**
     * What the law was when a paper was written, for those who may read it, and a mark by which a change is seen.
     *
     * @return array<string, mixed>
     */
    public static function law(LegalStanding $law, ?string $country, string $on): array
    {
        return [
            'country' => $country, 'state' => $law->state, 'on' => $on, 'as_of' => $law->asOf, 'digest' => self::digestOf($law),
            'references' => array_map(static fn ($one): array => ['type' => $one->type, 'id' => $one->id, 'version' => $one->version, 'title' => $one->title, 'title_ar' => $one->titleAr, 'link' => $one->link], $law->references),
        ];
    }

    public static function digestOf(LegalStanding $law): string
    {
        return hash('sha256', json_encode([$law->state, $law->blockers, $law->conditions, array_map(static fn ($one): array => [$one->type, $one->id, $one->version], $law->references)], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    /** It was worked out, and the answer is that it does not happen within the plan. */
    private static function neverComes(array $figures, string $measure): bool
    {
        return in_array($measure, ['payback_months', 'break_even_month'], true) && self::value($figures, 'net_cash') !== null;
    }

    private static function isMet(array $figures, array $one): ?bool
    {
        $value = self::value($figures, $one['measure']);

        if ($value === null) {
            return self::neverComes($figures, $one['measure']) ? false : null;
        }

        return (($one['at_least'] ?? null) === null || bccomp($value, $one['at_least'], 6) >= 0) && (($one['at_most'] ?? null) === null || bccomp($value, $one['at_most'], 6) <= 0);
    }

    /**
     * The most money that is out at once, in the worse case where somebody described one.
     *
     * @return array{amount: string, currency: string}|null
     */
    private static function needed(?array $chosen): ?array
    {
        $lowest = ($chosen['cases']['worst'] ?? $chosen['cases']['base'] ?? null)['figures']['lowest_cash']['value'] ?? null;

        return $lowest === null ? null : ['amount' => bccomp($lowest, '0', 3) < 0 ? bcmul($lowest, '-1', 3) : '0.000', 'currency' => $chosen['currency']];
    }

    /** @return array{key: string, said: array<string, mixed>, needs: list<string>} */
    private static function said(string $key): array
    {
        return ['key' => $key, 'said' => Said::of('strategy_chances.gaps.'.$key)->toKept(), 'needs' => []];
    }
}
