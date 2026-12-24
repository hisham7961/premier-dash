<?php

declare(strict_types=1);

namespace Tests\Unit\Intelligence;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\Feasibility\CapitalAsk;
use App\Domain\Intelligence\Feasibility\CapitalOrder;
use App\Domain\Intelligence\Feasibility\LaidCapital;
use App\Domain\Money\Money;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** In what order needs for capital are met and how far a sum goes, by examples worked out on paper. */
final class CapitalOrderTest extends TestCase
{
    #[Test]
    public function the_higher_score_is_first_and_a_smaller_one_fits_where_a_larger_one_does_not(): void
    {
        // Of 1,000: 600 for the best leaves 400, 500 is too much, 400 takes the rest.
        $laid = $this->lay([$this->ask(1, '500', '60'), $this->ask(2, '600', '90', most: '700'), $this->ask(3, '400', '10', most: '450')], '1000');

        $this->assertSame([[2, 'fits', '400.000'], [1, 'too_much', null], [3, 'fits', '0.000']], array_map(static fn (LaidCapital $one): array => [$one->key, $one->state, $one->left?->decimal()], $laid));
        // If both go worse 150 is missing at the end.
        $this->assertSame(['300.000', '-150.000'], [$laid[0]->leftAtWorst->decimal(), $laid[2]->leftAtWorst->decimal()]);
    }

    #[Test]
    public function the_worse_case_is_not_told_from_where_one_of_them_did_not_say(): void
    {
        $laid = $this->lay([$this->ask(1, '100', '90'), $this->ask(2, '100', '80', most: '200')], '1000');

        $this->assertSame([null, null], array_map(static fn (LaidCapital $one) => $one->leftAtWorst, $laid));
    }

    #[Test]
    public function what_another_waits_for_is_first_and_what_waits_for_a_missing_one_says_so(): void
    {
        $laid = $this->lay([$this->ask(1, '100', '90', after: [2]), $this->ask(2, '100', '10'), $this->ask(3, '100', '99', after: [44])], null);
        $this->assertSame([[2, 'fits', []], [1, 'fits', []], [3, 'waits_for', [44]]], self::told($laid));
        $this->assertNull($laid[0]->left);

        $laid = $this->lay([$this->ask(1, '100', '90', after: [2]), $this->ask(2, '5000', '10')], '1000');
        $this->assertSame([[2, 'too_much', []], [1, 'waits_for', [2]]], self::told($laid));

        $laid = $this->lay([$this->ask(1, '100', '90', after: [2]), $this->ask(2, '100', '10', after: [1])], '1000');
        $this->assertSame([[1, 'waits_in_a_circle', [2]], [2, 'waits_in_a_circle', [1]]], self::told($laid));
    }

    #[Test]
    public function one_investment_is_taken_once_and_two_against_each_other_do_not_both_stand(): void
    {
        $laid = $this->lay([
            $this->ask(1, '300', '90', sameAs: [2]), $this->ask(2, '300', '80', sameAs: [1]), $this->ask(3, '100', '70', notBeside: [1]), $this->ask(4, '100', '95', isBlocked: true), $this->ask(5, '100', '60', after: [2]),
        ], '1000');

        $this->assertSame([[4, 'blocked', []], [1, 'fits', []], [2, 'counted_with', [1]], [3, 'not_beside', [1]], [5, 'fits', []]], self::told($laid));
        $this->assertSame('600.000', $laid[4]->left->decimal());
    }

    #[Test]
    public function one_nobody_knows_the_need_of_takes_nothing_and_has_no_part_in_a_sum(): void
    {
        $unknown = new CapitalAsk(1, Metric::missing(Unavailable::NOBODY_RECORDED_IT, 'Nobody said', 'لم يقل أحد'), score: '99');
        $laid = $this->lay([$unknown, $this->ask(2, '1000', '10')], '1000');
        $this->assertSame([[1, 'need_not_known', []], [2, 'fits', []]], self::told($laid));

        $this->assertFalse(CapitalOrder::together([$laid[1]->need, $laid[0]->need], 'KWD')->isAvailable());
        $this->assertSame('2000.000', CapitalOrder::together([$laid[1]->need, $laid[1]->need], 'KWD')->decimal());
    }

    /** @param  list<CapitalAsk>  $asks @return list<LaidCapital> */
    private function lay(array $asks, ?string $available): array
    {
        return app(CapitalOrder::class)->lay($asks, 'KWD', $available === null ? null : Money::of($available, 'KWD'), CarbonImmutable::parse('2026-07-01'));
    }

    private function ask(int $key, string $need, string $score, ?string $most = null, array $after = [], array $notBeside = [], array $sameAs = [], bool $isBlocked = false): CapitalAsk
    {
        return new CapitalAsk($key, Metric::ok(Money::of($need, 'KWD')), $most === null ? null : Metric::ok(Money::of($most, 'KWD')), score: $score, after: $after, notBeside: $notBeside, sameAs: $sameAs, isBlocked: $isBlocked);
    }

    /** @param  list<LaidCapital>  $laid */
    private static function told(array $laid): array
    {
        return array_map(static fn (LaidCapital $one): array => [$one->key, $one->state, $one->because], $laid);
    }
}
