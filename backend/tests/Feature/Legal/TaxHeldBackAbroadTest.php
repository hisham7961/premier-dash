<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Documents\DocumentCategory;
use App\Domain\Legal\Tax\CorporateTaxComputation;
use App\Domain\Legal\Tax\TaxType;
use App\Models\Invoice;
use App\Models\InvoiceTax;
use App\Models\Jurisdiction;
use App\Models\LegalDocument;
use App\Models\LegalTaxCredit;
use App\Models\Partner;
use App\Models\Tax;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\TaxesOneProfit;
use Tests\TestCase;

/**
 * Tax that customers in other countries held back is offered for the register of credits, and comes off
 * the tax on the profit once somebody put it there with its paper and somebody else approved it.
 *
 * Every party, country, rate and amount is invented. The documents stand in the books as Odoo writes
 * them: a sale with a tax line below nought, whose tax the owner sorted as withholding.
 */
final class TaxHeldBackAbroadTest extends TestCase
{
    use RefreshDatabase, TaxesOneProfit;

    private Jurisdiction $there;

    private int $taxNumber = 7000;

    /** @var array<string, int> the documents of the first country, by what they are here */
    private array $sold = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->startWithAProfit();
        $this->there = $this->place('YY', 'country', 'Otherland', country: 'YY');
        $this->rules($this->country, ['standard' => $this->taxed('10')]);

        $withheld = $this->tax('withholding');
        $this->sold = [
            'first' => $this->sale('2026-04-01', '1000.000', '-50.000', 'YY', $withheld),
            'second' => $this->sale('2026-05-01', '2000.000', '-100.000', 'YY', $withheld),
            'returned' => $this->sale('2026-05-02', '200.000', '-10.000', 'YY', $withheld, 'out_refund'),
        ];
        // In a country the platform holds no place for, at home, and from a customer without a country.
        $this->sold['elsewhere'] = $this->sale('2026-06-01', '700.000', '-35.000', 'QA', $withheld);
        $this->sale('2026-06-02', '700.000', '-35.000', 'ZZ', $withheld);
        $this->sale('2026-06-03', '700.000', '-35.000', null, $withheld);
        // Below nought as well, and nobody said what tax it is.
        $this->sale('2026-06-04', '300.000', '-15.000', 'YY', $this->tax(null));
    }

    #[Test]
    public function what_customers_abroad_held_back_is_listed_by_country_with_what_nobody_could_place(): void
    {
        $answer = $this->listed()->assertOk();
        $countries = array_column($answer->json('data.countries'), null, 'code');

        self::assertSame(['QA', 'YY'], array_keys($countries), 'What was held back at home is no tax of another country.');
        self::assertSame(['Otherland', true, 3, '140.000', '2800.000'], [
            $countries['YY']['name'], $countries['YY']['is_on_record'], $countries['YY']['waiting'], $countries['YY']['held_back']['value'], $countries['YY']['income']['value'],
        ]);
        self::assertSame(['35.000', false], [$countries['QA']['held_back']['value'], $countries['QA']['is_on_record']]);
        self::assertSame(['50.000', '100.000', '-10.000'], array_column($countries['YY']['documents'], 'held_back'));
        self::assertSame([1, 1, null], [$answer->json('data.unplaced'), $answer->json('data.unsorted'), $answer->json('data.why')]);
        self::assertSame(['Fixtureland'], array_column($answer->json('data.claimed_in'), 'name'));

        // Nothing on this list has come off anything.
        self::assertSame('1720.000', $this->amount($this->worked(), CorporateTaxComputation::DUE));
        self::assertSame(0, LegalTaxCredit::query()->withoutGlobalScopes()->count());
    }

    #[Test]
    public function it_comes_off_the_tax_on_the_profit_once_it_is_confirmed_with_its_paper(): void
    {
        self::assertSame(['missing:document_id'], $this->register()->assertUnprocessable()->json('problems'));

        $paper = $this->paper();
        self::assertSame(['not_withheld_there'], $this->register(['document_id' => $paper, 'documents' => [$this->sold['first'], $this->sold['elsewhere']]])->assertUnprocessable()->json('problems'));
        self::assertSame(['not_withheld_there'], $this->register(['document_id' => $paper, 'period_from' => '2026-04-02'])->assertUnprocessable()->json('problems'));

        $credit = (int) $this->register(['document_id' => $paper])->assertCreated()->json('data.id');
        $row = LegalTaxCredit::query()->withoutGlobalScopes()->findOrFail($credit);
        self::assertSame(['140.000000', '2800.000000', (int) $this->there->id, LegalTaxCredit::ON_INCOME_RECEIVED, TaxType::CORPORATE_INCOME, $paper], [
            $row->amount, $row->income_amount, (int) $row->taxed_in_id, $row->taxed_on, $row->tax_type, (int) $row->document_id,
        ]);

        // A proposal is nobody's word yet.
        self::assertSame('1720.000', $this->amount($this->worked(), CorporateTaxComputation::DUE));

        $this->carry(self::CREDITS, $credit);
        self::assertSame('1580.000', $this->amount($this->worked(), CorporateTaxComputation::DUE));

        // No document is put there twice, and the list says where each one went.
        self::assertSame(['already_on_the_register'], $this->register(['document_id' => $paper, 'documents' => [$this->sold['second']]])->assertUnprocessable()->json('problems'));
        $listed = array_column($this->listed()->assertOk()->json('data.countries'), null, 'code')['YY'];
        self::assertSame([0, null, [$credit, $credit, $credit]], [$listed['waiting'], $listed['held_back'], array_column($listed['documents'], 'credit_id')]);
    }

    #[Test]
    public function a_proposal_that_is_turned_down_gives_its_documents_free_again(): void
    {
        $paper = $this->paper();
        $first = (int) $this->register(['document_id' => $paper])->assertCreated()->json('data.id');
        $this->close(self::CREDITS, $first, 'reject')->assertOk();

        self::assertSame(3, array_column($this->listed()->assertOk()->json('data.countries'), null, 'code')['YY']['waiting']);
        $this->register(['document_id' => $paper])->assertCreated();
    }

    /** What a customer took off only when paying is in no document, and the tax on a branch never was. */
    #[Test]
    public function tax_paid_abroad_is_also_put_there_by_hand_and_a_revision_keeps_where_it_was_paid(): void
    {
        $said = [
            'tax_type' => TaxType::CORPORATE_INCOME, 'period_from' => self::FROM, 'period_to' => self::TO,
            'taxed_in_id' => (int) $this->there->id, 'taxed_on' => LegalTaxCredit::ON_INCOME_RECEIVED, 'income_amount' => '1000',
        ];

        foreach ([
            'unknown:taxed_in_id' => ['taxed_in_id' => 999_999],
            'missing:taxed_in_id' => ['taxed_in_id' => null],
            'missing:taxed_on' => ['taxed_on' => null],
            'taxed_in_the_same_country' => ['taxed_in_id' => (int) $this->country->id],
            'only_against_a_tax_on_a_profit' => ['tax_type' => TaxType::WITHHOLDING],
            'the_tax_is_more_than_the_income' => ['income_amount' => '100'],
            'unknown:document_id' => ['document_id' => 999_999],
        ] as $problem => $wrong) {
            $refused = $this->actingAs($this->staff('proposer'))
                ->postJson($this->registerUrl(self::CREDITS), $this->draft(self::CREDITS, '120', [...$said, ...$wrong]))->assertUnprocessable();
            self::assertSame([$problem], $refused->json('problems'));
            self::assertMatchesRegularExpression('/\p{Arabic}/u', (string) $refused->json('details.0.ar'));
            self::assertStringNotContainsString('_', (string) $refused->json('details.0.en'));
        }

        self::assertSame(0, LegalTaxCredit::query()->withoutGlobalScopes()->count());

        $paper = $this->paper();
        $first = $this->carried(self::CREDITS, '120', [...$said, 'document_id' => $paper]);
        $second = LegalTaxCredit::query()->withoutGlobalScopes()->findOrFail($this->revise(self::CREDITS, $first, '130', ['income_amount' => '1100']));
        self::assertSame([(int) $this->there->id, LegalTaxCredit::ON_INCOME_RECEIVED, '1100.000000', $paper, '130.000000'], [
            (int) $second->taxed_in_id, $second->taxed_on, $second->income_amount, (int) $second->document_id, $second->amount,
        ]);
    }

    /** The register names the documents to whoever may read what the books recorded, and counts them for the rest. */
    #[Test]
    public function what_a_reader_may_not_see_is_withheld_and_said(): void
    {
        $this->register(['document_id' => $this->paper(DocumentCategory::CONTRACT)])->assertCreated();
        $register = fn (User $reader): array => $this->actingAs($reader)->getJson($this->registerUrl(self::CREDITS))->assertOk()->json('data.credits.0');

        $owner = $register($this->owner);
        self::assertSame([3, ['50.000', '100.000', '-10.000'], false], [$owner['documents'], array_column($owner['withheld_from'], 'tax'), $owner['paper']['withheld']]);

        // Somebody who reads estimates and no books: how many documents there are, and that there is a paper that may name a party.
        $estimates = $this->staff('reader');
        self::assertSame([3, [], ['id' => null, 'title' => null, 'title_ar' => null, 'withheld' => true]], [$register($estimates)['documents'], $register($estimates)['withheld_from'], $register($estimates)['paper']]);
        $this->listed($estimates)->assertForbidden();
        $this->register(by: $this->staff('proposer'))->assertForbidden();

        // Whoever may read the books and no names is given the documents without their customers.
        $books = $this->userWith([
            Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_TAX, Permissions::TAX_VIEW_EXPOSURE, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE,
        ], [(int) $this->company->id]);
        $answer = $this->listed($books)->assertOk();
        self::assertTrue($answer->json('meta.names_withheld'));
        self::assertSame([['name' => null, 'name_withheld' => true]], array_values(array_unique(array_column($answer->json('data.countries.1.documents'), 'customer'), SORT_REGULAR)));
        self::assertStringNotContainsString('Synthetic customer', (string) $answer->getContent());
    }

    /** What a customer held back is no tax this business charged on what it sold. */
    #[Test]
    public function tax_held_back_is_not_taken_off_the_recorded_tax_on_sales(): void
    {
        $figures = $this->actingAs($this->owner)->getJson('/api/v1/legal/entities/'.$this->entity->id.'/tax-position?'.http_build_query(['from' => self::FROM, 'to' => self::TO]))
            ->assertOk()->json('data.figures');

        // Only the line nobody sorted is left, on its own 300.
        self::assertSame(['-15.000', '300.000'], [$figures['tax_collected']['value'], $figures['taxable_base']['value']]);
    }

    // ───────────────────────────────────── the invented sales ─────────────────────────────────────

    private function listed(?User $reader = null): TestResponse
    {
        return $this->actingAs($reader ?? $this->owner)->getJson('/api/v1/legal/entities/'.$this->entity->id.'/tax-withheld-abroad?'.http_build_query([
            'company_id' => $this->company->id, 'from' => self::FROM, 'to' => self::TO,
        ]));
    }

    /** @param  array<string, mixed>  $with */
    private function register(array $with = [], ?User $by = null): TestResponse
    {
        return $this->actingAs($by ?? $this->owner)->postJson('/api/v1/legal/entities/'.$this->entity->id.'/tax-withheld-abroad', [
            'company_id' => $this->company->id, 'country' => 'YY', 'documents' => [$this->sold['first'], $this->sold['second'], $this->sold['returned']],
            'period_from' => self::FROM, 'period_to' => self::TO, 'eligibility' => LegalTaxCredit::ELIGIBLE,
            'eligibility_basis' => 'Written for this test: the certificate names the business.',
            'eligibility_basis_ar' => 'كُتب لهذا الاختبار: الشهادة تسمّي المنشأة.', ...$with,
        ]);
    }

    private function paper(string $classification = DocumentCategory::TAX_CERTIFICATE): int
    {
        app(LegalEntityContext::class)->resolve($this->owner);

        return (int) LegalDocument::query()->create([
            'legal_entity_id' => $this->entity->id, 'classification' => $classification, 'title' => 'Synthetic certificate of tax held back',
            'title_ar' => 'شهادة اختبارية بضريبة مستقطعة', 'version' => 1, 'state' => 'active', 'legal_hold' => false,
        ])->id;
    }

    private function tax(?string $category): Tax
    {
        $tax = Tax::query()->withoutGlobalScopes()->create([
            'odoo_connection_id' => $this->company->odoo_connection_id, 'odoo_id' => ++$this->taxNumber, 'company_id' => $this->company->id,
            'name' => 'Fixture '.($category ?? 'nobody sorted'), 'type_tax_use' => 'sale', 'amount_type' => 'percent', 'amount' => '-5', 'classification' => 'rated',
        ]);

        if ($category !== null) {
            DB::table('tax_category_assignments')->insert([
                'company_id' => $this->company->id, 'tax_id' => $tax->id, 'category' => $category, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return $tax;
    }

    private function sale(string $on, string $amount, string $heldBack, ?string $country, Tax $tax, string $type = 'out_invoice'): int
    {
        $invoice = $this->document($this->company, $on, $amount, $heldBack, $type, taxOdooId: (int) $tax->odoo_id);
        $number = 70_000 + (int) $invoice->id;
        $customer = Partner::query()->withoutGlobalScopes()->create([
            'odoo_connection_id' => $this->company->odoo_connection_id, 'odoo_id' => $number, 'commercial_partner_odoo_id' => $number, 'company_id' => $this->company->id,
            'name' => 'Synthetic customer '.$number, 'display_name' => 'Synthetic customer '.$number, 'is_company' => true, 'country_code' => $country,
            'is_customer' => true, 'is_supplier' => false, 'active' => true,
        ]);
        Invoice::query()->withoutGlobalScopes()->whereKey($invoice->id)->update([
            'partner_id' => $customer->id, 'partner_odoo_id' => $number, 'commercial_partner_odoo_id' => $number, 'partner_name' => $customer->name,
        ]);
        InvoiceTax::query()->withoutGlobalScopes()->where('invoice_id', $invoice->id)->update(['tax_id' => $tax->id]);

        return (int) $invoice->id;
    }
}
