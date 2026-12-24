<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\CrossBorder\CrossBorderVocabulary;
use App\Domain\Legal\Filings\FilingContent;
use App\Domain\Legal\Filings\FilingContents;
use App\Domain\Legal\Filings\FilingLine;
use App\Domain\Legal\Filings\FilingRegister;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Tax\VatReturn;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalAuthority;
use App\Models\LegalEntityCompany;
use App\Models\LegalFiling;
use App\Models\LegalObligation;
use App\Models\User;
use App\Providers\Legal\BooksFilingFigures;
use App\Providers\Legal\TaxesAbroad;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\TaxedInASecondCountry;
use Tests\TestCase;

/**
 * Whether a sale that falls under a registration in another country is still among those taxed at home.
 *
 * At home 1,000.000 and 200.000 were sold at five in a hundred, and 50.000 and 20.000 of tax recorded. The
 * second falls under the other country, where fifteen in a hundred of 2,400.00 is 360.00.
 */
final class SalesUnderARegistrationAbroadTest extends TestCase
{
    use RefreshDatabase, TaxedInASecondCountry;

    private const FROM = '2026-01-01';

    private const TO = '2026-03-31';

    private int $rules = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tradesInTwoCountries('2027-01-10 09:00:00');
        $this->registeredIn($this->other);
        $this->saidToFallIn('YY', $this->abroad, $this->bill);
        $this->contextFor($this->owner);
        app(LegalEntityContext::class)->resolve($this->owner);
    }

    #[Test]
    public function a_rule_that_takes_them_out_takes_them_out_of_the_estimate_and_of_the_record(): void
    {
        $version = $this->rule(CrossBorderVocabulary::LEAVES_HOME);
        $position = $this->position();

        self::assertSame(['50.000', '50.000', '0.000', '1000.000'], $this->figures($position, 'tax_estimated', 'tax_collected', 'estimate_difference', 'sales_base'));
        // The purchase is asked about by no rule and stays: 50.000 less 6.000.
        self::assertSame(['6.000', '44.000'], $this->figures($position, 'tax_paid', 'tax_net'));
        self::assertArrayNotHasKey('unsettled', $position['figures']['tax_estimated']['meta'] ?? []);

        $row = $this->only($position);
        self::assertSame(['leaves', null, 1, '200.000', '10.000', null, false], $this->told($row));
        self::assertSame([$version], array_column($row['rules'], 'rule_version_id'));
        self::assertStringContainsString('An approved rule of Fixtureland takes', $row['why']['en']);
        self::assertStringContainsString('قاعدة معتمدة', $row['why']['ar']);

        // What it comes to there is as before.
        self::assertSame('360.00', $this->elsewhere()['figures'][0]['amount']->decimal());
    }

    #[Test]
    public function a_rule_that_keeps_them_in_changes_no_figure_and_both_countries_are_named(): void
    {
        $version = $this->rule(CrossBorderVocabulary::STAYS_AT_HOME);
        $position = $this->position();

        self::assertSame(['60.000', '70.000'], $this->figures($position, 'tax_estimated', 'tax_collected'));
        self::assertArrayNotHasKey('unsettled', $position['figures']['tax_estimated']['meta'] ?? []);

        $row = $this->only($position);
        self::assertSame(['stays', null, 1, '200.000', '10.000', '360.00', true], $this->told($row));
        self::assertSame(['KWD', 'AED'], [$row['tax_at_home']['currency'], $row['tax_there']['currency']]);
        self::assertSame([$version], array_column($row['rules'], 'rule_version_id'));

        // Told as something to ask about. Nobody is said to have paid too much, and no sum of the two is given.
        self::assertSame('The same sales are in the estimate of both countries. The law of both may ask for it. An adviser can say whether one gives relief.', $row['both']['en']);
        self::assertStringNotContainsStringIgnoringCase('overpaid', (string) json_encode($position));
    }

    #[Test]
    public function without_an_approved_rule_they_stay_in_and_stand_beside_the_figure_as_unsettled(): void
    {
        $this->rule(CrossBorderVocabulary::LEAVES_HOME, ['activate' => false]);
        $position = $this->position();

        self::assertSame(['60.000', '70.000'], $this->figures($position, 'tax_estimated', 'tax_collected'));
        self::assertSame([$this->other->id], $position['figures']['tax_estimated']['meta']['unsettled']['place_ids']);

        $row = $this->only($position);
        self::assertSame(['unsettled', 'no_rule', 1, '200.000', '10.000', '360.00', true], $this->told($row));
        self::assertSame(
            'No approved rule of Fixtureland says whether sales taxed under your registration in Otherland stay in this estimate. They are still in it.', $row['why']['en'],
        );
        self::assertSame([['goods', 'Goods', 1]], array_map(static fn (array $kind): array => [$kind['kind'], $kind['label']['en'], $kind['documents']], $row['kinds']));
    }

    /** What the other country says about it is not the law at home. */
    #[Test]
    public function the_question_is_for_the_home_country_and_not_for_the_other(): void
    {
        $this->rule(CrossBorderVocabulary::LEAVES_HOME, at: $this->other);

        self::assertSame('no_rule', $this->only($this->position())['reason']);
    }

    #[Test]
    public function two_rules_that_answer_differently_settle_nothing(): void
    {
        $versions = [$this->rule(CrossBorderVocabulary::LEAVES_HOME), $this->rule(CrossBorderVocabulary::STAYS_AT_HOME)];
        $position = $this->position();
        $row = $this->only($position);

        self::assertSame(['60.000'], $this->figures($position, 'tax_estimated'));
        self::assertSame(['unsettled', 'contradicted'], [$row['treatment'], $row['reason']]);
        self::assertSame($versions, array_column($row['rules'], 'rule_version_id'));
    }

    #[Test]
    public function a_fact_the_rule_asks_for_and_nobody_recorded_is_named(): void
    {
        $this->rule(CrossBorderVocabulary::LEAVES_HOME, [
            'expression' => ['compare' => ['input' => 'arrives_in', 'op' => '=', 'value' => 'YY']],
            'inputs' => ['arrives_in' => ['type' => 'country_code', 'source' => 'record', 'record_key' => 'destination_country']],
        ]);
        $row = $this->only($this->position());

        self::assertSame(['unsettled', 'not_recorded'], [$row['treatment'], $row['reason']]);
        self::assertStringContainsString((string) __('legal_rules.record.destination_country', [], 'en'), $row['why']['en']);
        self::assertStringContainsString((string) __('legal_rules.record.destination_country', [], 'ar'), $row['why']['ar']);
    }

    #[Test]
    public function a_rule_reads_whether_the_company_is_registered_there_and_what_was_supplied(): void
    {
        $this->rule(CrossBorderVocabulary::LEAVES_HOME, [
            'expression' => ['all' => [
                ['compare' => ['input' => 'registered', 'op' => '=', 'value' => true]],
                ['compare' => ['input' => 'kind', 'op' => '=', 'value' => 'goods']],
            ]],
            'inputs' => [
                'registered' => ['type' => 'boolean', 'source' => 'record', 'record_key' => 'is_registered_there'],
                'kind' => ['type' => 'string', 'source' => 'record', 'record_key' => 'supply_kind'],
            ],
        ]);
        $service = $this->tradedWith('YY', '2026-03-02', '100.000', '5.000');
        $this->said($service, ['place_of_supply_country' => 'YY', 'supply_kind' => CrossBorderVocabulary::SERVICE]);

        // The goods leave. The service is under no rule and stays: 5 in a hundred of 1,100.
        $position = $this->position();
        self::assertSame(['55.000', '55.000'], $this->figures($position, 'tax_estimated', 'tax_collected'));
        self::assertSame(
            [['unsettled', 'not_covered', '100.000'], ['leaves', null, '200.000']],
            array_map(static fn (array $row): array => [$row['treatment'], $row['reason'], $row['base']['value']], $position['sales_under_another_tax']['rows']),
        );
    }

    #[Test]
    public function each_sale_is_asked_about_under_the_law_of_its_own_day(): void
    {
        $this->rule(CrossBorderVocabulary::LEAVES_HOME, ['effectiveFrom' => '2026-03-01']);
        $this->saidToFallIn('YY', $this->tradedWith('YY', '2026-03-02', '100.000', '5.000'));
        $rows = array_column($this->position()['sales_under_another_tax']['rows'], null, 'treatment');

        self::assertSame(['200.000', '100.000'], [$rows['unsettled']['base']['value'], $rows['leaves']['base']['value']]);
        self::assertSame(['60.000'], $this->figures($this->position(), 'tax_estimated'));
    }

    #[Test]
    public function a_credit_note_goes_where_the_sale_it_takes_back_went(): void
    {
        $this->rule(CrossBorderVocabulary::LEAVES_HOME, ['effectiveFrom' => '2026-02-01']);
        $back = $this->document($this->company, '2026-03-05', '80.000', '8.000', 'out_refund');
        DB::table('invoices')->where('id', $back->id)->update(['reversed_entry_odoo_id' => $this->abroad->fresh()->odoo_id]);

        $position = $this->position();
        $row = $this->only($position);

        // 200.000 less the 80.000 taken back, and neither is left at home.
        self::assertSame(['leaves', 2, '120.000'], [$row['treatment'], $row['documents'], $row['base']['value']]);
        self::assertSame(['50.000', '50.000'], $this->figures($position, 'tax_estimated', 'tax_collected'));
        self::assertSame('216.00', $this->elsewhere()['figures'][0]['amount']->decimal());
    }

    #[Test]
    public function a_sale_nobody_placed_is_not_put_to_the_rule(): void
    {
        $this->rule(CrossBorderVocabulary::LEAVES_HOME);
        $this->tradedWith(null, '2026-02-20', '70.000', '3.500');
        $rows = array_column($this->position()['sales_under_another_tax']['rows'], null, 'treatment');

        self::assertSame(['place_not_settled', '70.000', null], [$rows['place_open']['reason'], $rows['place_open']['base']['value'], $rows['place_open']['tax_there']]);
        self::assertSame(['53.500'], $this->figures($this->position(), 'tax_estimated'));
    }

    #[Test]
    public function a_sale_made_after_the_registration_ended_is_one_of_home(): void
    {
        $this->rule(CrossBorderVocabulary::LEAVES_HOME);
        DB::table('legal_entity_registrations')->where('legal_entity_id', $this->entity->id)->update(['effective_to' => '2026-02-28']);
        $this->saidToFallIn('YY', $this->tradedWith('YY', '2026-03-02', '100.000', '5.000'));
        $position = $this->position();

        self::assertSame(['200.000', '2026-02-28'], [$this->only($position)['base']['value'], $this->only($position)['place']['registered']['to']]);
        self::assertSame(['55.000'], $this->figures($position, 'tax_estimated'));
    }

    #[Test]
    public function a_reader_who_may_not_see_the_books_learns_neither_a_count_nor_an_amount(): void
    {
        $this->rule(CrossBorderVocabulary::STAYS_AT_HOME);
        $modelled = $this->userWith([Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE, Permissions::TAX_VIEW_EXPOSURE], [$this->company->id]);
        $row = $this->only($this->position($modelled));

        self::assertSame([null, null, null, null], [$row['documents'], $row['documents_digest'], $row['kinds'], $row['may_be_in_both']]);
        self::assertSame(
            [Unavailable::NOT_PERMITTED, Unavailable::NOT_PERMITTED, Unavailable::NOT_PERMITTED],
            [$row['base']['reason'], $row['tax_at_home']['reason'], $row['tax_there']['reason']],
        );
    }

    #[Test]
    public function the_working_of_the_return_names_the_sales_and_the_rule_beneath_its_total(): void
    {
        $version = $this->rule(CrossBorderVocabulary::LEAVES_HOME);
        $working = app(VatReturn::class)->of($this->company, $this->entity, self::FROM, self::TO);
        $line = $working->abroad('leaves')[0];

        self::assertSame(['200.000', '10.000', $version], [$line->base?->decimal(), $line->amount?->decimal(), $line->ruleVersionId]);
        self::assertContains($version, $working->ruleVersionIds());
        self::assertSame([], $working->abroad('unsettled'));
        // Five in a hundred of 1,000.000, less the 6.000 the purchase brings back.
        self::assertSame('44.000', $working->figure(VatReturn::NET)->decimal());
    }

    #[Test]
    public function a_return_that_holds_unsettled_sales_waits_for_somebody_to_answer_for_them(): void
    {
        $filing = $this->filing();
        $asked = app(FilingContents::class)->of($filing)->asks;

        self::assertCount(1, $asked);
        self::assertSame([FilingLine::UNANSWERED, true, true], [$asked[0]->state, $asked[0]->required, $asked[0]->holds()]);
        self::assertStringContainsString('Otherland', $asked[0]->why);
        self::assertContains($asked[0]->key, array_map(static fn (FilingLine $line): string => $line->key, app(FilingContents::class)->of($filing)->holding()));

        self::assertSame([], app(FilingRegister::class)->answer($filing, [$asked[0]->key => 'Left in. Decided with the adviser.'], $this->owner));
        $answered = app(FilingContents::class)->of($filing->refresh())->asks[0];
        self::assertSame([false, 'Left in. Decided with the adviser.'], [$answered->holds(), $answered->value]);

        // One more such sale is another question, and the answer to the first is not an answer to it.
        $this->saidToFallIn('YY', $this->tradedWith('YY', '2026-03-02', '100.000', '5.000'));
        $again = app(FilingContents::class)->of($filing)->asks[0];
        self::assertSame([true, true], [$again->holds(), $again->key !== $asked[0]->key]);

        // Once a rule settles them there is nothing to ask.
        $this->rule(CrossBorderVocabulary::LEAVES_HOME);
        self::assertSame([], app(FilingContents::class)->of($filing)->asks);
    }

    /** The return of one company answers for the sales of that company, whatever the entity's other books hold. */
    #[Test]
    public function of_an_entity_with_several_books_the_return_of_one_asks_about_the_sales_of_that_one_only(): void
    {
        $filing = $this->filing();
        $alone = app(FilingContents::class)->of($filing);

        $first = $this->company;
        $this->company = Company::query()->where('odoo_connection_id', $first->odoo_connection_id)->whereKeyNot($first->id)->firstOrFail();
        $this->company->update(['currency_code' => 'KWD']);
        LegalEntityCompany::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity->id, 'company_id' => $this->company->id, 'odoo_connection_id' => $this->company->odoo_connection_id,
            'link_state' => LegalEntityCompany::VERIFIED, 'verified_by' => $this->userWith([], [], true)->id, 'verified_at' => now(),
        ]);
        $this->openBook($this->company);
        $this->tradedWith('ZZ', '2026-02-20', '300.000', '15.000');
        $this->saidToFallIn('YY', $this->tradedWith('YY', '2026-02-21', '70.000', '7.000'));
        $this->company = $first;
        $this->contextFor($this->owner);
        app(LegalEntityContext::class)->resolve($this->owner);

        $beside = app(FilingContents::class)->of($filing->refresh());
        $amounts = static fn (FilingContent $content): array => array_map(static fn (FilingLine $line): ?string => $line->value, $content->lines);

        self::assertSame($amounts($alone), $amounts($beside), 'The lines are those of the company the return is for.');
        self::assertSame(array_column($alone->asks, 'key'), array_column($beside->asks, 'key'), 'And so is the question.');

        // The position of the entity holds the sales of both, and no return was made for the other books.
        self::assertSame([2, '270.000'], [$this->only($this->position())['documents'], $this->only($this->position())['base']['value']]);
        self::assertSame(1, LegalFiling::query()->withoutGlobalScopes()->where('legal_entity_id', $this->entity->id)->count());
    }

    #[Test]
    public function a_form_that_reads_the_return_brings_the_question_with_it(): void
    {
        $figures = fn (string $name): array => app(BooksFilingFigures::class)->of([$name], $this->company, self::FROM, self::TO, $this->home)['unsettled'];

        self::assertSame(['Otherland'], array_column($figures('vat_return.net_tax'), 'place'));
        self::assertSame(['Otherland'], array_column($figures('tax_position.output_tax_recorded'), 'place'));
        // Purchases are asked about by no such rule.
        self::assertSame([], $figures('tax_position.input_tax_recorded'));
    }

    /** @param  array<string, mixed>  $more  the named arguments of `approvedRule` */
    private function rule(string $answer, array $more = [], ?Jurisdiction $at = null): int
    {
        $this->rules++;
        $id = (int) $this->approvedRule($at ?? $this->home, RuleOutcome::CROSS_BORDER_TREATMENT, ['question' => CrossBorderVocabulary::SALE_ABROAD, 'answer' => $answer], ...[
            'key' => 'fixture.sale_abroad_'.$this->rules, 'packCode' => 'FIX.sale_abroad_'.$this->rules, 'topic' => ['customs_and_trade', 'corporate_tax'][$this->rules - 1], ...$more,
        ])->id;
        $this->contextFor($this->owner);
        app(LegalEntityContext::class)->resolve($this->owner);

        return $id;
    }

    /** @return array<string, mixed> */
    private function position(?User $by = null): array
    {
        return $this->actingAs($by ?? $this->owner)
            ->getJson('/api/v1/legal/entities/'.$this->entity->id.'/tax-position?from='.self::FROM.'&to='.self::TO)->assertOk()->json('data');
    }

    /** @return list<?string> */
    private function figures(array $position, string ...$names): array
    {
        return array_map(static fn (string $name): ?string => $position['figures'][$name]['value'], $names);
    }

    /** @return array<string, mixed> */
    private function only(array $position): array
    {
        self::assertCount(1, $position['sales_under_another_tax']['rows']);

        return $position['sales_under_another_tax']['rows'][0];
    }

    /** @return list<mixed> */
    private function told(array $row): array
    {
        return [
            $row['treatment'], $row['reason'], $row['documents'], $row['base']['value'], $row['tax_at_home']['value'], $row['tax_there']['value'] ?? null, $row['may_be_in_both'],
        ];
    }

    /** @return array<string, mixed> */
    private function elsewhere(): array
    {
        return app(TaxesAbroad::class)->of($this->entity, self::FROM, self::TO, $this->owner)[0];
    }

    private function filing(): LegalFiling
    {
        $authority = LegalAuthority::query()->create(['jurisdiction_id' => $this->home->id, 'code' => 'FTA', 'kind' => 'tax', 'name' => 'Fixture Tax Authority', 'name_ar' => 'هيئة الضرائب التجريبية']);
        $duty = LegalObligation::query()->withoutGlobalScopes()->create([
            'legal_entity_id' => $this->entity->id, 'jurisdiction_id' => $this->home->id, 'obligation_key' => 'fixture.return', 'topic' => 'value_added_tax',
            'recurrence' => 'periodic', 'period_key' => '2026-Q1', 'period_start' => self::FROM, 'period_end' => self::TO, 'origin' => LegalObligation::MANUAL,
            'manual_provenance' => 'Written for this test.', 'applicability' => 'yes', 'compliance_status' => LegalObligation::UNKNOWN,
            'lifecycle_state' => LegalObligation::DRAFT, 'determined_at' => now(),
        ]);
        $id = DB::table('legal_filings')->insertGetId([
            'legal_entity_id' => $this->entity->id, 'company_id' => $this->company->id, 'jurisdiction_id' => $this->home->id, 'authority_id' => $authority->id,
            'legal_obligation_id' => $duty->id, 'period_from' => self::FROM, 'period_to' => self::TO, 'status' => LegalFiling::DRAFT,
            'created_by' => $this->owner->id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return LegalFiling::query()->findOrFail($id);
    }
}
