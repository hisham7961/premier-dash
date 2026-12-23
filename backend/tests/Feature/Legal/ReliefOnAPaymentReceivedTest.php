<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Legal\CrossBorder\Determinations;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Tax\TaxType;
use App\Jobs\EvaluateLegalObligations;
use App\Models\CrossBorderDetermination;
use App\Models\LegalEntityFact;
use App\Models\LegalRuleVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\HoldsAgreements;
use Tests\Support\SupersedesAnApprovedRule;
use Tests\TestCase;

/**
 * What this business's own country gives back of a tax the other side's country held back from a payment
 * to it: worked out from approved rules, and only named where one is missing.
 *
 * Every rule, treaty and figure is invented. Interest of 1,000 comes in, of which 15 in a hundred stay
 * where it is paid from, and a profit is taxed at ten at home.
 */
final class ReliefOnAPaymentReceivedTest extends TestCase
{
    use HoldsAgreements, RefreshDatabase, SupersedesAnApprovedRule;

    private int $lent;

    protected function setUp(): void
    {
        parent::setUp();

        $this->startWithAgreements();
        $this->known('tax_residency');
        LegalEntityFact::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity->id, 'fact_key' => LegalFactKey::TAX_CLASSIFICATION,
            'value' => ['jurisdiction_code' => $this->here->code, 'classification' => 'resident'], 'provenance' => LegalFactKey::VERIFIED,
            'verified_by' => $this->both->id, 'verified_at' => now(), 'effective_from' => '2026-01-01', 'recorded_at' => now(),
        ]);
        $this->approvedRule(
            $this->there, RuleOutcome::RATE, ['rate' => '15', 'unit' => 'percent', 'tax' => TaxType::WITHHOLDING],
            key: 'fixture.held_back', packCode: 'FIX.held_back', topic: 'withholding_tax',
        );
        $this->approvedRule(
            $this->here, RuleOutcome::RATE, ['rate' => '10', 'unit' => 'percent', 'tax' => TaxType::CORPORATE_INCOME],
            key: 'fixture.on_profit', packCode: 'FIX.on_profit', topic: 'corporate_tax',
        );
        $this->asOwner();
        $this->lent = $this->agree('loan', ['our_side' => 'provider']);
    }

    #[Test]
    public function without_a_rule_the_tax_at_home_is_told_and_what_comes_back_is_not(): void
    {
        $answer = $this->withheld($this->lent);
        self::assertSame([false, '150.000'], [$answer['we_pay'], $answer['withheld']['amount']]);

        $home = $answer['treaty']['residence_relief']['at_home'];
        self::assertSame([$this->here->code, '10', null], [$home['place']['code'], $home['percent'], $home['rule']]);
        self::assertSame(['100.000', null, null, null, null, null], $this->figures($home));
        self::assertSame(['no_approved_rule_gives_it_back'], array_column($home['reasons'], 'key'));
        self::assertNotSame('', trim((string) $home['reasons'][0]['text_ar']));
    }

    #[Test]
    public function a_credit_is_worked_out_up_to_the_limit_the_rule_states(): void
    {
        $rule = $this->credit(['credit_limit' => 'none']);
        $home = $this->atHome();
        // 150 back against a tax of 100: the rest comes off the tax on the other profit.
        self::assertSame(['100.000', null, '150.000', '0.000', '50.000', '0.000'], $this->figures($home));
        self::assertSame((int) $rule->id, $home['rule']['version_id']);

        $rule = $this->instead($rule, ['credit_limit' => 'share_of_the_tax', 'income_counted' => 'before_costs', 'limited_for' => 'each_country'], '2.0');
        self::assertSame(['100.000', '100.000', '100.000', '0.000', '0.000', '50.000'], $this->figures($this->atHome()));
        // What it cost to earn lowers the tax here and not a limit that is counted before costs.
        self::assertSame(['60.000', '100.000', '100.000', '0.000', '40.000', '50.000'], $this->figures($this->atHome('400')));

        $this->instead($rule, ['credit_limit' => 'share_of_the_tax', 'income_counted' => 'after_costs', 'limited_for' => 'each_country'], '3.0');
        $home = $this->atHome();
        self::assertSame(['100.000', null, null, null, null, null], $this->figures($home));
        self::assertSame(['the_costs_of_earning_it_are_not_given'], array_column($home['reasons'], 'key'));
        self::assertSame(['60.000', '60.000', '60.000', '0.000', '0.000', '90.000'], $this->figures($this->atHome('400')));
        // It cost more than it brought in, so there is no tax here for anything to come off.
        self::assertSame(['0.000', '0.000', '0.000', '0.000', '0.000', '150.000'], $this->figures($this->atHome('1200')));

        $this->ask($this->both, 'POST', $this->agreements($this->lent.'/withholding'), ['paid_on' => '2026-06-01', 'gross' => '1000', 'costs' => '-3'])
            ->assertUnprocessable()->assertJsonValidationErrors('costs');
    }

    #[Test]
    public function a_treaty_that_names_an_exemption_is_named_beside_the_credit(): void
    {
        $this->credit(['credit_limit' => 'none']);
        $this->treatyInForce([['payment_kind' => 'interest', 'article' => 'Article 11', 'rate_percent' => '5']], more: ['relief_method' => 'exemption', 'relief_article' => 'Article 23']);
        $answer = $this->withheld($this->lent, more: ['costs' => '400']);
        $relief = $answer['treaty']['residence_relief'];

        self::assertSame(['50.000', 'exemption', 'Article 23'], [$answer['withheld']['amount'], $relief['method'], $relief['article']]);
        self::assertSame(['60.000', null, '50.000', '10.000', '0.000', '0.000'], $this->figures($relief['at_home']));
        self::assertSame(['the_treaty_names_an_exemption_and_the_rule_a_credit'], array_column($relief['at_home']['reasons'], 'key'));

        // What this business pays is given back to the other side, out of a profit that is not known here.
        $this->withholdingRule('5');
        $paid = $this->withheld($this->agree('loan'), more: ['costs' => '400']);
        self::assertSame([true, ['method' => 'exemption', 'article' => 'Article 23']], [$paid['we_pay'], $paid['treaty']['residence_relief']]);
    }

    /** One payment is a part of a profit, and where the rate turns on the whole of it the tax on a part is not known. */
    #[Test]
    public function a_rate_in_bands_tells_no_tax_on_one_payment(): void
    {
        $this->supersedeApprovedRule(
            LegalRuleVersion::query()->whereHas('rule', static fn ($rule) => $rule->where('key', 'fixture.on_profit'))->sole(),
            ['rate' => '9', 'unit' => 'percent', 'tax' => TaxType::CORPORATE_INCOME, 'basis' => 'taxable_profit:1000-:KWD'], '2.0', '2.0', effectiveFrom: '2026-01-01',
        );
        $this->credit(['credit_limit' => 'none']);
        $home = $this->atHome();

        self::assertSame([null, null, '150.000', null, null, '0.000'], $this->figures($home));
        self::assertContains('the_rate_turns_on_the_whole_profit', array_column($home['reasons'], 'key'));
    }

    #[Test]
    public function what_was_worked_out_is_kept_replayed_and_asked_again_once_the_rule_changes(): void
    {
        $this->withheld($this->lent, more: ['costs' => '400']);
        $row = CrossBorderDetermination::query()->withoutLegalEntityScope()->sole();
        $this->asOwner();
        self::assertTrue(app(Determinations::class)->replay($row)['agrees']);

        $this->nightly();
        self::assertSame(1, DB::table('cross_border_determinations')->count(), 'nothing had changed');

        $this->credit(['credit_limit' => 'none']);
        $this->travel(3)->days();
        $this->nightly();
        self::assertSame(2, DB::table('cross_border_determinations')->count());

        // Asked again about the same payment, after the same costs.
        $home = $this->ask($this->both, 'GET', $this->agreements((string) $this->lent))->assertOk()->json('data.withholding.treaty.residence_relief.at_home');
        self::assertSame(['400.000', '150.000'], [$home['costs']['amount'], $home['given_back']['amount']]);
    }

    /** The tax on a payment tells what a business earns, so it costs what every estimate costs. */
    #[Test]
    public function a_reader_without_estimates_is_given_the_rule_and_no_amount(): void
    {
        $this->credit(['credit_limit' => 'none']);
        $this->withheld($this->lent);
        $reader = $this->holderOf([$this->company, $this->otherCompany], [Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE]);
        $home = $this->ask($reader, 'GET', $this->agreements((string) $this->lent))->assertOk()->json('data.withholding.treaty.residence_relief.at_home');

        self::assertSame([null, null, null, null, null, null], $this->figures($home));
        self::assertNotNull($home['rule']);
        self::assertSame('10', $home['percent']);
    }

    // ───────────────────────────────────── the invented rules ─────────────────────────────────────

    /** @return array<string, mixed> */
    private function atHome(?string $costs = null): array
    {
        return $this->withheld($this->lent, more: $costs === null ? [] : ['costs' => $costs])['treaty']['residence_relief']['at_home'];
    }

    /**
     * The tax here, the most that can come back, what comes back, what is still due here, what of it comes off
     * the tax on the rest of the profit, and what does not come back.
     *
     * @param  array<string, mixed>  $home
     * @return list<string|null>
     */
    private function figures(array $home): array
    {
        return array_map(static fn (string $key): ?string => $home[$key]['amount'] ?? null, ['tax_here', 'most', 'given_back', 'still_due', 'off_the_rest', 'not_given_back']);
    }

    /** @param  array<string, mixed>  $terms */
    private function credit(array $terms): LegalRuleVersion
    {
        $rule = $this->approvedRule(
            $this->here, RuleOutcome::DOUBLE_TAX_RELIEF, ['tax' => TaxType::CORPORATE_INCOME, 'relief_method' => 'credit', ...$terms],
            key: 'fixture.relief', packCode: 'FIX.relief', topic: 'accounting_and_audit',
        );
        $this->asOwner();

        return $rule;
    }

    /** @param  array<string, mixed>  $terms */
    private function instead(LegalRuleVersion $of, array $terms, string $label): LegalRuleVersion
    {
        $rule = $this->supersedeApprovedRule($of, ['tax' => TaxType::CORPORATE_INCOME, 'relief_method' => 'credit', ...$terms], $label, $label, effectiveFrom: '2026-01-01');
        $this->asOwner();

        return $rule;
    }

    private function asOwner(): void
    {
        app(LegalEntityContext::class)->resolve($this->both);
    }

    private function nightly(): void
    {
        $this->app['auth']->forgetGuards();
        $this->app->forgetInstance(LegalEntityContext::class);
        $this->app->forgetInstance(CompanyContext::class);
        $this->app->call([new EvaluateLegalObligations((int) $this->entity->id), 'handle']);
    }
}
