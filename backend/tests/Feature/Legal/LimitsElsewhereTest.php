<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Derived\DealingFigure;
use App\Domain\Legal\Derived\Dealings;
use App\Domain\Legal\Derived\DerivedFigure;
use App\Domain\Legal\Derived\LimitPlaces;
use App\Domain\Legal\Derived\ThresholdPosition;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Monitoring\Watch\LimitWatcher;
use App\Domain\Legal\Monitoring\Watch\Look;
use App\Domain\Legal\Obligations\NotWorkedOut;
use App\Domain\Legal\Obligations\ObligationEngine;
use App\Domain\Legal\Rules\RuleInputs;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Models\Jurisdiction;
use App\Models\LegalAccountingImport;
use App\Models\LegalEntityCompany;
use App\Models\LegalEntityEstablishment;
use App\Models\LegalEntityFact;
use App\Models\LegalObligation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\HoldsTwoEntities;
use Tests\Support\MirroredBooks;
use Tests\TestCase;

/**
 * A company is held against the limits of every place it has a branch in or sells into, and a place
 * nobody recorded is found in its own books. The places, the limits and the sales are invented.
 */
final class LimitsElsewhereTest extends TestCase
{
    use HoldsTwoEntities;
    use RefreshDatabase;

    private Jurisdiction $northmark;

    protected function setUp(): void
    {
        parent::setUp();
        $this->startWithTwoEntities();
        (new MirroredBooks($this->company, 990_000))->readEverything();
        $this->northmark = Jurisdiction::query()->create([
            'code' => 'AE-NO', 'level' => 'emirate', 'country_code' => 'AE', 'name' => 'Northmark', 'name_ar' => 'نورثمارك',
            'parent_id' => $this->there->id, 'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]);
    }

    #[Test]
    public function a_country_known_only_from_the_sales_is_asked_what_it_says_of_selling_there_and_nothing_else(): void
    {
        $this->rule($this->there, RuleOutcome::FILING_REQUIREMENT, ['form' => 'Synthetic return', 'frequency' => 'quarter'], 'elsewhere.for_everybody', isLast: false);
        $this->rule($this->there, RuleOutcome::FILING_REQUIREMENT, ['form' => 'Synthetic return of sellers', 'frequency' => 'quarter'], 'elsewhere.for_sellers', isLast: false, asks: DealingFigure::SALES_TO_COUNTRY);
        $this->limit($this->there, DealingFigure::SALES_TO_COUNTRY);
        $this->sold('AE', '1200');

        $walk = $this->night();
        self::assertSame([], $walk['declined']);
        self::assertSame(
            ['value_added_tax:elsewhere.for_sellers', 'value_added_tax:elsewhere.registration'],
            $this->inScope(static fn (): array => LegalObligation::query()->orderBy('obligation_key')->pluck('obligation_key')->all()),
        );

        $row = $this->page()['thresholds'][0];
        self::assertSame(
            [(int) $this->there->id, LimitPlaces::SELLS, '1200.000', 'crossed', '2026-11-10'],
            [$row['jurisdiction']['id'], $row['known_from']['code'], $row['figure']['value'], $row['position'], $row['passed']['on']],
        );

        $forecast = $this->ask($this->both, 'GET', "entities/{$this->entity->id}/thresholds/forecast?companies={$this->company->id}")->assertOk()->json('data.forecasts.0');
        self::assertSame([(int) $this->there->id, LimitPlaces::SELLS], [$forecast['jurisdiction']['id'], $forecast['known_from']['code']]);
    }

    #[Test]
    public function a_place_nothing_was_sold_into_is_neither_asked_nor_shown(): void
    {
        $this->limit($this->there, DealingFigure::SALES_TO_COUNTRY);
        $this->sold('KW', '1200');
        $this->sold('AE', '1200', '2025-06-20');

        self::assertSame([0, []], [$this->night()['recorded'], $this->page()['thresholds']]);
    }

    #[Test]
    public function the_limit_of_a_state_is_found_by_the_address_and_a_state_nobody_entered_is_not_guessed(): void
    {
        $this->limit($this->northmark, DealingFigure::NUMBER_OF_SALES_TO_STATE, ['amount' => '2', 'unit' => 'count']);
        $this->sold('AE', '700');

        // One customer of that country has no state. Nobody can say that it is this one.
        $page = $this->page();
        self::assertSame([[], Dealings::NO_STATE_ON_SOME], [$page['thresholds'], $page['may_miss']['code']]);
        self::assertSame([NotWorkedOut::WHERE_IT_SELLS], array_column($this->night()['declined'], 'reason'));
        self::assertContains(LimitWatcher::ELSEWHERE, $this->notLookedAt());

        $this->sold('AE', '700', state: 'Northmark');
        $this->sold('AE', '700', state: 'Northmark');

        $page = $this->page();
        self::assertSame([(int) $this->northmark->id, 'crossed', null], [
            $page['thresholds'][0]['jurisdiction']['id'], $page['thresholds'][0]['position'], $page['may_miss'],
        ]);
    }

    #[Test]
    public function a_branch_brings_the_limits_of_its_place_and_a_market_only_those_about_selling_there(): void
    {
        $this->limit($this->there, DerivedFigure::TURNOVER, key: 'elsewhere.a_whole', isLast: false);
        $this->limit($this->there, DealingFigure::SALES_TO_COUNTRY, key: 'elsewhere.b_there');
        LegalEntityFact::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity->id, 'fact_key' => LegalFactKey::MARKET, 'value' => ['country' => 'AE'],
            'provenance' => 'asserted', 'recorded_at' => now(), 'effective_from' => '2026-01-01',
        ]);

        $page = $this->page();
        self::assertSame([['elsewhere.b_there', LimitPlaces::DEALS]], array_map(static fn (array $row): array => [$row['rule_key'], $row['known_from']['code']], $page['thresholds']));
        self::assertSame([['elsewhere.a_whole', LimitPlaces::NOT_ABOUT_SALES]], array_map(static fn (array $row): array => [$row['rule_key'], $row['because']['code']], $page['left_out']));

        LegalEntityEstablishment::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity->id, 'jurisdiction_id' => $this->there->id, 'kind' => 'branch', 'name' => 'Synthetic branch',
            'opened_on' => '2026-02-01', 'provenance' => 'asserted',
        ]);

        $page = $this->page();
        self::assertSame([], $page['left_out']);
        self::assertSame([LimitPlaces::PRESENT, LimitPlaces::PRESENT], array_column(array_column($page['thresholds'], 'known_from'), 'code'));
    }

    #[Test]
    public function a_place_somebody_switched_off_is_named_and_its_limit_is_not_watched(): void
    {
        $this->limit($this->there, DealingFigure::SALES_TO_COUNTRY);
        $this->sold('AE', '1200');
        $this->there->forceFill(['is_active' => false, 'switched_off_because' => 'Nobody reads its law yet.', 'switched_off_at' => now(), 'switched_off_by' => $this->both->id])->saveQuietly();

        $page = $this->page();
        self::assertSame([[], LimitPlaces::SWITCHED_OFF], [$page['thresholds'], $page['left_out'][0]['because']['code']]);
        self::assertSame([0, [NotWorkedOut::SWITCHED_OFF]], [$this->night()['recorded'], array_column($this->night()['declined'], 'reason')]);
    }

    /** A list of the countries it sells into is a list of its customers' countries. */
    #[Test]
    public function whoever_may_not_read_the_sales_is_not_told_where_they_went(): void
    {
        $this->limit($this->there, DealingFigure::SALES_TO_COUNTRY);
        $reader = $this->userWith([Permissions::LEGAL_VIEW], [(int) $this->company->id]);
        $before = $this->page($reader);
        $this->sold('AE', '1200');

        self::assertSame([[], [], Dealings::NOT_OPEN], [$before['thresholds'], $before['left_out'], $before['may_miss']['code']]);
        self::assertSame($before, $this->page($reader));
    }

    #[Test]
    public function without_books_it_is_said_that_nobody_could_look(): void
    {
        $this->limit($this->there, DealingFigure::SALES_TO_COUNTRY);
        $this->sold('AE', '1200');
        LegalEntityCompany::query()->withoutLegalEntityScope()->where('legal_entity_id', $this->entity->id)->delete();
        LegalAccountingImport::query()->withoutLegalEntityScope()->where('legal_entity_id', $this->entity->id)->delete();

        $page = $this->inScope(fn (): array => app(ThresholdPosition::class)->for($this->entity, CarbonImmutable::parse('2026-12-22')));
        self::assertSame([[], 'no_company_is_linked_to_this_entity_with_a_verified_link'], [$page['thresholds'], $page['may_miss']['code']]);
        self::assertSame([NotWorkedOut::WHERE_IT_SELLS], array_column($this->night()['declined'], 'reason'));
    }

    // ------------------------------------------------------------------ helpers

    /** @param  array<string, string>  $more */
    private function limit(Jurisdiction $place, string $measures, array $more = [], string $key = 'elsewhere.registration', bool $isLast = true): void
    {
        $this->rule($place, RuleOutcome::REGISTRATION_THRESHOLD, [
            'amount' => '1000', 'unit' => 'currency:KWD', 'measured_over' => 'rolling_12_months', 'measures' => $measures, ...$more,
        ], $key, $isLast);
    }

    /**
     * An invented rule of a place, for everybody or for whoever sold something there this year.
     *
     * @param  array<string, string>  $outcome
     */
    private function rule(Jurisdiction $place, string $kind, array $outcome, string $key, bool $isLast = true, ?string $asks = null): void
    {
        $this->approvedRule(
            $place, $kind, $outcome, key: $key, packCode: 'FIX.'.$place->code, publish: $isLast,
            expression: $asks === null ? ['always' => true] : ['compare' => ['input' => 'sold', 'op' => '>', 'value' => '0']],
            inputs: $asks === null ? [] : ['sold' => [
                'type' => RuleInputs::DECIMAL, 'source' => RuleInputs::FROM_DERIVED, 'derived_key' => $asks,
                'unit' => 'currency:KWD', 'period' => 'calendar_year', 'country' => (string) $place->country_code,
            ]],
        );
    }

    private function sold(string $country, string $amount, string $on = '2026-11-10', ?string $state = null): void
    {
        $customer = $this->party($country);
        $customer->forceFill(['state_name' => $state])->saveQuietly();
        $this->document($customer, $on, 'out_invoice', [
            'amount_untaxed' => $amount, 'amount_total' => $amount, 'amount_untaxed_signed' => $amount, 'currency_code' => 'KWD',
        ]);
    }

    /** @return array<string, mixed> */
    private function night(): array
    {
        return $this->inScope(fn (): array => app(ObligationEngine::class)->evaluateEntity($this->entity->refresh(), CarbonImmutable::parse('2026-12-22')));
    }

    /** @return list<string> what the look at the limits could not look at */
    private function notLookedAt(): array
    {
        $look = new Look($this->entity, [(int) $this->company->id], '2026-12-22', '2026-12-01', '2026-12-31');

        return array_column($this->inScope(static fn (): array => app(LimitWatcher::class)->look($look)->notLooked()), 'why');
    }

    /** @return array<string, mixed> the limits as the page is given them */
    private function page(?User $as = null): array
    {
        return $this->ask($as ?? $this->both, 'GET', "entities/{$this->entity->id}/thresholds?companies={$this->company->id}")->assertOk()->json('data');
    }

    private function inScope(callable $ask): mixed
    {
        return app(LegalEntityContext::class)->runOnly((int) $this->entity->id, $ask);
    }
}
