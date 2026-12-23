<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Legal\CrossBorder\CrossBorderVocabulary;
use App\Domain\Legal\CrossBorder\CrossingDirection;
use App\Domain\Legal\CrossBorder\Crossings;
use App\Domain\Legal\CrossBorder\Determinations;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Rules\RecordAttribute;
use App\Models\CrossBorderDetermination;
use App\Models\CrossBorderFact;
use App\Models\LegalEntityCompany;
use App\Models\LegalObligation;
use App\Models\LegalRuleVersion;
use App\Models\Product;
use App\Models\SupplyClassification;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\NothingSoldBefore;
use Tests\Support\SupersedesAnApprovedRule;
use Tests\Support\TradesAcrossBorders;
use Tests\TestCase;

/**
 * A supply across a border: what is known, what is not, and what approved rules make of it.
 *
 * Every rule here is invented. What is under test is that a country is never assumed, that a
 * question with something missing stays open and says what is missing, and that an answer can be
 * given again from what was stored with it.
 */
final class CrossBorderSupplyTest extends TestCase
{
    use RefreshDatabase;
    use SupersedesAnApprovedRule;
    use TradesAcrossBorders;

    protected function setUp(): void
    {
        parent::setUp();
        $this->startTrading();
    }

    #[Test]
    public function the_direction_of_every_combination_is_the_same_in_the_list_and_on_the_page(): void
    {
        $fields = ['supplier_country', 'customer_country', 'dispatch_country', 'destination_country'];
        $kinds = [null, ...CrossBorderVocabulary::SUPPLY_KINDS];
        $countries = [null, 'KW', 'AE', 'SA'];
        $sql = CrossingDirection::sql('c.kind', array_combine($fields, array_map(static fn (string $f): string => 'c.'.$f, $fields)), '?');
        $checked = 0;

        foreach ($kinds as $kind) {
            $cases = [];

            foreach ($countries as $a) {
                foreach ($countries as $b) {
                    foreach ($countries as $c) {
                        foreach ($countries as $d) {
                            $cases[] = array_combine($fields, [$a, $b, $c, $d]);
                        }
                    }
                }
            }

            $values = implode(',', array_fill(0, count($cases), '(?::int, ?::text, ?::text, ?::text, ?::text, ?::text)'));
            $bindings = ['KW', 'KW'];

            foreach ($cases as $index => $case) {
                array_push($bindings, $index, $kind, ...array_values($case));
            }

            $read = collect(DB::select(
                "SELECT c.n, {$sql} AS direction FROM (VALUES {$values}) AS c(n, kind, supplier_country, customer_country, dispatch_country, destination_country)",
                $bindings,
            ))->pluck('direction', 'n');

            foreach ($cases as $index => $case) {
                self::assertSame(CrossingDirection::of($kind, $case, 'KW'), $read[$index], json_encode([$kind, $case], JSON_THROW_ON_ERROR));
                $checked++;
            }
        }

        self::assertSame(1024, $checked);
    }

    /** Nothing is filled in with the company's own country, and nothing turns into an obligation. */
    #[Test]
    public function place_of_supply_is_undetermined_when_the_destination_is_unknown(): void
    {
        $this->treatmentRule($this->here, CrossBorderVocabulary::PLACE_OF_SUPPLY, 'destination_country');
        $invoice = $this->document($this->party('AE'));
        $this->describe($invoice, ['supply_kind' => 'goods']);

        $answer = $this->answered($invoice, CrossBorderVocabulary::PLACE_OF_SUPPLY);

        self::assertSame('undetermined', $answer['status']);
        self::assertNull($answer['jurisdiction_id']);
        self::assertNull($answer['outcome']);
        self::assertSame('something_is_not_recorded', $answer['reasons'][0]['key']);
        self::assertSame(['destination_country'], $answer['reasons'][0]['names']);
        self::assertStringContainsString('where it was sent to', $answer['reasons'][0]['text']);
        self::assertSame(0, LegalObligation::query()->withoutGlobalScopes()->count());

        // The same supply once somebody says where it went, and that country's own rule agrees.
        $this->treatmentRule($this->there, CrossBorderVocabulary::PLACE_OF_SUPPLY, 'destination_country', ['packCode' => 'FIX.there_vat']);
        $this->describe($invoice, ['supply_kind' => 'goods', 'dispatch_country' => 'KW', 'destination_country' => 'AE']);
        $settled = $this->answered($invoice, CrossBorderVocabulary::PLACE_OF_SUPPLY);

        self::assertSame('determined', $settled['status']);
        self::assertSame('AE', $settled['outcome']);
        self::assertSame((int) $this->there->id, $settled['jurisdiction_id']);
        self::assertNotNull($settled['rule_version_id']);
        self::assertContains('destination_country', array_column($settled['facts_used'], 'field'));
    }

    #[Test]
    public function a_fact_with_no_country_reads_unknown_not_the_company_country(): void
    {
        $invoice = $this->document($this->party(null));

        $row = $this->ask($this->reader, 'GET', $this->crossings())->assertOk()->json('data.0');

        self::assertSame($invoice, $row['id']);
        self::assertSame('undetermined', $row['direction']);
        self::assertNull($row['countries']['customer_country']);
        self::assertNull($row['countries']['destination_country']);
        self::assertSame(['supply_kind'], $row['missing']);

        // The document says who sells. It does not say where the goods came from.
        self::assertSame('KW', $row['countries']['supplier_country']);
        self::assertNull($row['countries']['dispatch_country']);
    }

    /** Odoo files the people of a business as people, and a document is often made out to one of them. */
    #[Test]
    public function a_document_made_out_to_a_person_of_a_business_is_one_to_the_business(): void
    {
        [$business, $theirs, $private, $numbered] = [$this->party('AE'), $this->party('AE', isACompany: false), $this->party('AE', isACompany: false), $this->party('AE', isACompany: false)];
        $theirs->update(['commercial_partner_odoo_id' => $business->odoo_id]);
        $numbered->update(['vat' => 'SYN-1']);

        self::assertSame([true, false, null], array_map(
            fn (int $document): ?bool => array_column(
                $this->ask($this->reader, 'GET', $this->crossings("documents/{$document}"))->assertOk()->json('data.values'), 'value', 'field',
            )['customer_is_a_business'],
            [$this->document($theirs), $this->document($private), $this->document($numbered)],
        ));
    }

    /** A foreign address on a customer is not a shipment abroad. */
    #[Test]
    public function a_customer_with_a_foreign_address_is_not_read_as_an_export(): void
    {
        $goods = $this->document($this->party('AE'));
        $this->ask($this->clerk, 'POST', $this->crossings('classifications'), [
            'product_id' => $this->product->id, 'kind' => 'goods', 'basis' => 'A cream in a jar',
            'effective_from' => '2026-01-01',
        ])->assertCreated();

        self::assertSame('undetermined', $this->ask($this->reader, 'GET', $this->crossings("documents/{$goods}"))->json('data.direction'));

        // A service is supplied by one party to the other, so there the two addresses do decide.
        $service = $this->document($this->party('AE'));
        $this->describe($service, ['supply_kind' => 'service']);

        self::assertSame('export', $this->ask($this->reader, 'GET', $this->crossings("documents/{$service}"))->json('data.direction'));
    }

    #[Test]
    public function an_ai_proposed_nexus_fact_is_not_read_by_the_engine(): void
    {
        $this->treatmentRule($this->there, CrossBorderVocabulary::PLACE_OF_SUPPLY, 'destination_country');
        $invoice = $this->document($this->party('AE'));
        $this->describe($invoice, [
            'supply_kind' => 'goods', 'dispatch_country' => 'KW', 'destination_country' => 'AE',
            'provenance' => 'ai_proposed', 'confidence' => 0.9,
        ]);

        $page = $this->ask($this->reader, 'GET', $this->crossings("documents/{$invoice}"))->json('data');

        self::assertSame('undetermined', $page['direction']);
        self::assertNull($page['description']);
        self::assertSame('AE', $page['proposals'][0]['destination_country']);
        self::assertSame('undetermined', $this->answered($invoice, CrossBorderVocabulary::PLACE_OF_SUPPLY)['status']);

        // A person accepts it, in their own name.
        $this->ask($this->clerk, 'POST', $this->crossings("records/{$page['proposals'][0]['id']}/confirmation"), [
            'checked_against' => 'The transport document',
        ])->assertOk();

        self::assertSame('determined', $this->answered($invoice, CrossBorderVocabulary::PLACE_OF_SUPPLY)['status']);
        self::assertSame([(int) $this->clerk->id], CrossBorderFact::query()->withoutGlobalScopes()
            ->where('provenance', 'verified')->pluck('verified_by')->map(intval(...))->all());
    }

    /** There is one description of a document, whoever it came from. */
    #[Test]
    public function an_accepted_proposal_takes_the_place_of_what_stood_and_a_refused_one_leaves_the_list(): void
    {
        $invoice = $this->document($this->party('AE'));
        $this->describe($invoice, ['supply_kind' => 'goods', 'destination_country' => 'SA']);
        $this->describe($invoice, ['supply_kind' => 'goods', 'destination_country' => 'AE', 'provenance' => 'ai_proposed']);
        $this->describe($invoice, ['supply_kind' => 'service', 'provenance' => 'ai_proposed']);
        $page = fn (): array => $this->ask($this->reader, 'GET', $this->crossings("documents/{$invoice}"))->json('data');

        self::assertSame('SA', $page()['description']['destination_country']);
        [$second, $first] = array_column($page()['proposals'], 'id');

        $this->ask($this->clerk, 'POST', $this->crossings("records/{$first}/confirmation"), ['checked_against' => 'The waybill'])->assertOk();
        $this->ask($this->clerk, 'POST', $this->crossings("records/{$second}/end"), ['last_day' => '2026-12-22'])->assertOk();

        self::assertSame('AE', $page()['description']['destination_country']);
        self::assertSame([], $page()['proposals']);
        self::assertSame(1, CrossBorderFact::query()->withoutGlobalScopes()->authoritative()->whereNull('superseded_by_id')->count());

        // What a person recorded about a document is corrected. It does not run out.
        $this->ask($this->clerk, 'POST', $this->crossings("records/{$page()['description']['id']}/end"), ['last_day' => '2026-12-22'])
            ->assertStatus(422)->assertJsonPath('problems', ['a_document_is_corrected_and_not_ended']);
    }

    /** One country may not decide that another one taxes the supply. */
    #[Test]
    public function a_rule_of_one_country_cannot_settle_what_another_country_taxes(): void
    {
        $this->treatmentRule($this->here, CrossBorderVocabulary::PLACE_OF_SUPPLY, 'destination_country');
        $invoice = $this->document($this->party('AE'));
        $this->describe($invoice, ['supply_kind' => 'goods', 'dispatch_country' => 'KW', 'destination_country' => 'AE']);

        $answer = $this->answered($invoice, CrossBorderVocabulary::PLACE_OF_SUPPLY);

        self::assertSame('review_required', $answer['status']);
        self::assertNull($answer['jurisdiction_id']);
        self::assertSame('the_country_named_has_no_approved_rule', $answer['reasons'][0]['key']);
        self::assertStringContainsString('United Arab Emirates', $answer['reasons'][0]['text']);
        self::assertSame('legal.approve_actions', $answer['reviewer']['permission']);
    }

    #[Test]
    public function rules_that_name_different_countries_go_to_a_person(): void
    {
        $this->treatmentRule($this->here, CrossBorderVocabulary::PLACE_OF_SUPPLY, 'dispatch_country');
        $this->treatmentRule($this->there, CrossBorderVocabulary::PLACE_OF_SUPPLY, 'destination_country', ['packCode' => 'FIX.there_vat']);
        $invoice = $this->document($this->party('AE'));
        $this->describe($invoice, ['supply_kind' => 'goods', 'dispatch_country' => 'KW', 'destination_country' => 'AE']);

        $answer = $this->answered($invoice, CrossBorderVocabulary::PLACE_OF_SUPPLY);

        self::assertSame('review_required', $answer['status']);
        self::assertSame('the_rules_name_different_countries', $answer['reasons'][0]['key']);
        self::assertEqualsCanonicalizing(['KW', 'AE'], $answer['reasons'][0]['names']);
    }

    /** A rule nobody approved is in the database and says nothing. */
    #[Test]
    public function a_rule_nobody_approved_answers_no_question(): void
    {
        $this->treatmentRule($this->there, CrossBorderVocabulary::PLACE_OF_SUPPLY, 'destination_country', ['activate' => false, 'publish' => false]);
        $invoice = $this->document($this->party('AE'));
        $this->describe($invoice, ['supply_kind' => 'goods', 'dispatch_country' => 'KW', 'destination_country' => 'AE']);

        $answer = $this->answered($invoice, CrossBorderVocabulary::PLACE_OF_SUPPLY);

        self::assertSame('undetermined', $answer['status']);
        self::assertSame('no_approved_rule_in_that_country', $answer['reasons'][0]['key']);
        self::assertSame([], $answer['rules']);
        self::assertSame('legal.approve_rules', $answer['reviewer']['permission']);
    }

    /** Customs asks both countries, and the strictest answer is the one that has to be met. */
    #[Test]
    public function customs_needs_both_countries_to_have_answered_and_the_strictest_wins(): void
    {
        $this->treatmentRule($this->here, CrossBorderVocabulary::CUSTOMS_AND_ORIGIN, 'no_formality');
        $invoice = $this->document($this->party('AE'));
        $this->describe($invoice, ['supply_kind' => 'goods', 'dispatch_country' => 'KW', 'destination_country' => 'AE']);

        $open = $this->answered($invoice, CrossBorderVocabulary::CUSTOMS_AND_ORIGIN);
        self::assertSame('undetermined', $open['status']);
        self::assertSame(['AE'], $open['reasons'][0]['names']);

        $this->treatmentRule($this->there, CrossBorderVocabulary::CUSTOMS_AND_ORIGIN, 'document_required', ['packCode' => 'FIX.there_customs'], 'A certificate of origin');
        $settled = $this->answered($invoice, CrossBorderVocabulary::CUSTOMS_AND_ORIGIN);

        self::assertSame('determined', $settled['status']);
        self::assertSame('document_required', $settled['outcome']);
        self::assertSame(['A certificate of origin'], array_values(array_filter(array_column($settled['rules'], 'names'))));
    }

    #[Test]
    public function a_transfer_of_data_is_asked_of_the_country_it_leaves(): void
    {
        $this->treatmentRule($this->here, CrossBorderVocabulary::DATA_TRANSFER_BASIS, 'permitted_with_safeguards', [], 'A signed data transfer agreement');

        $class = $this->ask($this->clerk, 'POST', $this->crossings('classes'), [
            'record_kind' => 'data_transfer', 'transaction_class' => 'Customer files held by a host abroad',
            'data_category' => 'personal', 'dispatch_country' => 'KW', 'destination_country' => 'AE',
            'effective_from' => '2026-01-01',
        ])->assertCreated()->json('data.id');

        $answer = $this->ask($this->clerk, 'POST', $this->crossings("classes/{$class}/determination"))->assertOk()->json('data');

        self::assertSame('export', $answer['direction']);
        self::assertSame(['data_transfer_basis'], array_column($answer['answers'], 'question'));
        self::assertSame('permitted_with_safeguards', $answer['answers'][0]['outcome']);
        self::assertSame('A signed data transfer agreement', $answer['answers'][0]['rules'][0]['names']);
    }

    #[Test]
    public function what_was_described_as_a_class_is_read_where_no_document_was_described(): void
    {
        $this->ask($this->clerk, 'POST', $this->crossings('classes'), [
            'record_kind' => 'data_transfer', 'transaction_class' => 'Customer files held by a host abroad',
            'data_category' => 'personal', 'dispatch_country' => 'KW', 'destination_country' => 'AE',
            'effective_from' => '2026-01-01',
        ])->assertCreated();

        $this->ask($this->reader, 'GET', "entities/{$this->entity->id}/activities")->assertOk();

        app(LegalEntityContext::class)->resolve($this->reader);
        $read = app(Crossings::class)->recordedWithin($this->entity, CarbonImmutable::parse('2026-01-01'), CarbonImmutable::parse('2026-12-31'));

        self::assertCount(1, $read);
        self::assertSame('AE', $read->first()->values[RecordAttribute::DESTINATION_COUNTRY]);
    }

    #[Test]
    public function the_odoo_product_row_is_never_written_by_the_classifier(): void
    {
        $was = DB::table('products')->where('id', $this->product->id)->first();

        $this->ask($this->clerk, 'POST', $this->crossings('classifications'), [
            'product_id' => $this->product->id, 'kind' => 'service', 'basis' => 'Read from the contract',
            'effective_from' => '2026-01-01', 'checked_against' => 'The contract',
        ])->assertCreated();

        self::assertEquals($was, DB::table('products')->where('id', $this->product->id)->first());
        self::assertSame(1, SupplyClassification::query()->withoutGlobalScopes()->count());
    }

    #[Test]
    public function a_combo_product_without_a_classification_reads_unclassified(): void
    {
        $combo = $this->mirrored($this->company, 777, ['name' => 'A set of two', 'product_type' => 'combo']);
        $invoice = $this->document($this->party('AE'), productId: (int) $combo->id);

        $rows = collect($this->ask($this->reader, 'GET', $this->crossings('classifications?only=unclassified'))->assertOk()->json('data'));
        self::assertNull($rows->firstWhere('product_id', $combo->id)['classification']);
        self::assertSame('combo', $rows->firstWhere('product_id', $combo->id)['books_type']);
        self::assertSame(['supply_kind'], $this->ask($this->reader, 'GET', $this->crossings("documents/{$invoice}"))->json('data.missing'));

        // Two products that are different things in law do not make one kind of supply.
        foreach ([[$combo, 'goods'], [$this->product, 'service']] as [$product, $kind]) {
            $this->ask($this->clerk, 'POST', $this->crossings('classifications'), [
                'product_id' => $product->id, 'kind' => $kind, 'basis' => 'A reading', 'effective_from' => '2026-01-01',
            ])->assertCreated();
        }

        self::assertSame('goods', $this->ask($this->reader, 'GET', $this->crossings("documents/{$invoice}"))->json('data.moves'));

        DB::table('invoice_items')->insert([
            ...(array) DB::table('invoice_items')->where('invoice_id', $invoice)->first(),
            'id' => 9_000_001, 'odoo_id' => 9_000_001, 'product_id' => $this->product->id,
        ]);

        self::assertSame(['supply_kind'], $this->ask($this->reader, 'GET', $this->crossings("documents/{$invoice}"))->json('data.missing'));
    }

    #[Test]
    public function a_classification_is_read_as_it_stood_on_the_day_of_the_document(): void
    {
        $before = $this->document($this->party('AE'), '2026-03-10');
        $after = $this->document($this->party('AE'), '2026-09-10');

        foreach ([['2026-01-01', 'service'], ['2026-07-01', 'electronically_supplied']] as [$from, $kind]) {
            $this->ask($this->clerk, 'POST', $this->crossings('classifications'), [
                'product_id' => $this->product->id, 'kind' => $kind, 'basis' => 'A reading', 'effective_from' => $from,
            ])->assertCreated();
        }

        self::assertSame('service', $this->ask($this->reader, 'GET', $this->crossings("documents/{$before}"))->json('data.moves'));
        self::assertSame('electronically_supplied', $this->ask($this->reader, 'GET', $this->crossings("documents/{$after}"))->json('data.moves'));
        self::assertSame(['2026-06-30'], $this->endings());

        // One recorded late, about an earlier time, stops where the next one begins.
        $this->ask($this->clerk, 'POST', $this->crossings('classifications'), [
            'product_id' => $this->product->id, 'kind' => 'goods', 'basis' => 'A reading', 'effective_from' => '2025-06-01',
        ])->assertCreated()->assertJsonPath('data.effective_to', '2025-12-31');
        self::assertSame('service', $this->ask($this->reader, 'GET', $this->crossings("documents/{$before}"))->json('data.moves'));
    }

    /** @return list<string> */
    private function endings(): array
    {
        return SupplyClassification::query()->withoutGlobalScopes()->whereNotNull('effective_to')->orderBy('id')
            ->get()->map(static fn (SupplyClassification $row): string => $row->effective_to->toDateString())->all();
    }

    #[Test]
    public function the_list_is_filtered_by_direction_and_counts_what_it_leaves_out(): void
    {
        $abroad = $this->document($this->party('AE', 'A foreign buyer'));
        $this->document($this->party('KW', 'A local buyer'));
        $this->document($this->party(null, 'A buyer with no country'));
        $this->describe($abroad, ['supply_kind' => 'service']);

        $all = $this->ask($this->reader, 'GET', $this->crossings())->assertOk();
        self::assertSame(2, $all->json('meta.total'));
        self::assertSame(1, $all->json('meta.same_country'));
        self::assertSame(1, $all->json('meta.directions.export'));
        self::assertSame(1, $all->json('meta.directions.undetermined'));

        self::assertSame([$abroad], array_column($this->ask($this->reader, 'GET', $this->crossings('?direction=export'))->json('data'), 'id'));
        self::assertSame([], $this->ask($this->reader, 'GET', $this->crossings('?direction=import'))->json('data'));
        self::assertSame(0, $this->ask($this->reader, 'GET', $this->crossings('?from=2026-01-01&to=2026-01-31'))->json('meta.total'));
    }

    /** The customer's name and the amount are two permissions, and neither can be searched out. */
    #[Test]
    public function a_reader_without_the_permission_sees_neither_the_customer_nor_the_amount(): void
    {
        $this->document($this->party('AE', 'Northwind Synthetic'));

        $masked = $this->ask($this->reader, 'GET', $this->crossings())->assertOk();
        self::assertNull($masked->json('data.0.document.counterparty'));
        self::assertNull($masked->json('data.0.document.amount'));
        self::assertTrue($masked->json('meta.names_withheld'));
        self::assertTrue($masked->json('meta.amounts_withheld'));
        self::assertSame(0, $this->ask($this->reader, 'GET', $this->crossings('?search=Northwind'))->json('meta.total'));
        self::assertStringNotContainsString('Northwind', (string) $masked->getContent());

        $whole = $this->userWith([
            Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES, Permissions::FINANCE_VIEW,
        ], [(int) $this->company->id]);
        $seen = $this->ask($whole, 'GET', $this->crossings('?search=Northwind'))->assertOk();

        self::assertSame('Northwind Synthetic', $seen->json('data.0.document.counterparty'));
        self::assertSame('KWD', $seen->json('data.0.document.amount.currency'));
    }

    /** Holding the entity is not enough to read a document of a company one does not hold. */
    #[Test]
    public function a_document_of_a_company_the_reader_does_not_hold_is_not_listed_or_opened(): void
    {
        $entity = $this->entityFor($this->otherCompany, 'Synthetic Abroad', $this->there);
        $invoice = $this->document($this->party('KW', of: $this->otherCompany), of: $this->otherCompany);

        $this->ask($this->reader, 'GET', "entities/{$entity->id}/crossings")->assertNotFound();
        $this->ask($this->reader, 'GET', $this->crossings("documents/{$invoice}"))->assertNotFound();
        $this->ask($this->clerk, 'POST', $this->crossings("documents/{$invoice}/description"), ['supply_kind' => 'goods'])->assertNotFound();
        self::assertSame(0, CrossBorderFact::query()->withoutGlobalScopes()->count());
    }

    /**
     * An entity may have two companies, and holding either of them opens it. What was said of a document or a product in
     * the other's books is not theirs to confirm or to end, and they are answered as for a number nobody has.
     */
    #[Test]
    public function what_is_said_of_a_document_or_a_product_is_settled_only_by_whoever_holds_its_company(): void
    {
        LegalEntityCompany::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity->id, 'company_id' => $this->otherCompany->id, 'odoo_connection_id' => $this->otherCompany->odoo_connection_id,
            'link_state' => LegalEntityCompany::VERIFIED, 'verified_by' => $this->userWith([], [], true)->id, 'verified_at' => now(),
        ]);
        NothingSoldBefore::of((int) $this->entity->id);
        $both = $this->userWithEverything([(int) $this->company->id, (int) $this->otherCompany->id]);
        $product = $this->mirrored($this->otherCompany, 502, ['company_id' => $this->otherCompany->id]);
        $goods = ['supply_kind' => 'goods', 'dispatch_country' => 'KW', 'destination_country' => 'AE'];

        // Of two documents: one described by somebody of that company, one read by the assistant and waiting for them.
        foreach ([$goods, [...$goods, 'provenance' => LegalFactKey::AI_PROPOSED, 'confidence' => '0.8']] as $said) {
            $theirs = $this->document($this->party('AE', of: $this->otherCompany), of: $this->otherCompany);
            $this->ask($both, 'POST', $this->crossings("documents/{$theirs}/description"), $said)->assertCreated();
        }

        [$described, $proposed] = CrossBorderFact::query()->withoutGlobalScopes()->orderBy('id')->pluck('id')->map(intval(...))->all();
        $classified = (int) $this->ask($both, 'POST', $this->crossings('classifications'), [
            'product_id' => $product->id, 'kind' => 'goods', 'basis' => 'Written for this test.', 'effective_from' => '2026-01-01',
        ])->assertCreated()->json('data.id');

        $acts = [
            ['records/%d/confirmation', $described, ['checked_against' => 'The waybill']],
            ['records/%d/end', $proposed, ['last_day' => '2026-12-01']],
            ['classifications/%d/confirmation', $classified, ['checked_against' => 'The licence']],
        ];
        $kept = static fn (): array => [CrossBorderFact::query()->withoutGlobalScopes()->orderBy('id')->get()->toArray(), SupplyClassification::query()->withoutGlobalScopes()->get()->toArray()];
        $before = $kept();

        foreach ($acts as [$path, $id, $body]) {
            $asked = fn (int $number): string => (string) $this->ask($this->clerk, 'POST', $this->crossings(sprintf($path, $number)), $body)->assertNotFound()->getContent();
            self::assertSame($asked(2_000_000_000), $asked($id), $path.' says that it is there');
        }

        self::assertSame($before, $kept());

        foreach ($acts as [$path, $id, $body]) {
            $this->ask($both, 'POST', $this->crossings(sprintf($path, $id)), $body)->assertOk();
        }

        self::assertNotSame($before, $kept());
    }

    #[Test]
    public function a_reader_may_not_write_and_nothing_in_the_books_is_written(): void
    {
        $invoice = $this->document($this->party('AE'));
        $was = DB::table('invoices')->where('id', $invoice)->first();

        foreach ([
            ['documents/'.$invoice.'/description', ['supply_kind' => 'goods']],
            ['documents/'.$invoice.'/determination', []],
            ['classes', ['record_kind' => 'supply', 'transaction_class' => 'x', 'effective_from' => '2026-01-01', 'supply_kind' => 'goods']],
            ['classifications', ['product_id' => $this->product->id, 'kind' => 'goods', 'basis' => 'x', 'effective_from' => '2026-01-01']],
        ] as [$path, $body]) {
            $this->ask($this->reader, 'POST', $this->crossings($path), $body)->assertForbidden();
        }

        $this->describe($invoice, ['supply_kind' => 'goods', 'dispatch_country' => 'KW', 'destination_country' => 'AE']);
        $this->answered($invoice, CrossBorderVocabulary::PLACE_OF_SUPPLY);

        self::assertEquals($was, DB::table('invoices')->where('id', $invoice)->first());
    }

    #[Test]
    public function a_correction_replaces_a_description_and_the_earlier_one_stays_readable(): void
    {
        $invoice = $this->document($this->party('AE'));
        $this->describe($invoice, ['supply_kind' => 'goods', 'destination_country' => 'SA']);
        $this->describe($invoice, ['supply_kind' => 'goods', 'dispatch_country' => 'KW', 'destination_country' => 'AE', 'checked_against' => 'The waybill']);

        $page = $this->ask($this->reader, 'GET', $this->crossings("documents/{$invoice}"))->json('data');

        self::assertSame('AE', $page['description']['destination_country']);
        self::assertTrue($page['description']['is_confirmed']);
        self::assertSame('The waybill', $page['description']['source_note']);
        self::assertSame(['SA'], array_column($page['earlier'], 'destination_country'));
        self::assertSame('2026-11-10', $page['description']['effective_from']);
    }

    #[Test]
    public function recomputing_a_stored_determination_from_its_trace_reproduces_it(): void
    {
        $this->treatmentRule($this->there, CrossBorderVocabulary::PLACE_OF_SUPPLY, 'destination_country', $this->onlyFor('goods'));
        $this->treatmentRule($this->there, CrossBorderVocabulary::CUSTOMS_AND_ORIGIN, 'restricted', ['packCode' => 'FIX.there_customs']);
        $settled = $this->document($this->party('AE'));
        $open = $this->document($this->party('AE'));
        $this->describe($settled, ['supply_kind' => 'goods', 'dispatch_country' => 'KW', 'destination_country' => 'AE']);
        $this->describe($open, ['destination_country' => 'AE', 'dispatch_country' => 'KW']);
        $this->answered($settled, CrossBorderVocabulary::PLACE_OF_SUPPLY);
        $this->answered($open, CrossBorderVocabulary::PLACE_OF_SUPPLY);

        $kept = CrossBorderDetermination::query()->withoutGlobalScopes()->get();
        self::assertSame(['determined', 'undetermined'], $kept->pluck('status')->unique()->sort()->values()->all());

        foreach ($kept as $row) {
            self::assertTrue(app(Determinations::class)->replay($row)['agrees'], $row->question.' '.$row->status);
        }

        // Break the stored case and the answer no longer follows from it, which is what a replay is for.
        $row = $kept->firstWhere('status', 'determined');
        $case = $row->case_put;
        $case['values']['destination_country'] = 'KW';
        $row->setAttribute('case_put', $case);
        self::assertFalse(app(Determinations::class)->replay($row)['agrees']);
    }

    #[Test]
    public function a_new_rule_version_supersedes_rather_than_rewrites_a_determination(): void
    {
        $first = $this->treatmentRule($this->there, CrossBorderVocabulary::CUSTOMS_AND_ORIGIN, 'restricted');
        $this->treatmentRule($this->here, CrossBorderVocabulary::CUSTOMS_AND_ORIGIN, 'no_formality');
        $invoice = $this->document($this->party('AE'));
        $this->describe($invoice, ['supply_kind' => 'goods', 'dispatch_country' => 'KW', 'destination_country' => 'AE']);
        $was = $this->answered($invoice, CrossBorderVocabulary::CUSTOMS_AND_ORIGIN);

        // Asking again with nothing changed writes nothing.
        self::assertSame($was['id'], $this->answered($invoice, CrossBorderVocabulary::CUSTOMS_AND_ORIGIN)['id']);

        $this->supersedeApprovedRule(
            LegalRuleVersion::query()->findOrFail($first),
            ['question' => CrossBorderVocabulary::CUSTOMS_AND_ORIGIN, 'answer' => 'prohibited'],
            '2026.02', '2026.02.1', '2026-10-01', '2026-10-01',
        );
        $now = $this->answered($invoice, CrossBorderVocabulary::CUSTOMS_AND_ORIGIN);

        self::assertNotSame($was['id'], $now['id']);
        self::assertSame('prohibited', $now['outcome']);

        $old = CrossBorderDetermination::query()->withoutGlobalScopes()->findOrFail($was['id']);
        self::assertSame('restricted', $old->outcome);
        self::assertSame($now['id'], (int) $old->superseded_by_id);
        self::assertContains($first, $old->rule_version_ids);
        self::assertTrue(app(Determinations::class)->replay($old)['agrees']);

        $this->expectExceptionMessageMatches('/cross_border_determinations/');
        DB::table('cross_border_determinations')->where('id', $old->id)->update(['outcome' => 'prohibited']);
    }

    #[Test]
    public function what_cannot_be_recorded_is_refused_with_every_reason_in_both_languages(): void
    {
        $refused = $this->ask($this->clerk, 'POST', $this->crossings('classes'), [
            'record_kind' => 'data_transfer', 'transaction_class' => 'Files', 'supply_kind' => 'goods',
            'effective_from' => '2026-01-01',
        ])->assertStatus(422);

        self::assertSame(['a_transfer_of_data_has_no_kind_of_supply'], $refused->json('problems'));
        self::assertNotSame('', $refused->json('details.0.ar'));

        $this->ask($this->clerk, 'POST', $this->crossings('classifications'), [
            'product_id' => $this->product->id, 'kind' => 'goods', 'basis' => 'x', 'effective_from' => '2026-01-01',
            'legal_source_version_id' => 999_999,
        ])->assertStatus(422)->assertJsonPath('problems', ['the_source_is_not_one_to_rely_on']);

        $this->ask($this->clerk, 'POST', $this->crossings('classifications'), [
            'product_id' => 999_999, 'kind' => 'goods', 'basis' => 'x', 'effective_from' => '2026-01-01',
        ])->assertStatus(422)->assertJsonPath('problems', ['the_product_is_not_in_these_books']);

        self::assertInstanceOf(Product::class, $this->product);
    }
}
