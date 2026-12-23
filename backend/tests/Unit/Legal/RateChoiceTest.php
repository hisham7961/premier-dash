<?php

declare(strict_types=1);

namespace Tests\Unit\Legal;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Legal\Rules\RuleInputs;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Tax\RateDecision;
use App\Domain\Legal\Tax\TaxCurrency;
use App\Domain\Legal\Tax\TaxType;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\DecidesWithoutADatabase;
use Tests\TestCase;

/**
 * Which rate a sale falls under, where that hangs on how much the seller turned over.
 *
 * Only the choice is asked here, about one sale and two invented rates. How the sales are read from
 * the mirror and put together has tests of its own, with a database.
 */
final class RateChoiceTest extends TestCase
{
    use DecidesWithoutADatabase;

    /** @return iterable<string, array{0: ?string, 1: string, 2: ?string, 3: ?string}> the turnover, what is settled, the rate, and the tax on 1,000 */
    public static function roundTheLimit(): iterable
    {
        yield 'a thousandth below it' => ['12344.999', RateDecision::DECIDED, '3', '30.000'];
        yield 'exactly on it' => ['12345.000', RateDecision::DECIDED, '7', '70.000'];
        yield 'a thousandth above it' => ['12345.001', RateDecision::DECIDED, '7', '70.000'];
        yield 'a turnover nobody recorded' => [null, RateDecision::NOT_SETTLED, null, null];
    }

    #[Test]
    #[DataProvider('roundTheLimit')]
    public function the_limit_belongs_to_one_of_two_rates(?string $turnover, string $state, ?string $rate, ?string $tax): void
    {
        $chosen = self::chosen($turnover, ['small' => ['3', '<'], 'ordinary' => ['7', '>=']]);

        self::assertSame([$state, $rate, $tax], [$chosen['state'], $chosen['rate'], $chosen['tax']->money()?->toResponseString()]);
        self::assertSame($turnover === null ? ['small', 'ordinary'] : [], array_keys($chosen['gaps']), 'the rules that could not answer are not the ones named');

        if ($turnover === null) {
            self::assertSame(Metric::UNAVAILABLE, $chosen['tax']->state);
            self::assertSame(['turnover'], $chosen['gaps']['small']['inputs_unanswered']);
        }
    }

    /** One word too many in a rule, and the seller who turned over exactly that much has two rates. */
    #[Test]
    public function two_rates_that_both_claim_the_limit_settle_nothing_on_it(): void
    {
        $both = ['small' => ['3', '<='], 'ordinary' => ['7', '>=']];

        self::assertSame(['3', '7'], [self::chosen('12344.999', $both)['rate'], self::chosen('12345.001', $both)['rate']]);

        $onIt = self::chosen('12345.000', $both);
        self::assertSame([RateDecision::SEVERAL_RATES_APPLY, null, null], [$onIt['state'], $onIt['rate'], $onIt['tax']->value]);

        foreach (['small', 'ordinary'] as $rule) {
            self::assertStringContainsString($rule, $onIt['reason']);
            self::assertStringContainsString($rule, $onIt['reason_ar']);
        }
    }

    /**
     * What is chosen for one sale of 1,000 dinars.
     *
     * @param  array<string, array{0: string, 1: string}>  $rates  each rate, and which side of the limit it is for
     * @return array<string, mixed>
     */
    private static function chosen(?string $turnover, array $rates): array
    {
        $rules = [];
        $known = [];

        foreach ($rates as $key => [$rate, $operator]) {
            $version = self::inventedRule(
                RuleOutcome::RATE,
                ['rate' => $rate, 'unit' => 'percent', 'tax' => TaxType::VAT],
                expression: ['compare' => ['input' => 'turnover', 'op' => $operator, 'value' => '12345']],
                inputs: ['turnover' => ['type' => RuleInputs::DECIMAL, 'source' => RuleInputs::FROM_SUPPLIED, 'unit' => 'currency:KWD']],
            )->forceFill(['id' => count($rules) + 1])->setRelation('packVersion', null);

            $rules[] = [(new LegalRule)->forceFill(['key' => $key, 'kind' => RuleOutcome::RATE, 'title' => $key, 'title_ar' => $key]), $version];
            $known[$version->id] = $turnover === null ? [] : ['turnover' => ['value' => $turnover, 'unit' => 'currency:KWD']];
        }

        $sale = [
            'attributes' => [], 'lines' => 1, 'kind_not_said' => 0, 'ids' => [],
            'rows' => [['amount' => '1000.000', 'with_tax' => null, 'code' => 'KWD', 'date' => '2026-02-10', 'company_id' => 1]],
        ];
        $in = TaxCurrency::ofTheBooks('KWD', '2026-03-31');

        /** @var list<array{0: LegalRule, 1: LegalRuleVersion}> $rules */
        return (fn (): array => $this->decide($sale, $this->ratesAmong($rules), [], [], [], $known, $in, null))->call(new RateDecision);
    }
}
