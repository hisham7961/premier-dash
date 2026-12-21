<?php

declare(strict_types=1);

namespace App\Domain\Legal\Obligations;

use App\Domain\Legal\Rules\RuleEvaluator;
use App\Models\LegalObligation;
use App\Models\LegalObligationContribution;
use Illuminate\Support\Collection;

/**
 * What a merged obligation's applicability is, given what each rule said on its own — V4 §15.
 *
 * §15 asks that several activities' obligations be merged "without repeating them". Once they are
 * one row, one question has to be answered: the general VAT rule says the return is owed and the
 * cosmetics rule cannot be evaluated — what does the obligation say?
 *
 * ## The order, and why
 *
 * `yes` beats `unknown` beats `no`.
 *
 * **A `yes` wins outright.** If any approved rule requires the filing, it is required. Another rule
 * being silent about it, or not reaching it, does not undo that — a cosmetics rule that says
 * nothing about VAT returns is not an argument that no VAT return is due.
 *
 * **An `unknown` beats a `no`.** This is the half that matters, and it is §9's rule restated: there
 * is to be "no implicit conversion of unknown to not applicable". A rule that could not be
 * evaluated has not established that the entity is outside the law's reach; combining it with a
 * rule that answered `no` and calling the result `no` would be exactly that conversion, reached by
 * arithmetic instead of by a decision.
 *
 * **Only an unbroken wall of `no` is a `no`.** Every rule that could speak said the law does not
 * reach this entity for this period, and none of them was unable to tell — which is the one shape
 * that honestly supports `not_applicable`.
 *
 * ## What decides the row's own rule columns
 *
 * `legal_obligations.legal_rule_id` and `determined_rule_version_id` name the rule whose answer the
 * obligation's applicability actually is: the first contribution, in the order below, that answered
 * what the merge concluded. Not the newest, and not the one the engine happened to evaluate last.
 * An obligation reading `yes` whose cited version answered `no` would be unexplainable, and §9
 * requires the status to be reproducible from what is stored.
 *
 * Ties inside the winning answer are broken by the lowest contribution id — the one recorded first.
 * Arbitrary, and deliberately deterministic: two rules that both say yes are both cited on their own
 * lines, and which of them the row names changes nothing about what is owed.
 */
final class ObligationMerge
{
    /**
     * Strongest first. A rule's answer earlier in this list decides the obligation.
     *
     * @var list<string>
     */
    public const PRECEDENCE = [RuleEvaluator::YES, RuleEvaluator::UNKNOWN, RuleEvaluator::NO];

    /**
     * The merged answer, and the contribution that is it.
     *
     * @param  iterable<LegalObligationContribution>  $contributions
     * @return array{0: string, 1: ?LegalObligationContribution}
     */
    public static function decide(iterable $contributions): array
    {
        /** @var Collection<int, LegalObligationContribution> $lines */
        $lines = $contributions instanceof Collection
            ? $contributions
            : new Collection(is_array($contributions) ? $contributions : iterator_to_array($contributions));

        if ($lines->isEmpty()) {
            // No rule has spoken. Not a `no`: nobody has said the law does not reach this entity,
            // and §9's prohibition on converting unknown into not-applicable is the whole point.
            return [RuleEvaluator::UNKNOWN, null];
        }

        foreach (self::PRECEDENCE as $answer) {
            $deciding = $lines
                ->filter(static fn (LegalObligationContribution $line): bool => $line->applicability === $answer)
                ->sortBy('id')
                ->first();

            if ($deciding instanceof LegalObligationContribution) {
                return [$answer, $deciding];
            }
        }

        // A stored answer outside §9's three. The CHECK constraint refuses one, so this is a row
        // changed outside this platform; `unknown` rather than a throw, because one corrupted line
        // should make one obligation unknown rather than abort an entity's whole evaluation.
        return [RuleEvaluator::UNKNOWN, null];
    }

    /**
     * The compliance status an answer implies — the one owner of that mapping.
     *
     * `pending` for a duty that applies: something is owed and nothing proves it was done. Never
     * `compliant`, whatever the answer — §9 is explicit that compliance needs evidence, and a rule
     * reading `yes` is evidence that the duty exists, not that it was discharged.
     *
     * Here rather than on the engine because the merge can change the answer after the engine has
     * decided what this rule alone implied, and a row left saying `not_applicable` under an
     * applicability of `yes` is refused by `legal_obligations_not_applicable_rests_on_a_no`. Two
     * copies of this mapping would drift, and the way that would show is an obligation whose status
     * disagreed with its own applicability.
     */
    public static function statusFor(string $answer): string
    {
        return match ($answer) {
            RuleEvaluator::NO => LegalObligation::NOT_APPLICABLE,
            RuleEvaluator::YES => LegalObligation::PENDING,
            default => LegalObligation::UNKNOWN,
        };
    }

    /**
     * Every activity the contributing rules read, deduplicated, in order.
     *
     * §15: "the merged obligation records every contributing activity". A rule that reads no
     * activity fact contributes none, and is not reported as having contributed an empty one.
     *
     * @param  iterable<LegalObligationContribution>  $contributions
     * @return list<string>
     */
    public static function activities(iterable $contributions): array
    {
        $codes = [];

        foreach ($contributions as $line) {
            if ($line->activity_code === LegalObligationContribution::NO_ACTIVITY) {
                continue;
            }

            $codes[$line->activity_code] = true;
        }

        $all = array_keys($codes);
        sort($all);

        return $all;
    }
}
