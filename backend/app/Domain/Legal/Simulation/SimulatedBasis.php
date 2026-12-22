<?php

declare(strict_types=1);

namespace App\Domain\Legal\Simulation;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Money\Money;
use Brick\Math\BigDecimal;

/**
 * The sentence every simulated legal or tax figure carries — V4 R20.24.
 *
 * *"Every simulated figure carries the simulated basis in Arabic and English so the clients badge it
 * as estimated."* V3's simulator already guarantees that for the six financial figures, with one
 * sentence written once. §20 adds four more blocks — legal consequences, tax, risk and cost — and
 * the requirement is that they carry **the same** badge, not a second one that reads slightly
 * differently in the second language.
 *
 * ## Why the sentence is restated here rather than imported
 *
 * `SimulationEngine::BASIS` and `BASIS_AR` (in `Domain\Intelligence\WhatIf`) are the originals.
 * `ARCHITECTURE.md` §2 gives Legal a dependency on `Access`, `Approvals` and `Money` and on nothing
 * else, and reaching into the analytics engine for a string would be a real module dependency bought
 * for a sentence — which is the argument `RiskVocabulary` makes about `Stratum` and `Finding`, and
 * it is the same argument.
 *
 * `SimulatedBasisTest` closes the gap the import would have closed, from outside both modules: it
 * compares these two constants against the ones they restate and fails on any drift in either
 * direction. A badge that said one thing on the finance column and another on the tax column would
 * be worse than no badge at all, because only half the readers could see the discrepancy.
 *
 * ## And the clause §20 adds
 *
 * A simulated financial figure is a supposition about money. A simulated **legal** consequence is a
 * supposition about what somebody must do, and the owner's standing rule is that a simulated
 * outcome is never presented as a decided one. So every legal block carries the V3 sentence plus
 * {@see SimulatedBasis::NOT_DECIDED} — an obligation this platform supposes is not an obligation
 * anybody owes, and nothing here is a filing, a liability or a registration.
 */
final class SimulatedBasis
{
    /**
     * V3's basis sentence, verbatim. Held to the original by `SimulatedBasisTest`.
     *
     * Do not edit this without editing `SimulationEngine::BASIS`; the test fails either way round,
     * which is the point.
     */
    public const SIMULATED = 'Simulated: this period\'s measured figures with the stated assumptions applied. Not an accounting figure, and not a forecast of a future period.';

    public const SIMULATED_AR = 'محاكاة: أرقام هذه المدة المقاسة بعد تطبيق الافتراضات المذكورة. ليست رقماً محاسبياً ولا توقّعاً لمدة قادمة.';

    /** What §20 adds to the badge on a legal block, because a supposed duty is not a duty. */
    public const NOT_DECIDED = 'Supposed, not decided: no obligation here is owed, no registration '
        .'here exists, nothing here is a filing or a posted liability, and no record outside this '
        .'scenario has changed.';

    public const NOT_DECIDED_AR = 'مفترَض لا مقرَّر: لا التزام هنا واجب، ولا تسجيل هنا قائم، ولا شيء '
        .'منه إقرار أو التزام مُرحَّل، ولم يتغيّر أي سجل خارج هذا السيناريو.';

    /** The whole badge a legal, tax, risk or cost figure carries. */
    public static function legal(): string
    {
        return self::SIMULATED.' '.self::NOT_DECIDED;
    }

    public static function legalAr(): string
    {
        return self::SIMULATED_AR.' '.self::NOT_DECIDED_AR;
    }

    /**
     * A simulated legal or tax figure, badged.
     *
     * `Metric::estimated` rather than `ok`, always and without an option to say otherwise. A §20
     * figure that came back `ok` would be badged by both clients as measured, and the clients are
     * right to do that — which is why the decision is made here once rather than at each call site.
     *
     * @param  array<string, mixed>  $meta
     */
    public static function estimated(Money|BigDecimal|int $value, array $meta = []): Metric
    {
        return Metric::estimated($value, self::legal(), $meta, self::legalAr());
    }

    /**
     * A simulated figure inside a stated range, badged.
     *
     * R20.20 asks for a range "where a single figure would overstate precision", and a range is not
     * an availability: `Metric::isAvailable()` is false for `RANGE`, deliberately, so a caller
     * cannot read `->money()` off one and get a point estimate that was never claimed.
     *
     * @param  array<string, mixed>  $meta
     */
    public static function range(Money|BigDecimal|int $low, Money|BigDecimal|int $high, array $meta = []): Metric
    {
        return Metric::range($low, $high, self::legal(), $meta, self::legalAr());
    }

    /**
     * A figure this scenario cannot produce, named rather than stood in for.
     *
     * The owner's rule, carried into the one place a simulator is tempted to break it: *"Never
     * represent unavailable information as zero."* A withholding rate nobody has approved is not
     * nought per cent, a formation cost nobody has researched is not free, and an obligation list
     * nobody has written is not an absence of obligations.
     *
     * @param  array<string, mixed>  $meta
     */
    public static function unavailable(string $reason, string $detail, string $detailAr, array $meta = []): Metric
    {
        return Metric::unavailable($reason, $detail, $meta, $detailAr);
    }

    /** No approved rule speaks to this, which is the commonest hole in a §20 answer. */
    public static function noCoverage(string $detail, string $detailAr): Metric
    {
        return self::unavailable(Unavailable::NO_LEGAL_COVERAGE, $detail, $detailAr);
    }
}
