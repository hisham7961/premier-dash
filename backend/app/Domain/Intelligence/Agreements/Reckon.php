<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Agreements;

use App\Domain\Money\Money;
use Brick\Math\BigDecimal;

/**
 * What follows from what was agreed, for what was bought or sold: every line either counts or is left out with its reason,
 * and each does one of the two once. What was worked out and what was credited are two amounts and never become one.
 *
 * It asks nothing and keeps nothing. A term speaks for its own days: what lies before or after it, and between two versions of
 * an agreement, is left out and not given to either.
 */
final class Reckon
{
    public const string OUTSIDE = 'outside_its_days';

    public const string IS_THE_CREDIT = 'is_a_credit';

    public const string CANCELLED = 'cancelled';

    public const string WAITS = 'not_yet';

    public const string ANOTHER_ARTICLE = 'another_article';

    public const string ARTICLE_UNKNOWN = 'article_unknown';

    public const string ANOTHER_COUNTRY = 'another_country';

    public const string COUNTRY_UNKNOWN = 'country_unknown';

    public const string ANOTHER_CHANNEL = 'another_channel';

    public const string ANOTHER_CURRENCY = 'another_currency';

    public const string AMOUNT_UNKNOWN = 'amount_unknown';

    public const string TAX_UNKNOWN = 'tax_unknown';

    public const string PIECES_UNKNOWN = 'pieces_unknown';

    public const string RETURN_KEPT = 'return_does_not_count';

    public const string RETURN_OF_NO_ORDER = 'return_of_no_order';

    /** Why a line was left out, in the order it is asked. */
    public const array WHY = [
        self::OUTSIDE, self::IS_THE_CREDIT, self::CANCELLED, self::WAITS, self::ANOTHER_ARTICLE, self::ARTICLE_UNKNOWN, self::COUNTRY_UNKNOWN, self::ANOTHER_COUNTRY, self::ANOTHER_CHANNEL, self::ANOTHER_CURRENCY,
        self::AMOUNT_UNKNOWN, self::TAX_UNKNOWN, self::PIECES_UNKNOWN, self::RETURN_KEPT, self::RETURN_OF_NO_ORDER,
    ];

    /** Left out because nobody knows, and not because it does not belong: with one of them a result is not sure. */
    private const array NOT_KNOWN = [self::ARTICLE_UNKNOWN, self::COUNTRY_UNKNOWN, self::AMOUNT_UNKNOWN, self::TAX_UNKNOWN, self::PIECES_UNKNOWN, self::RETURN_OF_NO_ORDER];

    /**
     * @param  iterable<Dealt>  $lines  all that is known of the days of `Stretch::of`, and more where there is more
     * @param  list<Credited>  $credits
     * @param  array<string, list<string>>  $because  what else keeps a stretch from being sure, by its first day, as codes of `Period`
     */
    public static function of(Bargain $its, iterable $lines, array $credits, string $from, string $to, string $today, array $because = []): Reckoned
    {
        $stretches = Stretch::of($its, $from, $to, $today);
        [$rests, $out, $outside] = [[], [], []];
        $dayOf = $its->by === Bargain::BY_ORDER ? self::daysOfOrders($its, $lines = [...$lines]) : [];

        foreach ($lines as $line) {
            // Where each order counts alone, what goes back counts with the order it came with, whenever it went back.
            $on = $line->isBack && $its->by === Bargain::BY_ORDER ? $dayOf[$line->takesBack ?? $line->order] ?? ($line->takesBack === null ? $line->on : null) : $line->on;
            $at = $on === null ? null : array_find_key($stretches, static fn (Stretch $one): bool => $on >= $one->from && $on <= $one->to);

            if ($at === null) {
                $outside[] = ['line' => $line, 'why' => self::OUTSIDE];

                continue;
            }

            $why = self::whyNot($its, $line) ?? ($its->by === Bargain::BY_ORDER && $line->isBack && ! isset($dayOf[$line->takesBack ?? $line->order]) ? self::RETURN_OF_NO_ORDER : null);

            if ($why !== null) {
                $out[$at][] = ['line' => $line, 'why' => $why];

                continue;
            }

            $signed = static fn (?string $much): ?string => $much === null ? null : (string) ($line->isBack ? BigDecimal::of($much)->negated() : BigDecimal::of($much));
            $rests[$at][] = ['line' => $line, 'amount' => self::inItsCurrency($its, $line) ? $signed(self::amount($its, $line)) : null, 'pieces' => $signed($line->pieces)];
        }

        return new Reckoned($its, array_map(static fn (Stretch $one, int $at): Period => self::period($its, $one, $rests[$at] ?? [], $out[$at] ?? [], $credits, $because[$one->from] ?? []), $stretches, array_keys($stretches)), $outside);
    }

    /**
     * The day each order or bill counts on that counts at all.
     *
     * @param  list<Dealt>  $lines
     * @return array<string, string>
     */
    private static function daysOfOrders(Bargain $its, array $lines): array
    {
        $days = [];

        foreach ($lines as $line) {
            if (! $line->isBack && self::whyNot($its, $line) === null) {
                $days[$line->order] ??= $line->on;
            }
        }

        return $days;
    }

    /** Why a line counts for nothing here, or null where it counts. */
    public static function whyNot(Bargain $its, Dealt $line): ?string
    {
        $needsAmount = $its->measure === Bargain::AMOUNT || array_any($its->steps, static fn (Step $one): bool => $one->percent !== null);
        $needsPieces = $its->measure === Bargain::PIECES || array_any($its->steps, static fn (Step $one): bool => $one->each !== null);
        $among = static fn (?string $one, array $all): bool => $one !== null && in_array(mb_strtolower($one), array_map(mb_strtolower(...), $all), true);

        return match (true) {
            $line->creditOf !== null => self::IS_THE_CREDIT,
            $line->state === Dealt::CANCELLED => self::CANCELLED,
            $line->state === Dealt::WAITS => self::WAITS,
            $line->article === null && ($its->articles !== null || $its->notArticles !== []) => self::ARTICLE_UNKNOWN,
            ($its->articles !== null && ! $among($line->article, $its->articles)) || $among($line->article, $its->notArticles) => self::ANOTHER_ARTICLE,
            $its->countries !== null && $line->country === null => self::COUNTRY_UNKNOWN,
            $its->countries !== null && ! $among($line->country, $its->countries) => self::ANOTHER_COUNTRY,
            $its->channels !== null && ! $among($line->channel, $its->channels) => self::ANOTHER_CHANNEL,
            $needsAmount && $line->currency === null => self::AMOUNT_UNKNOWN,
            $needsAmount && ! self::inItsCurrency($its, $line) => self::ANOTHER_CURRENCY,
            $needsAmount && self::amount($its, $line) === null => $line->net === null && $line->gross === null ? self::AMOUNT_UNKNOWN : self::TAX_UNKNOWN,
            $needsPieces && $line->pieces === null => self::PIECES_UNKNOWN,
            $line->isBack && $its->lessReturns === false => self::RETURN_KEPT,
            default => null,
        };
    }

    private static function inItsCurrency(Bargain $its, Dealt $line): bool
    {
        return $its->currency !== null && $line->currency === $its->currency;
    }

    private static function amount(Bargain $its, Dealt $line): ?string
    {
        return $its->tax === Bargain::GROSS ? $line->gross : $line->net;
    }

    /**
     * @param  list<array{line: Dealt, amount: ?string, pieces: ?string}>  $rests
     * @param  list<array{line: Dealt, why: string}>  $out
     * @param  list<Credited>  $credits
     * @param  list<string>  $because
     */
    private static function period(Bargain $its, Stretch $stretch, array $rests, array $out, array $credits, array $because): Period
    {
        $sum = static fn (array $of, string $what): BigDecimal => array_reduce($of, static fn (BigDecimal $all, array $one): BigDecimal => $all->plus($one[$what] ?? '0'), BigDecimal::zero());
        [$amount, $pieces] = [$sum($rests, 'amount'), $sum($rests, 'pieces')];
        $reached = $its->steps === [] || $its->by === Bargain::BY_ORDER ? null : Reached::of($its, $amount, $pieces);
        $earned = $reached?->earned;

        if ($its->steps !== [] && $its->by === Bargain::BY_ORDER) {
            $orders = [];

            foreach ($rests as $one) {
                $orders[$one['line']->isBack ? $one['line']->takesBack ?? $one['line']->order : $one['line']->order][] = $one;
            }

            $earned = array_reduce($orders, static fn (BigDecimal $all, array $order): BigDecimal => $all->plus(Reached::of($its, $sum($order, 'amount'), $sum($order, 'pieces'))->earned), BigDecimal::zero());
        }

        $paid = array_values(array_filter($credits, static fn (Credited $one): bool => $one->for >= $stretch->from && $one->for <= $stretch->to && $one->currency === $its->currency));
        $money = $earned === null ? null : Money::of($earned, (string) $its->currency)->rounded();
        $credited = $money === null ? null : array_reduce($paid, static fn (Money $all, Credited $one): Money => $all->plus(Money::of($one->amount, $one->currency)), Money::zero($money->currency));
        $left = $money?->minus($credited);
        $measured = $its->measure === Bargain::AMOUNT ? $amount : $pieces;

        return new Period(
            $stretch, $amount, $pieces, $money, $credited, $left === null ? null : ($left->isPositive() ? $left : Money::zero($left->currency)), $left?->isNegative() === true ? $left->abs() : null, $reached, $rests, $out, $paid,
            [...array_keys(array_filter([
                Period::STILL_RUNS => ! $stretch->isOver, Period::CUT => $stretch->isCut,
                Period::RETURNS_NOT_SAID => $its->lessReturns === null && array_any($rests, static fn (array $one): bool => $one['line']->isBack),
                Period::SOME_UNKNOWN => array_any($out, static fn (array $one): bool => in_array($one['why'], self::NOT_KNOWN, true)),
            ])), ...$because],
            $its->least === null ? null : BigDecimal::max(BigDecimal::zero(), BigDecimal::of($its->least)->minus($measured)),
        );
    }
}
