<?php

declare(strict_types=1);

namespace App\Domain\Legal\Rules;

use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;

/**
 * "The three largest" — the stated end of an order, and the cut it is taken at.
 *
 * `any_in` and `all_in` ask a question of a whole set. A statute often asks one of a *part* of it,
 * named by rank: the three largest shareholders, the earliest filing, the two smallest holdings.
 * Expressing that needs two things nothing in {@see RuleExpression} carried before — a stated
 * ordering, and an answer to what happens when the order runs out at exactly the place the rule
 * cuts it.
 *
 * ## Why a tie is not a detail
 *
 * Four shareholders holding 25% each, and a rule reading "the three largest". There is no such
 * three. Any three of the four is as largest as any other, and a program that answered has picked
 * one — by insertion order, by primary key, by whatever `usort` happens to do with equal elements.
 * Nothing in the record states an order among equals, so **an order among equals would be this
 * engine's invention**, and a verdict resting on it is not reproducible: re-run it after an
 * unrelated edit reorders the rows and it may answer the other way.
 *
 * The owner's rule is "never fabricate", and §9's is "no implicit conversion of unknown". Picking
 * three of four tied rows is both at once, so this class does neither. It computes what *every*
 * admissible selection would answer, and gives an answer only where they agree.
 *
 * ## The cut, stated once
 *
 * Sort by position, best end first. Take `k` places. The value at place `k` is the **cut**, and it
 * partitions the record into three parts:
 *
 * - **certain** — strictly better than the cut. Every admissible selection contains all of them.
 * - **tied** — equal to the cut. `places = k - |certain|` of these are selected and which ones is
 *   not stated. By construction `1 <= places <= |tied|`, because the entry at place `k` is itself
 *   tied at the cut.
 * - the rest, which no admissible selection contains.
 *
 * When `places == |tied|` the tie is harmless: every tied entry is selected and the selection is
 * unique after all. When `places < |tied|` there are genuinely several selections, and the question
 * becomes whether they agree.
 *
 * ## Agreement, in closed form
 *
 * Enumerating the selections is `C(t, places)` and would be unaffordable and unnecessary. Both
 * questions this grammar may ask of a selection are membership questions, so only the *counts*
 * matter: how many certain entries are in the list, and how many tied ones are. See
 * {@see self::everySelectionAnswers()} for the four inequalities that follow, each with its
 * argument.
 *
 * ## It states the tie even when it answers
 *
 * `certainly_selected`, `tied_at_the_cut` and `places_left_at_the_cut` go into the trace on every
 * evaluation, agreement or not. A reader who gets a determinate answer out of a tied record is
 * owed the knowledge that it was tied — the answer survived the tie rather than never having met
 * one.
 *
 * **Counts, never positions and never members.** A tied shareholding is a shareholding, and a
 * trace is stored in `legal_obligations.applicability_reason` and served to any holder of
 * `legal.view`. The same line `RuleEvaluator::runSetMembership()` holds, held here for the same
 * reason.
 */
final class Ordering
{
    /** The largest first: "the three largest shareholders". */
    public const FROM_HIGHEST = 'highest';

    /** The smallest first: "the earliest expiry", "the two smallest holdings". */
    public const FROM_LOWEST = 'lowest';

    /** @var list<string> */
    public const ENDS = [self::FROM_HIGHEST, self::FROM_LOWEST];

    /**
     * Places a rule may take.
     *
     * A statute names a handful — three largest, two smallest, the first one. A rule asking for
     * five hundred is asking a question about the whole set, which `any_in` and `all_in` already
     * answer without needing an order at all.
     */
    public const MAX_PLACES = 50;

    /**
     * The three parts of a record cut at place `k`, as counts and as the two membership tallies.
     *
     * Returns `null` when a position could not be ordered against the others, which the caller
     * reports as a refusal rather than guessing at the order.
     *
     * @param  list<array{member: string, position: string}>  $entries
     * @param  list<mixed>  $values  the literals the rule asks membership of
     * @return array{certain: int, certain_in_the_list: int, tied: int, tied_in_the_list: int, places: int, selected: int}|null
     */
    public static function cut(array $entries, string $end, int $take, string $memberType, array $values): ?array
    {
        $positions = [];

        foreach ($entries as $index => $entry) {
            try {
                $positions[$index] = BigDecimal::of($entry['position']);
            } catch (MathException) {
                return null;
            }
        }

        $order = array_keys($positions);

        // Sorted by position ONLY, never by anything that would break a tie. A comparator that
        // fell back on the member name, the index or the insertion order would make the tie
        // invisible — the selection would come out stable and look settled, and the whole of this
        // class's argument would be silently undone. Ties stay ties; `usort` may leave them in any
        // order and nothing below reads that order.
        usort($order, static fn (int $a, int $b): int => $end === self::FROM_HIGHEST
            ? $positions[$b]->compareTo($positions[$a])
            : $positions[$a]->compareTo($positions[$b]));

        // "The three largest" of two entries is both of them: the record is short, not ambiguous,
        // and no order has to be invented to say so. Capped rather than refused, and the trace
        // publishes `selected` so a reader sees it was fewer than the rule asked for.
        $selected = min($take, count($order));
        $cut = $positions[$order[$selected - 1]];

        $certain = 0;
        $certainInTheList = 0;
        $tied = 0;
        $tiedInTheList = 0;

        foreach ($order as $index) {
            $comparison = $positions[$index]->compareTo($cut);
            $better = $end === self::FROM_HIGHEST ? $comparison > 0 : $comparison < 0;
            $inTheList = self::isInTheList($entries[$index]['member'], $memberType, $values);

            if ($better) {
                $certain++;
                $certainInTheList += $inTheList ? 1 : 0;

                continue;
            }

            if ($comparison === 0) {
                $tied++;
                $tiedInTheList += $inTheList ? 1 : 0;
            }
        }

        return [
            'certain' => $certain,
            'certain_in_the_list' => $certainInTheList,
            'tied' => $tied,
            'tied_in_the_list' => $tiedInTheList,
            'places' => $selected - $certain,
            'selected' => $selected,
        ];
    }

    /**
     * What every admissible selection answers, or `null` when they disagree.
     *
     * Write `c` for the certain entries, `ci` of which are in the list; `t` for the tied, `ti` of
     * which are; and `p` for the places left at the cut, so each selection is the `c` certain
     * entries plus some `p`-subset of the tied.
     *
     * **`any`** — is any selected entry in the list?
     *
     * - Yes for every selection when `ci > 0`: the entries in the list are selected whatever the
     *   tie does. Also when `t - ti < p`: there are not enough out-of-list tied entries to fill
     *   the places, so every selection is forced to take one that is in the list.
     * - No for every selection when `ci = 0` and `ti = 0`: nothing selectable is in the list.
     * - Otherwise one selection says yes and another says no.
     *
     * **`all`** — is every selected entry in the list?
     *
     * - Yes for every selection when `ci = c` and `ti = t`: everything selectable is in the list.
     * - No for every selection when `ci < c` — a certain entry is outside it — or when `ti < p`:
     *   there are not enough in-list tied entries to fill the places, so every selection is forced
     *   to take one that is outside.
     * - Otherwise they disagree.
     *
     * The two are duals and the asymmetry between them is the same one `any_in` and `all_in` have:
     * `any` is settled by a witness and `all` by a counterexample.
     *
     * @param  array{certain: int, certain_in_the_list: int, tied: int, tied_in_the_list: int, places: int, selected: int}  $cut
     * @return 'yes'|'no'|null
     */
    public static function everySelectionAnswers(string $quantifier, array $cut): ?string
    {
        $outOfTheList = $cut['tied'] - $cut['tied_in_the_list'];

        if ($quantifier === RuleExpression::ANY) {
            return match (true) {
                $cut['certain_in_the_list'] > 0 => RuleEvaluator::YES,
                $outOfTheList < $cut['places'] => RuleEvaluator::YES,
                $cut['certain_in_the_list'] === 0 && $cut['tied_in_the_list'] === 0 => RuleEvaluator::NO,
                default => null,
            };
        }

        return match (true) {
            $cut['certain_in_the_list'] < $cut['certain'] => RuleEvaluator::NO,
            $cut['tied_in_the_list'] < $cut['places'] => RuleEvaluator::NO,
            $outOfTheList === 0 => RuleEvaluator::YES,
            default => null,
        };
    }

    /**
     * Whether a selection is stated at all, or only narrowed to several.
     *
     * Published in the trace beside the counts, because "the answer survived a tie" and "there was
     * no tie" are different things to have read.
     *
     * @param  array{tied: int, places: int}  $cut
     */
    public static function isTied(array $cut): bool
    {
        return $cut['places'] < $cut['tied'];
    }

    /**
     * Membership of one member against the rule's literals, under the member's declared type.
     *
     * Deliberately not `in_array`: a `country_code` member matches case-insensitively and a
     * `string` one exactly, and that distinction belongs to one place. `RuleEvaluator::compare()`
     * is that place and this asks it — through the evaluator rather than with a second comparison,
     * so `ae` and `AE` cannot come to mean one thing in a set question and another in an ordered
     * one.
     *
     * @param  list<mixed>  $values
     */
    private static function isInTheList(string $member, string $memberType, array $values): bool
    {
        foreach ($values as $candidate) {
            if (RuleEvaluator::membersMatch($memberType, $member, $candidate)) {
                return true;
            }
        }

        return false;
    }
}
