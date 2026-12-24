<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Chances;

use App\Domain\Access\Permissions;
use App\Domain\Intelligence\Feasibility\AmountBasis;
use App\Domain\Intelligence\Feasibility\MoneyOut;
use App\Domain\Intelligence\Feasibility\ProjectEngine;
use App\Domain\Intelligence\Feasibility\ProjectFigures;
use App\Domain\Intelligence\Feasibility\ProjectPlan;
use App\Domain\Strategy\Ports\LegalStanding;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Models\StrategyOpportunity;
use App\Models\StrategyPaperVersion;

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

    /** Its last day is over, whatever it came to. */
    public const OUT_OF_DATE = 'out_of_date';

    public function __construct(private ProjectEngine $engine) {}

    /**
     * The figures of every way that has a plan.
     *
     * @param  array<string, mixed>  $content
     * @param  int|null  $whoseRates  the company in Odoo at whose rates amounts are turned
     * @return array{0: array<string, mixed>, 1: list<string>} and what is wrong with the plans
     */
    public function figures(array $content, ?int $whoseRates): array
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
                $worked[$one['key']] = $this->engine->work(ProjectPlan::of($one['plan']), $whoseRates);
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

    /** @param  string  $today  the day it is for its company */
    public static function isOver(StrategyPaperVersion $version, string $today): bool
    {
        $until = $version->content['until'] ?? null;

        return $until !== null && $until < $today;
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

    /** The same where something may be decided by it: a yearly return the engine doubts is no figure to go by. */
    private static function decides(array $figures, string $name): ?string
    {
        if ($name !== 'irr') {
            return self::value($figures, $name);
        }

        $base = $figures['alternatives'][$figures['chosen'] ?? '']['cases']['base'] ?? [];
        $moves = array_values(array_filter(array_column($base['months'] ?? [], 'cash'), static fn (?string $cash): bool => $cash !== null && bccomp($cash, '0', 6) !== 0));
        // Several rates can be right, or it is what the money costs and not what it earns.
        $isDoubted = ($base['figures']['irr']['meta']['sign_changes'] ?? 0) > 1 || ($moves !== [] && bccomp($moves[0], '0', 6) > 0);

        return $isDoubted ? null : self::value($figures, $name);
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
            'counts_as_nought' => array_filter([$chosen, $figures['alternatives'][self::DO_NOTHING] ?? null], static fn (?array $way): bool => ($way['counts_as_nought'] ?? []) !== []) !== [],
            'cash_not_known' => ($notKnown = self::cashNotKnown($content, $figures)) !== [],
            'ways_not_alike' => self::notAlike($figures),
            'cases_not_in_order' => $chosen !== null && self::areOutOfOrder($chosen),
            'no_worse_case' => $chosen !== null && ($chosen['cases']['worst'] ?? null) === null,
            'nothing_but_assumptions' => $rests !== [] && array_keys($rests) === [AmountBasis::ASSUMED],
            'no_evidence' => ($content['evidence_ids'] ?? []) === [],
            'capacity_not_known' => ($content['capacity'] ?? []) === [] || array_filter($content['capacity'], static fn (array $one): bool => ($one['is_enough'] ?? null) === null) !== [],
            'tax_not_settled' => ($content['tax']['is_settled'] ?? null) === null,
            'no_criteria' => ($content['criteria'] ?? []) === [],
            'criterion_without_figure' => $chosen !== null && array_filter($content['criteria'] ?? [], static fn (array $one): bool => self::isMet($figures, $one) === null) !== [],
            'no_risks' => ($content['risks'] ?? []) === [],
            'no_stops' => ($content['stops'] ?? []) === [],
            'no_roadmap' => ($content['roadmap'] ?? []) === [],
            'no_measures' => ($content['measures'] ?? []) === [],
            'nobody_answers' => ($content['responsible_id'] ?? null) === null,
            'no_budget' => $budget === null,
            'budget_below_need' => $budget !== null && $needed !== null && ($budget['currency'] !== $needed['currency'] || bccomp($budget['amount'], $needed['amount'], 3) < 0),
            'no_last_day' => ($content['until'] ?? null) === null,
        ];
        $gaps = array_map(static fn (string $key): array => self::said($key, $key === 'cash_not_known' ? ['lines' => ['en' => implode(', ', $notKnown), 'ar' => implode('، ', $notKnown)]] : []), array_keys(array_filter($lacks)));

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
     * @return array{state: string, because: list<array{said: array<string, mixed>, needs: list<string>}>, but_for_the_law: list<array{said: array<string, mixed>, needs: list<string>}>, criteria: list<array<string, mixed>>} and what speaks for or against it with the law left aside, known or not
     */
    public function verdict(Knowledge $who, StrategyOpportunity $of, array $content, array $figures, array $gaps, LegalStanding $law): array
    {
        $criteria = array_map(static fn (array $one): array => [...$one, 'came_to' => self::decides($figures, $one['measure']), 'is_met' => self::isMet($figures, $one)], $content['criteria'] ?? []);

        if (array_filter($gaps, static fn (array $one): bool => $one['key'] !== 'law_not_known') !== []) {
            return ['state' => self::OPEN, 'because' => [], 'but_for_the_law' => [], 'criteria' => $criteria];
        }

        $against = array_map(static fn (array $one): array => ['said' => Said::of('strategy_chances.against.criterion', ['measure' => Said::of('strategy_chances.measures.'.$one['measure'])])->toKept(), 'needs' => []],
            array_values(array_filter($criteria, static fn (array $one): bool => $one['is_met'] === false)));
        $leftOut = WhyUs::leftOutBy($who, $of->country, $of->titled['en'] ?? '', $of->titled['ar'] ?? '');
        $isShort = array_filter($content['capacity'], static fn (array $one): bool => $one['is_enough'] === false) !== [];
        $against = [
            ...$against,
            ...($leftOut === null ? [] : [['said' => Said::of('strategy_chances.blockers.left_out', ['name' => array_map(strval(...), WhyUs::named($leftOut))])->toKept(), 'needs' => $leftOut->needs]]),
            ...($isShort ? [['said' => Said::of('strategy_chances.against.capacity')->toKept(), 'needs' => []]] : []),
        ];

        $beside = self::bringMore($content, $figures);
        $aside = $against === [] ? [] : [...$against, ...$beside];

        if ($gaps !== []) {
            return ['state' => self::OPEN, 'because' => [], 'but_for_the_law' => $aside, 'criteria' => $criteria];
        }

        $against = [...($law->state === LegalStanding::BLOCKED ? [['said' => Said::of('strategy_chances.blockers.law')->toKept(), 'needs' => [Permissions::LEGAL_VIEW]]] : []), ...$against];
        $because = $against === [] ? [['said' => Said::of('strategy_chances.for.criteria', ['count' => count($criteria)])->toKept(), 'needs' => []]] : $against;

        return ['state' => $against === [] ? self::GO : self::NO_GO, 'because' => [...$because, ...$beside], 'but_for_the_law' => $aside, 'criteria' => $criteria];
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

    /**
     * The lines without which the cash of a way is not known, in any case that was described of it.
     *
     * @return list<string>
     */
    private static function cashNotKnown(array $content, array $figures): array
    {
        $names = [];

        foreach ($content['alternatives'] as $way) {
            $lines = array_column($way['plan']['lines'] ?? [], null, 'key');

            foreach (array_filter($figures['alternatives'][$way['key']]['cases'] ?? []) as $case) {
                foreach (['net_cash', 'lowest_cash'] as $name) {
                    if (($case['figures'][$name]['value'] ?? null) === null) {
                        $missing = array_unique(array_column($case['figures'][$name]['meta']['unknown'] ?? [], 'line'));
                        array_push($names, ...($missing === [] ? [$way['title']] : array_map(static fn (string $key): string => $way['title'].': '.($lines[$key]['name'] ?? $key), $missing)));
                    }
                }
            }
        }

        return array_values(array_unique($names));
    }

    /** Ways are laid beside each other only in one currency, from one month on, over as many months and at one rate. */
    private static function notAlike(array $figures): bool
    {
        $terms = array_map(static fn (array $way): string => implode('|', [
            $way['currency'], substr((string) $way['starts_on'], 0, 7), $way['months'], ($way['discount_rate']['percent'] ?? null) === null ? '' : bcadd((string) $way['discount_rate']['percent'], '0', 6),
        ]), $figures['alternatives'] ?? []);

        return count(array_unique($terms)) > 1;
    }

    /** A worse case that leaves as much as the plan, or a better one that leaves no more, is none. */
    private static function areOutOfOrder(array $way): bool
    {
        $of = static fn (string $case, string $name): ?string => $way['cases'][$case]['figures'][$name]['value'] ?? null;
        $isAsPlanned = static fn (string $case): bool => $of($case, 'net_cash') !== null
            && array_filter(['net_cash', 'lowest_cash', 'profit'], static fn (string $name): bool => $of($case, $name) !== $of('base', $name)) === [];

        return ($way['cases_in_order'] ?? null) === false || $isAsPlanned('worst') || $isAsPlanned('best');
    }

    /**
     * The ways that were not chosen and bring more than the one that was. It is said beside the outcome and decides
     * nothing: there may be a reason to go the other way.
     *
     * @return list<array{said: array<string, mixed>, needs: list<string>}>
     */
    private static function bringMore(array $content, array $figures): array
    {
        $said = [];
        $of = static fn (string $way, string $name): ?string => $figures['alternatives'][$way]['cases']['base']['figures'][$name]['value'] ?? null;

        foreach ($content['alternatives'] as $way) {
            foreach ($way['key'] === $figures['chosen'] ? [] : ['npv', 'net_cash'] as $name) {
                [$its, $ours] = [$of($way['key'], $name), $of($figures['chosen'], $name)];

                if ($its !== null && $ours !== null && bccomp($its, $ours, 3) > 0) {
                    $currency = ' '.$figures['alternatives'][$way['key']]['currency'];
                    $said[] = ['said' => Said::of('strategy_chances.beside.brings_more', [
                        'way' => $way['title'], 'measure' => Said::of('strategy_chances.measures.'.$name), 'its' => $its.$currency, 'ours' => $ours.$currency,
                    ])->toKept(), 'needs' => []];

                    break;
                }
            }
        }

        return $said;
    }

    /** Null where nothing can be told of it. */
    private static function isMet(array $figures, array $one): ?bool
    {
        $value = self::decides($figures, $one['measure']);

        if ($value === null) {
            $why = $figures['alternatives'][$figures['chosen'] ?? '']['cases']['base']['figures'][$one['measure']]['meta']['why'] ?? null;

            // It was worked out, and the answer is that it does not happen within the plan.
            if (in_array($why, ['never_within_the_plan', 'never_covers_its_costs'], true)) {
                return false;
            }

            if ($why !== 'nothing_was_out') {
                return null;
            }

            // Money that was never out is back from the beginning.
            $value = '0';
        }

        return (($one['at_least'] ?? null) === null || bccomp($value, $one['at_least'], 6) >= 0) && (($one['at_most'] ?? null) === null || bccomp($value, $one['at_most'], 6) <= 0);
    }

    /**
     * The most money that is out at once, in whichever case takes the most. Not known where one of them is not.
     *
     * @return array{amount: string, currency: string}|null
     */
    private static function needed(?array $chosen): ?array
    {
        $most = MoneyOut::in($chosen['cases'] ?? [])->most();

        return $most === null ? null : ['amount' => $most, 'currency' => $chosen['currency']];
    }

    /**
     * @param  array<string, string|array{en: string, ar: string}>  $with
     * @return array{key: string, said: array<string, mixed>, needs: list<string>}
     */
    private static function said(string $key, array $with = []): array
    {
        return ['key' => $key, 'said' => Said::of('strategy_chances.gaps.'.$key, $with)->toKept(), 'needs' => []];
    }
}
