<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Enterprise\Center\Areas;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Asked\Question;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Covered;
use App\Domain\Enterprise\Views\Filter;
use App\Domain\Enterprise\Views\Views;
use App\Domain\Fabric\Datasets\Datasets;
use App\Domain\Fabric\Intake\Persons;
use App\Jobs\Enterprise\LookForWhatIsOne;
use App\Jobs\Enterprise\TieWhatFollows;
use App\Models\BudgetVersion;
use App\Models\ComplianceRecord;
use App\Models\ConnectAccount;
use App\Models\EnterpriseImprovement;
use App\Models\EnterpriseTarget;
use App\Models\EnterpriseValue;
use App\Models\LegalEntity;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EnterpriseWorld;
use Tests\Support\InventedAgreements;
use Tests\Support\InventedBlocks;
use Tests\Support\ToldOfTechnology;
use Tests\TestCase;

/**
 * Every view of every piece, asked as a browser asks it: for a company with everything, with one source, with none, for
 * two together, while the center is off, and by somebody without the right. A view that is added is walked without
 * anybody naming it here; what it needs beside these facts goes into `everything()`.
 */
final class EveryViewKeepsTheContractTest extends TestCase
{
    use EnterpriseWorld;
    use RefreshDatabase;
    use ToldOfTechnology;

    /** What one answer may ask of the database when nothing is kept, its door and its choices with it. */
    private const int QUESTIONS = 90;

    private const float SECONDS = 3.0;

    /** Rights a part of a page asks for and no page as a whole. */
    private const array OF_A_PART = [P::FINANCE_VIEW_EXPENSES, P::PURCHASES_VIEW];

    private User $everybody;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $needed = array_merge(...array_map(static fn (object $view): array => Views::permissionsOf($view->definition()), array_values(app(Views::class)->all())));
        // These are needed by parts of a page alone, so no view names them.
        $this->openTheEnterprise(array_values(array_diff(array_unique([...$needed, P::REPORTS_EXPORT, P::FINANCE_VIEW_PROFIT, P::ENTERPRISE_VIEW_TECHNOLOGY, P::WORKFORCE_VIEW, P::WORKFORCE_VIEW_COSTS, P::LEGAL_VIEW, P::LEGAL_VIEW_SENSITIVE_PARTIES, P::LEGAL_VIEW_FINANCIAL_EXPOSURE]), [P::ENTERPRISE_VIEW])));
        $this->everybody = $this->ofOne;
    }

    #[Test]
    public function each_says_what_it_is_so_that_it_can_be_offered_judged_and_kept(): void
    {
        $rows = file_get_contents(base_path('../tools/v7/requirements.txt'));
        $rights = P::all();
        $areas = array_column(Areas::all(), 'key');

        foreach (app(Views::class)->all() as $key => $view) {
            $is = $view->definition();

            $this->assertSame($key, $is->key);
            $this->assertMatchesRegularExpression('/^'.$is->area.'\.[a-z0-9_]+$/', $key, 'A key is `<area>.<name>` and lasts.');
            $this->assertContains($is->area, $areas, $key);
            $this->assertSame([], array_diff($is->filters, Filter::ALL), $key);
            $this->assertSame([], array_diff($is->permissions, $rights), $key);
            $this->assertNotSame([], $is->asks, "{$key} names the rows of the matrix it answers.");

            foreach ($is->asks as $row) {
                $this->assertStringContainsString("\n{$row} |", $rows, "{$key} answers {$row}, and no such row is asked for.");
            }

            foreach ($is->datasets as $dataset) {
                $this->assertTrue($dataset === 'connect' || str_starts_with($dataset, 'odoo:') || isset(Datasets::all()[$dataset]), "{$key} rests on {$dataset}, which nobody knows.");
            }

            $this->saidInBoth(json_decode(json_encode($is), true), $key);
            $this->assertStringEndsNotWith('.', $is->title->in('en'), $key);
        }
    }

    #[Test]
    public function each_answers_a_company_with_everything_and_keeps_to_its_blocks(): void
    {
        $this->everything($this->ours);

        foreach ($this->asked(fn (string $key): array => ['companies' => $this->ours->id]) as $key => $told) {
            $this->assertContains($told['state'], [Answer::READY, Answer::PARTIAL, Answer::STALE], "{$key} has nothing to say of a company with everything.");
            $this->assertNotSame([], $told['blocks'], $key);
        }
    }

    #[Test]
    public function a_part_that_is_closed_is_named_by_the_key_it_has_where_it_is_open(): void
    {
        $this->everything($this->ours);
        $views = app(Views::class);
        // What only a part of some page needs is open as well: a part that was closed before is not closed by the right taken away.
        $this->everybody->permissionOverrides()->syncWithoutDetaching(Permission::query()->whereIn('key', self::OF_A_PART)->pluck('id')->mapWithKeys(static fn (int $id): array => [$id => ['granted' => true]])->all());
        $this->everybody = $this->everybody->fresh(['role.permissions', 'permissionOverrides', 'companyAccess', 'companies']);

        foreach ($views->all() as $key => $view) {
            $open = $views->of($views->ask($key, $this->everybody, [$this->ours->id], []), $key);

            foreach (array_diff($open->opened, Views::permissionsOf($view->definition())) as $right) {
                $person = $this->everybody->fresh(['companies', 'permissionOverrides']);
                $person->permissionOverrides()->syncWithoutDetaching([Permission::query()->where('key', $right)->value('id') => ['granted' => false]]);
                $closed = array_column($this->ask($key, ['companies' => $this->ours->id], $person->fresh(['companies', 'permissionOverrides']))->assertOk()->json('data.withheld'), 'block');
                $person->permissionOverrides()->updateExistingPivot(Permission::query()->where('key', $right)->value('id'), ['granted' => true]);

                $this->assertNotSame([], $closed, "{$key} without {$right}");
                $this->assertSame([], array_diff($closed, array_map(static fn (Block $one): string => $one->key, $open->blocks)), "{$key}: a closed part is known by another key than the open one.");
            }
        }

        $this->addToAssertionCount(1);
    }

    #[Test]
    public function with_one_source_or_none_it_says_what_is_missing_and_throws_nothing(): void
    {
        $this->giveSource($this->accountOf($this->ours), $this->ours);
        $this->asked(fn (string $key): array => ['companies' => $this->ours->id]);

        foreach ($this->asked(fn (string $key): array => ['companies' => $this->theirs->id], $this->stranger) as $key => $told) {
            if (array_filter(app(Views::class)->get($key)->definition()->datasets, static fn (string $one): bool => ! str_starts_with($one, 'odoo:')) !== []) {
                $this->assertNotSame(Answer::READY, $told['state'], "{$key} rests on a source, there is none, and it says that it is whole.");
                $this->assertTrue($told['gaps'] !== [] || in_array($told['state'], [Answer::EMPTY, Answer::UNAVAILABLE], true), "{$key} does not say what is missing.");
            }
        }
    }

    #[Test]
    public function two_companies_and_every_day_that_can_be_asked_for(): void
    {
        $this->everything($this->ours);
        $both = $this->ours->id.','.$this->ownBooks->id;

        foreach (app(Views::class)->all() as $key => $view) {
            $this->asInAnotherMinute();
            $answer = $this->actingAs($this->insider)->getJson("/api/v1/enterprise/views/{$key}?companies={$both}");
            $view->definition()->takesSeveral ? $this->keeps($key, $answer->assertOk()->json('data'), [$this->ours->id, $this->ownBooks->id]) : $answer->assertUnprocessable();
        }

        foreach ([['range' => 'today'], ['range' => 'this_year', 'against' => 'last_year'], ['against' => 'none', 'tax_basis' => Question::GROSS, 'currency' => 'USD'], ['page' => 2, 'size' => 10]] as $question) {
            $this->asked(fn (string $key): array => ['companies' => $this->ours->id, ...$question]);
        }
    }

    #[Test]
    public function each_choice_it_offers_and_each_order_of_its_rows_can_be_asked_for(): void
    {
        $this->everything($this->ours);

        foreach ($this->asked(fn (string $key): array => ['companies' => $this->ours->id]) as $key => $told) {
            $is = app(Views::class)->get($key)->definition();
            $this->assertEqualsCanonicalizing([...array_diff($is->filters, [Filter::SEARCH]), 'currency'], array_keys($told['choices']), "{$key} offers exactly what it can be narrowed by.");

            $questions = [
                ...array_map(static fn (array $sort): array => ['sort' => $sort['key']], $is->sorts), ...array_map(static fn (array $sort): array => ['sort' => '-'.$sort['key']], $is->sorts),
                ...in_array(Filter::SEARCH, $is->filters, true) ? [['search' => 'nothing is called this']] : [],
                ...array_merge(...array_values(array_map(static fn (string $filter): array => array_map(static fn (array $one): array => [$filter => $one['value']], array_slice($told['choices'][$filter], 0, 2)), array_diff($is->filters, [Filter::SEARCH])))),
            ];

            foreach ($questions as $question) {
                $this->asInAnotherMinute();
                $this->keeps($key.' '.json_encode($question), $this->ask($key, ['companies' => $this->ours->id, ...$question])->assertOk()->json('data'), [$this->ours->id]);
            }
        }
    }

    #[Test]
    public function while_the_center_is_off_and_without_the_right_nobody_gets_one(): void
    {
        $views = app(Views::class)->all();

        foreach ($views as $key => $view) {
            $this->asInAnotherMinute();
            $lacking = $this->takeAway($this->everybody, ...array_diff(Views::permissionsOf($view->definition()), [P::ENTERPRISE_VIEW]));

            if (count(Views::permissionsOf($view->definition())) > 1) {
                $this->actingAs($lacking)->getJson("/api/v1/enterprise/views/{$key}?companies={$this->ours->id}")->assertForbidden();
                $this->assertNotContains($key, array_column($this->getJson("/api/v1/enterprise/views?companies={$this->ours->id}")->assertOk()->json('data.views'), 'key'));
            }

            // Only what was taken: the rights they were given of their own stay.
            $lacking->permissionOverrides()->wherePivot('granted', false)->detach();
        }

        $nobody = $this->takeAway($this->ofOne->fresh(), P::ENTERPRISE_VIEW);

        foreach (array_keys($views) as $key) {
            $this->asInAnotherMinute();
            $this->actingAs($nobody)->getJson("/api/v1/enterprise/views/{$key}?companies={$this->ours->id}")->assertForbidden();
        }

        $this->turnTheEnterprise(false);

        foreach (array_keys($views) as $key) {
            $this->asInAnotherMinute();
            $this->actingAs($this->owner)->getJson("/api/v1/enterprise/views/{$key}?companies={$this->ours->id}")->assertForbidden()->assertJsonPath('error', 'enterprise_is_off');
        }
    }

    /** There are more views by now than one person may ask for in a minute, and that is not what is tried here. */
    private function asInAnotherMinute(): void
    {
        Cache::flush();
    }

    private function takeAway(User $person, string ...$permissions): User
    {
        $person->permissionOverrides()->syncWithoutDetaching(Permission::query()->whereIn('key', $permissions)->pluck('id')->mapWithKeys(static fn (int $id): array => [$id => ['granted' => false]])->all());

        return $person->fresh(['companies', 'permissionOverrides']);
    }

    /** Whatever a piece needs for its views to have something to say. */
    private function everything(LegalEntity $company): void
    {
        $sources = $this->sources($company);
        ConnectAccount::query()->withoutLegalEntityScope()->where('legal_entity_id', $company->id)->update(['answered_at' => now()]);
        $order = static fn (string $key, int $days): array => [
            'key' => $key, 'seen_at' => now()->subDays($days)->toIso8601ZuluString(), 'number' => $key, 'placed_at' => now()->subDays($days)->toIso8601ZuluString(), 'state' => 'completed',
            'currency' => 'KWD', 'goods' => '10', 'total' => '10', 'children' => ['order_lines' => [['key' => 'a', 'sku' => 'ABC', 'quantity' => 2, 'unit_price' => '5', 'total' => '10', 'cost' => '2']]],
        ];
        $somebody = $this->unattended($company, fn (): string => app(Persons::class)->digest((int) $company->id, 'customer', 'somebody@example.test'));
        $this->takeIn($sources['store'], 'orders', [[...$order('1001', 2), 'customer' => $somebody], $order('1002', 9), $order('1003', 40),
            // And some that a platform nobody connected was paid for.
            ...array_map(static fn (int $one): array => [...$order((string) (2000 + $one), 3), 'came_source' => 'elsewhere', 'came_medium' => 'cpc'], range(1, 5))]);
        $this->takeIn($sources['store'], 'listings', [['key' => 'l1', 'product_key' => 'a', 'sku' => 'ABC', 'name' => 'Article', 'state' => 'live', 'price' => '5', 'currency' => 'KWD', 'has_picture' => false]]);
        $this->takeIn($sources['gateway'], 'charges', [['key' => 'ch1', 'order_number' => '1001', 'made_at' => now()->subDay()->toIso8601ZuluString(), 'state' => 'captured', 'currency' => 'KWD', 'amount' => '10', 'captured' => '10']]);
        $this->everythingOfTechnology($company, $sources['project']);
        $this->takeIn($sources['ads'], 'campaigns', [['key' => 'c-1', 'seen_at' => now()->subDays(60)->toIso8601ZuluString(), 'level' => 'campaign', 'name' => 'Invented campaign', 'state' => 'on', 'currency' => 'KWD', 'budget_day' => '5']]);
        $this->takeIn($sources['ads'], 'creatives', [['key' => 'cr-1', 'seen_at' => now()->subDays(60)->toIso8601ZuluString(), 'campaign_key' => 'c-1', 'ad_key' => 'ad-1', 'format' => 'image', 'headline' => 'Invented picture']]);
        $this->takeIn($sources['ads'], 'ad_days', array_map(static fn (int $ago): array => [
            'key' => 'c-1/'.$ago, 'on_day' => now()->subDays($ago)->toDateString(), 'campaign_key' => 'c-1', 'ad_key' => 'ad-1', 'creative_key' => 'cr-1', 'currency' => 'KWD', 'spend' => '5', 'shown' => 1000, 'clicks' => 20, 'is_final' => true,
            'children' => ['ad_claims' => [['key' => 'a', 'action' => 'purchase', 'window' => '7d_click', 'model' => 'last_click', 'is_counted' => true, 'number' => '1', 'value' => '10']]],
        ], range(1, 40)));
        $this->takeIn($sources['table'], 'supplies', [['key' => 'P-1', 'number' => 'P-1', 'supplier_key' => 's-1', 'supplier_name' => 'Invented mill', 'state' => 'received', 'ordered_on' => now()->subDays(20)->toDateString(), 'promised_on' => now()->subDays(9)->toDateString(),
            'received_on' => now()->subDays(8)->toDateString(), 'currency' => 'KWD', 'children' => ['supply_lines' => [['key' => 'a', 'sku' => 'ABC', 'quantity' => 100, 'received' => 100, 'unit_price' => '1']]]]]);
        $this->takeIn($sources['table'], 'freights', [['key' => 'F-1', 'mode' => 'sea', 'state' => 'arrived', 'booked_on' => now()->subDays(12)->toDateString(), 'arrived_on' => now()->subDays(2)->toDateString(), 'children' => [
            'freight_lines' => [['key' => 'a', 'sku' => 'ABC', 'quantity' => 100, 'unit_price' => '1', 'currency' => 'KWD', 'weight_kg' => '5']], 'freight_costs' => [['key' => 'f', 'kind' => 'freight', 'amount' => '7', 'currency' => 'KWD', 'by' => 'weight']]]]]);
        $this->takeIn($sources['table'], 'stock', [['key' => 'ABC', 'on_day' => now()->toDateString(), 'place_key' => 'main', 'place_name' => 'Invented store', 'place_kind' => 'own', 'sku' => 'ABC', 'lot' => 'L-1', 'expires_on' => now()->addDays(20)->toDateString(), 'on_hand' => 40, 'free' => 40]]);
        $this->takeIn($sources['carrier'], 'parcels', [['key' => 'pc-1', 'order_number' => '1001', 'direction' => 'out', 'state' => 'delivered', 'carrier' => 'one', 'made_at' => now()->subDays(2)->toIso8601ZuluString(), 'delivered_at' => now()->subDay()->toIso8601ZuluString(), 'country' => 'KW', 'price' => '1', 'currency' => 'KWD', 'pieces' => 1]]);
        $this->takeIn($sources['store'], 'returns', [['key' => 'r-1', 'order_key' => '1002', 'kind' => 'return', 'stage' => 'received', 'reason' => 'Too small', 'made_at' => now()->subDays(3)->toIso8601ZuluString(), 'children' => ['return_lines' => [['key' => 'a', 'sku' => 'ABC', 'quantity' => 1, 'condition' => 'sellable']]]]]);
        // What stands at the bank, what a payer owes and sent, and cash a carrier took at a door.
        $day = static fn (int $ago): string => now()->subDays($ago)->toDateString();
        $this->takeIn($sources['bank'], 'balances', array_map(static fn (string $kind, string $amount): array => ['key' => $kind, 'at' => now()->subHour()->toIso8601ZuluString(), 'seen_at' => now()->subHour()->toIso8601ZuluString(), 'kind' => $kind, 'amount' => $amount, 'currency' => 'KWD'], ['booked', 'available', 'restricted'], ['500', '400', '100']));
        $this->takeIn($sources['bank'], 'movements', [
            ['key' => 'm1', 'state' => 'booked', 'booked_on' => $day(1), 'seen_at' => now()->subDay()->toIso8601ZuluString(), 'amount' => '9.8', 'currency' => 'KWD', 'kind' => 'payout', 'reference' => 'po1'],
            ['key' => 'm2', 'state' => 'booked', 'booked_on' => $day(1), 'seen_at' => now()->subDay()->toIso8601ZuluString(), 'amount' => '-2', 'currency' => 'KWD', 'kind' => 'fee'],
        ]);
        $this->takeIn($sources['gateway'], 'payouts', [
            ['key' => 'po1', 'reference' => 'po1', 'state' => 'paid', 'made_on' => $day(2), 'seen_at' => now()->subDay()->toIso8601ZuluString(), 'amount' => '9.8', 'gross' => '10', 'fees' => '0.2', 'currency' => 'KWD', 'children' => ['payout_items' => [['key' => 'a', 'kind' => 'charge', 'for_kind' => 'charge', 'for_key' => 'ch1', 'amount' => '10', 'fee' => '0.2', 'net' => '9.8']]]],
            ['key' => 'po2', 'state' => 'failed', 'made_on' => $day(3), 'seen_at' => now()->subDay()->toIso8601ZuluString(), 'amount' => '20', 'currency' => 'KWD'],
        ]);
        $this->takeIn($sources['carrier'], 'payouts', [['key' => 'co1', 'reference' => 'co1', 'state' => 'paid', 'made_on' => $day(4), 'seen_at' => now()->subDay()->toIso8601ZuluString(), 'amount' => '9', 'gross' => '10', 'fees' => '1', 'currency' => 'KWD']]);
        $this->takeIn($sources['gateway'], 'disputes', [['key' => 'd1', 'charge_key' => 'ch1', 'opened_at' => now()->subDay()->toIso8601ZuluString(), 'seen_at' => now()->subDay()->toIso8601ZuluString(), 'state' => 'open', 'amount' => '10', 'currency' => 'KWD', 'answer_by' => now()->addDays(5)->toIso8601ZuluString()]]);
        $this->takeIn($sources['carrier'], 'parcels', [['key' => 'pa1', 'direction' => 'out', 'order_number' => '1002', 'state' => 'delivered', 'made_at' => now()->subDays(8)->toIso8601ZuluString(), 'delivered_at' => now()->subDays(6)->toIso8601ZuluString(), 'cod_collected_at' => now()->subDays(6)->toIso8601ZuluString(), 'seen_at' => now()->subDay()->toIso8601ZuluString(), 'cod_amount' => '10', 'cod_currency' => 'KWD', 'currency' => 'KWD']]);
        // What is paid by the month, and half of it used.
        $this->takeIn($sources['project'], 'resources', [['key' => 're1', 'kind' => 'seat_plan', 'name' => 'Desk Tool', 'state' => 'on', 'seats' => 10, 'seats_used' => 5, 'price_month' => '50', 'currency' => 'USD', 'seen_at' => now()->toIso8601ZuluString()]]);
        // And the steps of work somebody keeps a log of: two cases that are done, and one that waits.
        $step = static fn (string $case, string $what, int $ago, bool $isEnd = false): array => ['key' => $case.$what, 'seen_at' => now()->toIso8601ZuluString(), 'process' => 'returns', 'case_key' => $case, 'activity' => $what, 'at' => now()->subDays($ago)->toIso8601ZuluString(), 'is_end' => $isEnd];
        // Two were done before that, of which a course of months is told; what the log begins with is not known whole.
        $before = (int) now()->subMonthNoOverflow()->startOfMonth()->addDays(6)->diffInDays(now());
        $this->takeIn($sources['store'], 'case_events', [$step('r00', 'asked', $before + 9), $step('r00', 'back', $before + 8, true), $step('r0', 'asked', $before + 3), $step('r0', 'back', $before, true), $step('r1', 'asked', 9), $step('r1', 'back', 6, true), $step('r2', 'asked', 5), $step('r2', 'back', 1, true), $step('r3', 'asked', 2)]);
        // With what two people agreed that it should come to.
        $this->unattended($company, fn () => EnterpriseTarget::query()->create([
            'legal_entity_id' => $company->id, 'process' => 'told:returns', 'measure' => 'hours', 'version' => 1, 'state' => 'approved', 'value' => '72', 'owner_id' => $this->owner->id, 'from_day' => now()->subDays(60)->toDateString(),
            'why' => 'Invented', 'proposed_by' => $this->owner->id, 'proposed_at' => now()->subDays(60), 'approved_by' => $this->insider->id, 'approved_at' => now()->subDays(60),
        ]));
        // And a budget of this year that two people agreed on, of what is advertised.
        $this->unattended($company, function () use ($company): void {
            $year = now()->startOfYear();
            $budget = BudgetVersion::query()->create([
                'legal_entity_id' => $company->id, 'series' => str_repeat('a', 64), 'number' => 1, 'measure' => 'ad_spend', 'scope' => 'company', 'member_key' => '', 'member_label' => 'The whole company', 'period_type' => 'month',
                'starts_on' => $year->toDateString(), 'ends_on' => $year->copy()->endOfYear()->toDateString(), 'spread' => 'even', 'currency_code' => 'KWD', 'basis' => 'recognised', 'total' => '1200', 'alert_at_percent' => 80,
                'rates' => [], 'ground' => [], 'writers' => [$this->owner->id], 'state' => 'draft', 'origin' => 'planned', 'why' => 'Invented', 'written_by' => $this->owner->id, 'asked_by' => $this->owner->id, 'asked_at' => now()->subDays(60),
                'decided_by' => $this->insider->id, 'decided_at' => now()->subDays(60), 'holds_from' => $year->toDateString(),
            ]);
            $budget->periods()->createMany(array_map(static fn (int $month): array => [
                'legal_entity_id' => $company->id, 'period_start' => $year->copy()->addMonths($month)->toDateString(), 'period_end' => $year->copy()->addMonths($month)->endOfMonth()->toDateString(), 'amount' => '100',
            ], range(0, 11)));
            $budget->update(['state' => 'approved']);
        });
        // Which of them are one thing is found by the rules, as every night.
        LookForWhatIsOne::dispatchSync((int) $company->id);
        TieWhatFollows::dispatchSync((int) $company->id);
        // What its contracts promise: a rebate of the mill it buys from, and what the payment company takes.
        $this->unattended($company, function () use ($company, $sources): void {
            $mill = DB::table('fabric_entities')->where('legal_entity_id', $company->id)->where('kind', 'supplier')->whereNull('joined_into_id')->value('id');
            InventedAgreements::inForce($company, $this->owner, $this->insider, 'rebate', 'Invented rebate of 5% of what is bought in a year.', ['steps' => [['from' => '10', 'percent' => '5']], 'on' => 'whole', 'measure' => 'amount', 'by' => 'year', 'counts' => 'ordered', 'currency' => 'KWD', 'tax' => 'net', 'less_returns' => true], ['fabric_entity_id' => $mill, 'claim_days' => 90]);
            InventedAgreements::inForce($company, $this->owner, $this->insider, 'fee', 'Invented fee of 1% of each payment.', ['per' => 'payment', 'percent' => '1', 'currency' => 'KWD'], ['connect_source_id' => $sources['gateway']->id, 'owes' => 'we']);
            // And one on record that names what it pays for by the month.
            ComplianceRecord::query()->create(['legal_entity_id' => $company->id, 'kind' => 'contract', 'label' => 'Desk Tool, yearly', 'label_ar' => 'اتفاق سنوي مختلق', 'module_key' => 'contracts', 'ends_on' => now()->addMonths(3)->toDateString()]);
        });
        // And a report was made of its figures, which can be laid beside what they come to now.
        Storage::fake('local');
        $this->actingAs($this->owner)->postJson('/api/v1/enterprise/views/data.figure_origin/file?companies='.$company->id, ['format' => 'csv', 'figure' => 'store_sales'])->assertSuccessful();
        // And somebody said what the company hangs on, and how something is done there.
        $here = "/api/v1/enterprise/companies/{$company->id}/";
        $this->actingAs($this->owner)->postJson($here.'continuity/things', ['kind' => 'payer', 'name' => 'Invented Pay', 'weight' => 'critical'])->assertCreated();
        $this->actingAs($this->owner)->postJson($here.'procedures', ['kind' => 'procedure', 'needs' => [], 'owner_id' => $this->owner->id, 'title' => 'Take back an order', 'text' => 'Pay back within 3 days.', 'because' => 'The first one.', 'steps' => []])->assertCreated();
        // And two things are improved: one is under way, and what was learned of the other one is kept.
        $begin = fn (string $what): int => $this->actingAs($this->owner)->postJson($here.'improvements', ['kind' => 'saving', 'cause' => 'paid_without_use', 'about' => $what, 'area' => 'technology', 'title' => $what, 'from_day' => $day(30), 'until_day' => $day(0), 'worth' => ['from' => '10', 'to' => '12', 'currency' => 'KWD']])->assertCreated()->json('data.id');
        $begin('Invented seats');
        $learned = $begin('Invented servers');
        $this->unattended($company, function () use ($learned, $day): void {
            [$by, $other] = [$this->owner->id, $this->insider->id];
            EnterpriseValue::query()->create(['legal_entity_id' => EnterpriseImprovement::query()->findOrFail($learned)->legal_entity_id, 'enterprise_improvement_id' => $learned, 'kind' => 'verified', 'version' => 1, 'amount_from' => '8', 'amount_to' => '8', 'currency' => 'KWD', 'from_day' => $day(20), 'until_day' => $day(1), 'ground' => ['by' => 'person'], 'beside' => 'Nothing else', 'note' => 'The bill says so', 'written_by' => $other, 'written_at' => now()]);
            DB::table('enterprise_improvements')->where('id', $learned)->update(['stage' => 'learned', 'asked_by' => $by, 'approved_by' => $other, 'approved_at' => now(), 'done_on' => $day(20), 'done_by' => $by, 'outcome' => 'won', 'lesson' => 'Ask who uses it', 'lesson_language' => 'en', 'lesson_state' => 'approved', 'lesson_by' => $by, 'lesson_read_by' => $other, 'lesson_read_at' => now(), 'ended_at' => now()]);
        });
        $this->app->forgetScopedInstances();
    }

    /**
     * @param  callable(string): array<string, mixed>  $question
     * @return array<string, array<string, mixed>> what each view told
     */
    private function asked(callable $question, ?User $by = null): array
    {
        $told = [];

        foreach (array_keys(app(Views::class)->all()) as $key) {
            Cache::flush();
            [$asked, $began] = [0, microtime(true)];
            DB::enableQueryLog();
            DB::flushQueryLog();
            $told[$key] = $this->ask($key, $question($key), $by)->assertOk()->json('data');
            [$asked, $took] = [count(DB::getQueryLog()), microtime(true) - $began];
            DB::disableQueryLog();

            $this->assertLessThanOrEqual(self::QUESTIONS, $asked, "{$key} asked the database {$asked} questions.");
            $this->assertLessThan(self::SECONDS, $took, $key.' was too long about it.');
            $this->assertSame([], array_values(array_filter($told[$key]['gaps'], static fn (array $one): bool => $one['key'] === 'enterprise_ground.block_failed')), "A block of {$key} failed.");
            $this->keeps($key, $told[$key], [$question($key)['companies']]);
        }

        return $told;
    }

    /** @param  array<string, mixed>  $question */
    private function ask(string $key, array $question, ?User $by = null): TestResponse
    {
        return $this->actingAs($by ?? $this->everybody)->getJson("/api/v1/enterprise/views/{$key}?".http_build_query($question));
    }

    /**
     * @param  array<string, mixed>  $told
     * @param  list<int>  $companies
     */
    private function keeps(string $key, array $told, array $companies): void
    {
        $this->assertSame(['view', 'asked', 'choices', 'state', 'blocks', 'coverage', 'gaps', 'withheld', 'as_of', 'method'], array_keys($told), $key);
        $this->assertEqualsCanonicalizing($companies, array_column($told['asked']['companies'], 'id'), $key);
        $this->assertSame(array_keys(json_decode((string) json_encode(InventedBlocks::all()['figures']), true)['asked']), array_keys($told['asked']), 'The web and the phone are drawn from an invented answer of this shape.');
        $keys = array_column($told['blocks'], 'key');
        $this->assertSame($keys, array_unique($keys), "{$key}: two blocks of one name.");
        $this->assertLessThanOrEqual(12, count($keys), "{$key} is a page and not a report: more than twelve blocks are two views.");

        foreach ($told['blocks'] as $block) {
            $at = "{$key}, {$block['key']}";
            $this->assertContains($block['kind'], Block::KINDS, $at);

            if ($block['kind'] === 'table') {
                foreach ($block['rows'] as $row) {
                    $this->assertSame([], array_diff(array_keys($row['cells']), array_column($block['columns'], 'key')), "{$at}: a cell of no column.");
                }
            }
        }

        foreach ($told['coverage'] as $line) {
            $this->assertContains($line['company'], $companies, "{$key} covers a company nobody asked for.");
            $this->assertTrue(! in_array($line['state'], [Covered::UNAVAILABLE, Covered::PARTIAL], true) || $told['state'] !== Answer::READY, "{$key} is whole, and {$line['dataset']} is {$line['state']}.");
        }

        $this->saidInBoth($told, $key);
    }

    /** Whatever is said is a sentence in English and in Arabic, and no key of a dictionary and no gap for a word stands in it. */
    private function saidInBoth(mixed $told, string $at): void
    {
        if (! is_array($told)) {
            return;
        }

        if (array_key_exists('text', $told) && array_key_exists('text_ar', $told)) {
            foreach ([$told['text'], $told['text_ar']] as $text) {
                $this->assertNotSame('', trim((string) $text), $at);
                $this->assertDoesNotMatchRegularExpression('/^[a-z_]+\.[a-z_.]+$|(?:^|\s):[a-z_]+/', (string) $text, "{$at}: {$text}");
            }

            $this->assertMatchesRegularExpression('/\p{Arabic}|^[\P{L}\p{Latin}]*$/u', (string) $told['text_ar'], $at);

            return;
        }

        foreach ($told as $name => $one) {
            $this->saidInBoth($one, "{$at}.{$name}");
        }
    }
}
