<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\CrossBorder\CrossBorderVocabulary;
use App\Domain\Legal\Rules\RuleName;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Simulation\LawfulPlanning;
use App\Domain\Legal\Tax\OtherTaxPosition;
use App\Domain\Legal\Tax\TaxDisclosure;
use App\Domain\Legal\Tax\TaxRelief;
use App\Domain\Legal\Tax\TaxStanding;
use App\Domain\Reporting\Definition\RuleReports;
use App\Models\CurrencyRate;
use App\Models\Jurisdiction;
use App\Models\LegalRuleVersion;
use App\Models\Partner;
use App\Models\SyncCheckpoint;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\HoldsAgreements;
use Tests\Support\InventsATreaty;
use Tests\Support\OpensAWorkpaper;
use Tests\Support\SupersedesAnApprovedRule;
use Tests\TestCase;

/**
 * What is held back from suppliers, document by document.
 *
 * The entity is in Kuwait and keeps its books in dinars. Every rate and every treaty is invented.
 */
final class WithholdingScheduleTest extends TestCase
{
    use HoldsAgreements;
    use InventsATreaty;
    use OpensAWorkpaper;
    use RefreshDatabase;
    use SupersedesAnApprovedRule;

    private const FROM = '2026-01-01';

    private const TO = '2026-12-31';

    private User $accountant;

    private Partner $abroad;

    protected function setUp(): void
    {
        parent::setUp();
        $this->startWithAgreements();
        $this->abroad = $this->party('AE', 'Synthetic Supplier Abroad');

        foreach (['ledger_lines', 'invoices', 'invoice_items', 'invoice_taxes'] as $step) {
            SyncCheckpoint::query()->updateOrCreate(
                ['odoo_connection_id' => $this->company->odoo_connection_id, 'company_id' => null, 'step_key' => $step],
                ['model' => $step, 'last_success_at' => now(), 'backfill_complete' => true],
            );
        }

        $this->accountant = $this->someoneWith([
            Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_TAX, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE, Permissions::TAX_VIEW_EXPOSURE, Permissions::TAX_EXPORT, Permissions::TAX_PREPARE_CALCULATIONS,
            Permissions::LEGAL_VIEW_SENSITIVE_PARTIES, Permissions::REPORTS_VIEW, Permissions::REPORTS_EXPORT, Permissions::LEGAL_MANAGE_OBLIGATIONS,
        ]);
    }

    // ── One line for each document ───────────────────────────────────────────────────────

    #[Test]
    public function each_document_is_listed_with_its_supplier_the_rate_and_the_tax_to_hold_back(): void
    {
        $rule = $this->withholdingRule('15');
        $first = $this->bill($this->abroad, '1000', '2026-03-10');
        $second = $this->bill($this->abroad, '333.333', '2026-04-10');

        $answer = $this->schedule();
        [$one, $two] = $answer['lines'];

        self::assertSame([$this->numberOf($first), '2026-03-10', false], [$one['document']['number'], $one['document']['date'], $one['document']['is_credit']]);
        self::assertSame(['Synthetic Supplier Abroad', 'AE', false], [$one['supplier']['name'], $one['supplier']['country'], $one['supplier']['name_withheld']]);
        self::assertSame(['withheld', '15', '15', $rule, '1000.000', '150.000'], [
            $one['state'], $one['rate'], $one['domestic_rate'], $one['rule']['version_id'], $one['base']['value'], $one['tax']['value'],
        ]);
        // 333.333 at 15% is 49.99995. Each document is rounded to the fils, and once.
        self::assertSame([$this->numberOf($second), '50.000'], [$two['document']['number'], $two['tax']['value']]);

        self::assertSame(['1333.333', '200.000', 'estimated'], [
            $answer['figures']['base']['value'], $answer['figures']['to_withhold']['value'], $answer['figures']['to_withhold']['state'],
        ]);
        self::assertSame(2, collect($answer['states'])->firstWhere('key', 'withheld')['documents']);
        self::assertSame('1,000.000 KWD at 15% by '.RuleName::of($one['rule'], $rule)[0].'.', $one['working']['in_words']);
        self::assertStringContainsString('15%', $one['working']['in_words_ar']);
    }

    #[Test]
    public function a_payment_no_rule_covers_has_nothing_held_back_and_says_why(): void
    {
        $rule = $this->withholdingRule('15', $this->onlyWhere('recipient_country', 'AE'));
        $elsewhere = $this->party('SA', 'Synthetic Supplier Elsewhere');
        $this->bill($this->abroad, '1000', '2026-03-10');
        $this->bill($elsewhere, '5000', '2026-03-11');

        $answer = $this->schedule();
        [$covered, $not] = $answer['lines'];

        self::assertSame(['withheld', '150.000'], [$covered['state'], $covered['tax']['value']]);
        self::assertSame(['not_covered', null, null], [$not['state'], $not['tax'], $not['rate']]);
        self::assertStringContainsString('do not cover this payment', $not['why']['en']);
        self::assertStringContainsString('لا تشمل هذه الدفعة', $not['why']['ar']);
        self::assertStringContainsString(RuleName::of(LegalRuleVersion::query()->with('rule')->findOrFail($rule)->rule)[0], $not['why']['en']);

        // What no rule reaches is in neither figure.
        self::assertSame(['1000.000', '150.000'], [$answer['figures']['base']['value'], $answer['figures']['to_withhold']['value']]);
    }

    #[Test]
    public function what_a_supplier_is_paid_for_decides_where_the_rule_asks_it(): void
    {
        $this->withholdingRule('15', $this->onlyWhere('payment_kind', 'royalty'));
        $this->bill($this->abroad, '1000', '2026-03-10');

        $unknown = $this->schedule();

        self::assertSame('not_settled', $unknown['lines'][0]['state']);
        self::assertStringContainsString('Not on record', $unknown['lines'][0]['why']['en']);
        self::assertSame([null, Unavailable::RATE_NOT_SETTLED], [$unknown['figures']['to_withhold']['value'], $unknown['figures']['to_withhold']['reason']]);

        // The one agreement in force with a related party says what it is paid for.
        $this->bill($this->sisterAtOurs, '1000', '2026-03-12');
        $agreement = $this->agree(CrossBorderVocabulary::ROYALTY);
        $line = $this->lineOf($this->sisterAtOurs);

        self::assertSame(['withheld', 'royalty', '150.000'], [$line['state'], $line['paid_for']['key'], $line['tax']['value']]);

        $this->agree(CrossBorderVocabulary::MANAGEMENT_FEE);

        // Two of them do not say which one a document belongs to.
        self::assertSame(['not_settled', null], [$this->lineOf($this->sisterAtOurs)['state'], $this->lineOf($this->sisterAtOurs)['paid_for']]);
        self::assertGreaterThan(0, $agreement);
    }

    #[Test]
    public function suppliers_at_home_are_counted_and_listed_only_where_a_rule_reaches_them(): void
    {
        $athome = $this->party('KW', 'Synthetic Supplier At Home');
        $this->withholdingRule('15');
        $this->bill($athome, '700', '2026-03-10');
        $this->bill($this->abroad, '1000', '2026-03-10');

        $answer = $this->schedule();

        self::assertSame([1, 1], [count($answer['lines']), $answer['at_home']]);
        self::assertSame('150.000', $answer['figures']['to_withhold']['value']);
    }

    #[Test]
    public function a_rule_that_names_the_home_country_withholds_from_a_supplier_there(): void
    {
        $athome = $this->party('KW', 'Synthetic Supplier At Home');
        $this->withholdingRule('4', $this->onlyWhere('recipient_country', 'KW'));
        // One that says nothing about the supplier's country is about suppliers abroad.
        $this->withholdingRule('15', ['topic' => 'corporate_tax']);
        $this->bill($athome, '700', '2026-03-10');
        $this->bill($this->abroad, '1000', '2026-03-11');

        $answer = $this->schedule();

        self::assertSame([0, [['withheld', '28.000'], ['withheld', '150.000']]], [$answer['at_home'], array_map(
            static fn (array $line): array => [$line['state'], $line['tax']['value']], $answer['lines'],
        )]);
    }

    #[Test]
    public function a_supplier_with_no_country_is_listed_and_left_out_of_the_total(): void
    {
        $this->withholdingRule('15');
        $this->bill($this->party(null, 'Synthetic Supplier Nowhere'), '400', '2026-03-10');
        $this->bill($this->abroad, '1000', '2026-03-11');

        $answer = $this->schedule();

        self::assertSame(['country_not_recorded', null, null], [$answer['lines'][0]['state'], $answer['lines'][0]['supplier']['country'], $answer['lines'][0]['tax']]);
        self::assertSame(['1000.000', '400.000', '150.000'], [
            $answer['figures']['base']['value'], $answer['figures']['left_out']['value'], $answer['figures']['to_withhold']['value'],
        ]);
    }

    #[Test]
    public function a_suppliers_credit_note_takes_away_what_it_credited(): void
    {
        $this->withholdingRule('15');
        $this->bill($this->abroad, '1000', '2026-03-10');
        $this->credited($this->abroad, '200', '2026-04-02');

        $answer = $this->schedule();

        self::assertSame([true, '-200.000', '-30.000'], [
            $answer['lines'][1]['document']['is_credit'], $answer['lines'][1]['base']['value'], $answer['lines'][1]['tax']['value'],
        ]);
        self::assertSame(['800.000', '120.000'], [$answer['figures']['base']['value'], $answer['figures']['to_withhold']['value']]);
    }

    #[Test]
    public function each_document_goes_by_the_rate_of_its_own_day(): void
    {
        $old = LegalRuleVersion::query()->findOrFail($this->withholdingRule('15'));
        $new = $this->supersedeApprovedRule($old, ['rate' => '20', 'unit' => 'percent', 'tax' => 'withholding'], effectiveFrom: '2026-07-01');
        app(LegalEntityContext::class)->resolve($this->both);
        $this->bill($this->abroad, '1000', '2026-06-30');
        $this->bill($this->abroad, '1000', '2026-07-01');

        $answer = $this->schedule();

        self::assertSame([['15', '150.000', (int) $old->id], ['20', '200.000', (int) $new->id]], array_map(
            static fn (array $line): array => [$line['rate'], $line['tax']['value'], $line['rule']['version_id']], $answer['lines'],
        ));
        self::assertSame('350.000', $answer['figures']['to_withhold']['value']);
    }

    #[Test]
    public function two_rates_that_both_cover_a_payment_settle_neither(): void
    {
        $this->withholdingRule('15');
        $this->withholdingRule('5', ['topic' => 'corporate_tax', ...$this->onlyWhere('recipient_country', 'AE')]);
        $this->bill($this->abroad, '1000', '2026-03-10');

        $answer = $this->schedule();

        self::assertSame(['not_settled', null], [$answer['lines'][0]['state'], $answer['lines'][0]['rate']]);
        self::assertStringContainsString('Several approved rules', $answer['lines'][0]['why']['en']);
        self::assertSame(Unavailable::RATE_NOT_SETTLED, $answer['figures']['to_withhold']['reason']);
    }

    #[Test]
    public function an_entity_in_a_part_of_a_country_goes_by_the_countrys_rate_and_its_relief(): void
    {
        $this->entity->forceFill(['jurisdiction_id' => Jurisdiction::query()->create([
            'code' => 'KW-P1', 'level' => 'province', 'country_code' => 'KW', 'parent_id' => $this->here->id,
            'name' => 'Fixture part', 'name_ar' => 'جزء اختباري',
        ])->id])->save();
        $this->withholdingRule('15', ['packCode' => 'FIX.withholding', 'publish' => false]);
        $relief = $this->approvedRule($this->here, RuleOutcome::EXEMPTION, [
            'scope' => 'Invented relief', 'full' => true, 'treatment' => TaxRelief::EXEMPT, 'tax' => 'withholding',
        ], ...['key' => 'fixture.relief', 'packCode' => 'FIX.withholding', ...$this->onlyWhere('recipient_country', 'AE')]);
        $this->bill($this->abroad, '1000', '2026-03-10');
        $this->bill($this->party('SA', 'Synthetic Supplier Elsewhere'), '1000', '2026-03-11');

        [$relieved, $withheld] = $this->schedule()['lines'];

        self::assertSame([(int) $relief->id, '0.000'], [$relieved['rule']['version_id'], $relieved['tax']['value']]);
        self::assertSame(['15', '150.000'], [$withheld['rate'], $withheld['tax']['value']]);
    }

    // ── The currency of the tax ─────────────────────────────────────────────────────────

    #[Test]
    public function the_tax_is_worked_out_in_the_currency_the_rule_names_at_the_rate_of_the_day(): void
    {
        $this->ruleInDollars();
        $this->rateOfExchange('3.2', '2026-03-10');
        $this->bill($this->abroad, '1000', '2026-03-10');

        $answer = $this->schedule();
        $line = $answer['lines'][0];

        self::assertSame([['1000.000', 'KWD'], ['480.00', 'USD']], [
            [$line['base']['value'], $line['base']['currency']], [$line['tax']['value'], $line['tax']['currency']],
        ]);
        self::assertSame(['480.00', 'USD'], [$answer['figures']['to_withhold']['value'], $answer['figures']['to_withhold']['currency']]);
    }

    #[Test]
    public function a_day_with_no_exchange_rate_leaves_that_document_and_the_total_without_a_figure(): void
    {
        $this->ruleInDollars();
        $this->bill($this->abroad, '1000', '2026-03-10');

        $answer = $this->schedule();

        self::assertSame([null, Unavailable::MISSING_EXCHANGE_RATE], [$answer['lines'][0]['tax']['value'], $answer['lines'][0]['tax']['reason']]);
        self::assertSame(Unavailable::MISSING_EXCHANGE_RATE, $answer['figures']['to_withhold']['reason']);
        self::assertNull($answer['lines'][0]['working']);

        $row = collect($this->report())->firstWhere('level', 'line');

        self::assertNull($row['amount']);
        self::assertStringContainsString('10 March 2026', (string) $row['note']);
    }

    // ── What the books already show ─────────────────────────────────────────────────────

    #[Test]
    public function what_the_document_itself_shows_as_withheld_stands_beside_the_tax(): void
    {
        $this->withholdingRule('15');
        $shown = $this->bill($this->abroad, '1000', '2026-03-10', ['amount_tax' => '-100']);
        $this->bill($this->abroad, '500', '2026-03-11');
        $this->taxLineOn($shown, '100', 'withholding');

        $answer = $this->schedule();

        self::assertSame(['100.000', '0.000'], array_column(array_column($answer['lines'], 'withheld_on_document'), 'value'));
        self::assertSame(['100.000', '225.000'], [$answer['figures']['withheld_on_documents']['value'], $answer['figures']['to_withhold']['value']]);
    }

    #[Test]
    public function nothing_is_written_to_the_books_by_working_it_out(): void
    {
        $this->withholdingRule('15');
        $this->bill($this->abroad, '1000', '2026-03-10');
        $before = $this->books();

        $this->schedule();
        $this->report();

        self::assertSame($before, $this->books());
    }

    // ── A treaty lowers the rate only once it is settled ─────────────────────────────────

    #[Test]
    public function a_treaty_nobody_has_asked_about_leaves_the_whole_rate_and_says_there_is_one(): void
    {
        $this->withholdingRule('15');
        $treaty = $this->inventedTreaty([['payment_kind' => 'royalty', 'rate_percent' => '5']]);
        $this->bill($this->abroad, '1000', '2026-03-10');

        $line = $this->lineOf($this->abroad);

        self::assertSame(['not_asked', null, (int) $treaty->id], [$line['treaty']['state'], $line['treaty']['rate'], $line['treaty']['treaty_version_id']]);
        self::assertSame(['15', '150.000'], [$line['rate'], $line['tax']['value']]);
        self::assertNotSame('', $line['treaty']['label_ar']);
    }

    #[Test]
    public function a_claim_waits_for_a_person_and_the_whole_rate_stands_until_then(): void
    {
        $this->withholdingRule('15');
        $this->inventedTreaty([['payment_kind' => 'royalty', 'rate_percent' => '5']]);
        $this->bill($this->abroad, '1000', '2026-03-10');
        $claim = $this->claim($this->abroad, 'royalty', '2026-01-01');

        $waiting = $this->lineOf($this->abroad);

        self::assertSame(['waiting', $claim, '15', '150.000'], [
            $waiting['treaty']['state'], $waiting['treaty']['determination_id'], $waiting['rate'], $waiting['tax']['value'],
        ]);

        $this->concluded($claim);
        $after = $this->lineOf($this->abroad);

        self::assertSame(['applied', '5', '15', '50.000'], [$after['treaty']['state'], $after['rate'], $after['domestic_rate'], $after['tax']['value']]);
        self::assertStringContainsString('Synthetic treaty, Article 0', $after['working']['in_words']);
        self::assertStringContainsString('in place of 15% by '.RuleName::of($after['rule'])[0], $after['working']['in_words']);
        self::assertStringContainsString('بدلاً من 15%', $after['working']['in_words_ar']);
        self::assertSame('50.000', $this->schedule()['figures']['to_withhold']['value']);
    }

    /** 1,000 at 15% is 150, and at the treaty's 5% it is 50. The hundred between is an if until a person concludes it. */
    #[Test]
    public function what_a_treaty_would_take_off_is_an_if_until_somebody_concludes_it(): void
    {
        $this->withholdingRule('15');
        $treaty = $this->inventedTreaty([
            ['payment_kind' => 'royalty', 'rate_percent' => '5', 'requires_beneficial_owner' => true],
            ['payment_kind' => 'royalty', 'rate_percent' => '2', 'minimum_shareholding_percent' => '25'],
        ]);
        $this->bill($this->abroad, '1000', '2026-03-10');

        // Nobody has said what it is paid for, and a treaty allows a rate for each kind of payment.
        $unasked = $this->alternative();
        self::assertSame([LawfulPlanning::NOT_ESTABLISHED, null, null, Unavailable::NOBODY_RECORDED_IT], [
            $unasked['standing'], $unasked['takes_off'], $unasked['would_take_off']['value'], $unasked['would_take_off']['reason'],
        ]);

        $claim = $this->claim($this->abroad, 'royalty', '2026-01-01');
        $waiting = $this->alternative();
        self::assertSame([LawfulPlanning::NOT_ESTABLISHED, null, '100.000', 'estimated'], [
            $waiting['standing'], $waiting['takes_off'], $waiting['would_take_off']['value'], $waiting['would_take_off']['state'],
        ]);
        self::assertSame([(int) $treaty->id, null, ['kind' => 'documents', 'count' => 1]], [$waiting['treaty']['treaty_version_id'], $waiting['rule'], $waiting['covers']]);
        self::assertSame(
            ['recipient_country' => LawfulPlanning::NOT_RECORDED, 'recipient_is_beneficial_owner' => LawfulPlanning::NOT_RECORDED],
            array_column($waiting['conditions'], 'record', 'input'),
        );
        self::assertStringNotContainsString('Synthetic Supplier Abroad', (string) json_encode($waiting));

        $this->concluded($claim);
        $concluded = $this->alternative();
        self::assertSame([LawfulPlanning::RECORD_MEETS_IT, '100.000', null], [$concluded['standing'], $concluded['takes_off']['value'], $concluded['would_take_off']]);
        self::assertSame('50.000', $this->schedule()['figures']['to_withhold']['value']);
    }

    #[Test]
    public function a_claim_that_was_turned_down_leaves_the_whole_rate(): void
    {
        $this->withholdingRule('15');
        $this->inventedTreaty([['payment_kind' => 'royalty', 'rate_percent' => '5']]);
        $this->bill($this->abroad, '1000', '2026-03-10');
        $this->concluded($this->claim($this->abroad, 'royalty', '2026-01-01'), CrossBorderVocabulary::NOT_ESTABLISHED);

        $line = $this->lineOf($this->abroad);

        self::assertSame(['refused', '15', '150.000'], [$line['treaty']['state'], $line['rate'], $line['tax']['value']]);

        $offered = $this->alternative();
        self::assertSame([LawfulPlanning::RECORD_DOES_NOT_MEET_IT, null, null], [$offered['standing'], $offered['takes_off'], $offered['would_take_off']]);
    }

    #[Test]
    public function a_conclusion_covers_documents_from_the_day_it_says_and_none_before(): void
    {
        $this->withholdingRule('15');
        $this->inventedTreaty([['payment_kind' => 'royalty', 'rate_percent' => '5']]);
        $this->bill($this->abroad, '1000', '2026-05-31');
        $this->bill($this->abroad, '1000', '2026-06-01');
        $this->concluded($this->claim($this->abroad, 'royalty', '2026-06-01'));

        self::assertSame([['does_not_reach', '150.000'], ['applied', '50.000']], array_map(
            static fn (array $line): array => [$line['treaty']['state'], $line['tax']['value']], $this->schedule()['lines'],
        ));
    }

    #[Test]
    public function a_rate_goes_by_what_is_paid_for_and_an_unknown_kind_gets_none(): void
    {
        $this->withholdingRule('15');
        $this->inventedTreaty([
            ['payment_kind' => 'royalty', 'rate_percent' => '5'],
            ['payment_kind' => 'service_fee', 'rate_percent' => '15'],
        ]);
        $this->bill($this->abroad, '1000', '2026-03-10');
        $this->concluded($this->claim($this->abroad, null, '2026-01-01'));

        $unknown = $this->lineOf($this->abroad);
        self::assertSame(['kind_not_recorded', '15', '150.000'], [$unknown['treaty']['state'], $unknown['rate'], $unknown['tax']['value']]);

        // A kind the treaty taxes as much as the country does brings nothing down.
        $other = $this->party('AE', 'Synthetic Adviser Abroad');
        $this->bill($other, '1000', '2026-03-10');
        $this->concluded($this->claim($other, 'service_fee', '2026-01-01'));

        self::assertSame(['no_lower_rate', '150.000'], [$this->lineOf($other)['treaty']['state'], $this->lineOf($other)['tax']['value']]);
    }

    #[Test]
    public function a_rate_only_for_whoever_holds_a_share_is_not_given_on_a_conclusion_alone(): void
    {
        $this->withholdingRule('15');
        $this->inventedTreaty([
            ['payment_kind' => 'dividend', 'rate_percent' => '0', 'minimum_shareholding_percent' => '25'],
            ['payment_kind' => 'dividend', 'rate_percent' => '10'],
        ]);
        $this->bill($this->abroad, '1000', '2026-03-10');
        $this->concluded($this->claim($this->abroad, 'dividend', '2026-01-01'));

        self::assertSame(['applied', '10', '100.000'], [
            $this->lineOf($this->abroad)['treaty']['state'], $this->lineOf($this->abroad)['rate'], $this->lineOf($this->abroad)['tax']['value'],
        ]);
    }

    #[Test]
    public function a_conclusion_about_a_supplier_in_one_country_does_not_follow_it_to_another(): void
    {
        $this->withholdingRule('15');
        $this->inventedTreaty([['payment_kind' => 'royalty', 'rate_percent' => '5']]);
        $this->bill($this->abroad, '1000', '2026-03-10');
        $this->concluded($this->claim($this->abroad, 'royalty', '2026-01-01'));
        self::assertSame('50.000', $this->lineOf($this->abroad)['tax']['value']);

        $this->abroad->forceFill(['country_code' => 'SA'])->saveQuietly();

        self::assertSame(['does_not_reach', '15', '150.000'], [
            $this->lineOf($this->abroad)['treaty']['state'], $this->lineOf($this->abroad)['rate'], $this->lineOf($this->abroad)['tax']['value'],
        ]);
    }

    #[Test]
    public function a_new_text_of_the_treaty_leaves_the_documents_of_the_old_one_where_they_were(): void
    {
        $this->withholdingRule('15');
        $old = $this->inventedTreaty([['payment_kind' => 'royalty', 'rate_percent' => '5']]);
        $this->bill($this->abroad, '1000', '2026-03-10');
        $this->bill($this->abroad, '1000', '2026-12-20');
        $this->concluded($this->claim($this->abroad, 'royalty', '2026-01-01'));

        self::assertSame(['50.000', '50.000'], array_column(array_column($this->schedule()['lines'], 'tax'), 'value'));

        $old->forceFill(['effective_to' => '2026-12-15', 'state' => CrossBorderVocabulary::TREATY_SUPERSEDED])->save();
        $this->inventedTreaty([['payment_kind' => 'royalty', 'rate_percent' => '8']], '2026-12-16', '2026');
        $this->askedAgain();

        // The later text is a new question. The old answer still speaks for the old text's days.
        self::assertSame([['applied', '50.000'], ['does_not_reach', '150.000']], array_map(
            static fn (array $line): array => [$line['treaty']['state'], $line['tax']['value']], $this->schedule()['lines'],
        ));
    }

    #[Test]
    public function a_related_party_gets_the_rate_its_checked_records_prove_and_the_same_one_as_its_agreement(): void
    {
        $this->withholdingRule('15');
        $this->treatyInForce([['payment_kind' => 'royalty', 'rate_percent' => '5', 'article' => 'Article 12']]);
        $agreement = $this->agree(CrossBorderVocabulary::ROYALTY);
        $this->bill($this->sisterAtOurs, '1000', '2026-06-01');

        $before = $this->lineOf($this->sisterAtOurs);
        self::assertSame(['not_asked', '150.000'], [$before['treaty']['state'], $before['tax']['value']]);
        self::assertNotSame('treaty_rate_applies', $this->withheld($agreement)['outcome'] ?? null);

        $this->known(CrossBorderVocabulary::TAX_RESIDENCY);
        $this->known(CrossBorderVocabulary::BENEFICIAL_OWNER);
        $proved = $this->withheld($agreement);
        $line = $this->lineOf($this->sisterAtOurs);

        self::assertSame('treaty_rate_applies', $proved['outcome']);
        self::assertSame(['applied', '5', '50.000'], [$line['treaty']['state'], $line['rate'], $line['tax']['value']]);
        self::assertStringContainsString('Article 12', $line['working']['in_words']);
    }

    // ── One figure wherever it is read ──────────────────────────────────────────────────

    #[Test]
    public function the_tax_page_the_report_the_balance_and_the_kept_working_give_one_figure(): void
    {
        $this->withholdingRule('15');
        $this->bill($this->abroad, '1000', '2026-03-10');
        $this->bill($this->abroad, '333.333', '2026-04-10');
        $this->bill($this->party(null, 'Synthetic Supplier Nowhere'), '400', '2026-03-10');

        $answer = $this->schedule();
        $estimate = $this->taxes()['estimated'];
        $total = collect($this->report())->firstWhere('level', 'total');
        [$balance] = $answer['balances'];

        self::assertSame('200.000', $answer['figures']['to_withhold']['value']);
        self::assertSame('200.000', $estimate->money()->toResponseString());
        self::assertSame(['Withholding due', '200.000', 'KWD'], [$total['line'], $total['amount'], $total['currency']]);
        self::assertSame(['withholding', 'worked_out', '200.000', '200.000'], [
            $balance['tax'], $balance['basis'], $balance['due']['value'], $balance['outstanding']['value'],
        ]);

        $path = "entities/{$this->entity->id}/tax-workings";
        $kept = $this->ask($this->accountant, 'POST', $path, [
            'kind' => RuleReports::WITHHOLDING_TAX, 'company_id' => (int) $this->company->id, 'from' => self::FROM, 'to' => self::TO,
        ])->assertSuccessful()->json('data');
        $this->bill($this->abroad, '9000', '2026-05-10');
        $opened = $this->ask($this->accountant, 'GET', "tax-workings/{$kept['id']}")->assertOk()->json('data');

        self::assertTrue($opened['agrees']);
        self::assertSame('200.000', collect($opened['working']['lines'])->firstWhere('level', 'total')['amount']['value']);

        // And as a file for whoever hands it in, which names a document by its number and nobody.
        Storage::fake((string) config('premier.exports.disk', 'local'));
        $made = $this->ask($this->accountant, 'POST', "tax-workings/{$kept['id']}/workpaper")->assertCreated()->json('data');
        $files = $this->filesOf($made['id']);

        self::assertSame('200.000', $this->assertOpensAsItWasKept($files, (int) $kept['id'])['withholding_due']);
        self::assertStringNotContainsString((string) $this->abroad->name, implode("\n", $files));
    }

    #[Test]
    public function the_report_names_a_document_and_a_country_and_no_supplier(): void
    {
        $this->withholdingRule('15', $this->onlyWhere('recipient_country', 'AE'));
        $bill = $this->bill($this->abroad, '1000', '2026-03-10');
        $this->bill($this->party('SA', 'Synthetic Supplier Elsewhere'), '5000', '2026-03-11');

        [$covered, $not] = $this->report();

        self::assertSame([$this->numberOf($bill).', 10 March 2026', $this->numberOf($bill).'، 10 مارس 2026'], [$covered['line'], $covered['line_ar']]);
        self::assertSame(['United Arab Emirates', 'الإمارات', '1000.000', '15', '150.000'], [
            $covered['place'], $covered['place_ar'], $covered['base'], $covered['rate'], $covered['amount'],
        ]);
        self::assertSame(['memo', null], [$not['level'], $not['amount']]);
        self::assertStringNotContainsString('Synthetic Supplier', (string) json_encode($this->report()));
    }

    #[Test]
    public function with_no_approved_rate_there_is_no_figure_and_no_nought(): void
    {
        $this->bill($this->abroad, '1000', '2026-03-10');

        $answer = $this->schedule();

        self::assertSame([null, Unavailable::NO_RATE_RULE_IN_FORCE], [$answer['figures']['to_withhold']['value'], $answer['figures']['to_withhold']['reason']]);
        self::assertSame(['not_settled', null], [$answer['lines'][0]['state'], $answer['lines'][0]['tax']]);
        self::assertSame([], $answer['balances']);
    }

    // ── Who may read what ───────────────────────────────────────────────────────────────

    #[Test]
    public function what_was_bought_who_was_paid_and_the_tax_each_cost_a_grant_of_their_own(): void
    {
        $this->withholdingRule('15');
        $this->bill($this->abroad, '1000', '2026-03-10');

        $noNames = $this->schedule(as: $this->someoneWith([Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_TAX, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE, Permissions::TAX_VIEW_EXPOSURE]));
        self::assertSame([null, true, '150.000'], [$noNames['lines'][0]['supplier']['name'], $noNames['lines'][0]['supplier']['name_withheld'], $noNames['lines'][0]['tax']['value']]);
        self::assertStringNotContainsString('Synthetic Supplier', (string) json_encode($noNames));

        $noTax = $this->schedule(as: $this->someoneWith([Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_TAX, Permissions::TAX_VIEW_EXPOSURE]));
        self::assertSame(['1000.000', null, null, null], [
            $noTax['lines'][0]['base']['value'], $noTax['lines'][0]['tax']['value'], $noTax['lines'][0]['working'], $noTax['balances'],
        ]);
        self::assertSame([Unavailable::NOT_PERMITTED, Unavailable::NOT_PERMITTED], [$noTax['lines'][0]['tax']['reason'], $noTax['figures']['to_withhold']['reason']]);
        self::assertFigureNowhere('150', $noTax['lines']);

        $noDocuments = $this->schedule(as: $this->someoneWith([Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE, Permissions::TAX_VIEW_EXPOSURE, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES]));
        self::assertNull($noDocuments['lines']);
        self::assertSame(['150.000', Unavailable::NOT_PERMITTED], [$noDocuments['figures']['to_withhold']['value'], $noDocuments['figures']['base']['reason']]);
        self::assertFigureNowhere('1000', $noDocuments);

        $this->ask($this->reader, 'GET', $this->path())->assertForbidden();
    }

    #[Test]
    public function another_companys_books_are_answered_to_nobody_who_does_not_hold_them(): void
    {
        $this->withholdingRule('15');
        $this->bill($this->abroad, '1000', '2026-03-10');
        $stranger = $this->userWith([
            Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_TAX, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE, Permissions::TAX_VIEW_EXPOSURE,
        ], [(int) $this->otherCompany->id]);

        $this->ask($stranger, 'GET', $this->path())->assertNotFound();

        // Of the entity's own staff, and asking about books that are another entity's.
        $this->ask($this->accountant, 'GET', $this->path((int) $this->otherCompany->id))->assertNotFound();
    }

    #[Test]
    public function a_supplier_of_the_same_number_in_another_account_is_somebody_else(): void
    {
        $this->withholdingRule('15');
        $this->bill($this->abroad, '1000', '2026-03-10');
        [$connection] = $this->seedCompanies();
        DB::table('partners')->insert([
            'odoo_connection_id' => $connection->id, 'odoo_id' => $this->abroad->odoo_id, 'commercial_partner_odoo_id' => $this->abroad->odoo_id,
            'name' => 'Same number elsewhere', 'display_name' => 'Same number elsewhere', 'is_company' => true, 'country_code' => 'SA',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        self::assertSame([['Synthetic Supplier Abroad', '150.000']], array_map(
            static fn (array $line): array => [$line['supplier']['name'], $line['tax']['value']], $this->schedule()['lines'],
        ));
    }

    #[Test]
    public function the_list_is_cut_by_state_and_by_page_and_the_totals_are_not(): void
    {
        $this->withholdingRule('15');

        for ($i = 0; $i < 52; $i++) {
            $this->bill($this->abroad, '10', '2026-03-10');
        }

        $this->bill($this->party(null, 'Synthetic Supplier Nowhere'), '400', '2026-03-12');
        $first = $this->ask($this->accountant, 'GET', $this->path())->assertOk();

        self::assertSame([50, 53, 2], [count($first->json('data.lines')), $first->json('meta.total'), $first->json('meta.last_page')]);
        self::assertCount(3, $this->ask($this->accountant, 'GET', $this->path().'&page=2')->assertOk()->json('data.lines'));

        $cut = $this->ask($this->accountant, 'GET', $this->path().'&state=country_not_recorded')->assertOk();
        self::assertSame([1, '78.000'], [$cut->json('meta.total'), $cut->json('data.figures.to_withhold.value')]);

        $this->ask($this->accountant, 'GET', $this->path().'&state=made_up')->assertStatus(422);
        $this->ask($this->accountant, 'GET', "entities/{$this->entity->id}/tax-withholding?company_id={$this->company->id}&from=2016-01-01&to=2026-01-01")->assertStatus(422);
    }

    // ── Fixtures ────────────────────────────────────────────────────────────────────────

    /** @param  array<string, mixed>  $more */
    private function bill(Partner $supplier, string $amount, string $date, array $more = []): int
    {
        return $this->document($supplier, $date, 'in_invoice', [
            'amount_untaxed' => $amount, 'amount_total' => $amount, 'amount_untaxed_signed' => '-'.$amount, ...$more,
        ]);
    }

    private function credited(Partner $supplier, string $amount, string $date): int
    {
        return $this->document($supplier, $date, 'in_refund', [
            'amount_untaxed' => $amount, 'amount_total' => $amount, 'amount_untaxed_signed' => $amount,
        ]);
    }

    /** A tax line on a supplier's document that takes something off it, with the tax declared as one kind. */
    private function taxLineOn(int $bill, string $amount, string $category): void
    {
        $id = ++$this->nextMoveId;
        $stamps = ['created_at' => now(), 'updated_at' => now()];
        $tax = DB::table('taxes')->insertGetId([
            'odoo_connection_id' => $this->company->odoo_connection_id, 'odoo_id' => $id, 'company_id' => $this->company->id,
            'name' => 'Fixture withheld tax', 'type_tax_use' => 'purchase', 'amount_type' => 'percent', 'amount' => '-10', ...$stamps,
        ]);
        DB::table('tax_category_assignments')->insert(['company_id' => $this->company->id, 'tax_id' => $tax, 'category' => $category, ...$stamps]);
        DB::table('invoice_taxes')->insert([
            'odoo_connection_id' => $this->company->odoo_connection_id, 'odoo_id' => $id, 'invoice_id' => $bill, 'move_odoo_id' => $id, 'company_id' => $this->company->id,
            'tax_id' => $tax, 'tax_odoo_id' => $id, 'sign' => 1, 'base_amount_company' => '1000', 'tax_amount_company' => '-'.$amount,
            'tax_amount' => '-'.$amount, 'currency_code' => 'KWD', 'move_type' => 'in_invoice', 'move_state' => 'posted', ...$stamps,
        ]);
    }

    /** @return array{expression: array<string, mixed>, inputs: array<string, mixed>} a rule about payments of which one thing is recorded */
    private function onlyWhere(string $attribute, string $is): array
    {
        return [
            'expression' => ['compare' => ['input' => 'asked', 'op' => '=', 'value' => $is]],
            'inputs' => ['asked' => ['type' => str_ends_with($attribute, '_country') ? 'country_code' : 'string', 'source' => 'record', 'record_key' => $attribute]],
        ];
    }

    private function ruleInDollars(): void
    {
        $this->approvedRule($this->here, RuleOutcome::RATE, [
            'rate' => '15', 'unit' => 'percent', 'tax' => 'withholding', 'tax_currency' => 'USD', 'conversion_basis' => 'transaction_date',
        ], key: 'fixture.withholding_in_dollars', packCode: 'FIX.withholding_in_dollars', topic: 'withholding_tax');
    }

    /** How many dollars a dinar bought on a day. */
    private function rateOfExchange(string $rate, string $on): void
    {
        CurrencyRate::query()->create([
            'odoo_connection_id' => $this->company->odoo_connection_id, 'odoo_id' => ++$this->nextMoveId, 'currency_code' => 'USD',
            'company_id' => null, 'base_currency_code' => 'KWD', 'rate_date' => $on, 'rate' => $rate,
            'inverse_rate' => bcdiv('1', $rate, 12), 'source' => 'odoo', 'synced_at' => now(),
        ]);
    }

    /** @param  list<string>  $grants */
    private function someoneWith(array $grants): User
    {
        return $this->userWith([Permissions::LEGAL_VIEW, ...$grants], [(int) $this->company->id]);
    }

    private function path(?int $company = null): string
    {
        return "entities/{$this->entity->id}/tax-withholding?company_id=".($company ?? (int) $this->company->id).'&from='.self::FROM.'&to='.self::TO;
    }

    /** @return array<string, mixed> */
    private function schedule(?User $as = null): array
    {
        return $this->ask($as ?? $this->accountant, 'GET', $this->path())->assertOk()->json('data');
    }

    /** @return array<string, mixed> the one treaty that offers anything */
    private function alternative(): array
    {
        return collect($this->ask($this->accountant, 'GET', str_replace('tax-withholding', 'tax-alternatives', $this->path()))
            ->assertOk()->json('data.alternatives'))->where('kind', 'withholding')->sole();
    }

    /** @return array<string, mixed> the one line about a supplier */
    private function lineOf(Partner $supplier): array
    {
        return collect($this->schedule()['lines'])->sole(static fn (array $line): bool => $line['supplier']['id'] === (int) $supplier->id);
    }

    /** @return list<array<string, mixed>> the rows of the report of the same name */
    private function report(): array
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($this->accountant, 'sanctum')
            ->getJson('/api/v1/reports/'.RuleReports::WITHHOLDING_TAX.'?range=custom&start='.self::FROM.'&end='.self::TO.'&companies='.$this->company->id)
            ->assertOk()->json('data.rows');
    }

    /** @return array<string, mixed> what the tax page says of withholding */
    private function taxes(): array
    {
        return app(LegalEntityContext::class)->runUnscoped(fn (): array => app(OtherTaxPosition::class)->for(
            $this->entity->fresh(), self::FROM, self::TO, new TaxDisclosure(recorded: true, modelled: true),
        ))['taxes']['withholding'];
    }

    /** Ask whether a supplier may claim the treaty, and answer with the id of what came back. */
    private function claim(Partner $supplier, ?string $kind, string $from): int
    {
        $answers = $this->ask($this->clerk, 'POST', "entities/{$this->entity->id}/tax-standing", [
            'question' => CrossBorderVocabulary::TREATY_ENTITLEMENT, 'partner_id' => (int) $supplier->id, 'covers_from' => $from,
            ...($kind === null ? [] : ['payment_kind' => $kind]),
        ])->assertOk()->json('data');

        return (int) collect($answers)->firstWhere('about', ['type' => 'supplier', 'id' => (int) $supplier->id])['id'];
    }

    private function concluded(int $answer, string $conclusion = CrossBorderVocabulary::ESTABLISHED): void
    {
        $adviser = $this->approverOf();
        $said = ['conclusion' => $conclusion, 'why' => 'On synthetic advice.'];
        $path = "entities/{$this->entity->id}/tax-standing/{$answer}";
        $approval = (int) $this->ask($adviser, 'POST', $path.'/conclusion-request', $said)->assertStatus(202)->json('data.approval_id');

        $this->decided($approval, $this->approverOf());
        $this->ask($adviser, 'POST', $path.'/conclusion', [...$said, 'approval_id' => $approval])->assertOk();
    }

    private function askedAgain(): void
    {
        $this->app['auth']->forgetGuards();
        app(LegalEntityContext::class)->runUnscoped(fn (): int => app(TaxStanding::class)->again($this->entity, CarbonImmutable::today()));
    }
}
