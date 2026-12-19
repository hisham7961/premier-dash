<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\WhatIf\Lever;
use App\Domain\Intelligence\WhatIf\ScenarioDefinition;
use App\Domain\Intelligence\WhatIf\ScenarioLibrary;
use App\Models\ReportExport;
use App\Models\User;
use App\Models\WhatIfScenario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsAProfitAndLoss;
use Tests\TestCase;

/**
 * V3 §36's *"saving, comparing, editing, and exporting"*.
 *
 * The fixture is {@see BuildsAProfitAndLoss}: May 2026 traded, June did not.
 *
 * The claim these tests exist to defend is the one the table's docblock makes — **a saved scenario
 * holds a question and never an answer**. Everything else follows from it: why sharing one is safe,
 * why a shared scenario shows one reader a profit and another a refusal, and why a scenario saved
 * before a rule tightened is reported rather than quietly run under the old rule.
 */
final class WhatIfScenarioTest extends TestCase
{
    use BuildsAProfitAndLoss;
    use RefreshDatabase;

    private const MAY = ['range' => 'custom', 'start' => '2026-05-01', 'end' => '2026-05-31'];

    private const JUNE = ['range' => 'custom', 'start' => '2026-06-01', 'end' => '2026-06-30'];

    private User $author;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedProfitAndLoss();

        $this->author = $this->userWithEverything([$this->companyId]);
        $this->actingAs($this->author);
    }

    // --------------------------------------------------------------------------------- saving

    #[Test]
    public function a_saved_scenario_holds_a_question_and_no_part_of_an_answer(): void
    {
        // The claim the whole design rests on. If a figure ever reaches this row, a financial
        // amount is sitting in a table with no permission attached to it.
        $this->save(['name' => 'Price up a tenth'])->assertCreated();

        $stored = WhatIfScenario::query()->sole();
        $definition = (array) $stored->definition;

        self::assertEqualsCanonicalizing(['version', 'assumptions', 'range', 'currency'], array_keys($definition));
        self::assertSame(
            [['lever' => Lever::SELLING_PRICE, 'change_percent' => '10'], ['lever' => Lever::SALES_VOLUME, 'change_percent' => '0']],
            $definition['assumptions'],
        );
        // assertEquals, not assertSame: jsonb does not keep the order the keys were written in.
        self::assertEquals(['start' => '2026-05-01', 'end' => '2026-05-31'], $definition['range']);

        // No company list, no permission, and nothing resembling money.
        $json = json_encode($definition, JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString('100000', $json);
        self::assertStringNotContainsString('compan', $json);
        self::assertStringNotContainsString('permission', $json);
    }

    #[Test]
    public function saving_again_under_a_name_already_used_overwrites_it(): void
    {
        // The alternative is a library of "margin test", "margin test 2" and "margin test final"
        // that nobody can tell apart a month later.
        $this->save(['name' => 'Margin test'])->assertCreated();
        $this->save(['name' => 'Margin test', 'assumptions' => [
            ['lever' => Lever::PURCHASE_COST, 'change_percent' => 20],
        ]])->assertCreated();

        self::assertSame(1, WhatIfScenario::query()->count());
        self::assertSame(
            [Lever::PURCHASE_COST],
            array_column((array) WhatIfScenario::query()->sole()->definition['assumptions'], 'lever'),
        );
    }

    #[Test]
    public function a_scenario_cannot_be_saved_in_a_shape_that_will_not_run(): void
    {
        // §36's volume rule is enforced on the way in, so a library cannot fill with questions that
        // refuse to answer. Each one of those would look exactly like a question somebody could ask.
        $this->save(['assumptions' => [['lever' => Lever::SELLING_PRICE, 'change_percent' => 10]]])
            ->assertStatus(422);

        $this->save(['assumptions' => [['lever' => Lever::EXCHANGE_RATE, 'change_percent' => 10]]])
            ->assertStatus(422);

        self::assertSame(0, WhatIfScenario::query()->count());
    }

    #[Test]
    public function a_preset_period_is_stored_as_the_preset_and_resolved_afresh(): void
    {
        // A scenario saved about "last month" follows the calendar; one saved about explicit dates
        // does not. Both are legitimate and the difference has to be visible in what is stored.
        $this->postJson($this->url(), [
            'name' => 'Last month, prices up',
            'range' => 'last_month',
            'assumptions' => [
                ['lever' => Lever::SELLING_PRICE, 'change_percent' => 10],
                ['lever' => Lever::SALES_VOLUME, 'change_percent' => 0],
            ],
        ])->assertCreated();

        self::assertEquals(['preset' => 'last_month'], (array) WhatIfScenario::query()->sole()->definition['range']);

        $expected = DateRange::preset('last_month');
        $meta = $this->getJson($this->url().'/'.WhatIfScenario::query()->sole()->id.'/run')->json('meta.range');

        self::assertSame($expected->start->toDateString(), $meta['start']);
        self::assertSame($expected->end->toDateString(), $meta['end']);
    }

    // --------------------------------------------------------------------------------- running

    #[Test]
    public function running_a_saved_scenario_answers_exactly_as_the_same_question_asked_directly(): void
    {
        $id = $this->save()->json('data.id');

        $saved = $this->getJson($this->url().'/'.$id.'/run')->assertOk()->json('data');
        $direct = $this->postJson(
            '/api/v1/analytics/what-if?range=custom&start=2026-05-01&end=2026-05-31',
            ['assumptions' => [
                ['lever' => Lever::SELLING_PRICE, 'change_percent' => 10],
                ['lever' => Lever::SALES_VOLUME, 'change_percent' => 0],
            ]],
        )->assertOk()->json('data');

        self::assertSame($direct['baseline'], $saved['baseline']);
        self::assertSame($direct['scenario'], $saved['scenario']);
        self::assertSame($direct['impact'], $saved['impact']);
        self::assertSame($direct['break_even'], $saved['break_even']);
        self::assertSame($direct['sensitivity'], $saved['sensitivity']);

        // 100,000 × 1.10 with cost untouched: gross 50,000, net 25,000.
        self::assertSame('110000.000', $saved['scenario']['revenue']['value']);
        self::assertSame('25000.000', $saved['scenario']['net_profit']['value']);
    }

    #[Test]
    public function the_run_uses_the_period_the_scenario_was_saved_about_and_not_the_one_asked_for(): void
    {
        // Replaying a supposition under whatever period somebody happens to be looking at now would
        // answer a question nobody saved.
        $id = $this->save()->json('data.id');

        $meta = $this->getJson($this->url().'/'.$id.'/run?range=custom&start=2026-01-01&end=2026-01-31')
            ->assertOk()
            ->json('meta');

        self::assertSame('2026-05-01', $meta['range']['start']);
        self::assertSame('2026-05-31', $meta['range']['end']);
    }

    #[Test]
    public function running_one_records_that_it_was_run(): void
    {
        $id = $this->save()->json('data.id');
        self::assertNull(WhatIfScenario::query()->findOrFail($id)->last_run_at);

        $this->getJson($this->url().'/'.$id.'/run')->assertOk();

        self::assertNotNull(WhatIfScenario::query()->findOrFail($id)->last_run_at);
    }

    #[Test]
    public function a_scenario_saved_in_a_shape_this_platform_no_longer_runs_is_refused_with_the_reason(): void
    {
        // The vocabulary can move between a save and a replay. A figure returned under a scenario's
        // name with one of its assumptions quietly dropped is the worst failure available here: it
        // looks exactly like an answer to the question that was asked.
        $id = $this->row([
            'assumptions' => [['lever' => Lever::SUBSCRIPTION_CHURN, 'change_percent' => '-5']],
            'range' => ['start' => '2026-05-01', 'end' => '2026-05-31'],
        ]);

        $response = $this->getJson($this->url().'/'.$id.'/run');

        $response->assertStatus(422);
        self::assertStringContainsString('subscription', implode(' ', $response->json('errors.definition')));

        // The stored assumptions come back unchanged, so the scenario can be edited rather than
        // guessed at.
        self::assertSame(
            [Lever::SUBSCRIPTION_CHURN],
            array_column($response->json('data.scenario.definition.stored_assumptions'), 'lever'),
        );
    }

    #[Test]
    public function the_rule_about_volume_is_applied_again_on_the_way_out(): void
    {
        // A scenario saved before the rule existed is not run under the old rule.
        $id = $this->row([
            'assumptions' => [['lever' => Lever::SELLING_PRICE, 'change_percent' => '10']],
            'range' => ['start' => '2026-05-01', 'end' => '2026-05-31'],
        ]);

        $response = $this->getJson($this->url().'/'.$id.'/run');

        $response->assertStatus(422);
        self::assertStringContainsString('volume', implode(' ', $response->json('errors.definition')));
    }

    #[Test]
    public function a_stored_definition_that_cannot_be_read_is_reported_rather_than_run(): void
    {
        foreach ([
            'there_are_no_assumptions' => ['assumptions' => []],
            'a_change_is_not_a_number' => ['assumptions' => [['lever' => Lever::SALES_VOLUME, 'change_percent' => 'ten']]],
            'a_change_is_wider_than_the_limit' => ['assumptions' => [['lever' => Lever::SALES_VOLUME, 'change_percent' => '9000']]],
            'a_lever_is_no_longer_declared' => ['assumptions' => [['lever' => 'moon_phase', 'change_percent' => '3']]],
            'a_lever_is_supposed_twice' => ['assumptions' => [
                ['lever' => Lever::SALES_VOLUME, 'change_percent' => '5'],
                ['lever' => Lever::SALES_VOLUME, 'change_percent' => '6'],
            ]],
            'the_reporting_currency_is_gone' => [
                'assumptions' => [['lever' => Lever::SALES_VOLUME, 'change_percent' => '5']],
                'currency' => 'JPY',
            ],
        ] as $code => $definition) {
            $read = ScenarioDefinition::fromRow($definition);

            self::assertFalse($read->isRunnable(), $code.' should not be runnable');
            self::assertContains($code, array_column($read->problems, 'code'), 'expected '.$code);
        }
    }

    // --------------------------------------------------------------------------------- sharing

    #[Test]
    public function another_readers_scenario_is_invisible_until_they_share_it(): void
    {
        $id = $this->save(['name' => 'Private thinking'])->json('data.id');

        $other = $this->userWithEverything([$this->companyId]);

        self::assertSame([], $this->actingAs($other)->getJson($this->url())->assertOk()->json('data'));

        // Not found rather than forbidden, on every route that takes the id: confirming that a
        // scenario exists is itself a disclosure about somebody else's thinking.
        $this->actingAs($other)->getJson($this->url().'/'.$id.'/run')->assertStatus(404);
        $this->actingAs($other)->patchJson($this->url().'/'.$id, ['name' => 'Mine now'])->assertStatus(404);
        $this->actingAs($other)->deleteJson($this->url().'/'.$id)->assertStatus(404);

        $this->actingAs($this->author)
            ->patchJson($this->url().'/'.$id, ['shared' => true])
            ->assertOk()
            ->assertJsonPath('data.shared', true);

        self::assertSame(
            ['Private thinking'],
            array_column($this->actingAs($other)->getJson($this->url())->json('data'), 'name'),
        );
    }

    #[Test]
    public function a_shared_scenario_shares_the_question_and_never_the_money(): void
    {
        // The isolation claim, tested where it would actually fail. The author may see profit. The
        // reader they shared with may not, and running the same saved scenario resolves against the
        // reader rather than against whoever saved it.
        $id = $this->save(['shared' => true])->json('data.id');

        $self = $this->getJson($this->url().'/'.$id.'/run')->assertOk()->json('data.scenario');
        self::assertSame('25000.000', $self['net_profit']['value']);

        $narrower = $this->userWith([
            Permissions::DASHBOARD_VIEW,
            Permissions::FINANCE_VIEW,
            Permissions::FINANCE_VIEW_SIMULATIONS,
        ], [$this->companyId]);

        $theirs = $this->actingAs($narrower)->getJson($this->url().'/'.$id.'/run')->assertOk()->json('data.scenario');

        self::assertSame('110000.000', $theirs['revenue']['value']);
        self::assertSame(Unavailable::NOT_PERMITTED, $theirs['net_profit']['reason']);
        self::assertSame(Unavailable::NOT_PERMITTED, $theirs['gross_profit']['reason']);
    }

    #[Test]
    public function the_library_says_it_holds_no_figures(): void
    {
        $meta = $this->getJson($this->url())->assertOk()->json('meta');

        self::assertStringContainsString('never an answer', $meta['holds_no_figures']);
        self::assertSame(ScenarioLibrary::COMPARISON_LIMIT, $meta['comparison_limit']);
    }

    // --------------------------------------------------------------------------------- editing

    #[Test]
    public function only_the_author_may_change_or_remove_one(): void
    {
        $id = $this->save(['shared' => true])->json('data.id');
        $other = $this->userWithEverything([$this->companyId]);

        // Visible, so it is not hidden behind a 404 — but not theirs to change.
        $this->actingAs($other)->patchJson($this->url().'/'.$id, ['name' => 'Mine now'])->assertStatus(403);
        $this->actingAs($other)->deleteJson($this->url().'/'.$id)->assertStatus(403);

        self::assertSame(1, WhatIfScenario::query()->count());
    }

    #[Test]
    public function a_rename_does_not_blank_what_it_did_not_mention(): void
    {
        $id = $this->save(['name' => 'First name', 'description' => 'Why I asked.'])->json('data.id');

        $this->patchJson($this->url().'/'.$id, ['name' => 'Second name'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Second name')
            ->assertJsonPath('data.description', 'Why I asked.');

        self::assertSame(
            [Lever::SELLING_PRICE, Lever::SALES_VOLUME],
            array_column((array) WhatIfScenario::query()->findOrFail($id)->definition['assumptions'], 'lever'),
        );
    }

    #[Test]
    public function editing_the_assumptions_is_held_to_the_rules_that_saving_is(): void
    {
        $id = $this->save()->json('data.id');

        // Editing is not a way around a rule that saving enforces.
        $this->patchJson($this->url().'/'.$id, [
            'assumptions' => [['lever' => Lever::DISCOUNT, 'change_percent' => 5]],
        ])->assertStatus(422);

        $this->patchJson($this->url().'/'.$id, array_merge(self::MAY, [
            'assumptions' => [
                ['lever' => Lever::DISCOUNT, 'change_percent' => 5],
                ['lever' => Lever::SALES_VOLUME, 'change_percent' => 0],
            ],
        ]))->assertOk();

        // 100,000 × 0.95 = 95,000.
        self::assertSame(
            '95000.000',
            $this->getJson($this->url().'/'.$id.'/run')->json('data.scenario.revenue.value'),
        );
    }

    #[Test]
    public function removing_one_removes_a_question_and_nothing_else(): void
    {
        $id = $this->save()->json('data.id');

        $this->deleteJson($this->url().'/'.$id)->assertOk()->assertJsonPath('data.deleted', true);

        self::assertSame(0, WhatIfScenario::query()->count());
        $this->getJson($this->url().'/'.$id.'/run')->assertStatus(404);
    }

    // ------------------------------------------------------------------------------- comparing

    #[Test]
    public function two_scenarios_about_one_period_share_one_baseline_and_compare(): void
    {
        $first = $this->save(['name' => 'Price up'])->json('data.id');
        $second = $this->save(['name' => 'Cost up', 'assumptions' => [
            ['lever' => Lever::PURCHASE_COST, 'change_percent' => 10],
        ]])->json('data.id');

        $data = $this->getJson($this->url().'/compare?ids[]='.$first.'&ids[]='.$second)
            ->assertOk()
            ->json('data');

        self::assertTrue($data['comparable']);
        self::assertCount(1, $data['baselines'], 'the measured figures do not depend on what was supposed');
        self::assertSame(['Price up', 'Cost up'], array_column($data['scenarios'], 'name'));

        // One baseline, two columns, each naming the baseline it was measured against.
        $key = array_key_first($data['baselines']);
        self::assertSame([$key, $key], array_column($data['scenarios'], 'baseline_key'));
        self::assertSame('100000.000', $data['baselines'][$key]['figures']['revenue']['value']);

        self::assertSame('110000.000', $data['scenarios'][0]['scenario']['revenue']['value']);
        self::assertSame('66000.000', $data['scenarios'][1]['scenario']['cost_of_sales']['value']);
    }

    #[Test]
    public function two_scenarios_about_different_periods_are_not_a_comparison_and_say_so(): void
    {
        // June traded nothing, so this is also the case where one column is a month of business
        // and the other is a month of nothing — the figures line up and mean different things.
        $may = $this->save(['name' => 'May'])->json('data.id');
        $june = $this->save(array_merge(self::JUNE, ['name' => 'June']))->json('data.id');

        $data = $this->getJson($this->url().'/compare?ids[]='.$may.'&ids[]='.$june)
            ->assertOk()
            ->json('data');

        self::assertFalse($data['comparable']);
        self::assertCount(2, $data['baselines']);
        self::assertContains('these_scenarios_are_about_different_periods', array_column($data['warnings'], 'code'));
        self::assertNotSame($data['scenarios'][0]['baseline_key'], $data['scenarios'][1]['baseline_key']);
    }

    #[Test]
    public function scenarios_in_different_currencies_are_never_lined_up_as_if_they_were_one(): void
    {
        $kwd = $this->save(['name' => 'In dinars'])->json('data.id');
        $aed = $this->save(array_merge(self::MAY, ['name' => 'In dirhams', 'currency' => 'AED']))->json('data.id');

        $data = $this->getJson($this->url().'/compare?ids[]='.$kwd.'&ids[]='.$aed)->assertOk()->json('data');

        self::assertFalse($data['comparable']);
        self::assertContains('these_scenarios_report_in_different_currencies', array_column($data['warnings'], 'code'));
        self::assertSame(['KWD', 'AED'], array_column($data['scenarios'], 'currency'));

        // And the figures are really in that currency, not merely labelled with it. This ledger is
        // in dinars and no rate to dirhams is recorded, so the dirham column is withheld by name
        // rather than quietly answered in dinars under a dirham heading.
        self::assertSame('100000.000', $data['scenarios'][0]['scenario']['revenue']['meta']['measured']);
        self::assertSame('KWD', $data['scenarios'][0]['scenario']['revenue']['currency']);
        self::assertSame(Unavailable::MISSING_EXCHANGE_RATE, $data['scenarios'][1]['scenario']['revenue']['reason']);
    }

    #[Test]
    public function a_scenario_that_cannot_be_run_is_a_column_with_its_reason_and_no_figures(): void
    {
        $good = $this->save(['name' => 'Runs'])->json('data.id');
        $bad = $this->row([
            'assumptions' => [['lever' => Lever::TAX, 'change_percent' => '5']],
            'range' => ['start' => '2026-05-01', 'end' => '2026-05-31'],
        ], 'Does not run');

        $data = $this->getJson($this->url().'/compare?ids[]='.$good.'&ids[]='.$bad)->assertOk()->json('data');

        self::assertTrue($data['scenarios'][0]['runnable']);
        self::assertFalse($data['scenarios'][1]['runnable']);
        self::assertArrayNotHasKey('scenario', $data['scenarios'][1]);
        self::assertContains('a_scenario_could_not_be_run', array_column($data['warnings'], 'code'));
    }

    #[Test]
    public function a_scenario_asked_for_and_not_visible_is_reported_rather_than_silently_missing(): void
    {
        $mine = $this->save()->json('data.id');

        $stranger = $this->userWithEverything([$this->companyId]);
        $this->actingAs($stranger);
        $theirs = $this->save(['name' => 'Not shared'])->json('data.id');

        $this->actingAs($this->author);
        $data = $this->getJson($this->url().'/compare?ids[]='.$mine.'&ids[]='.$theirs)->assertOk()->json('data');

        self::assertCount(1, $data['scenarios']);
        $missing = array_values(array_filter(
            $data['warnings'],
            static fn (array $w): bool => $w['code'] === 'a_scenario_asked_for_was_not_found',
        ));
        self::assertSame([$theirs], $missing[0]['scenarios']);
    }

    #[Test]
    public function a_comparison_holds_at_most_five_scenarios(): void
    {
        $ids = [];

        for ($i = 0; $i <= ScenarioLibrary::COMPARISON_LIMIT; $i++) {
            $ids[] = $this->save(['name' => 'Scenario '.$i])->json('data.id');
        }

        $query = implode('&', array_map(static fn (int $id): string => 'ids[]='.$id, $ids));
        $this->getJson($this->url().'/compare?'.$query)->assertStatus(422);

        array_pop($ids);
        $query = implode('&', array_map(static fn (int $id): string => 'ids[]='.$id, $ids));
        $this->getJson($this->url().'/compare?'.$query)->assertOk();
    }

    // ------------------------------------------------------------------------------- exporting

    #[Test]
    public function the_comparison_leaves_the_building_with_both_columns_and_its_warnings(): void
    {
        Storage::fake('local');

        $may = $this->save(['name' => 'May, price up'])->json('data.id');
        $june = $this->save(array_merge(self::JUNE, ['name' => 'June, cost up', 'assumptions' => [
            ['lever' => Lever::PURCHASE_COST, 'change_percent' => 10],
        ]]))->json('data.id');

        $this->postJson($this->url().'/export', ['format' => 'csv', 'ids' => [$may, $june]])
            ->assertCreated()
            ->assertJsonPath('meta.scenarios', 2)
            ->assertJsonPath('meta.comparable', false);

        $export = ReportExport::query()->latest('id')->firstOrFail();
        self::assertSame('completed', $export->status, (string) $export->error);

        $file = (string) Storage::disk('local')->get((string) $export->file_path);

        // Measured and simulated, both, because a file carrying only the supposition is a number
        // with no argument behind it.
        foreach (['Revenue, measured', 'Revenue, simulated', 'Net profit, measured', 'Net profit, simulated'] as $header) {
            self::assertStringContainsString($header, $file, '§36 asks for '.$header.' in the export.');
        }

        self::assertStringContainsString('May, price up', $file);

        // Both figures, not just the supposition: 100,000 measured and 110,000 simulated.
        [$headers, $may] = $this->table($file);
        $row = array_combine($headers, $may);
        self::assertSame('100000.000', $row['Revenue, measured']);
        self::assertSame('110000.000', $row['Revenue, simulated']);
        self::assertSame('10000.000', $row['Revenue change']);

        // A file travels much further from its label than a screen does, so the label travels in it.
        self::assertStringContainsString('supposed, not recorded', $file);
        self::assertStringContainsString('do not subtract one from another', $file);
    }

    #[Test]
    public function the_export_needs_the_permission_to_take_a_file_out_of_the_building(): void
    {
        $id = $this->save()->json('data.id');

        $reader = $this->userWith([
            Permissions::DASHBOARD_VIEW,
            Permissions::FINANCE_VIEW,
            Permissions::FINANCE_VIEW_SIMULATIONS,
            Permissions::FINANCE_VIEW_PROFIT,
            Permissions::FINANCE_VIEW_EXPENSES,
        ], [$this->companyId]);

        $this->actingAs($reader)
            ->postJson($this->url().'/export', ['format' => 'csv', 'ids' => [$id]])
            ->assertStatus(403);
    }

    #[Test]
    public function a_withheld_figure_leaves_its_cells_empty_and_its_reason_in_the_file(): void
    {
        // Dropping the refusals would turn "the profit could not be read" into a file that looks
        // complete, which is the one failure mode a financial comparison cannot have.
        Storage::fake('local');

        $id = $this->save(['shared' => true])->json('data.id');

        $narrower = $this->userWith([
            Permissions::DASHBOARD_VIEW,
            Permissions::FINANCE_VIEW,
            Permissions::FINANCE_VIEW_SIMULATIONS,
            Permissions::REPORTS_EXPORT,
        ], [$this->companyId]);

        $this->actingAs($narrower)
            ->postJson($this->url().'/export', ['format' => 'csv', 'ids' => [$id]])
            ->assertCreated();

        $file = (string) Storage::disk('local')->get(
            (string) ReportExport::query()->latest('id')->firstOrFail()->file_path,
        );

        [$headers, $only] = $this->table($file);
        $row = array_combine($headers, $only);

        self::assertSame('110000.000', $row['Revenue, simulated']);

        // Empty, not nought. A nought in a profit column is a figure, and this reader was simply
        // not permitted to see one.
        foreach (['Gross profit, measured', 'Gross profit, simulated', 'Net profit, simulated', 'Break-even revenue, simulated'] as $column) {
            self::assertSame('', (string) $row[$column], $column.' should be empty, not nought');
        }

        self::assertStringContainsString(Unavailable::NOT_PERMITTED, $row['What could not be read']);
    }

    /**
     * The header row and the first data row of a CSV export.
     *
     * @return array{0: list<string>, 1: list<string>}
     */
    private function table(string $file): array
    {
        $rows = [];

        foreach (explode("\n", $file) as $line) {
            $line = trim(str_replace("\xEF\xBB\xBF", '', $line));

            if ($line === '') {
                continue;
            }

            // Parse first, then skip the notes: a note is a quoted field, so its line starts with
            // a quotation mark rather than with the hash.
            $fields = str_getcsv($line, ',', '"', '');

            if (($fields[0] ?? null) === null || str_starts_with((string) $fields[0], '#')) {
                continue;
            }

            $rows[] = $fields;
        }

        return [$rows[0] ?? [], $rows[1] ?? []];
    }

    // --------------------------------------------------------------------------------- the gate

    #[Test]
    public function every_scenario_route_is_closed_without_the_finance_grant(): void
    {
        $id = $this->save()->json('data.id');
        $outsider = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->companyId]);

        $this->actingAs($outsider);

        $this->getJson($this->url())->assertStatus(403);
        $this->postJson($this->url(), ['name' => 'x'])->assertStatus(403);
        $this->getJson($this->url().'/'.$id.'/run')->assertStatus(403);
        $this->getJson($this->url().'/compare?ids[]='.$id)->assertStatus(403);
        $this->patchJson($this->url().'/'.$id, ['name' => 'x'])->assertStatus(403);
        $this->deleteJson($this->url().'/'.$id)->assertStatus(403);
    }

    private function url(): string
    {
        return '/api/v1/analytics/what-if/scenarios';
    }

    /** @param array<string, mixed> $overrides */
    private function save(array $overrides = []): TestResponse
    {
        return $this->postJson($this->url(), array_merge(self::MAY, [
            'name' => 'Price up a tenth',
            'assumptions' => [
                ['lever' => Lever::SELLING_PRICE, 'change_percent' => 10],
                ['lever' => Lever::SALES_VOLUME, 'change_percent' => 0],
            ],
        ], $overrides));
    }

    /**
     * A row written by hand, for the shapes the API will not let anybody save.
     *
     * @param  array<string, mixed>  $definition
     */
    private function row(array $definition, string $name = 'Saved under an older rule'): int
    {
        return (int) WhatIfScenario::query()->create([
            'user_id' => $this->author->id,
            'name' => $name,
            'definition' => array_merge(['version' => 1, 'currency' => null], $definition),
            'definition_version' => 1,
            'shared' => false,
        ])->id;
    }
}
