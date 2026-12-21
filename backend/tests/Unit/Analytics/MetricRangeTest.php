<?php

declare(strict_types=1);

namespace Tests\Unit\Analytics;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Money\Money;
use Brick\Math\BigDecimal;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A figure known only to lie between two bounds — V4 §4's R4.13.
 *
 * The requirement arrives with §21's penalty exposure: a rule that gives a band, or two mutually
 * exclusive rules that bound a figure between them. A band is not a number, and the two ways of
 * pretending it is are both wrong — the midpoint publishes a figure nobody computed, either bound
 * publishes one true at one end only.
 *
 * A unit test in spirit: no database, no fixtures, nothing but the value object. It extends the
 * application's `TestCase` only because `Money::of()` reads each currency's precision from config
 * and so needs the container booted — `Money::of('500.000', 'KWD')` against a bare PHPUnit case
 * answers "Target class [config] does not exist".
 */
final class MetricRangeTest extends TestCase
{
    #[Test]
    public function a_range_carries_both_bounds_and_no_value(): void
    {
        $metric = Metric::range(
            Money::of('500.000', 'AED'),
            Money::of('2000.000', 'AED'),
            'The rule gives a band between two and eight per cent of the understatement.',
        );

        $payload = $metric->jsonSerialize();

        self::assertSame('range', $payload['state']);

        // Two decimals, because AED takes two. Currency precision is per currency and never a
        // global two or three — the same rule the rest of the money layer follows.
        self::assertSame('500.00', $payload['low']);
        self::assertSame('2000.00', $payload['high']);

        // The number that is not there is the point. A client reading `value` gets null and must
        // say so, rather than rendering a midpoint nobody computed.
        self::assertNull($payload['value']);
        self::assertNull($metric->decimal());
    }

    #[Test]
    public function the_currency_and_its_precision_travel_once(): void
    {
        // A band spanning two currencies is refused at construction, so one of each is the truth.
        $payload = Metric::range(Money::of('500.000', 'KWD'), Money::of('900.000', 'KWD'), 'b')->jsonSerialize();

        self::assertSame('KWD', $payload['currency']);
        self::assertSame(3, $payload['decimals'], 'KWD takes three decimals, not a global two');
    }

    #[Test]
    public function two_currencies_are_refused_rather_than_reconciled(): void
    {
        /*
         * A band from 500 AED to 400 KWD is not a band — it is two figures that were never
         * comparable. Converting one silently would publish a rate nobody chose, on a date nobody
         * named, inside a figure labelled as a bound.
         */
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/cannot span two currencies/');

        Metric::range(Money::of('500.00', 'AED'), Money::of('400.000', 'KWD'), 'b');
    }

    #[Test]
    public function the_bounds_are_ordered_whichever_way_they_arrive(): void
    {
        // A caller with them the wrong way round would otherwise publish a band that reads
        // backwards, and nothing downstream would notice.
        $metric = Metric::range(Money::of('2000.00', 'AED'), Money::of('500.00', 'AED'), 'b');

        self::assertSame('500.00', $metric->lowDecimal());
        self::assertSame('2000.00', $metric->highDecimal());
    }

    #[Test]
    public function a_range_is_an_estimate_in_substance(): void
    {
        /*
         * It exists because the exact figure is not known, so a client that badged estimates and
         * not bands would badge the *less* certain of the two as the more certain.
         */
        $metric = Metric::range(BigDecimal::of('1'), BigDecimal::of('9'), 'b');

        self::assertTrue($metric->isEstimated());
        self::assertTrue($metric->isRange());

        /*
         * And yet NOT available, which is the whole reason a fourth state was safe to add.
         * `isAvailable()` is the question every existing caller asks before reaching for
         * `$metric->value`, and a range has no value. Answering true here would hand each of them
         * a null and let it be read as nought — on both clients and in every exporter. So a caller
         * that has not been taught about bands treats one as nothing to show, and the callers that
         * have been taught ask `isRange()` instead.
         */
        self::assertFalse($metric->isAvailable());

        // And an ordinary estimate is not a range.
        self::assertFalse(Metric::estimated(BigDecimal::of('4'), 'b')->isRange());
    }

    #[Test]
    public function a_range_always_says_where_its_ends_came_from(): void
    {
        // Required by the signature. A band with no account of where its ends came from is a band
        // a reader cannot weigh — the same reason an estimate carries one.
        $payload = Metric::range(
            BigDecimal::of('1'),
            BigDecimal::of('9'),
            'Two rules bound it.',
            basisAr: 'تحدّه قاعدتان.',
        )->jsonSerialize();

        self::assertSame('Two rules bound it.', $payload['basis']);
        self::assertSame('تحدّه قاعدتان.', $payload['basis_ar']);
    }

    #[Test]
    public function adding_meta_does_not_drop_the_bounds(): void
    {
        /*
         * `withMeta()` rebuilds the envelope, and the named arguments in it were added after a
         * positional version silently moved three fields. Dropping the bounds here would turn a
         * range into a valueless figure the moment anything annotated it — the same class of bug,
         * one state later.
         */
        $metric = Metric::range(Money::of('500.00', 'AED'), Money::of('900.00', 'AED'), 'b')
            ->withMeta(['rules' => 2]);

        self::assertSame('500.00', $metric->lowDecimal());
        self::assertSame('900.00', $metric->highDecimal());
        self::assertSame('range', $metric->state);
        self::assertSame(['rules' => 2], $metric->meta);
    }

    #[Test]
    public function the_other_states_carry_no_bounds(): void
    {
        foreach ([
            Metric::ok(BigDecimal::of('4')),
            Metric::estimated(BigDecimal::of('4'), 'b'),
            Metric::unavailable('missing_exchange_rate'),
        ] as $metric) {
            $payload = $metric->jsonSerialize();

            self::assertArrayNotHasKey('low', $payload, $metric->state);
            self::assertArrayNotHasKey('high', $payload, $metric->state);
            self::assertFalse($metric->isRange(), $metric->state);
        }
    }

    #[Test]
    public function every_state_is_declared_in_one_list(): void
    {
        // The list is what the coverage test walks to reach both clients' dictionaries. A state
        // added to the class and not to the list reaches an owner as a raw machine word.
        self::assertSame(
            [Metric::OK, Metric::ESTIMATED, Metric::RANGE, Metric::UNAVAILABLE],
            Metric::STATES,
        );
    }
}
