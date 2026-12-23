<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Tax\PostedTax;
use App\Domain\Legal\Tax\RateBasis;
use App\Domain\Legal\Tax\RateDecision;
use App\Domain\Legal\Tax\TaxRelief;
use App\Domain\Tax\TaxCategory;
use App\Models\Jurisdiction;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsASale;
use Tests\Support\SupersedesAnApprovedRule;
use Tests\Support\WorksOutATax;
use Tests\TestCase;

/**
 * The tax of a business in one part of a country, whose law is mostly the country's.
 *
 * The rules are approved for the country, as such a tax is written. Read by the part alone, every
 * figure of the business would say that no rate is on file. Every rule here is invented.
 */
final class TaxInPartOfACountryTest extends TestCase
{
    use BuildsASale, RefreshDatabase, SupersedesAnApprovedRule, WorksOutATax;

    private Jurisdiction $part;

    protected function setUp(): void
    {
        parent::setUp();

        $this->openTheBooks();
        $this->part = $this->partCalled('AE-DU');
        $this->entity->forceFill(['jurisdiction_id' => $this->part->id])->save();
    }

    #[Test]
    public function the_countrys_rate_reaches_a_part_of_it(): void
    {
        $this->sold('1000.000');
        $rate = $this->vatRate('5');

        $position = $this->position();

        self::assertSame('50.000', $position['figures']['tax_estimated']->decimal());
        self::assertSame([(int) $rate->id], array_column($position['basis']['rates_in_force'], 'rule_version_id'));
    }

    #[Test]
    public function what_a_part_relieves_is_taken_off_the_countrys_rate(): void
    {
        $this->sold('1000.000', category: 'Plain');
        $this->sold('400.000', category: 'Kept in the zone');
        $this->vatRate('5');
        $relief = $this->inThePart(RuleOutcome::EXEMPTION, [
            'scope' => 'Invented relief', 'full' => true, 'treatment' => TaxRelief::EXEMPT,
        ], 'vat.zone', self::onlyFor('Kept in the zone'));

        $position = $this->position();

        self::assertSame('50.000', $position['figures']['tax_estimated']->decimal());
        self::assertSame('400.000', $position['figures']['base_relieved']->decimal());
        self::assertSame([(int) $relief->id], array_column($position['basis']['reliefs_in_force'], 'rule_version_id'));
    }

    #[Test]
    public function two_rates_that_disagree_leave_the_sale_without_a_figure(): void
    {
        $this->sold('1000.000');
        $this->vatRate('5');
        $this->inThePart(RuleOutcome::RATE, ['rate' => '7', 'unit' => 'percent'], 'vat.standard');

        $position = $this->position();

        self::assertSame(RateDecision::SEVERAL_RATES_APPLY, $position['classification']['shapes'][0]['state']);
        self::assertFalse($position['figures']['tax_estimated']->isAvailable());
    }

    #[Test]
    public function a_rule_of_one_name_in_two_places_hides_neither(): void
    {
        // Neither can be asked, for nobody recorded what was sold, and only the country's might
        // charge something else than the rate that did answer.
        $this->sold('1000.000');
        $this->vatRate('5', more: ['publish' => false]);
        $this->vatRate('9', key: 'vat.special', category: 'Special');
        $this->inThePart(RuleOutcome::RATE, ['rate' => '5', 'unit' => 'percent'], 'vat.special', self::onlyFor('Special'));

        $shape = $this->position()['classification']['shapes'][0];

        self::assertSame(RateDecision::NOT_SETTLED, $shape['state']);

        // Each by its own name beside its own percentage, though they stand under one key.
        [$ofTheCountry, $ofThePart] = LegalRule::query()->where('key', 'vat.special')->orderBy('id')->pluck('title')->all();
        self::assertStringContainsString("“\u{2068}{$ofTheCountry}\u{2069}” (9%), “\u{2068}{$ofThePart}\u{2069}” (5%)", (string) $shape['reason']);
    }

    #[Test]
    public function the_law_of_another_part_does_not_reach(): void
    {
        $this->sold('1000.000');
        $this->approvedRule($this->partCalled('AE-AZ'), RuleOutcome::RATE, ['rate' => '5', 'unit' => 'percent'], key: 'vat.standard', packCode: 'FIX.other');

        $estimated = $this->position()['figures']['tax_estimated'];

        self::assertSame(Unavailable::NO_RATE_RULE_IN_FORCE, $estimated->reason);
    }

    #[Test]
    public function the_share_of_tax_on_purchases_is_the_countrys_too(): void
    {
        $this->vatRate('5', more: ['publish' => false]);
        $this->approvedRule(
            $this->place, RuleOutcome::RATE, ['rate' => '40', 'unit' => 'percent', 'tax' => 'vat', 'basis' => RateBasis::INPUT_TAX],
            key: 'vat.input', packCode: 'FIX.vat',
        );
        $this->bought('1000.000', [[TaxCategory::RECOVERABLE, '50.000']]);

        $line = $this->vatReturn()->line('purchases:'.self::FROM.':'.PostedTax::RECOVERABLE);

        self::assertSame('20.000', $line?->amount?->money()?->toResponseString());
    }

    // ------------------------------------------------------------------ helpers

    private function partCalled(string $code): Jurisdiction
    {
        return Jurisdiction::query()->create([
            'code' => $code, 'level' => 'emirate', 'country_code' => 'AE', 'parent_id' => $this->place->id,
            'name' => 'Fixture part '.$code, 'name_ar' => 'جزء اختباري '.$code, 'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]);
    }

    /**
     * @param  array<string, mixed>  $outcome
     * @param  array<string, mixed>  $more
     */
    private function inThePart(string $kind, array $outcome, string $key, array $more = []): LegalRuleVersion
    {
        return $this->approvedRule($this->part, $kind, $outcome, ...['key' => $key, 'packCode' => 'FIX.part', ...$more]);
    }
}
