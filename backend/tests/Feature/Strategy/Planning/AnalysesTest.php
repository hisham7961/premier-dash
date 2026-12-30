<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Planning;

use App\Domain\Access\Permissions as P;
use App\Domain\Strategy\Confidence;
use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Evidence\EvidenceDraft;
use App\Domain\Strategy\Evidence\EvidenceKind;
use App\Domain\Strategy\Ports\LegalStanding;
use App\Domain\Strategy\Profile\Section;
use App\Domain\Strategy\Profile\Statement;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Standing;
use App\Models\StrategyParty;
use App\Models\StrategyPartyRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\PlansWorld;
use Tests\TestCase;

/** Every point of an analysis has something behind it, and what is not known stays open. */
final class AnalysesTest extends TestCase
{
    use PlansWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openThePlans([P::LEGAL_VIEW, P::FINANCE_VIEW_SIMULATIONS, P::FINANCE_VIEW_PROFIT]);
        $this->weAre();
    }

    #[Test]
    public function an_empty_place_says_what_is_missing_and_a_point_of_a_person_carries_their_name_and_day(): void
    {
        $id = $this->analysis('swot');
        $places = $this->say('GET', "analyses/{$id}")->assertOk()->json('data.drawn.places');
        $this->assertSame([['strength', 0], ['weakness', 0], ['opportunity', 0], ['threat', 0]], array_map(static fn (array $one): array => [$one['key'], $one['count']], $places));
        $this->assertNotNull($places[0]['missing']['text_ar']);

        $told = $this->point($id, ['place' => 'strength', 'text' => 'Customers come back', 'weight' => 'high', 'on' => '2026-07-01'])->assertCreated()
            ->assertJsonPath('data.items.0.standing', Standing::OWNER_STATED)->assertJsonPath('data.items.0.on', '2026-07-01')->assertJsonPath('data.drawn.places.0.missing', null);
        $this->say('GET', "analyses/{$id}/items/".$told->json('data.items.0.id').'/evidence')->assertOk()->assertJsonPath('data.rows.0.quote', 'Customers come back')->assertJsonPath('data.rows.0.source.text', $this->insider->name);
        $this->point($id, ['place' => 'legal'])->assertStatus(422)->assertJsonPath('problems.0', 'no_such_place');
    }

    #[Test]
    public function a_point_is_replaced_and_never_changed_and_what_was_left_out_keeps_its_reason(): void
    {
        $id = $this->analysis('pestle');
        $first = $this->point($id, ['place' => 'economic', 'text' => 'Prices rise'])->json('data.items.0.id');
        $this->point($id, ['place' => 'economic', 'text' => 'Prices rise more slowly', 'instead_of' => $first])->assertCreated()->assertJsonPath('data.items.0.text', 'Prices rise more slowly')->assertJsonCount(1, 'data.items');
        $second = $this->say('GET', "analyses/{$id}")->json('data.items.0.id');
        $this->say('POST', "analyses/{$id}/items/{$second}/decision", ['decision' => 'leave_out'])->assertStatus(422);
        $this->say('POST', "analyses/{$id}/items/{$second}/decision", ['decision' => 'leave_out', 'because' => 'Out of date'])->assertOk()->assertJsonCount(0, 'data.items');
        $this->say('GET', "analyses/{$id}/history")->assertJsonPath('data.0.decided_because', 'Out of date')->assertJsonPath('data.1.replaced_by', $second);
    }

    #[Test]
    public function law_and_tax_are_read_from_the_compliance_center_and_kept_nowhere_here(): void
    {
        $this->theLawSays(LegalStanding::PARTLY_KNOWN);
        $id = $this->analysis('pestle');
        $this->point($id, ['place' => 'legal', 'text' => 'There is a rule'])->assertStatus(422)->assertJsonPath('problems.0', 'law_is_not_written_here');
        $this->say('GET', "analyses/{$id}")->assertJsonPath('data.drawn.law_place', 'legal')->assertJsonPath('data.drawn.law.0.country', 'BH')->assertJsonPath('data.drawn.law.0.standing.state', 'partly_known')->assertJsonPath('data.drawn.places.4.missing', null);
        $this->assertDatabaseMissing('strategy_analysis_items', ['place' => 'legal']);

        $told = $this->say('GET', "analyses/{$id}", by: $this->decider)->assertOk()->assertJsonPath('data.drawn.law.0.standing.state', 'not_permitted');
        $this->assertStringNotContainsString('Invented condition', (string) $told->getContent());
    }

    #[Test]
    public function the_books_suggest_a_weakness_with_the_figures_behind_it_and_a_person_keeps_it_or_not(): void
    {
        $this->weSold('2024-07-01', '2025-06-30', '1000');
        $this->weSold('2025-07-01', '2026-06-30', '800');
        $id = $this->analysis('swot');
        $told = $this->say('POST', "analyses/{$id}/look")->assertOk();
        $found = array_values(array_filter($told->json('data.analysis.suggestions'), static fn (array $one): bool => str_contains($one['said']['text'], '20.0%')));
        // 9600 after 12000 is a fifth less.
        $this->assertSame(['weakness', 'engine', 'suggested'], [$found[0]['place']['value'], $found[0]['found_by'], $found[0]['state']['value']]);
        $this->assertNotSame([], $told->json('data.not_known'));
        $evidence = $this->say('GET', "analyses/{$id}/items/{$found[0]['id']}/evidence")->assertOk()->json('data.rows');
        $this->assertEqualsCanonicalizing(['9600.000', '12000.000'], array_column($evidence, 'value'));

        $this->say('POST', "analyses/{$id}/items/{$found[0]['id']}/decision", ['decision' => 'keep'])->assertOk()->assertJsonPath('data.items.0.id', $found[0]['id']);
        $this->say('POST', "analyses/{$id}/look")->assertOk()->assertJsonPath('data.suggested', 0);
        // Whoever may not see the figures is told that something is there and not what.
        $without = $this->userWith([P::STRATEGY_VIEW], [$this->books['ours']->id]);
        $this->say('GET', "analyses/{$id}", by: $without)->assertOk()->assertJsonCount(0, 'data.items')->assertJsonPath('data.withheld', $told->json('data.suggested'));
    }

    #[Test]
    public function the_matrix_is_refused_without_growth_and_share_and_says_what_can_be_told_instead(): void
    {
        $this->weSold('2025-07-01', '2026-06-30', '1000');
        $id = $this->analysis('bcg');
        $told = $this->say('GET', "analyses/{$id}")->assertOk()->assertJsonPath('data.drawn.drawn', [])->assertJsonCount(3, 'data.drawn.missing')->assertJsonPath('data.drawn.instead.by', 'category');
        $this->assertNotNull($told->json('data.drawn.refusal.text_ar'));

        $numbers = ['basis' => 'published', 'definition' => 'Hair care sold in shops in one country', 'year' => 2025, 'growth' => '12', 'our_share' => '10', 'largest_rival_share' => '20'];
        $this->point($id, ['place' => 'offer', 'text' => 'Rose cream', 'says' => $numbers])->assertStatus(422)->assertJsonPath('problems.0', 'needs_a_published_source');
        $this->point($id, ['place' => 'offer', 'text' => 'Rose cream', 'says' => array_diff_key($numbers, ['growth' => 1])])->assertStatus(422)->assertJsonPath('problems.0', 'numbers_are_missing');
        $this->point($id, ['place' => 'offer', 'text' => 'Rose cream', 'says' => [...$numbers, 'our_share' => '90']])->assertStatus(422)->assertJsonPath('problems.0', 'more_than_the_whole');
        $this->point($id, ['place' => 'offer', 'text' => 'Rose cream', 'says' => [...$numbers, 'basis' => 'proxy']])->assertStatus(422)->assertJsonPath('problems.0', 'say_what_it_stands_for');

        $paper = $this->unattended($this->ours, fn (): int => (int) app(EvidenceDesk::class)->keep($this->ours, new EvidenceDraft(EvidenceKind::DOCUMENT, ['attachment_id' => 1], Standing::OBSERVED_PUBLIC, Said::of('strategy_plans.in_words', ['words' => 'Invented study'])))->id);
        $this->point($id, ['place' => 'offer', 'text' => 'Rose cream', 'says' => $numbers, 'evidence_ids' => [$paper]])->assertCreated()
            ->assertJsonPath('data.drawn.drawn.0.field.value', 'question_mark')->assertJsonPath('data.drawn.drawn.0.relative_share', '0.50')->assertJsonPath('data.drawn.drawn.0.is_a_proxy', false)->assertJsonPath('data.drawn.refusal', null);
        $this->point($id, ['place' => 'offer', 'text' => 'Soap', 'says' => [...$numbers, 'basis' => 'proxy', 'stands_for' => 'Reviews counted in shops', 'growth' => '3', 'our_share' => '30', 'year' => 2024]])->assertCreated()
            ->assertJsonPath('data.drawn.drawn.1.field.value', 'cash_cow')->assertJsonCount(3, 'data.drawn.notes');
    }

    #[Test]
    public function without_a_share_our_own_sales_are_told_by_category_with_their_growth(): void
    {
        $books = $this->mirror('ours');
        [$care, $soap] = [$books->product('Rose cream'), $books->product('Olive soap')];
        foreach ([$care => [71, 'Care'], $soap => [72, 'Soap']] as $product => [$category, $name]) {
            DB::table('product_categories')->insert(['odoo_connection_id' => $books->company->odoo_connection_id, 'odoo_id' => $category, 'name' => $name, 'complete_name' => $name, 'synced_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
            DB::table('products')->where('odoo_id', $product)->update(['category_odoo_id' => $category]);
        }
        $books->order('SO/1', '2025-02-10', [['product' => $care, 'subtotal' => '400.000']]);
        $books->order('SO/2', '2026-02-10', [['product' => $care, 'subtotal' => '300.000'], ['product' => $soap, 'subtotal' => '100.000']]);
        DB::statement('update sales_order_items set product_id = products.id from products where products.odoo_id = sales_order_items.product_odoo_id');

        $id = $this->analysis('bcg');
        $seller = $this->userWith([P::STRATEGY_VIEW, P::SALES_VIEW, P::FINANCE_VIEW_PROFIT, ...self::SEES], [$this->books['ours']->id]);
        $rows = $this->say('GET', "analyses/{$id}", by: $seller)->assertOk()->assertJsonPath('data.drawn.instead.why_none', null)->json('data.drawn.instead.rows');
        // 300 after 400 is a quarter less and three quarters of 400. What was not sold the year before has no growth, and that is not nought.
        $this->assertSame([[['category' => 'Care'], '300.000', '-25.0', '75.0'], [['category' => 'Soap'], '100.000', null, '25.0']], array_map(static fn (array $one): array => [$one['labels'], $one['sales']['value'], $one['growth'], $one['share_of_our_sales']], $rows));
    }

    #[Test]
    public function rivals_somebody_confirmed_are_what_is_known_of_rivalry(): void
    {
        $id = $this->analysis('forces');
        $this->say('POST', "analyses/{$id}/look")->assertOk()->assertJsonPath('data.suggested', 0);
        $this->unattended($this->ours, function (): void {
            $why = Said::of('strategy_plans.in_words', ['words' => 'Invented']);
            $party = StrategyParty::query()->create(['legal_entity_id' => $this->ours->id, 'name' => 'Pier Cosmetics', 'state' => StrategyParty::CONFIRMED, 'found_by' => 'person', 'confidence' => Confidence::of(Confidence::LOW, $why)->toKept(), 'decided_by' => $this->owner->id, 'decided_at' => now()]);
            StrategyPartyRole::query()->create(['legal_entity_id' => $this->ours->id, 'strategy_party_id' => $party->id, 'role' => 'competitor', 'why' => [$why->toKept()]]);
        });
        $this->say('POST', "analyses/{$id}/look")->assertOk()->assertJsonPath('data.suggested', 1)->assertJsonPath('data.analysis.suggestions.0.place.value', 'rivalry')->assertJsonPath('data.analysis.suggestions.0.standing', Standing::INFERRED);
    }

    #[Test]
    public function a_map_is_drawn_between_two_named_things_and_says_who_is_not_on_it(): void
    {
        $id = $this->analysis('positioning', ['axes' => [['name' => 'Price', 'low' => 'Cheap', 'high' => 'Dear'], ['name' => 'Range']]]);
        $this->point($id, ['place' => 'us', 'text' => 'Our shop', 'says' => ['x' => '40', 'y' => '70']])->assertCreated()->assertJsonPath('data.drawn.drawn.0.is_us', true)->assertJsonCount(1, 'data.drawn.missing');
        $this->point($id, ['place' => 'party', 'text' => 'Pier Cosmetics', 'says' => ['x' => '80']])->assertCreated()->assertJsonPath('data.drawn.not_drawn.0.name', 'Pier Cosmetics')->assertJsonPath('data.drawn.missing', []);
    }

    #[Test]
    public function cases_stand_side_by_side_on_the_year_that_was_measured(): void
    {
        $this->weSold('2025-07-01', '2026-06-30', '1000');
        $id = $this->analysis('scenarios');
        $this->point($id, ['place' => 'case', 'text' => 'Dearer', 'says' => ['levers' => [['lever' => 'selling_price', 'percent' => '10']]]])->assertStatus(422)->assertJsonPath('problems.0', 'price_needs_a_volume');
        $this->point($id, ['place' => 'case', 'text' => 'Dearer and fewer', 'says' => ['levers' => [['lever' => 'selling_price', 'percent' => '10'], ['lever' => 'sales_volume', 'percent' => '-5']]]])->assertCreated();
        $told = $this->point($id, ['place' => 'case', 'text' => 'More', 'says' => ['levers' => [['lever' => 'sales_volume', 'percent' => '5']]]])->assertCreated();
        $this->assertSame([null, ['Dearer and fewer', 'More']], [$told->json('data.drawn.why_none'), array_column($told->json('data.drawn.cases'), 'name')]);
        $this->assertNotNull($told->json('data.drawn.cases.0.sensitivity'));

        $this->say('GET', "analyses/{$id}", by: $this->decider)->assertOk()->assertJsonPath('data.drawn.cases', []);
    }

    #[Test]
    public function uses_of_money_are_worked_out_side_by_side_and_nothing_is_paid(): void
    {
        $plan = $this->inForce();
        $id = $this->analysis('capital');
        $this->point($id, ['place' => 'option', 'text' => 'A second shop', 'says' => ['use' => 'expansion', 'amount' => '5000', 'currency' => 'KWD', 'basis' => 'quoted']])->assertStatus(422)->assertJsonPath('problems.0', 'needs_a_source');
        $this->point($id, ['place' => 'option', 'text' => 'A second shop', 'says' => ['use' => 'expansion', 'amount' => '5000', 'currency' => 'KWD', 'basis' => 'assumed']])->assertCreated()
            ->assertJsonPath('data.drawn.options.0.amount', '5000')->assertJsonPath('data.drawn.options.0.approved_with', null)->assertJsonPath('data.drawn.options.0.figures', null);
        $this->point($id, ['place' => 'option', 'text' => 'The campaign', 'says' => ['use' => 'marketing', 'amount' => '500', 'currency' => 'KWD', 'basis' => 'assumed', 'plan_id' => $plan, 'initiative_key' => 'campaign']])->assertCreated()
            ->assertJsonPath('data.drawn.options.1.approved_with.plan_id', $plan)->assertJsonPath('data.drawn.options.1.approved_with.version', 1);
    }

    #[Test]
    public function a_ceiling_in_another_currency_is_neither_kept_nor_passed_and_one_that_is_passed_is_said(): void
    {
        $ceiling = static fn (string $amount, string $currency): Statement => new Statement('limit:budget-'.$currency, ['kind' => 'budget', 'amount' => $amount, 'currency' => $currency], Standing::OWNER_STATED);
        $option = ['place' => 'option', 'text' => 'A second shop', 'says' => ['use' => 'expansion', 'amount' => '5000', 'currency' => 'KWD', 'basis' => 'assumed']];

        foreach ([[[$ceiling('9000', 'KWD')], false], [[$ceiling('9000', 'KWD'), $ceiling('10', 'USD')], null], [[$ceiling('4000', 'KWD'), $ceiling('10', 'USD')], true]] as [$limits, $isMore]) {
            $this->weAre(more: [Section::LIMITS => $limits]);
            $this->point($this->analysis('capital'), $option)->assertCreated()->assertJsonPath('data.drawn.options.0.is_more_than_a_limit', $isMore);
        }
    }

    /** @param  array<string, mixed>  $frame */
    private function analysis(string $kind, array $frame = []): int
    {
        return (int) $this->say('POST', 'analyses', ['kind' => $kind, 'name' => 'Invented analysis', ...($frame === [] ? [] : ['frame' => $frame])])->assertCreated()->json('data.id');
    }

    /** @param  array<string, mixed>  $with */
    private function point(int $analysis, array $with): TestResponse
    {
        return $this->say('POST', "analyses/{$analysis}/items", ['text' => 'Invented point', 'language' => 'en', ...$with]);
    }
}
