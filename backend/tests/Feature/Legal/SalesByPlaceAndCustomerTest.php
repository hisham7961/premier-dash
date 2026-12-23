<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Derived\DealingFigure;
use App\Domain\Legal\Obligations\FactEvidence;
use App\Domain\Legal\Rules\RuleEvaluator;
use App\Domain\Legal\Rules\RuleInputs;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Models\Jurisdiction;
use App\Models\Partner;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\HoldsTwoEntities;
use Tests\Support\MirroredBooks;
use Tests\TestCase;

/**
 * How much was sold into one state, how often, and to whom: on the page, as a rule is told it, and
 * held against a limit. The state, its country and its limits are invented.
 */
final class SalesByPlaceAndCustomerTest extends TestCase
{
    use HoldsTwoEntities;
    use RefreshDatabase;

    private Jurisdiction $northmark;

    protected function setUp(): void
    {
        parent::setUp();
        $this->startWithTwoEntities();

        foreach ([$this->company, $this->otherCompany] as $company) {
            (new MirroredBooks($company, 990_000))->readEverything();
        }

        $country = Jurisdiction::query()->create(['code' => 'XX', 'level' => 'country', 'country_code' => 'XX', 'name' => 'Exampleland', 'name_ar' => 'بلد المثال']);
        $this->northmark = Jurisdiction::query()->create([
            'code' => 'XX-NO', 'level' => 'state', 'country_code' => 'XX', 'name' => 'Northmark', 'name_ar' => 'نورثمارك', 'parent_id' => $country->id,
        ]);
    }

    #[Test]
    public function a_partner_with_no_country_counts_as_unknown_not_domestic(): void
    {
        $this->sold($this->customer('KW'), '150');
        $this->sold($this->customer('KW', isACompany: false), '25');
        $this->sold($this->customer(null, isACompany: false), '40');
        $this->sold($this->customer(null, isACompany: false), '10');

        $page = $this->ask($this->both, 'GET', "entities/{$this->entity->id}/dealings?companies={$this->company->id}")->assertOk();
        $lines = collect($page->json('data.countries'));
        $home = $lines->firstWhere('is_home', true);
        $nowhere = $lines->firstWhere('country', null);

        self::assertSame(['175.000', '150.000', '25.000', null], [
            $home['sales']['amount']['value'], $home['sales']['customers']['business']['amount']['value'],
            $home['sales']['customers']['individual']['amount']['value'], $home['sales']['customers']['not_known'],
        ]);
        self::assertSame(['50.000', 2, null, null], [
            $nowhere['sales']['customers']['not_known']['amount']['value'], $nowhere['sales']['customers']['not_known']['documents'],
            $nowhere['sales']['customers']['business'], $nowhere['sales']['customers']['individual'],
        ]);
        self::assertSame(2, $page->json('data.parts.sales.customers.not_known.invoices'));
    }

    #[Test]
    public function a_customer_odoo_says_too_little_about_leaves_a_rule_open_only_where_it_could_change_the_answer(): void
    {
        $this->sold($this->customer('KW'), '150');
        $this->sold($this->customer('KW', isACompany: false), '25');
        $this->sold($this->customer('KW', isACompany: false, more: ['vat' => 'SYN-1']), '60');

        $individuals = fn (string $limit): array => $this->answer(DealingFigure::SALES_TO_INDIVIDUALS_IN_COUNTRY, '>', $limit, ['country' => 'KW']);

        self::assertSame(['yes', 'unknown', 'no'], [$individuals('24')['answer'], $individuals('50')['answer'], $individuals('85')['answer']]);
        self::assertSame('odoo_does_not_say_of_some_customers_whether_they_are_businesses', $individuals('50')['gap']);
        self::assertSame('no', $this->answer(DealingFigure::SALES_TO_BUSINESSES, '>', '210')['answer']);
    }

    #[Test]
    public function what_was_sold_into_a_state_and_how_often_are_two_questions(): void
    {
        $there = $this->customer('XX', 'Northmark');
        $this->sold($there, '300');
        $this->sold($there, '200');
        $this->sold($there, '450', 'out_refund');
        $this->sold($this->customer('XX', 'Southmark'), '9000');

        $asked = ['state' => 'XX-NO'];

        // What was credited takes back the money. The sale was made all the same.
        self::assertSame('no', $this->answer(DealingFigure::SALES_TO_STATE, '>', '50', $asked)['answer']);
        self::assertSame('yes', $this->answer(DealingFigure::NUMBER_OF_SALES_TO_STATE, '>=', '2', $asked + ['unit' => 'count'])['answer']);
        self::assertSame('no', $this->answer(DealingFigure::NUMBER_OF_SALES_TO_STATE, '>', '2', $asked + ['unit' => 'count'])['answer']);

        // Somebody in that country whose state nobody entered may be there. Somebody in another may not.
        $this->sold($this->customer('KW'), '80');
        self::assertSame('no', $this->answer(DealingFigure::NUMBER_OF_SALES_TO_STATE, '>', '2', $asked + ['unit' => 'count'])['answer']);
        $this->sold($this->customer('XX'), '80');
        $open = $this->answer(DealingFigure::NUMBER_OF_SALES_TO_STATE, '>', '2', $asked + ['unit' => 'count']);
        self::assertSame(['unknown', 'some_customers_have_no_state_on_record'], [$open['answer'], $open['gap']]);
    }

    #[Test]
    public function a_limit_on_sales_into_a_state_is_held_against_what_was_sold_there_and_nowhere_else(): void
    {
        $this->limit(['amount' => '1000', 'unit' => 'currency:KWD', 'measures' => DealingFigure::SALES_TO_STATE]);
        $there = $this->customer('XX', 'Northmark');
        $this->sold($there, '700');
        $this->sold($this->customer('XX', 'Southmark'), '5000');
        $this->document($this->party('XX', of: $this->otherCompany), '2026-11-10', 'out_invoice', ['amount_untaxed' => '9000', 'amount_untaxed_signed' => '9000', 'currency_code' => 'KWD'], $this->otherCompany);

        self::assertSame(['700.000', false, null, 'below', '300.000'], $this->stands());

        // Short of the limit even if all of it was sold there, and near it if it was.
        $this->sold($this->customer('XX'), '250');
        self::assertSame(['700.000', true, '950.000', 'approaching', '50.000'], $this->stands());

        $this->sold($this->customer('XX'), '100');
        self::assertSame(['700.000', true, '1050.000', 'unknown', null], $this->stands());

        // Past it by what is certain, and then the rest changes nothing.
        $this->sold($there, '400');
        self::assertSame(['1100.000', true, '1450.000', 'crossed', '-100.000'], $this->stands());

        // The limit is public law. What this company has sold against it is not.
        self::assertSame([null, false, null, null, null], $this->stands($this->userWith([Permissions::LEGAL_VIEW], [(int) $this->company->id])));
    }

    #[Test]
    public function a_number_of_sales_is_held_against_a_number_and_never_against_an_amount(): void
    {
        $this->limit(['amount' => '3', 'unit' => 'count', 'measures' => DealingFigure::NUMBER_OF_SALES_TO_STATE]);
        $there = $this->customer('XX', 'Northmark');
        $this->sold($there, '700');
        $this->sold($there, '700');
        $this->sold($there, '700', 'out_refund');

        self::assertSame([2, false, null, 'below', '1'], $this->stands());

        $this->sold($there, '1');
        self::assertSame([3, false, null, 'crossed', '0'], $this->stands());

        foreach (['currency:KWD' => DealingFigure::NUMBER_OF_SALES_TO_STATE, 'count' => DealingFigure::SALES_TO_STATE] as $unit => $measures) {
            self::assertContains('the_unit_is_not_what_is_measured:registration_threshold', RuleOutcome::problemsWith(RuleOutcome::REGISTRATION_THRESHOLD, [
                'amount' => '3', 'unit' => $unit, 'measured_over' => 'calendar_year', 'measures' => $measures,
            ]));
        }
    }

    // ------------------------------------------------------------------ helpers

    /** @param  array<string, mixed>  $more */
    private function customer(?string $country, ?string $state = null, bool $isACompany = true, array $more = []): Partner
    {
        $partner = $this->party($country, isACompany: $isACompany);
        $partner->forceFill(['state_name' => $state, ...$more])->saveQuietly();

        return $partner;
    }

    private function sold(Partner $to, string $amount, string $type = 'out_invoice'): int
    {
        return $this->document($to, '2026-11-10', $type, [
            'amount_untaxed' => $amount, 'amount_total' => $amount, 'currency_code' => 'KWD',
            'amount_untaxed_signed' => ($type === 'out_refund' ? '-' : '').$amount,
        ]);
    }

    /** A limit of the invented state, for an entity that lives there. @param  array<string, string>  $outcome */
    private function limit(array $outcome): void
    {
        $this->entity->forceFill(['jurisdiction_id' => $this->northmark->id])->saveQuietly();
        $this->approvedRule(
            $this->northmark, RuleOutcome::REGISTRATION_THRESHOLD, [...$outcome, 'measured_over' => 'calendar_year'],
            key: 'fixture.registration', packCode: 'FIX.northmark',
        );
    }

    /** @return array{mixed, bool, string|null, string|null, string|null} the figure, whether there may be more, up to how much, where it stands and how far that is from the limit */
    private function stands(?User $as = null): array
    {
        $row = $this->ask($as ?? $this->both, 'GET', "entities/{$this->entity->id}/thresholds?companies={$this->company->id}")->assertOk()->json('data.thresholds.0');

        return [$row['figure']['value'] ?? null, $row['at_least'], $row['up_to'], $row['position'], $row['headroom']];
    }

    /**
     * One question about one figure, over this calendar year.
     *
     * @param  array<string, mixed>  $more
     * @return array{answer: string, gap: string|null}
     */
    private function answer(string $figure, string $operator, string $value, array $more = []): array
    {
        $inputs = ['amount' => [
            'type' => RuleInputs::DECIMAL, 'source' => RuleInputs::FROM_DERIVED, 'derived_key' => $figure,
            'unit' => 'currency:KWD', 'period' => 'calendar_year', ...$more,
        ]];
        self::assertSame([], RuleInputs::problemsWith($inputs));

        [$evidence, $gaps] = app(LegalEntityContext::class)->runOnly((int) $this->entity->id, fn (): array => FactEvidence::gather($this->entity, $inputs, CarbonImmutable::parse('2026-12-22')));

        return [
            'answer' => RuleEvaluator::evaluate(['compare' => ['input' => 'amount', 'op' => $operator, 'value' => $value]], $inputs, $evidence)->answer,
            'gap' => $gaps['amount'] ?? null,
        ];
    }
}
