<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\Closing\FilingDraft;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Rules\RuleInputs;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Tax\RateDecision;
use App\Domain\Legal\Tax\TaxRelief;
use App\Domain\Money\Money;
use App\Models\LegalEntityFact;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsASale;
use Tests\Support\SupersedesAnApprovedRule;
use Tests\Support\WorksOutATax;
use Tests\TestCase;

/**
 * What an approved relief takes off, and that nothing else takes off anything.
 */
final class TaxReliefTest extends TestCase
{
    use BuildsASale, RefreshDatabase, SupersedesAnApprovedRule, WorksOutATax;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheBooks();
    }

    #[Test]
    public function exempt_goods_leave_the_taxable_base_and_the_relief_is_named(): void
    {
        $this->sold('1000.000', category: 'Plain');
        $this->sold('400.000', category: 'Basic');
        $rate = $this->vatRate('5', more: ['publish' => false]);
        $relief = $this->relief(['full' => true, 'treatment' => TaxRelief::EXEMPT], category: 'Basic');

        $position = $this->position();
        $figures = $position['figures'];

        self::assertSame('1400.000', $figures['sales_base']->decimal());
        self::assertSame('1000.000', $figures['base_at_a_decided_rate']->decimal());
        self::assertSame('400.000', $figures['base_relieved']->decimal());
        self::assertSame('0.000', $figures['base_without_a_decided_rate']->decimal());
        self::assertSame('50.000', $figures['tax_estimated']->decimal());

        $exempt = $this->shape($position, 'Basic');
        self::assertSame(RateDecision::RELIEVED, $exempt['state']);
        self::assertNull($exempt['rate'], 'An exempt sale has no rate, which is not a rate of nought.');
        self::assertSame('0.000', $exempt['tax']->decimal());
        self::assertSame((int) $relief->id, $exempt['relief']['rule_version_id']);
        self::assertSame(TaxRelief::EXEMPT, $exempt['relief']['treatment']);
        self::assertSame((int) $rate->id, $exempt['relief']['instead_of']['rule_version_id']);
        self::assertSame('vat.relief', $exempt['working']->steps['reliefs'][0]['rule_key']);

        // And the relief is on the list of what the period was judged by.
        self::assertSame([(int) $relief->id], array_column($position['basis']['reliefs_in_force'], 'rule_version_id'));
    }

    #[Test]
    public function zero_rated_goods_stay_in_the_taxable_base_at_nought(): void
    {
        $this->sold('1000.000', category: 'Plain');
        $this->sold('400.000', category: 'Sent abroad');
        $this->vatRate('5', more: ['publish' => false]);
        $this->relief(['full' => true, 'treatment' => TaxRelief::ZERO_RATED], category: 'Sent abroad');

        $position = $this->position();
        $shape = $this->shape($position, 'Sent abroad');

        // The two reliefs cost the same tax and are not the same sale: this one is a taxable sale.
        self::assertSame(RateDecision::DECIDED, $shape['state']);
        self::assertSame('0', $shape['rate']);
        self::assertSame('1400.000', $position['figures']['base_at_a_decided_rate']->decimal());
        self::assertSame('0.000', $position['figures']['base_relieved']->decimal());
        self::assertSame('50.000', $position['figures']['tax_estimated']->decimal());
        self::assertSame(TaxRelief::ZERO_RATED, $shape['relief']['treatment']);
    }

    #[Test]
    public function the_statement_drafted_for_a_period_accounts_for_every_sale_in_it(): void
    {
        $this->sold('1000.000', category: 'Plain');
        $this->sold('400.000', category: 'Basic');
        $this->vatRate('5', more: ['publish' => false]);
        $this->relief(['full' => true, 'treatment' => TaxRelief::EXEMPT], category: 'Basic');

        $lines = array_column((new FilingDraft)->from($this->position())['lines'], 'amount', 'key');
        $parts = Money::of($lines['base_at_a_decided_rate'], 'KWD')
            ->plus(Money::of($lines['base_relieved'], 'KWD'))
            ->plus(Money::of($lines['base_without_a_decided_rate'], 'KWD'));

        // An exempt sale has no rate and no missing one, so without a line of its own it was in neither.
        self::assertSame('400.000', $lines['base_relieved']);
        self::assertSame($lines['sales_base'], $parts->toResponseString());
    }

    #[Test]
    public function a_reduced_rate_is_the_one_the_relief_states(): void
    {
        $this->sold('1000.000', category: 'Plain');
        $this->sold('400.000', category: 'Books');
        $this->vatRate('5', more: ['publish' => false]);
        $this->relief(['full' => false, 'treatment' => TaxRelief::REDUCED, 'rate' => '2', 'unit' => 'percent'], category: 'Books');

        $position = $this->position();

        // 1000 at 5 is 50, and 400 at 2 is 8.
        self::assertSame('58.000', $position['figures']['tax_estimated']->decimal());
        self::assertSame(['2', '8.000'], [$this->shape($position, 'Books')['rate'], $this->shape($position, 'Books')['tax']->decimal()]);
        self::assertSame('5', $this->shape($position, 'Books')['relief']['instead_of']['rate']);
    }

    #[Test]
    public function a_relief_nobody_approved_takes_nothing_off(): void
    {
        $this->sold('400.000', category: 'Basic');
        $this->vatRate('5', more: ['publish' => false]);
        $this->relief(['full' => true, 'treatment' => TaxRelief::EXEMPT], category: 'Basic', more: ['activate' => false]);

        $position = $this->position();

        self::assertSame('20.000', $position['figures']['tax_estimated']->decimal());
        self::assertSame([], $position['basis']['reliefs_in_force']);
        self::assertNull($position['classification']['shapes'][0]['relief']);
    }

    #[Test]
    public function a_relief_counts_from_its_own_day_and_not_before(): void
    {
        $this->sold('400.000', on: '2026-01-20', category: 'Basic');
        $this->sold('400.000', on: '2026-03-02', category: 'Basic');
        $this->vatRate('5', more: ['publish' => false]);
        $this->relief(['full' => true, 'treatment' => TaxRelief::EXEMPT], category: 'Basic', more: ['effectiveFrom' => '2026-03-01']);

        $position = $this->position();

        self::assertSame('20.000', $position['figures']['tax_estimated']->decimal());
        self::assertSame(['2026-03-01'], $position['basis']['rate_changed_on']);
        self::assertSame(['400.000', '400.000'], [
            $position['figures']['base_at_a_decided_rate']->decimal(), $position['figures']['base_relieved']->decimal(),
        ]);
    }

    #[Test]
    public function a_relief_nobody_could_place_leaves_the_sale_without_a_figure_and_says_what_is_missing(): void
    {
        // No category is recorded, so whether these are the exempt goods cannot be known.
        $this->sold('400.000');
        $this->vatRate('5', more: ['publish' => false]);
        $this->relief(['full' => true, 'treatment' => TaxRelief::EXEMPT], category: 'Basic');

        $shape = $this->position()['classification']['shapes'][0];

        self::assertSame(RateDecision::NOT_SETTLED, $shape['state']);
        self::assertFalse($shape['tax']->isAvailable());
        self::assertSame(['goods'], $shape['gaps']['vat.relief']['inputs_unanswered']);
        self::assertStringContainsString($this->ruleNamed('vat.relief'), (string) $shape['reason']);
    }

    #[Test]
    public function a_relief_that_turns_on_the_business_reads_the_entitys_own_record(): void
    {
        $this->sold('1000.000');
        $this->vatRate('5', more: ['publish' => false]);
        $this->relief(['full' => true, 'treatment' => TaxRelief::EXEMPT], more: [
            'expression' => ['compare' => ['input' => 'staff', 'op' => '<', 'value' => 5]],
            'inputs' => ['staff' => ['type' => RuleInputs::INTEGER, 'source' => RuleInputs::FROM_FACT, 'fact_key' => LegalFactKey::EMPLOYEE_COUNT]],
        ]);

        $asked = fn (): array => app(LegalEntityContext::class)->runUnscoped(fn (): array => $this->position());

        // Nobody has recorded how many people work here, so nobody can say that it is exempt.
        self::assertSame(RateDecision::NOT_SETTLED, $asked()['classification']['shapes'][0]['state']);

        $this->recorded(LegalFactKey::EMPLOYEE_COUNT, ['count' => 3]);
        self::assertSame(RateDecision::RELIEVED, $asked()['classification']['shapes'][0]['state']);
        self::assertSame('0.000', $asked()['figures']['tax_estimated']->decimal());
    }

    #[Test]
    public function an_exemption_from_a_duty_is_not_a_relief_from_the_tax(): void
    {
        $this->sold('1000.000');
        $this->vatRate('5', more: ['publish' => false]);
        // It names no treatment, leaves no rate and asks nothing of the sale: it frees somebody
        // from filing.
        $this->relief(['full' => true, 'scope' => 'Filing a return']);

        $position = $this->position();

        self::assertSame('50.000', $position['figures']['tax_estimated']->decimal());
        self::assertSame([], $position['basis']['reliefs_in_force']);
    }

    #[Test]
    public function two_reliefs_that_leave_different_rates_settle_neither(): void
    {
        $this->sold('400.000', category: 'Basic');
        $this->vatRate('5', more: ['publish' => false]);
        $this->relief(['full' => true, 'treatment' => TaxRelief::EXEMPT], key: 'vat.one', category: 'Basic', more: ['publish' => false]);
        $this->relief(['full' => false, 'treatment' => TaxRelief::REDUCED, 'rate' => '2', 'unit' => 'percent'], key: 'vat.two', category: 'Basic');

        $shape = $this->position()['classification']['shapes'][0];

        self::assertSame(RateDecision::SEVERAL_RATES_APPLY, $shape['state']);
        self::assertStringContainsString($this->ruleNamed('vat.one').' (0%)', (string) $shape['reason']);
        self::assertStringContainsString($this->ruleNamed('vat.two').' (2%)', (string) $shape['reason']);
        self::assertFalse($shape['tax']->isAvailable());
    }

    #[Test]
    public function a_relief_that_does_not_say_how_much_it_leaves_leaves_no_figure(): void
    {
        $this->sold('400.000', category: 'Basic');
        $this->vatRate('5', more: ['publish' => false]);
        $this->relief(['full' => false], category: 'Basic');

        $shape = $this->position()['classification']['shapes'][0];

        self::assertSame(RateDecision::NOT_SETTLED, $shape['state']);
        self::assertStringContainsString('does not say how much', (string) $shape['reason']);
        self::assertStringContainsString('لا يبيّن', (string) $shape['reason_ar']);
    }

    #[Test]
    public function a_return_shows_the_relief_on_its_own_line_and_the_rate_it_stood_in_for(): void
    {
        $this->sold('1000.000', category: 'Plain');
        $this->sold('400.000', category: 'Basic');
        $this->vatRate('5', more: ['publish' => false]);
        $relief = $this->relief(['full' => true, 'treatment' => TaxRelief::EXEMPT], category: 'Basic');

        $line = collect($this->vatReturn()->lines)->firstWhere('ruleVersionId', (int) $relief->id);

        self::assertNotNull($line);
        self::assertSame(['0.000', '400.000', null], [$line->amount->decimal(), $line->base->decimal(), $line->rate]);
        self::assertStringContainsString('approved relief '.$this->ruleNamed('vat.relief').' (version '.$relief->id.') leaves no tax', (string) $line->how);
        self::assertStringContainsString($this->ruleNamed('vat.relief', 'ar'), (string) $line->howAr);
        self::assertSame('50.000', $this->vatReturn()->figure('output_tax')->money()->toResponseString());
    }

    /** @return iterable<string, array{0: array<string, mixed>, 1: list<string>}> */
    public static function reliefsThatContradictThemselves(): iterable
    {
        yield 'a reduced rate nobody states' => [
            ['full' => false, 'treatment' => TaxRelief::REDUCED], ['a_reduced_rate_has_to_be_stated:exemption'],
        ];
        yield 'zero-rated at five per cent' => [
            ['full' => false, 'treatment' => TaxRelief::ZERO_RATED, 'rate' => '5', 'unit' => 'percent'],
            ['this_treatment_leaves_no_rate:exemption', 'this_treatment_takes_all_of_the_tax:exemption'],
        ];
        yield 'exempt in part' => [
            ['full' => false, 'treatment' => TaxRelief::EXEMPT], ['this_treatment_takes_all_of_the_tax:exemption'],
        ];
        yield 'a treatment nobody has heard of' => [
            ['full' => true, 'treatment' => 'mostly_exempt'], ['malformed:treatment'],
        ];
    }

    /**
     * @param  array<string, mixed>  $says
     * @param  list<string>  $problems
     */
    #[Test]
    #[DataProvider('reliefsThatContradictThemselves')]
    public function a_relief_that_contradicts_itself_is_refused_before_anybody_can_approve_it(array $says, array $problems): void
    {
        self::assertSame($problems, RuleOutcome::problemsWith(RuleOutcome::EXEMPTION, ['scope' => 'Invented relief', ...$says]));
    }

    /** @return array<string, mixed> */
    private function shape(array $position, string $category): array
    {
        foreach ($position['classification']['shapes'] as $shape) {
            if (in_array($category, $shape['attributes'], true)) {
                return $shape;
            }
        }

        self::fail('Nothing was sold in '.$category);
    }

    /** @param  array<string, mixed>  $value */
    private function recorded(string $key, array $value): void
    {
        LegalEntityFact::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity->id, 'fact_key' => $key, 'value' => $value,
            'provenance' => LegalFactKey::ASSERTED, 'effective_from' => '2020-01-01', 'recorded_at' => now(),
        ]);
    }
}
