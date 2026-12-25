<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Bridges;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Capabilities\CapabilityStates;
use App\Domain\Legal\Expansion\ExpansionDimension;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Tax\TaxType;
use App\Domain\Strategy\Ports\LegalStanding;
use App\Domain\Strategy\Ports\ReadsTheLaw;
use App\Domain\Strategy\Said;
use App\Models\ExpansionFact;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\User;
use App\Providers\Strategy\BridgesProvider;
use Illuminate\Cache\Events\KeyWritten;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsAnApprovedRule;
use Tests\Support\RecordsALegalEntity;
use Tests\TestCase;

/**
 * What the center is told of the law of a country. Every place, rule and amount is invented.
 *
 * What it must never be told is that nothing is in the way where nobody has looked.
 */
final class LawForTheCenterTest extends TestCase
{
    use BuildsAnApprovedRule;
    use RecordsALegalEntity;
    use RefreshDatabase;

    private const ALL = [Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE, Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_TAX, Permissions::TAX_VIEW_EXPOSURE];

    private LegalEntity $entity;

    private Jurisdiction $there;

    private int $companyId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->register(BridgesProvider::class);
        $this->travelTo('2026-07-15 09:00:00');
        $this->seedPermissions();
        [, $company] = $this->seedCompanies();
        $this->companyId = (int) $company->id;
        $this->there = Jurisdiction::query()->create([
            'code' => 'BH', 'level' => 'country', 'country_code' => 'BH', 'name' => 'Second Island', 'name_ar' => 'الجزيرة الثانية', 'coverage_status' => 'reviewed',
        ]);
        $home = Jurisdiction::query()->create([
            'code' => 'KW', 'level' => 'country', 'country_code' => 'KW', 'name' => 'Home', 'name_ar' => 'الوطن', 'coverage_status' => 'reviewed',
        ]);
        $this->entity = $this->entityOf($company, ['name' => 'Example Trading', 'country_code' => 'KW', 'functional_currency' => 'KWD', 'jurisdiction_id' => $home->id]);
        $this->reads(self::ALL);
    }

    #[Test]
    public function a_country_nobody_has_looked_at_is_not_researched_and_never_free_of_obstacles(): void
    {
        $this->assertSame(LegalStanding::NOT_RESEARCHED, $this->standing()->state);
        // Nor is one that is on no map here.
        $this->assertSame(LegalStanding::NOT_RESEARCHED, $this->standing('ZZ')->state);
    }

    #[Test]
    public function reviewed_research_without_an_approved_pack_stays_not_researched_and_what_is_known_is_told(): void
    {
        $this->known(ExpansionDimension::FORMATION_COST, ['amount_low' => '500', 'amount_high' => '500', 'currency' => 'KWD']);
        $standing = $this->standing();

        $this->assertSame(LegalStanding::NOT_RESEARCHED, $standing->state);
        $this->assertSame('500.000', $standing->costs[0]['metric']->decimal());
        $this->assertSame('KWD', $standing->costs[0]['metric']->money()?->currency);
        $this->assertSame([Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE], $standing->costs[0]['metric']->meta['needs']);
    }

    #[Test]
    public function what_a_model_proposed_and_nobody_reviewed_is_neither_a_blocker_nor_a_cost(): void
    {
        $this->known(ExpansionDimension::PERMITTED_ACTIVITIES, ['outcome' => ExpansionDimension::NOT_PERMITTED, 'provenance' => LegalFactKey::AI_PROPOSED, 'needs_expert_verification' => true]);
        $this->known(ExpansionDimension::FORMATION_COST, ['amount_low' => '9', 'amount_high' => '9', 'currency' => 'KWD', 'provenance' => LegalFactKey::AI_PROPOSED, 'needs_expert_verification' => true]);
        $standing = $this->standing();

        $this->assertSame([LegalStanding::NOT_RESEARCHED, [], []], [$standing->state, $standing->blockers, $standing->costs]);
    }

    #[Test]
    public function something_that_is_not_permitted_blocks_in_both_languages_whatever_else_is_known(): void
    {
        $this->rateInForce();
        $this->known(ExpansionDimension::FOREIGN_OWNERSHIP, ['outcome' => ExpansionDimension::NOT_PERMITTED, 'statement' => 'Reserved for citizens.', 'statement_ar' => 'محصور بالمواطنين.']);
        $standing = $this->standing();

        $this->assertSame(LegalStanding::BLOCKED, $standing->state);
        $this->assertStringContainsString('Reserved for citizens.', $standing->blockers[0]->in('en'));
        $this->assertStringContainsString('محصور بالمواطنين.', $standing->blockers[0]->in('ar'));
    }

    #[Test]
    public function an_approved_pack_makes_it_partly_known_and_names_its_rules_and_what_nobody_looked_up(): void
    {
        $version = $this->rateInForce();
        $standing = $this->standing();

        $this->assertSame(LegalStanding::PARTLY_KNOWN, $standing->state);
        $rule = collect($standing->references)->firstWhere('type', 'rule');
        $this->assertSame((int) $version->id, $rule?->version);
        $this->assertStringContainsString('/legal/rules/versions/'.$version->id, (string) $rule?->link);
        $this->assertContains('strategy_bridges.law.missing.nobody_has_researched_it', $this->keys($standing->conditions));
        $this->assertSame('2026-07-15', $standing->asOf);
    }

    #[Test]
    public function everything_looked_into_and_nothing_in_the_way_is_clear_and_a_limit_on_ownership_stays_a_condition(): void
    {
        $this->rateInForce();

        foreach (ExpansionDimension::catalogue() as $dimension => $spec) {
            if (ExpansionDimension::isReadFromRules($dimension)) {
                continue;
            }

            $this->known($dimension, match (true) {
                $dimension === ExpansionDimension::FOREIGN_OWNERSHIP => ['outcome' => ExpansionDimension::CAPPED, 'cap_percent' => '49'],
                $spec['shape'] === ExpansionDimension::PERMISSION => ['outcome' => ExpansionDimension::PERMITTED],
                $spec['shape'] === ExpansionDimension::MONEY => ['amount_low' => '10', 'amount_high' => '20', 'currency' => 'KWD'],
                default => [],
            });
        }

        $standing = $this->standing();
        $capped = collect($standing->conditions)->first(static fn (Said $one): bool => $one->key === 'strategy_bridges.law.capped');

        $this->assertSame([], $standing->blockers);
        $this->assertStringContainsString('49', (string) $capped?->in('en'));
        // What no approved rule states about its other taxes is open. The tax on a sale is stated under one
        // of its names, and that nobody states the other two is no gap.
        $missing = fn (LegalStanding $of): array => array_values(array_filter($this->keys($of->conditions), static fn (string $key): bool => str_contains($key, '.missing.')));
        $this->assertSame(LegalStanding::PARTLY_KNOWN, $standing->state);
        $this->assertSame(['strategy_bridges.law.missing.no_approved_rule_states_it'], array_values(array_unique($missing($standing))));

        $topics = [
            TaxType::DIGITAL_SERVICES => ['sector_specific', 'sale_price'], TaxType::CORPORATE_INCOME => ['corporate_tax', 'taxable_profit'], TaxType::WITHHOLDING => ['withholding_tax', 'amount_paid'],
            TaxType::PAYROLL => ['payroll_and_social', 'wages'], TaxType::CUSTOMS => ['customs_and_trade', 'customs_value'],
        ];

        foreach ($topics as $tax => [$topic, $base]) {
            $this->approvedRule(
                $this->there, RuleOutcome::RATE, ['rate' => '3', 'unit' => 'percent', 'taxable_base' => $base, 'tax' => $tax], key: $tax.'.standard', packCode: 'BH.'.$tax, topic: $topic,
            );
        }

        $standing = $this->standing();
        $this->assertCount(2, $missing($standing));
        $this->assertSame(LegalStanding::CLEAR, $standing->state);

        // The same research, read longer ago than counts as current, is told with its day and is not called clear.
        config(['premier.legal.research_current_days' => 44]);
        $this->assertSame(LegalStanding::CLEAR, $this->standing()->state);
        config(['premier.legal.research_current_days' => 43]);
        $aged = $this->standing();
        $this->assertSame(LegalStanding::PARTLY_KNOWN, $aged->state);
        $this->assertStringContainsString('1 يونيو 2026', (string) collect($aged->conditions)->firstWhere('key', 'strategy_bridges.law.read_long_ago')?->in('ar'));
    }

    #[Test]
    public function rules_of_the_bloc_above_a_country_are_told_and_leave_the_country_not_researched(): void
    {
        $bloc = Jurisdiction::query()->create([
            'code' => 'XBL', 'level' => 'economic_bloc', 'country_code' => 'XB', 'name' => 'A Bloc', 'name_ar' => 'تكتل', 'coverage_status' => 'reviewed',
        ]);
        $this->there->forceFill(['parent_id' => $bloc->id])->save();
        $this->approvedRule(
            $bloc, RuleOutcome::RATE, ['rate' => '5', 'unit' => 'percent', 'taxable_base' => 'customs_value', 'tax' => TaxType::CUSTOMS], key: 'customs.standard', packCode: 'XBL.customs', topic: 'customs_and_trade',
        );
        $this->known(ExpansionDimension::FORMATION_COST, ['amount_low' => '500', 'amount_high' => '500', 'currency' => 'KWD']);
        $above = $this->standing();

        $this->assertSame(LegalStanding::NOT_RESEARCHED, $above->state);
        $this->assertContains('strategy_bridges.law.rule_states', $this->keys($above->conditions));
        $said = collect($above->conditions)->firstWhere('key', 'strategy_bridges.law.only_above');
        $this->assertSame('No approved rules of Second Island itself are on record. The rules named here are those of what it is part of.', $said?->in('en'));
        $this->assertStringContainsString('الجزيرة الثانية', (string) $said?->in('ar'));

        // With a rule of its own it is known in part, and nothing speaks of the bloc alone any more.
        $this->rateInForce();
        $own = $this->standing();
        $this->assertSame(LegalStanding::PARTLY_KNOWN, $own->state);
        $this->assertNotContains('strategy_bridges.law.only_above', $this->keys($own->conditions));
    }

    #[Test]
    public function what_was_read_is_told_with_its_day_and_the_standing_names_the_oldest(): void
    {
        $this->rateInForce();
        $this->known(ExpansionDimension::FOREIGN_OWNERSHIP, ['outcome' => ExpansionDimension::NOT_PERMITTED, 'as_of' => '2009-06-01']);
        $this->known(ExpansionDimension::FORMATION_COST, ['amount_low' => '500', 'amount_high' => '500', 'currency' => 'KWD', 'as_of' => '2026-02-03']);
        $standing = $this->standing();

        $this->assertStringContainsString('1 June 2009', $standing->blockers[0]->in('en'));
        $this->assertStringContainsString('1 يونيو 2009', $standing->blockers[0]->in('ar'));
        $this->assertStringContainsString('3 February 2026', $standing->costs[0]['what']->in('en'));
        $asked = collect($standing->conditions)->firstWhere('key', 'strategy_bridges.law.asked');
        $this->assertStringContainsString('3 فبراير 2026', (string) $asked?->in('ar'));
        // The day the rules were read, and beside it the oldest day of the research.
        $this->assertSame(['2026-07-15', '2009-06-01'], [$standing->asOf, $standing->jsonSerialize()['oldest_on']]);
        $this->assertNull($this->standing('ZZ')->oldestOn);
    }

    #[Test]
    public function an_activity_the_company_is_not_known_to_have_has_to_be_confirmed(): void
    {
        $this->rateInForce();

        $this->assertContains('strategy_bridges.law.activity_not_verified', $this->keys($this->standing(activity: 'retail.food')->conditions));
    }

    #[Test]
    public function whoever_may_not_read_the_law_is_told_so_and_whoever_may_not_see_amounts_gets_none(): void
    {
        $this->known(ExpansionDimension::FORMATION_COST, ['amount_low' => '500', 'amount_high' => '500', 'currency' => 'KWD']);
        $this->reads([Permissions::FINANCE_VIEW]);
        $this->assertSame(LegalStanding::NOT_PERMITTED, $this->standing()->state);
        $this->assertSame([], $this->standing()->costs);

        $this->reads([Permissions::LEGAL_VIEW]);
        $this->assertSame(Unavailable::NOT_PERMITTED, $this->standing()->costs[0]['metric']->reason);
    }

    /** A plan of four countries is read by one person at one moment, and the taxes of the company are the same for each. */
    #[Test]
    public function the_taxes_of_a_company_are_asked_for_once_in_a_request_and_again_for_another_reader(): void
    {
        $asked = 0;
        DB::listen(static function (QueryExecuted $query) use (&$asked): void {
            $asked += str_contains($query->sql, 'legal_tax_liability_events') ? 1 : 0;
        });
        $this->standing('KW');
        $once = $asked;
        $this->standing('BH');
        $this->assertGreaterThan(0, $once);
        $this->assertSame($once, $asked);

        $this->reads(self::ALL);
        $this->standing('KW');
        $this->assertSame(2 * $once, $asked);
    }

    #[Test]
    public function what_a_company_passed_and_owes_is_worked_out_once_for_each_reader_until_a_record_behind_it_is_another(): void
    {
        $asked = 0;
        Event::listen(KeyWritten::class, static function (KeyWritten $one) use (&$asked): void {
            $asked += (int) str_contains($one->key, 'law-for-the-center');
        });
        $worked = function () use (&$asked): bool {
            // Each time as in a request of its own.
            $this->app->forgetScopedInstances();
            app(CompanyContext::class)->resolve(auth()->user());
            app(LegalEntityContext::class)->resolveAll(auth()->user());
            $asked = 0;
            $this->standing();

            return $asked > 0;
        };
        $this->rateInForce();

        $this->assertSame([true, false], [$worked(), $worked()]);
        $this->reads(self::ALL);
        $this->assertSame([true, false], [$worked(), $worked()]);
        $this->entity->update(['name' => 'Example Trading and Sons']);
        $this->assertSame([true, false], [$worked(), $worked()]);
    }

    #[Test]
    public function a_part_that_is_switched_off_answers_off(): void
    {
        DB::table('legal_module_switches')->insert(['module' => 'expansion', 'is_on' => false, 'created_at' => now(), 'updated_at' => now()]);
        app(CapabilityStates::class)->forget();

        $this->assertSame(LegalStanding::OFF, $this->standing()->state);
    }

    #[Test]
    public function unattended_work_is_answered_for_its_company_and_told_no_passed_limit_and_no_tax(): void
    {
        $this->rateInForce();
        $standing = app(CompanyContext::class)->runOver([$this->companyId], fn () => app(LegalEntityContext::class)->runOnly(
            (int) $this->entity->id, fn (): LegalStanding => $this->standing(),
        ));

        $this->assertSame(LegalStanding::PARTLY_KNOWN, $standing->state);
        $this->assertNotContains('strategy_bridges.law.limit_passed', $this->keys($standing->conditions));
    }

    private function standing(string $country = 'BH', ?string $activity = null): LegalStanding
    {
        return app(ReadsTheLaw::class)->standing($this->entity, $country, $activity);
    }

    /** @param  list<string>  $permissions */
    private function reads(array $permissions): User
    {
        $reader = $this->userWith($permissions, [$this->companyId]);
        $this->actingAs($reader);
        app(CompanyContext::class)->resolve($reader);
        app(LegalEntityContext::class)->resolveAll($reader);

        return $reader;
    }

    private function rateInForce(): object
    {
        return $this->approvedRule(
            $this->there, RuleOutcome::RATE, ['rate' => '10', 'unit' => 'percent', 'taxable_base' => 'sale_price', 'tax' => 'vat'], key: 'vat.standard', packCode: 'BH.sales',
        );
    }

    /** @param  array<string, mixed>  $more */
    private function known(string $dimension, array $more = []): void
    {
        ExpansionFact::query()->create([
            'jurisdiction_id' => $this->there->id, 'dimension' => $dimension,
            'statement' => 'What was read about it.', 'statement_ar' => 'ما قُرئ عنه.',
            'provenance' => LegalFactKey::VERIFIED, 'needs_expert_verification' => false, 'as_of' => '2026-06-01', 'recorded_at' => now(), ...$more,
        ]);
    }

    /**
     * @param  list<Said>  $said
     * @return list<string>
     */
    private function keys(array $said): array
    {
        return array_map(static fn (Said $one): string => $one->key, $said);
    }
}
