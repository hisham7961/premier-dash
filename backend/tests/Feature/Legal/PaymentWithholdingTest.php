<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Legal\CrossBorder\Determinations;
use App\Domain\Legal\LegalFactKey;
use App\Jobs\EvaluateLegalObligations;
use App\Models\CrossBorderDetermination;
use App\Models\LegalEntityFact;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\HoldsAgreements;
use Tests\TestCase;

/**
 * What the paying country withholds from a payment to a related party abroad, and what a treaty
 * takes off it: only from a version somebody approved, and only on facts somebody checked.
 */
final class PaymentWithholdingTest extends TestCase
{
    use HoldsAgreements;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->startWithAgreements();
    }

    #[Test]
    public function without_an_approved_rate_nothing_is_said_about_the_tax(): void
    {
        $answer = $this->withheld($this->agree('royalty'));

        self::assertSame(['undetermined', null], [$answer['status'], $answer['outcome']]);
        self::assertSame('no_approved_rate_in_the_paying_country', $answer['reasons'][0]['key']);
        self::assertSame([null, null, null], [$answer['withholding'], $answer['withheld'], $answer['net']], 'not known is not nothing');
    }

    #[Test]
    public function the_gross_the_tax_and_the_rest_add_up_to_the_last_fils(): void
    {
        $rule = $this->withholdingRule('15');
        $this->known('tax_residency');
        $answer = $this->withheld($this->agree('royalty'), '1234.567');

        // 1,234.567 × 15% = 185.18505, which is 185.185.
        self::assertSame(['determined', 'domestic_rate_applies'], [$answer['status'], $answer['outcome']]);
        self::assertSame(['1234.567', '185.185', '0.000', '185.185', '1049.382'], array_map(
            static fn (string $key): string => $answer[$key]['amount'], ['gross', 'withholding', 'relief', 'withheld', 'net'],
        ));
        self::assertSame($rule, $answer['rule_version_id']);
        self::assertSame('none_on_record', $answer['treaty']['standing'], 'nobody has recorded a treaty, which is not the same as there being none');
    }

    #[Test]
    public function a_tax_exactly_between_two_fils_goes_up_and_the_amounts_still_add_up(): void
    {
        $this->withholdingRule('15');
        $this->known('tax_residency');
        $answer = $this->withheld($this->agree('royalty'), '1234.590');

        // 1,234.590 × 15% = 185.1885, and 1,234.590 less 185.189 is 1,049.401.
        self::assertSame(['1234.590', '185.189', '185.189', '1049.401'], array_map(
            static fn (string $key): string => $answer[$key]['amount'], ['gross', 'withholding', 'withheld', 'net'],
        ));
    }

    #[Test]
    public function a_reduced_royalty_rate_requires_an_approved_treaty_version(): void
    {
        $this->withholdingRule('15');
        $this->known('tax_residency');
        $royalty = $this->agree('royalty');

        $treaty = (int) $this->ask($this->treatyClerk(), 'POST', 'treaties', [
            'code' => 'FIX-ROYALTY', 'title' => 'A synthetic treaty', 'title_ar' => 'معاهدة اختبارية',
            'jurisdiction_ids' => [$this->here->id, $this->there->id],
        ])->assertCreated()->json('data.id');
        $version = $this->versionDrafted($treaty, [['payment_kind' => 'royalty', 'article' => 'Article 12', 'rate_percent' => '5']]);

        // Drafted, and then checked against the text. Neither lowers anything.
        self::assertSame(['domestic_rate_applies', '15', null], $this->rateOf($this->withheld($royalty)));
        $this->ask($this->treatyClerk(), 'POST', "treaties/{$treaty}/versions/{$version}/verification")->assertOk();
        self::assertSame(['domestic_rate_applies', '15', null], $this->rateOf($this->withheld($royalty)));

        $asked = $this->ask($this->treatyClerk(), 'POST', "treaties/{$treaty}/versions/{$version}/activation-request")->assertStatus(202)->json('data');
        $this->decided($asked['approval_id'], $this->ruleApprover());
        $this->ask($this->ruleApprover(), 'POST', "treaties/{$treaty}/versions/{$version}/activation", ['approval_id' => $asked['approval_id']])->assertOk();

        $answer = $this->withheld($royalty);
        self::assertSame(['treaty_rate_applies', '5.0000', 'Article 12'], $this->rateOf($answer));
        self::assertSame(['150.000', '100.000', '50.000', '950.000'], array_map(
            static fn (string $key): string => $answer[$key]['amount'], ['withholding', 'relief', 'withheld', 'net'],
        ));
        self::assertSame($version, $answer['treaty_version_id']);
        self::assertSame('A synthetic treaty', $answer['treaty']['title']);

        // A payment made before it took effect is not the treaty's.
        self::assertSame('domestic_rate_applies', $this->withheld($royalty, on: '2019-12-31')['outcome'] ?? 'domestic_rate_applies');
    }

    #[Test]
    public function relief_is_not_applied_without_a_verified_residency_fact(): void
    {
        $this->withholdingRule('15');
        $this->treatyInForce([['payment_kind' => 'royalty', 'article' => 'Article 12', 'rate_percent' => '0']]);
        $royalty = $this->agree('royalty');

        $unknown = $this->withheld($royalty);
        self::assertSame(['review_required', 'something_is_not_recorded'], [$unknown['status'], $unknown['reasons'][0]['key']]);

        $fact = $this->known('tax_residency', isChecked: false);
        $unchecked = $this->withheld($royalty);

        self::assertSame(['review_required', null], [$unchecked['status'], $unchecked['outcome']]);
        self::assertSame('a_record_is_not_verified', $unchecked['reasons'][0]['key']);
        self::assertSame(['recipient_country'], $unchecked['reasons'][0]['names']);
        self::assertStringNotContainsString('recipient_country', $unchecked['reasons'][0]['text'], 'the field has a name people use');

        // What the law of the paying country takes is still told, with no relief on it.
        self::assertSame(['150.000', '0.000', '150.000'], array_map(static fn (string $key): string => $unchecked[$key]['amount'], ['withholding', 'relief', 'withheld']));
        self::assertNotEmpty($unchecked['reviewer']['label']);

        $this->ask($this->both, 'POST', $this->registerOf($this->entity, "{$this->party}/facts/{$fact}/confirmation"), ['checked_against' => 'A certificate on file.'])->assertOk();
        self::assertSame('treaty_rate_applies', $this->withheld($royalty)['outcome']);
    }

    #[Test]
    public function the_same_inputs_produce_the_same_relief(): void
    {
        $this->withholdingRule('15');
        $this->treatyInForce([['payment_kind' => 'royalty', 'article' => 'Article 12', 'rate_percent' => '5']], more: ['relief_method' => 'credit', 'relief_article' => 'Article 23']);
        $this->known('tax_residency');
        $royalty = $this->agree('royalty');

        $first = $this->withheld($royalty, '777.777');
        $again = $this->withheld($royalty, '777.777');

        self::assertSame($first, $again);
        self::assertSame(1, CrossBorderDetermination::query()->withoutLegalEntityScope()->count(), 'asking twice with nothing changed keeps one answer');
        self::assertSame(['method' => 'credit', 'article' => 'Article 23'], $first['treaty']['residence_relief']);

        // Recomputed from what was stored, by somebody holding nothing but the row.
        $row = CrossBorderDetermination::query()->withoutLegalEntityScope()->sole();
        app(LegalEntityContext::class)->resolve($this->both);
        self::assertSame(['status' => 'determined', 'outcome' => 'treaty_rate_applies', 'agrees' => true], app(Determinations::class)->replay($row));
    }

    #[Test]
    public function a_dividend_rate_that_depends_on_an_unverified_shareholding_is_review_required(): void
    {
        $this->withholdingRule('15');
        $this->treatyInForce([
            ['payment_kind' => 'dividend', 'article' => 'Article 10(2)(a)', 'rate_percent' => '5', 'minimum_shareholding_percent' => '25', 'requires_beneficial_owner' => true],
            ['payment_kind' => 'dividend', 'article' => 'Article 10(2)(b)', 'rate_percent' => '10', 'requires_beneficial_owner' => true],
        ]);
        $this->known('tax_residency');
        $holding = $this->holding('40', LegalFactKey::ASSERTED);
        $dividend = $this->agree('dividend', ['shareholding_fact_id' => $holding->id]);

        // Two things are not proved, and each is asked for by its name.
        $open = $this->withheld($dividend, null);
        self::assertSame('review_required', $open['status']);
        self::assertSame([['something_is_not_recorded', ['recipient_is_beneficial_owner']], ['a_record_is_not_verified', ['recipient_shareholding_percent']]], array_map(
            static fn (array $one): array => [$one['key'], $one['names']], $open['reasons'],
        ));
        self::assertSame('10000.000', $open['gross']['amount'], 'the whole of a dividend is its amount');

        $this->known('beneficial_owner');
        self::assertSame(['review_required', '1500.000'], [($still = $this->withheld($dividend, null))['status'], $still['withheld']['amount']]);

        $holding->forceFill(['provenance' => LegalFactKey::VERIFIED, 'verified_by' => $this->both->id, 'verified_at' => now()])->save();
        $answer = $this->withheld($dividend, null);
        self::assertSame(['treaty_rate_applies', '5.0000', 'Article 10(2)(a)'], $this->rateOf($answer));
        self::assertSame(['500.000', '9500.000'], [$answer['withheld']['amount'], $answer['net']['amount']]);

        // With less than a quarter of it, the second article is the one that is left.
        $holding->forceFill(['value' => [...$holding->value, 'percentage' => '24.99']])->save();
        self::assertSame(['treaty_rate_applies', '10.0000', 'Article 10(2)(b)'], $this->rateOf($this->withheld($dividend, null)));
    }

    /** How much of it somebody holds has its own permission, and an answer does not carry it elsewhere. */
    #[Test]
    public function the_shareholding_relied_on_is_named_and_not_copied(): void
    {
        $this->withholdingRule('15');
        $this->treatyInForce([['payment_kind' => 'dividend', 'article' => 'Article 10', 'rate_percent' => '5', 'minimum_shareholding_percent' => '25']]);
        $this->known('tax_residency');
        $holding = $this->holding('37.77', LegalFactKey::VERIFIED);
        $dividend = $this->agree('dividend', ['shareholding_fact_id' => $holding->id]);
        $answer = $this->withheld($dividend, null);

        $used = collect($answer['facts_used'])->firstWhere('field', 'recipient_shareholding_percent');
        self::assertSame(['legal_entity_facts', (int) $holding->id, true], [$used['table'], $used['id'], $used['masked']]);

        $row = CrossBorderDetermination::query()->withoutLegalEntityScope()->sole();
        self::assertStringNotContainsString('37.77', (string) json_encode([$row->case_put, $row->result, $row->trace ?? null]));
        self::assertStringNotContainsString('37.77', (string) json_encode($answer));

        $masked = $this->ask($this->holderOf([$this->company, $this->otherCompany], [Permissions::LEGAL_VIEW_SENSITIVE_PARTIES]), 'GET', $this->agreements((string) $dividend))->json('data.terms.shareholding');
        $open = $this->ask($this->both, 'GET', $this->agreements((string) $dividend))->json('data.terms.shareholding');
        self::assertSame([null, true], [$masked['percentage'], $masked['withheld']]);
        self::assertSame(['37.77', false], [$open['percentage'], $open['withheld']]);
    }

    #[Test]
    public function the_figures_cost_the_permission_every_estimate_costs(): void
    {
        $this->withholdingRule('15');
        $this->known('tax_residency');
        $royalty = $this->agree('royalty');
        $this->withheld($royalty);

        $seen = $this->ask($this->holderOf([$this->company, $this->otherCompany], [Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE]), 'GET', $this->agreements((string) $royalty))->json('data.withholding');

        self::assertTrue($seen['figures_withheld']);
        self::assertSame([null, null, null, null], [$seen['gross'], $seen['withholding'], $seen['withheld'], $seen['net']]);
        self::assertSame('domestic_rate_applies', $seen['outcome'], 'what was decided is not a figure');
    }

    /** Interest is worked out for the period and put to the rules as the payment. */
    #[Test]
    public function what_a_loan_came_to_is_what_is_paid_under_it(): void
    {
        $this->withholdingRule('10', [
            'expression' => ['compare' => ['input' => 'kind', 'op' => '=', 'value' => 'interest']],
            'inputs' => ['kind' => ['type' => 'string', 'source' => 'record', 'record_key' => 'payment_kind']],
        ]);
        $this->known('tax_residency');
        $answer = $this->withheld($this->agree('loan'), null, '2026-12-31', ['from' => '2026-01-01', 'to' => '2026-12-31']);

        self::assertSame(['interest', '5000.000', '500.000', '4500.000'], [
            $answer['payment_kind'], $answer['gross']['amount'], $answer['withheld']['amount'], $answer['net']['amount'],
        ]);

        // A royalty nobody recorded a sale for has no amount, and none is made up.
        $this->ask($this->both, 'POST', $this->agreements($this->agree('royalty').'/withholding'), ['paid_on' => '2026-06-01'])
            ->assertStatus(422)->assertJsonPath('problems', ['there_is_no_amount_to_withhold_from']);
    }

    /** Where the other side is the one that pays, it is the other country's rate that is asked for. */
    #[Test]
    public function the_country_that_pays_is_the_one_that_is_asked(): void
    {
        $this->withholdingRule('15');
        $lent = $this->agree('loan', ['our_side' => 'provider']);
        $answer = $this->withheld($lent, '100');

        self::assertSame('the_paying_country_is_not_known', $answer['reasons'][0]['key'], 'nobody has checked where they are resident');

        $this->known('tax_residency');
        $answer = $this->withheld($lent, '100');
        self::assertSame(['no_approved_rate_in_the_paying_country', 'AE'], [$answer['reasons'][0]['key'], $answer['jurisdiction']['code']]);
    }

    #[Test]
    public function the_nightly_run_asks_again_when_a_paper_has_been_checked(): void
    {
        $this->withholdingRule('15');
        $this->treatyInForce([['payment_kind' => 'royalty', 'article' => 'Article 12', 'rate_percent' => '5']]);
        $fact = $this->known('tax_residency', isChecked: false);
        $royalty = $this->agree('royalty');
        self::assertSame('review_required', $this->withheld($royalty)['status']);

        $this->ask($this->both, 'POST', $this->registerOf($this->entity, "{$this->party}/facts/{$fact}/confirmation"), ['checked_against' => 'A certificate on file.'])->assertOk();
        $this->travel(3)->days();
        $this->nightly();

        $seen = $this->ask($this->both, 'GET', $this->agreements((string) $royalty))->json('data.withholding');
        self::assertSame(['treaty_rate_applies', '2026-06-01'], [$seen['outcome'], $seen['as_of']], 'asked again about the same payment, on the day it was made');

        // Both answers are kept, and only one of them stands.
        self::assertSame([1, 2], [CrossBorderDetermination::query()->withoutLegalEntityScope()->standing()->count(), DB::table('cross_border_determinations')->count()]);

        $this->nightly();
        self::assertSame(2, DB::table('cross_border_determinations')->count(), 'nothing had changed');
    }

    /** @return array{0: string|null, 1: string|null, 2: string|null} */
    private function rateOf(array $answer): array
    {
        return [$answer['outcome'], $answer['applied_rate'], $answer['treaty']['article']];
    }

    private function holding(string $percentage, string $provenance): LegalEntityFact
    {
        return LegalEntityFact::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity->id, 'fact_key' => LegalFactKey::SHAREHOLDER,
            'value' => ['name' => 'Synthetic Sister', 'percentage' => $percentage, 'country' => 'AE', 'is_entity' => true],
            'provenance' => $provenance, 'effective_from' => '2025-01-01', 'recorded_at' => now(),
            ...($provenance === LegalFactKey::VERIFIED ? ['verified_by' => $this->both->id, 'verified_at' => now()] : []),
        ]);
    }

    private function nightly(): void
    {
        $this->app['auth']->forgetGuards();
        $this->app->forgetInstance(LegalEntityContext::class);
        $this->app->forgetInstance(CompanyContext::class);
        $this->app->call([new EvaluateLegalObligations((int) $this->entity->id), 'handle']);
    }
}
