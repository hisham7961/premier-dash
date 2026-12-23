<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\CrossBorder\CrossBorderVocabulary;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Tax\DigitalServices;
use App\Domain\Legal\Tax\TaxType;
use App\Models\Jurisdiction;
use App\Models\Product;
use App\Models\SupplyClassification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\TradesAcrossBorders;
use Tests\TestCase;

/**
 * Tax on services supplied online, in the country an approved rule puts each sale in.
 *
 * Every rate and every rule here is invented.
 */
final class DigitalServicesTaxTest extends TestCase
{
    use RefreshDatabase;
    use TradesAcrossBorders;

    private const PERIOD = '?from=2026-10-01&to=2026-12-31';

    private User $accountant;

    private Product $download;

    protected function setUp(): void
    {
        parent::setUp();
        $this->startTrading();

        $this->download = $this->mirrored($this->company, 601, ['product_type' => 'service', 'name' => 'Synthetic download']);
        $this->accountant = $this->userWith([
            Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_TAX, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE, Permissions::TAX_VIEW_EXPOSURE,
        ], [(int) $this->company->id]);
    }

    #[Test]
    public function a_service_nobody_has_classified_leaves_the_figure_unknown_and_says_so(): void
    {
        $this->rate($this->there, '3');
        $this->sold($this->party('AE'));
        $this->sold($this->party('AE'));

        $tax = $this->read();

        self::assertSame('unavailable', $tax['base']['state']);
        self::assertSame(Unavailable::DATA_NOT_AVAILABLE, $tax['base']['reason']);
        self::assertStringContainsString('2 documents sell a service nobody has classified', $tax['base']['detail']);
        self::assertStringContainsString('مستندان يبيعان خدمة لم يصنّفها أحد', $tax['base']['detail_ar']);
        self::assertSame('unavailable', $tax['estimated']['state']);
        self::assertSame([DigitalServices::NOT_CLASSIFIED], array_column($tax['waiting_for'], 'key'));
        self::assertSame([2], array_column($tax['waiting_for'], 'documents'));
        self::assertSame([['3', 'yes']], array_map(static fn (array $rule): array => [$rule['rate'], $rule['applies']], $tax['rules_in_force']), 'The rate over there is still named.');
    }

    #[Test]
    public function a_customer_with_no_country_is_named_as_what_is_missing(): void
    {
        $this->suppliedOnline();
        $this->rate($this->there, '3');
        $this->sold($this->party(null));

        $tax = $this->read();

        self::assertSame('unavailable', $tax['base']['state']);
        self::assertSame([DigitalServices::NO_CUSTOMER_COUNTRY], array_column($tax['waiting_for'], 'key'));
        self::assertStringContainsString('country is not recorded', $tax['base']['detail']);
    }

    #[Test]
    public function whether_the_customer_is_a_business_is_named_where_the_rule_turns_on_it(): void
    {
        $this->suppliedOnline();
        $this->rate($this->there, '3');
        $this->placedByTheCustomer($this->there, [
            'expression' => ['compare' => ['input' => 'business', 'op' => '=', 'value' => false]],
            'inputs' => ['business' => ['type' => 'boolean', 'source' => 'record', 'record_key' => 'customer_is_a_business']],
        ]);

        $invoice = $this->sold(null);
        $this->describe($invoice, ['customer_country' => 'AE', 'supply_kind' => CrossBorderVocabulary::ELECTRONICALLY_SUPPLIED]);
        $this->answered($invoice, CrossBorderVocabulary::PLACE_OF_SUPPLY);

        $tax = $this->read();

        self::assertSame([DigitalServices::NOT_SETTLED], array_column($tax['waiting_for'], 'key'));
        self::assertStringContainsString('whether the customer is a business', $tax['base']['detail']);
        self::assertSame(['customer_is_a_business'], $tax['waiting_for'][0]['names']);
        self::assertSame('unavailable', $tax['estimated']['state']);
    }

    #[Test]
    public function a_sale_abroad_nobody_has_put_to_the_rules_is_waiting_for_that(): void
    {
        $this->suppliedOnline();
        $this->rate($this->there, '3');
        $this->sold($this->party('AE'));

        self::assertSame([DigitalServices::NOT_ASKED], array_column($this->read()['waiting_for'], 'key'));
    }

    #[Test]
    public function the_tax_is_the_rate_of_the_country_the_sale_was_placed_in(): void
    {
        $this->suppliedOnline();
        $version = $this->rate($this->there, '3');
        $this->rate($this->here, '9');
        $this->placedByTheCustomer($this->there);

        $this->answered($this->sold($this->party('AE'), 200), CrossBorderVocabulary::PLACE_OF_SUPPLY);
        $this->answered($this->sold($this->party('AE'), 50.555), CrossBorderVocabulary::PLACE_OF_SUPPLY);

        $tax = $this->read();

        self::assertSame([], $tax['waiting_for']);
        self::assertSame('250.555', $tax['base']['value']);
        self::assertSame('estimated', $tax['base']['state']);
        // 3% of 250.555 is 7.51665, and the books keep three places.
        self::assertSame('7.517', $tax['estimated']['value']);
        self::assertCount(1, $tax['places']);
        self::assertSame('AE', $tax['places'][0]['jurisdiction']['code']);
        self::assertSame($version, $tax['places'][0]['parts'][0]['rule_version_id']);
        self::assertSame(2, $tax['places'][0]['parts'][0]['documents']);
    }

    #[Test]
    public function a_customer_at_home_is_taxed_at_home_and_nobody_has_to_be_asked(): void
    {
        $this->suppliedOnline();
        $this->rate($this->here, '9');
        $this->sold($this->party('KW'), 100);

        $tax = $this->read();

        self::assertSame('100.000', $tax['base']['value']);
        self::assertSame('9.000', $tax['estimated']['value']);
        self::assertSame('KW', $tax['places'][0]['jurisdiction']['code']);
    }

    #[Test]
    public function each_sale_is_taken_at_the_rate_of_its_own_date(): void
    {
        $this->suppliedOnline();
        $this->rate($this->here, '9');
        $this->rate($this->here, '1', from: '2026-12-01', topic: 'sector_specific');
        $this->sold($this->party('KW'), 100, '2026-11-30');

        // Two rules, each in force: from December they disagree, and neither is taken.
        self::assertSame('9.000', $this->read()['estimated']['value']);

        $this->sold($this->party('KW'), 100, '2026-12-01');
        $tax = $this->read();

        self::assertSame(Unavailable::RULES_DO_NOT_SETTLE_IT, $tax['estimated']['reason']);
        self::assertSame('200.000', $tax['base']['value']);
        self::assertSame(['2026-12-01'], $tax['rate_changed_on']);
    }

    #[Test]
    public function a_credit_note_takes_away_what_it_credited(): void
    {
        $this->suppliedOnline();
        $this->rate($this->here, '10');
        $this->sold($this->party('KW'), 100);
        $refund = $this->sold($this->party('KW'), 40, type: 'out_refund');
        DB::table('invoice_items')->where('invoice_id', $refund)->update(['sign' => -1]);

        self::assertSame(['60.000', '6.000'], [$this->read()['base']['value'], $this->read()['estimated']['value']]);
    }

    #[Test]
    public function goods_and_other_services_are_no_part_of_it(): void
    {
        $this->rate($this->here, '10');
        $this->classify($this->download, CrossBorderVocabulary::SERVICE);
        $this->product->forceFill(['product_type' => 'consu'])->saveQuietly();
        $this->sold($this->party('KW'), 100);
        $this->sold($this->party('KW'), 100, product: $this->product);

        $tax = $this->read();

        self::assertSame(['estimated', '0.000'], [$tax['base']['state'], $tax['base']['value']]);
        self::assertSame([], $tax['places']);
    }

    #[Test]
    public function a_proposal_nobody_has_accepted_classifies_nothing(): void
    {
        $this->rate($this->here, '10');
        $this->classify($this->download, CrossBorderVocabulary::ELECTRONICALLY_SUPPLIED, ['provenance' => 'ai_proposed', 'confidence' => '0.9']);
        $this->sold($this->party('KW'), 100);

        self::assertSame([DigitalServices::NOT_CLASSIFIED], array_column($this->read()['waiting_for'], 'key'));
    }

    #[Test]
    public function what_another_entity_said_of_its_own_product_is_not_read_here(): void
    {
        $this->rate($this->here, '10');
        $this->sold($this->party('KW'), 100);
        $other = $this->entityFor($this->otherCompany, 'Another Synthetic', $this->here);

        SupplyClassification::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $other->id, 'product_id' => $this->download->id, 'kind' => CrossBorderVocabulary::ELECTRONICALLY_SUPPLIED,
            'basis' => 'Synthetic', 'effective_from' => '2026-01-01', 'provenance' => 'asserted', 'recorded_at' => now(),
        ]);

        self::assertSame([DigitalServices::NOT_CLASSIFIED], array_column($this->read()['waiting_for'], 'key'));
    }

    #[Test]
    public function with_no_approved_rate_anywhere_there_is_no_estimate_and_no_nought(): void
    {
        $this->suppliedOnline();
        $this->sold($this->party('KW'), 100);

        $tax = $this->read();

        self::assertSame('100.000', $tax['base']['value']);
        self::assertSame(Unavailable::NO_RATE_RULE_IN_FORCE, $tax['estimated']['reason']);
        self::assertNull($tax['estimated']['value']);
    }

    #[Test]
    public function a_reader_sees_only_the_figures_their_grants_open(): void
    {
        $this->suppliedOnline();
        $this->rate($this->here, '10');
        $this->sold($this->party('KW'), 100);

        $recorded = $this->read($this->userWith([Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_TAX, Permissions::TAX_VIEW_EXPOSURE], [(int) $this->company->id]));
        $modelled = $this->read($this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE, Permissions::TAX_VIEW_EXPOSURE], [(int) $this->company->id]));

        self::assertSame('100.000', $recorded['places'][0]['base']['value']);
        self::assertSame(Unavailable::NOT_PERMITTED, $recorded['estimated']['reason']);
        self::assertSame(Unavailable::NOT_PERMITTED, $recorded['places'][0]['parts'][0]['estimated']['reason']);
        self::assertSame('10.000', $modelled['estimated']['value']);

        foreach ([$modelled['base'], $modelled['places'][0]['base'], $modelled['places'][0]['parts'][0]['base']] as $sales) {
            self::assertSame(Unavailable::NOT_PERMITTED, $sales['reason']);
            self::assertNull($sales['value']);
        }
    }

    /** @return array<string, mixed> */
    private function read(?User $as = null): array
    {
        return $this->ask($as ?? $this->accountant, 'GET', "entities/{$this->entity->id}/other-taxes".self::PERIOD)
            ->assertOk()->json('data.taxes.'.TaxType::DIGITAL_SERVICES);
    }

    private function sold(mixed $to, int|float $amount = 100, string $on = '2026-11-10', string $type = 'out_invoice', ?Product $product = null): int
    {
        $invoice = $this->document($to, $on, $type, productId: (int) ($product ?? $this->download)->id);
        DB::table('invoice_items')->where('invoice_id', $invoice)->update([
            'price_subtotal' => (string) $amount, 'product_odoo_id' => ($product ?? $this->download)->odoo_id,
        ]);

        return $invoice;
    }

    private function suppliedOnline(): void
    {
        $this->classify($this->download, CrossBorderVocabulary::ELECTRONICALLY_SUPPLIED);
    }

    /** @param  array<string, mixed>  $more */
    private function classify(Product $product, string $kind, array $more = []): void
    {
        $this->ask($this->clerk, 'POST', $this->crossings('classifications'), [
            'product_id' => $product->id, 'kind' => $kind, 'basis' => 'Synthetic basis', 'effective_from' => '2026-01-01', ...$more,
        ])->assertCreated();
    }

    /** @param  array<string, mixed>  $more */
    private function placedByTheCustomer(Jurisdiction $country, array $more = []): void
    {
        $this->treatmentRule($country, CrossBorderVocabulary::PLACE_OF_SUPPLY, 'customer_country', $more);
    }

    private function rate(Jurisdiction $where, string $rate, string $from = '2026-01-01', string $topic = 'corporate_tax'): int
    {
        static $sequence = 0;
        $sequence++;

        $id = (int) $this->approvedRule($where, RuleOutcome::RATE, ['rate' => $rate, 'unit' => 'percent', 'tax' => TaxType::DIGITAL_SERVICES],
            key: 'digital_services.rule_'.$sequence, packCode: 'SYN.dst_'.$sequence, topic: $topic, effectiveFrom: $from)->id;
        app(LegalEntityContext::class)->resolve($this->reader);

        return $id;
    }
}
