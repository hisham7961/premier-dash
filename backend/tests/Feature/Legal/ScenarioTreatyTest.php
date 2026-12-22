<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\CrossBorder\CrossBorderVocabulary;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Simulation\LegalScenarioType;
use App\Models\Jurisdiction;
use App\Models\TaxTreatyVersion;
use App\Models\User;
use App\Models\WhatIfScenario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AsksAScenario;
use Tests\Support\InventsATreaty;
use Tests\TestCase;

/**
 * What a treaty on record says of a dividend a scenario supposes.
 *
 * It is offered beside the tax and never taken off it, and two countries with nothing on record are
 * an unknown rather than two countries without a treaty.
 */
final class ScenarioTreatyTest extends TestCase
{
    use AsksAScenario, InventsATreaty, RefreshDatabase;

    private Jurisdiction $here;

    private Jurisdiction $there;

    private Jurisdiction $nowhere;

    private User $planner;

    /** @var list<int> */
    private array $companyIds;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [, $first] = $this->seedCompanies();
        $this->companyIds = [(int) $first->id];
        [$this->here, $this->there, $this->nowhere] = [$this->place('AE', 'Here'), $this->place('OM', 'There'), $this->place('SA', 'Nowhere')];
        $this->planner = $this->planner($this->companyIds);

        // A company is taxed at ten per cent on what is paid to it, and a person at five.
        $paidTo = static fn (bool $business): array => ['compare' => ['input' => 'recipient_is_a_business', 'op' => '=', 'value' => $business]];
        $this->pack($this->here, 'withholding_tax', [
            'withholding.companies' => [RuleOutcome::RATE, ['rate' => '10', 'unit' => 'percent', 'tax' => 'withholding'], $paidTo(true), ['recipient_is_a_business' => $this->supplied('boolean')]],
            'withholding.people' => [RuleOutcome::RATE, ['rate' => '5', 'unit' => 'percent', 'tax' => 'withholding'], $paidTo(false), ['recipient_is_a_business' => $this->supplied('boolean')]],
        ]);
    }

    #[Test]
    public function a_treaty_is_offered_with_what_would_have_to_be_shown_and_lowers_nothing_by_itself(): void
    {
        $this->treatyOnDividends();

        $answer = $this->paying(['recipient_share_percent' => '30']);

        self::assertSame('100000.00', $answer['tax']['liability']['value'], 'the tax stands at the paying country\'s own rate');
        self::assertSame('900000.01', $answer['legal_impact'][0]['net_to_shareholder']['value']);

        [$lowest, $other] = $answer['optimization']['options'];
        self::assertCount(2, $answer['optimization']['options'], 'neither a royalty rate nor one that is higher is offered');
        self::assertNull($answer['optimization']['coverage']);
        self::assertSame(['5', '50000.00', 'estimated', '10', false], [
            $lowest['reduced_rate_percent'], $lowest['would_withhold']['value'], $lowest['would_withhold']['state'], $lowest['treaty']['article'], $lowest['is_a_qualification_finding'],
        ]);
        self::assertSame(['8', '80000.00'], [$other['reduced_rate_percent'], $other['would_withhold']['value']]);
        self::assertSame(
            ['residence for tax in Oman', 'that the dividend is the shareholder\'s own income', "a holding of at least \u{2066}25%\u{2069} of the company"],
            array_column($lowest['conditions'], 'label'),
        );
        self::assertSame(['الإقامة الضريبية في عُمان'], array_column($other['conditions'], 'label_ar'));
        self::assertNotSame('', $lowest['verification']);

        // A share that cannot meet the condition is not offered the rate that asks for more.
        $rates = fn (array $more): array => array_column($this->paying($more)['optimization']['options'], 'reduced_rate_percent');
        self::assertSame(['8'], $rates(['recipient_share_percent' => '24.99']));
        self::assertSame(['5', '8'], $rates(['recipient_share_percent' => '25']));
        self::assertSame(['5', '8'], $rates([]));

        // A person already pays five here, which the treaty does not improve on.
        $person = $this->paying(['recipient_is_a_business' => false]);
        self::assertSame('50000.00', $person['tax']['liability']['value']);
        self::assertSame([], $person['optimization']['options']);
        self::assertStringContainsString('gives no lower rate', $person['legal_impact'][0]['note']);
        self::assertStringContainsString('نسبة أقل', $person['legal_impact'][0]['note_ar']);
    }

    #[Test]
    public function whoever_may_not_see_modelled_money_sees_the_rate_of_a_treaty_and_not_the_amount(): void
    {
        $this->treatyOnDividends();

        $clerk = $this->planner($this->companyIds, without: [Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE]);
        $seen = $this->paying(['recipient_share_percent' => '30'], $clerk);

        self::assertSame(['5', '8'], array_column($seen['optimization']['options'], 'reduced_rate_percent'));
        self::assertSame([Unavailable::NOT_PERMITTED, Unavailable::NOT_PERMITTED], array_column(array_column($seen['optimization']['options'], 'would_withhold'), 'reason'));
        self::assertDoesNotMatchRegularExpression('/\b[58]0,?000\.00\b/', (string) json_encode($seen));
    }

    #[Test]
    public function a_treaty_nobody_recorded_is_unknown_and_is_not_said_to_be_missing(): void
    {
        $text = $this->treatyOnDividends(from: '2026-06-15');
        $said = function (array $more, string $day = '2026-06-15'): array {
            $answer = $this->paying([...$more, 'as_of' => $day]);
            self::assertSame([], $answer['optimization']['options']);

            return collect($answer['legal_impact'])->firstWhere('kind', 'treaty') ?? [];
        };

        // Another country, and the day before the text takes effect.
        foreach ([$said(['recipient_country' => 'SA']), $said([], '2026-06-14')] as $silent) {
            self::assertSame(['unknown', null, Unavailable::NO_LEGAL_COVERAGE], [$silent['applies'], $silent['rule_version_id'], $silent['unavailable']['reason']]);
            self::assertStringContainsString('does not mean there is none', $silent['note']);
            self::assertStringContainsString('لا يعني عدم وجودها', $silent['note_ar']);
        }

        self::assertNotSame([], $this->paying([])['optimization']['options'], 'it answers from its first day on');

        // What the author left out is said beside the tax, and is no gap in the record.
        self::assertSame([], $said(['recipient_country' => null]));
        self::assertStringContainsString('country is not stated', $this->paying(['recipient_country' => null])['legal_impact'][0]['note']);

        // One somebody only wrote down is on record and is in force on no day.
        $text->newQuery()->whereKey($text->id)->update(['state' => CrossBorderVocabulary::TREATY_WITHDRAWN]);
        $text->treaty->versions()->create(['version_label' => 'draft', 'effective_from' => '2020-01-01', 'state' => CrossBorderVocabulary::TREATY_DRAFT]);
        self::assertStringContainsString('does not mean there is none', $said([])['note']);
    }

    #[Test]
    public function two_texts_that_claim_one_day_are_not_chosen_between_and_an_unknown_rate_is_not_lowered(): void
    {
        $this->treatyOnDividends();

        // No approved rule says what this place takes, so what a treaty allows is said and not worked out.
        $this->inventedTreatyBetween($this->nowhere, $this->there);
        $unknown = $this->paying(['jurisdiction_ids' => [$this->nowhere->id]]);
        self::assertNull($unknown['tax']['liability']['value']);
        self::assertSame([], $unknown['optimization']['options']);
        self::assertStringContainsString("\u{2066}6%\u{2069}. The rate here is not known", collect($unknown['legal_impact'])->firstWhere('kind', 'treaty')['note']);

        $this->inventedTreaty([['payment_kind' => 'dividend', 'rate_percent' => '1']], '2021-01-01', '2021');
        $both = $this->paying([]);
        self::assertSame([], $both['optimization']['options']);
        self::assertSame('100000.00', $both['tax']['liability']['value']);
        self::assertStringContainsString('More than one version of a treaty', collect($both['legal_impact'])->firstWhere('kind', 'treaty')['note']);
    }

    #[Test]
    public function a_scenario_stops_when_its_treaty_is_replaced_and_an_earlier_run_still_comes_out_the_same(): void
    {
        $text = $this->treatyOnDividends();
        $id = $this->saved($this->planner, LegalScenarioType::DIVIDENDS, $this->question());
        $run = $this->outcomeOf($this->planner, $id)->assertOk()->json('meta.run.id');
        self::assertSame([(int) $text->id], WhatIfScenario::query()->findOrFail($id)->pinned_treaty_versions);

        // Replaced from a later day, it still governs the day this scenario asks about.
        $text->forceFill(['state' => CrossBorderVocabulary::TREATY_SUPERSEDED, 'effective_to' => '2026-06-15'])->save();
        $this->outcomeOf($this->planner, $id)->assertOk();

        $text->forceFill(['effective_to' => '2026-06-14'])->save();
        $stopped = $this->outcomeOf($this->planner, $id)->assertStatus(422)->json('problems.0');
        self::assertSame('a_pinned_treaty_version_no_longer_governs', $stopped['code']);
        self::assertStringContainsString('Synthetic treaty', $stopped['en']);
        self::assertStringContainsString('اتفاقية اصطناعية', $stopped['ar']);

        $again = $this->actingAs($this->planner)->getJson("/api/v1/legal/simulations/{$id}/runs/{$run}")->assertOk();
        self::assertTrue($again->json('meta.reproduced_exactly'));
        self::assertSame(['5', '8'], array_column($again->json('data.optimization.options'), 'reduced_rate_percent'));

        // Asked again, it is a new question under what is on record now.
        $asked = $this->actingAs($this->planner)->postJson('/api/v1/legal/simulations', [
            'name' => WhatIfScenario::query()->findOrFail($id)->name, 'scenario_type' => LegalScenarioType::DIVIDENDS, 'legal_definition' => $this->question(),
        ])->assertCreated()->json('data.id');
        self::assertSame([], $this->outcomeOf($this->planner, $asked)->assertOk()->json('data.optimization.options'));
    }

    /** @param  array<string, mixed>  $more */
    private function question(array $more = []): array
    {
        return array_filter([
            'as_of' => '2026-06-15', 'jurisdiction_ids' => [$this->here->id], 'distribution_amount' => '1000000.01', 'currency' => 'AED',
            'recipient_country' => 'OM', 'recipient_is_a_business' => true, ...$more,
        ], static fn (mixed $value): bool => $value !== null);
    }

    /**
     * @param  array<string, mixed>  $more
     * @return array<string, mixed>
     */
    private function paying(array $more, ?User $reader = null): array
    {
        return $this->answered($reader ?? $this->planner, LegalScenarioType::DIVIDENDS, $this->question($more));
    }

    private function treatyOnDividends(string $from = '2020-01-01'): TaxTreatyVersion
    {
        return $this->inventedTreaty([
            ['payment_kind' => 'dividend', 'article' => '10', 'rate_percent' => '12'],
            ['payment_kind' => 'dividend', 'article' => '10', 'rate_percent' => '8'],
            ['payment_kind' => 'dividend', 'article' => '10', 'rate_percent' => '5', 'minimum_shareholding_percent' => '25', 'requires_beneficial_owner' => true],
            ['payment_kind' => 'royalty', 'article' => '12', 'rate_percent' => '1'],
        ], $from);
    }

    /** One rate of six per cent between two other countries. */
    private function inventedTreatyBetween(Jurisdiction $one, Jurisdiction $other): void
    {
        $text = TaxTreatyVersion::query()->firstOrFail();
        $treaty = $text->treaty->replicate()->fill(['code' => 'SYN-TREATY-2']);
        $treaty->save();
        $treaty->countries()->sync([$one->id, $other->id]);

        $version = $text->replicate()->fill(['tax_treaty_id' => $treaty->id, 'state' => CrossBorderVocabulary::TREATY_DRAFT]);
        $version->save();
        $version->rates()->create(['payment_kind' => 'dividend', 'article' => '10', 'rate_percent' => '6']);
        $version->forceFill(['state' => CrossBorderVocabulary::TREATY_ACTIVE])->save();
    }
}
