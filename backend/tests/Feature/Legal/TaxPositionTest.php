<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Rules\RuleInputs;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Tax\RateDecision;
use App\Domain\Legal\Tax\SaleAttribute;
use App\Domain\Legal\Tax\TaxDisclosure;
use App\Domain\Legal\Tax\TaxPosition;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalRuleVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsAnApprovedRule;
use Tests\Support\BuildsASale;
use Tests\TestCase;

/**
 * What one legal entity's tax position was — V4 §10 and §12, and the half of M4's acceptance this
 * engine owns: *recorded versus estimated tax separated, unknowns visible, approved rule versions
 * reproducible.*
 *
 * Every test here is a way of asking whether one of three separations still holds.
 *
 * **A fact is not an interpretation.** Tax Odoo posted is a record; tax a rule works out is an
 * estimate; and neither may ever be printed in the other's place. Where no approved rule states a
 * rate there is no estimate — and the platform does not quietly fall back to the rate the
 * business has been charging, which would be the recorded figure wearing an estimate's name.
 *
 * **A difference needs two sides.** Where either is missing the gap is unavailable: not the one
 * side on its own, which would report the whole of the recorded tax as a discrepancy, and not
 * nought, which would report an agreement nobody tested.
 *
 * **A guess is not an answer.** A jurisdiction usually states several rates. Choosing between them
 * for a given sale needs each rule's applicability evaluated against what was actually sold, and
 * until that exists the position says it cannot estimate rather than picking one. A guessed tax
 * liability is the most dangerous figure this product could print.
 */
final class TaxPositionTest extends TestCase
{
    use BuildsAnApprovedRule, BuildsASale, RefreshDatabase;

    private const FROM = '2026-01-01';

    private const TO = '2026-03-31';

    private int $companyId;

    private int $connectionId;

    private Jurisdiction $jurisdiction;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $company] = $this->seedCompanies();
        $this->companyId = (int) $company->id;
        $this->connectionId = (int) $connection->id;

        $this->jurisdiction = Jurisdiction::query()->create([
            'code' => 'AE',
            'level' => 'country',
            'country_code' => 'AE',
            'name' => 'United Arab Emirates',
            'name_ar' => 'الإمارات العربية المتحدة',
            'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]);

    }

    // ── A fact is a fact ──────────────────────────────────────────────────────────────

    #[Test]
    public function the_tax_recorded_is_what_odoo_posted_and_nothing_else(): void
    {
        $entity = $this->entity();
        $this->link($entity, 'verified');

        $this->taxLine('out_invoice', base: '1000.000', tax: '50.000');
        $this->taxLine('out_invoice', base: '2000.000', tax: '100.000');
        $this->taxLine('in_invoice', base: '400.000', tax: '20.000');

        $figures = $this->position($entity)['figures'];

        self::assertSame(Metric::OK, $figures['tax_collected']->state);
        self::assertSame('150.000', $figures['tax_collected']->money()?->toResponseString());
        self::assertSame('20.000', $figures['tax_paid']->money()?->toResponseString());
        self::assertSame('3000.000', $figures['taxable_base']->money()?->toResponseString());
    }

    /**
     * A credit note reduces what was collected rather than adding to it. The sign column carries
     * the direction, and reading the amounts without it turns a refund into a sale.
     */
    #[Test]
    public function a_credit_note_reduces_the_tax_collected(): void
    {
        $entity = $this->entity();
        $this->link($entity, 'verified');

        $this->taxLine('out_invoice', base: '1000.000', tax: '50.000');
        $this->taxLine('out_refund', base: '200.000', tax: '10.000', sign: -1);

        self::assertSame('40.000', $this->position($entity)['figures']['tax_collected']->money()?->toResponseString());
    }

    #[Test]
    public function a_draft_or_removed_row_is_not_a_recorded_tax(): void
    {
        $entity = $this->entity();
        $this->link($entity, 'verified');

        $this->taxLine('out_invoice', base: '1000.000', tax: '50.000');
        $this->taxLine('out_invoice', base: '9999.000', tax: '999.000', state: 'draft');
        $this->taxLine('out_invoice', base: '8888.000', tax: '888.000', removed: true);

        self::assertSame('50.000', $this->position($entity)['figures']['tax_collected']->money()?->toResponseString());
    }

    /**
     * A proposed link is somebody saying a company probably belongs to this entity. Attributing
     * tax on a probably is how a figure ends up as evidence in the wrong file — so it is excluded,
     * and the count of what was excluded travels with the answer rather than being swallowed.
     */
    #[Test]
    public function a_company_linked_but_not_verified_is_excluded_and_counted(): void
    {
        $entity = $this->entity();
        $this->link($entity, 'proposed');

        $this->taxLine('out_invoice', base: '1000.000', tax: '50.000');

        $position = $this->position($entity);

        self::assertSame(Metric::UNAVAILABLE, $position['figures']['tax_collected']->state);
        self::assertSame(Unavailable::NO_COMPANY_IN_SCOPE, $position['figures']['tax_collected']->reason);
        self::assertSame(0, $position['basis']['companies_counted']);
        self::assertSame(1, $position['basis']['companies_excluded_unverified']);
    }

    // ── An interpretation is an interpretation ────────────────────────────────────────

    #[Test]
    public function one_approved_rate_gives_an_estimate_that_names_the_version_it_came_from(): void
    {
        $entity = $this->entity();
        $this->link($entity, 'verified');
        $this->taxLine('out_invoice', base: '1000.000', tax: '50.000');

        $version = $this->rateRule('5');
        $figures = $this->position($entity)['figures'];

        // An estimate, never `ok`: it is this platform's arithmetic, not Odoo's record.
        self::assertSame(Metric::ESTIMATED, $figures['tax_estimated']->state);
        self::assertSame('50.000', $figures['tax_estimated']->decimal());

        // And reproducible: §33 asks for calculations reproducible from approved rule versions,
        // which a figure that does not name its version cannot be. One entry per shape of sale,
        // each naming the version that decided it and the base it was applied to.
        self::assertSame(
            [[
                'rule_key' => 'vat.standard',
                'rule_version_id' => (int) $version->id,
                'rate' => '5',
                'base' => '1000.000',
                'lines' => 1,
            ]],
            $figures['tax_estimated']->meta['rates'],
        );

        // The estimate covers the whole period, so it says so rather than leaving a reader to
        // work out whether anything was left out.
        self::assertTrue($figures['tax_estimated']->meta['covers_the_whole_period']);
        self::assertSame('1000.000', $figures['base_at_a_decided_rate']->decimal());
        self::assertSame('0.000', $figures['base_without_a_decided_rate']->decimal());
    }

    #[Test]
    public function with_no_approved_rate_there_is_no_estimate_and_the_record_stands_alone(): void
    {
        $entity = $this->entity();
        $this->link($entity, 'verified');
        $this->taxLine('out_invoice', base: '1000.000', tax: '50.000');

        $figures = $this->position($entity)['figures'];

        self::assertSame(Metric::UNAVAILABLE, $figures['tax_estimated']->state);
        self::assertSame(Unavailable::NO_RATE_RULE_IN_FORCE, $figures['tax_estimated']->reason);

        // The recorded figure is untouched by the absence, and is not relabelled as an estimate.
        self::assertSame(Metric::OK, $figures['tax_collected']->state);
        self::assertSame('50.000', $figures['tax_collected']->money()?->toResponseString());
    }

    /**
     * An entity nobody has placed in a jurisdiction yet, which the schema allows and an onboarding
     * screen produces. No rule applies to it, and that is an answer: what Odoo posted is still
     * what Odoo posted.
     */
    #[Test]
    public function an_entity_that_names_no_jurisdiction_has_a_record_and_no_estimate(): void
    {
        $entity = $this->entity();
        $entity->forceFill(['jurisdiction_id' => null])->save();
        $this->link($entity, 'verified');
        $this->taxLine('out_invoice', base: '1000.000', tax: '50.000');

        $position = $this->position($entity);

        self::assertSame('50.000', $position['figures']['tax_collected']->money()?->toResponseString());
        self::assertSame(Unavailable::NO_RATE_RULE_IN_FORCE, $position['figures']['tax_estimated']->reason);
        self::assertStringContainsString('names no jurisdiction', (string) $position['figures']['tax_estimated']->detail);
        self::assertSame([], $position['basis']['rules_ambiguous']);
    }

    /**
     * The guess this engine refuses to make. Standard, reduced and zero all apply to the
     * jurisdiction; which one a given sale falls under is not decidable from these records yet.
     */
    #[Test]
    public function several_approved_rates_give_no_estimate_rather_than_a_chosen_one(): void
    {
        $entity = $this->entity();
        $this->link($entity, 'verified');
        $this->taxLine('out_invoice', base: '1000.000', tax: '50.000');

        // Both before the pack version is published: publishing closes its content, and a rule
        // added afterwards is refused — which is the registry protecting what a reviewer approved.
        $this->rateRule('5', key: 'vat.standard', publish: false);
        $this->rateRule('0', key: 'vat.zero');

        $position = $this->position($entity);
        $estimated = $position['figures']['tax_estimated'];

        self::assertSame(Metric::UNAVAILABLE, $estimated->state);

        // `rate_not_settled`, not `no_rate_rule_in_force`: rates are in force and the question is
        // which of them these goods fall under. The two stay apart because one is a gap in the
        // pack and the other a gap between the pack and the goods.
        self::assertSame(Unavailable::RATE_NOT_SETTLED, $estimated->reason);
        self::assertNotSame('', trim((string) $estimated->detailAr));

        // And the group says which rules overlapped, because the remedy is the curator's: narrow
        // the broader rule to exclude what the other covers.
        $group = $position['classification']['shapes'][0];
        self::assertSame(RateDecision::SEVERAL_RATES_APPLY, $group['state']);
        self::assertStringContainsString('vat.standard (5%)', (string) $group['reason']);
        self::assertStringContainsString('vat.zero (0%)', (string) $group['reason']);
        self::assertNotSame('', trim((string) $group['reason_ar']));

        // Both rules are still named as in force, because §33 asks a reader checking this period
        // to be able to see which rules were asked and not only which answered.
        self::assertSame(
            ['vat.standard', 'vat.zero'],
            array_map(static fn (array $r): string => $r['rule_key'], $position['basis']['rates_in_force']),
        );
    }

    #[Test]
    public function a_period_only_partly_settled_estimates_the_settled_part_and_refuses_the_difference(): void
    {
        $entity = $this->entity();
        $this->link($entity, 'verified');

        $food = $this->aProduct($this->connectionId, category: 'All / Food');
        $unclassified = $this->aProduct($this->connectionId, category: null);

        $this->taxLine('out_invoice', base: '1000.000', tax: '50.000', on: ['product' => $food]);
        $this->taxLine('out_invoice', base: '400.000', tax: '20.000', on: ['product' => $unclassified]);

        $this->approvedRule(
            $this->jurisdiction,
            RuleOutcome::RATE,
            ['rate' => '5', 'unit' => 'percent'],
            key: 'vat.reduced',
            packCode: 'AE.vat',
            expression: ['compare' => ['input' => 'where', 'op' => '=', 'value' => 'All / Food']],
            inputs: ['where' => [
                'type' => RuleInputs::STRING,
                'source' => RuleInputs::FROM_SALE,
                'sale_key' => SaleAttribute::PRODUCT_CATEGORY,
            ]],
        );

        $position = $this->position($entity);
        $figures = $position['figures'];

        // The estimate covers the shape it could place, and says in its own basis how much of the
        // period that is — §4's discipline about publishing a denominator, applied to a figure.
        self::assertSame(Metric::ESTIMATED, $figures['tax_estimated']->state);
        self::assertSame('50.000', $figures['tax_estimated']->decimal());
        self::assertFalse($figures['tax_estimated']->meta['covers_the_whole_period']);
        self::assertSame(1, $figures['tax_estimated']->meta['shapes_covered']);
        self::assertSame(2, $figures['tax_estimated']->meta['shapes_in_period']);

        // Both halves of the base are published. A figure absent from a dashboard reads as zero,
        // and the part no rate was settled on is the part a reader most needs named.
        self::assertSame('1400.000', $figures['sales_base']->decimal());
        self::assertSame('1000.000', $figures['base_at_a_decided_rate']->decimal());
        self::assertSame('400.000', $figures['base_without_a_decided_rate']->decimal());

        // And no difference. An estimate over one shape of sale, set against tax recorded on two,
        // produces a gap that is mostly the shape nobody placed: a figure that would read as
        // under-collection and is arithmetic about coverage.
        self::assertSame(Metric::UNAVAILABLE, $figures['estimate_difference']->state);
        self::assertSame(Unavailable::RATE_NOT_SETTLED, $figures['estimate_difference']->reason);
        self::assertStringContainsString('1 of this period\'s 2 shapes of sale', (string) $figures['estimate_difference']->detail);
        self::assertNotSame('', trim((string) $figures['estimate_difference']->detailAr));

        self::assertSame(
            [RateDecision::NOT_SETTLED => 1],
            $position['basis']['undecided_by_reason'],
        );
        self::assertSame(['product_category'], $position['basis']['sale_attributes_read']);
    }

    #[Test]
    public function a_rule_version_that_is_not_active_states_no_rate(): void
    {
        $entity = $this->entity();
        $this->link($entity, 'verified');
        $this->taxLine('out_invoice', base: '1000.000', tax: '50.000');

        $this->rateRule('5', activate: false);

        self::assertSame(
            Unavailable::NO_RATE_RULE_IN_FORCE,
            $this->position($entity)['figures']['tax_estimated']->reason,
            'a version nobody activated may not decide a figure',
        );
    }

    #[Test]
    public function a_rule_that_takes_effect_after_the_period_states_no_rate_for_it(): void
    {
        $entity = $this->entity();
        $this->link($entity, 'verified');
        $this->taxLine('out_invoice', base: '1000.000', tax: '50.000');

        $this->rateRule('5', effectiveFrom: '2026-07-01');

        self::assertSame(
            Unavailable::NO_RATE_RULE_IN_FORCE,
            $this->position($entity)['figures']['tax_estimated']->reason,
        );
    }

    /**
     * A rate stated in days or in a count is a real rule about something this figure is not.
     * Applying it to money would be nonsense computed confidently.
     */
    #[Test]
    public function a_rate_that_is_not_a_percentage_is_not_applied_to_money(): void
    {
        $entity = $this->entity();
        $this->link($entity, 'verified');
        $this->taxLine('out_invoice', base: '1000.000', tax: '50.000');

        $this->rateRule('5', unit: 'days');

        self::assertSame(
            Unavailable::NO_RATE_RULE_IN_FORCE,
            $this->position($entity)['figures']['tax_estimated']->reason,
        );
    }

    // ── A difference needs two sides ──────────────────────────────────────────────────

    #[Test]
    public function the_difference_is_the_estimate_less_what_was_recorded(): void
    {
        $entity = $this->entity();
        $this->link($entity, 'verified');

        // 1,000 at 5% should have been 50; 30 was posted.
        $this->taxLine('out_invoice', base: '1000.000', tax: '30.000');
        $this->rateRule('5');

        $difference = $this->position($entity)['figures']['estimate_difference'];

        // Three places, not six. `Money` rounds to the currency's own scale at the edge; the
        // engine's six-place working precision is not a figure anybody files.
        self::assertSame('20.000', $difference->decimal());

        // An estimate less a fact is an estimate. Labelling it `ok` would launder one into the
        // other, which is the single thing this engine exists to prevent.
        self::assertSame(Metric::ESTIMATED, $difference->state);
    }

    #[Test]
    public function with_no_estimate_the_difference_is_unavailable_and_not_the_whole_record(): void
    {
        $entity = $this->entity();
        $this->link($entity, 'verified');
        $this->taxLine('out_invoice', base: '1000.000', tax: '50.000');

        $difference = $this->position($entity)['figures']['estimate_difference'];

        self::assertSame(Metric::UNAVAILABLE, $difference->state);
        self::assertSame(Unavailable::NOTHING_TO_COMPARE, $difference->reason);

        // Neither the recorded tax reported as a discrepancy, nor a nought reporting agreement.
        self::assertNull($difference->decimal());
    }

    #[Test]
    public function the_net_needs_both_sides_too(): void
    {
        $entity = $this->entity();
        $this->link($entity, 'verified');

        $this->taxLine('out_invoice', base: '1000.000', tax: '50.000');
        $this->taxLine('in_invoice', base: '400.000', tax: '20.000');

        self::assertSame('30.000', $this->position($entity)['figures']['tax_net']->decimal());
    }

    // ── Currency ──────────────────────────────────────────────────────────────────────

    /**
     * An entity files in the currency of its jurisdiction, not in whichever currency its Odoo
     * company happens to keep books in. Where it states none and its companies disagree, the
     * figures are refused rather than added.
     */
    #[Test]
    public function an_entity_with_no_currency_and_companies_that_disagree_adds_nothing(): void
    {
        [, , $second] = $this->seedCompanies();

        $entity = $this->entity(currency: null);
        $this->link($entity, 'verified');
        $this->link($entity, 'verified', companyId: (int) $second->id);

        DB::table('companies')->where('id', $second->id)->update(['currency_code' => 'AED']);
        DB::table('companies')->where('id', $this->companyId)->update(['currency_code' => 'KWD']);

        $collected = $this->position($entity)['figures']['tax_collected'];

        self::assertSame(Metric::UNAVAILABLE, $collected->state);
        self::assertSame(Unavailable::MISSING_EXCHANGE_RATE, $collected->reason);
        self::assertNotSame('', trim((string) $collected->detailAr));
    }

    // ── Two halves, two grants ────────────────────────────────────────────────────────

    #[Test]
    public function a_reader_who_may_not_see_posted_tax_gets_every_recorded_figure_named(): void
    {
        $entity = $this->entity();
        $this->link($entity, 'verified');
        $this->taxLine('out_invoice', base: '1000.000', tax: '50.000');
        $this->rateRule('5');

        $position = $this->position($entity, [false, true]);
        $figures = $position['figures'];

        // Named, not absent. A figure that vanishes from a payload reads as a figure that is
        // nought, which is the mistake §4 forbids about coverage and is no better about tax.
        foreach (['tax_collected', 'tax_paid', 'tax_net', 'taxable_base', 'sales_base',
            'base_at_a_decided_rate', 'base_without_a_decided_rate'] as $key) {
            self::assertSame(Metric::UNAVAILABLE, $figures[$key]->state, $key);
            self::assertSame(Unavailable::NOT_PERMITTED, $figures[$key]->reason, $key);
            self::assertSame('finance.view_tax', $figures[$key]->meta['permission'], $key);
        }

        // The decomposition of the ledger goes with them; the rule-level answer does not.
        self::assertSame('not_permitted', $position['classification']['state']);
        self::assertSame([], $position['classification']['shapes']);
        self::assertSame(['vat.standard'], array_column($position['basis']['rates_in_force'], 'rule_key'));
        self::assertSame(1, $position['basis']['sale_shapes_decided']);

        // And the difference cannot be shown even though the estimate can: comparing it needs a
        // figure this reader may not see, and the reason says which grant rather than reporting
        // the two as incomparable — which would be true of the figures and false of the reader.
        self::assertSame(Unavailable::NOT_PERMITTED, $figures['estimate_difference']->reason);
        self::assertSame('finance.view_tax', $figures['estimate_difference']->meta['permission']);
    }

    #[Test]
    public function a_reader_who_may_not_see_modelled_tax_still_sees_what_odoo_posted(): void
    {
        $entity = $this->entity();
        $this->link($entity, 'verified');
        $this->taxLine('out_invoice', base: '1000.000', tax: '50.000');
        $this->rateRule('5');

        $figures = $this->position($entity, [true, false])['figures'];

        self::assertSame('50.000', $figures['tax_collected']->decimal());
        self::assertSame('1000.000', $figures['taxable_base']->decimal());

        foreach (['tax_estimated', 'estimate_difference'] as $key) {
            self::assertSame(Metric::UNAVAILABLE, $figures[$key]->state, $key);
            self::assertSame(Unavailable::NOT_PERMITTED, $figures[$key]->reason, $key);
            self::assertSame('legal.view_financial_exposure', $figures[$key]->meta['permission'], $key);
        }
    }

    // ── Fixtures ──────────────────────────────────────────────────────────────────────

    /** @return array<string, mixed> */
    /** @param  array{0: bool, 1: bool}  $mayRead  recorded, modelled */
    private function position(LegalEntity $entity, array $mayRead = [true, true]): array
    {
        return (new TaxPosition)->for(
            $entity,
            self::FROM,
            self::TO,
            new TaxDisclosure(recorded: $mayRead[0], modelled: $mayRead[1]),
        );
    }

    private function entity(?string $currency = 'KWD'): LegalEntity
    {
        /** @var LegalEntity $entity */
        $entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Tax Position Fixture FZ-LLC',
            'country_code' => 'AE',
            'jurisdiction_id' => $this->jurisdiction->id,
            'functional_currency' => $currency,
        ]);

        return $entity;
    }

    private function link(LegalEntity $entity, string $state, ?int $companyId = null): void
    {
        $companyId ??= $this->companyId;

        DB::table('legal_entity_companies')->insert([
            'legal_entity_id' => $entity->id,
            'company_id' => $companyId,
            'odoo_connection_id' => DB::table('companies')->where('id', $companyId)->value('odoo_connection_id'),
            'link_state' => $state,
            'verified_by' => $state === 'verified' ? $this->userWithEverything()->id : null,
            'verified_at' => $state === 'verified' ? now() : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * One posted document with a tax row and a commercial line, as a real invoice has both.
     *
     * Delegates to {@see BuildsASale}: the recorded figures are read from `invoice_taxes` and the
     * estimate from the line, so a fixture writing only one of the two can make a test pass for
     * the wrong reason — a difference of nought because there was nothing on either side.
     *
     * @param  array{product?: ?int, customer?: ?int, fiscal_position?: ?int}  $on
     */
    private function taxLine(
        string $moveType,
        string $base,
        string $tax,
        string $state = 'posted',
        int $sign = 1,
        bool $removed = false,
        ?int $companyId = null,
        array $on = [],
    ): void {
        $companyId ??= $this->companyId;

        $this->aSale(
            connectionId: (int) DB::table('companies')->where('id', $companyId)->value('odoo_connection_id'),
            companyId: $companyId,
            moveType: $moveType,
            base: $base,
            tax: $tax,
            state: $state,
            sign: $sign,
            removed: $removed,
            on: $on,
        );
    }

    /**
     * An approved rate, built the only way the database will accept one: recorded, reviewed,
     * cited, requested and decided by a second person. The schema refuses an active version with
     * no approval behind it, which is V4 §29 doing its job — and which is why this goes through
     * the registries rather than writing the row.
     */
    private function rateRule(
        string $rate,
        string $key = 'vat.standard',
        string $unit = 'percent',
        bool $activate = true,
        string $effectiveFrom = '2026-01-01',
        bool $publish = true,
    ): LegalRuleVersion {
        return $this->approvedRule(
            $this->jurisdiction,
            RuleOutcome::RATE,
            ['rate' => $rate, 'unit' => $unit],
            key: $key,
            packCode: 'AE.vat',
            effectiveFrom: $effectiveFrom,
            activate: $activate,
            publish: $publish,
        );
    }
}
