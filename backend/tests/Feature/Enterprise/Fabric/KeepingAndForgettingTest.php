<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Fabric;

use App\Domain\Access\Permissions as P;
use App\Domain\Enterprise\Center\EnterpriseSwitch;
use App\Domain\Fabric\Contracts\HoldsFacts;
use App\Domain\Fabric\Contracts\Row;
use App\Domain\Fabric\Contracts\SaysHowLongToKeep;
use App\Domain\Fabric\Contracts\Taking;
use App\Domain\Fabric\Datasets\Datasets;
use App\Domain\Fabric\Keep\Forget;
use App\Domain\Fabric\Keep\Retention;
use App\Models\AuditLog;
use App\Models\ClosingPeriod;
use App\Models\ConnectSource;
use App\Models\LegalEntity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\FabricWorld;
use Tests\TestCase;

/** What a source told stays until its company chose otherwise, and what rests on it or a longer rule keeps it all the same. */
final class KeepingAndForgettingTest extends TestCase
{
    use FabricWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // The fourth of July: a hundred days before it is the twenty-sixth of March.
        $this->travelTo('2026-07-04 09:00:00');
        $this->openTheFabric([P::ENTERPRISE_VIEW, P::ENTERPRISE_ADMINISTER]);
        $this->turn(true, null, $this->ours, $this->ownBooks, $this->theirs);

        foreach ([$this->shop, $this->strange] as $source) {
            $this->takeIn($source, 'orders', [
                $this->orderOf('old', '2026-03-25'), $this->orderOf('old', '2026-03-25', 'shipped'), $this->orderOf('last', '2026-03-26'), $this->orderOf('new', '2026-07-01'),
            ], Taking::FULL);
        }
    }

    private function turn(bool $on, ?LegalEntity ...$companies): void
    {
        foreach ($companies as $company) {
            self::assertSame([], app(EnterpriseSwitch::class)->turn($company, $on, $this->owner, 'Invented'));
        }
    }

    private function orderOf(string $key, string $day, string $state = 'placed'): Row
    {
        return $this->order($key, $day.($state === 'placed' ? 'T10:00:00Z' : 'T11:00:00Z'), ['placed_at' => $day.'T09:00:00Z', 'state' => $state]);
    }

    private function choose(string $dataset, ?int $days, ?User $by = null): void
    {
        $this->readingAs($by ?? $this->insider, fn () => $this->app->make(Retention::class)->choose($this->ours, $dataset, $days, 'Agreed with the auditor', $by ?? $this->insider));
    }

    /** @return list<string> */
    private function kept(ConnectSource $source, string $dataset = 'orders'): array
    {
        return DB::table('fabric_'.$dataset)->where('legal_entity_id', $source->legal_entity_id)->where('connect_source_id', $source->id)->orderBy('id')->pluck('key')->all();
    }

    #[Test]
    public function without_a_choice_nothing_goes_and_with_one_what_is_past_it_goes_whole_and_is_written_down(): void
    {
        $this->artisan('premier:fabric-clear')->assertSuccessful();
        self::assertSame(['old', 'last', 'new'], $this->kept($this->shop));

        $this->choose('orders', 100);
        $this->artisan('premier:fabric-clear')->assertSuccessful();

        self::assertSame(['last', 'new'], $this->kept($this->shop));
        self::assertSame(['old', 'last', 'new'], $this->kept($this->strange), 'the choice of one company is nothing to another');
        self::assertSame(2, DB::table('fabric_order_lines')->where('legal_entity_id', $this->ours->id)->count());
        self::assertSame(['last', 'new'], DB::table('fabric_records')->where('legal_entity_id', $this->ours->id)->orderBy('id')->pluck('key')->all());
        $entry = AuditLog::query()->withoutGlobalScopes()->where('action', 'enterprise.facts.cleared')->sole();
        self::assertEquals(['legal_entity_id' => $this->ours->id, 'dataset' => 'orders', 'before' => '2026-03-26', 'days' => 100, 'whose' => 'company', 'rule' => 1, 'held_by' => [], 'facts' => 1, 'records' => 2, 'held' => 0], $entry->context);

        // Read again at the source, it does not come back for a night.
        self::assertSame(['past_keeping'], array_column($this->takeIn($this->shop, 'orders', $this->orderOf('old', '2026-03-25'))->refused, 'why'));
    }

    #[Test]
    public function while_the_center_is_off_for_a_company_or_for_all_every_record_waits_and_nothing_is_asked(): void
    {
        $this->choose('orders', 100);

        $this->turn(false, $this->ours);
        $this->artisan('premier:fabric-clear')->assertSuccessful();
        $this->artisan('premier:fabric-clear', ['--company' => $this->ours->id])->assertSuccessful();
        self::assertSame(['old', 'last', 'new'], $this->kept($this->shop));

        $this->turn(true, $this->ours);
        $this->turn(false, null);
        $asked = [];
        DB::listen(static function (QueryExecuted $one) use (&$asked): void {
            $asked[] = $one->sql;
        });
        $this->artisan('premier:fabric-clear')->assertSuccessful();
        self::assertSame([], array_values(array_filter($asked, static fn (string $sql): bool => str_contains($sql, 'fabric_') || str_contains($sql, 'enterprise_'))));
        self::assertSame(['old', 'last', 'new'], $this->kept($this->shop));

        // On again, the rule that was chosen holds from the next night on.
        $this->turn(true, null);
        $this->artisan('premier:fabric-clear')->assertSuccessful();
        self::assertSame(['last', 'new'], $this->kept($this->shop));
    }

    #[Test]
    public function the_longest_rule_holds_and_what_something_rests_on_stays(): void
    {
        $this->app->bind('test.law', static fn (): SaysHowLongToKeep => new class implements SaysHowLongToKeep
        {
            public function whose(): string
            {
                return 'invented_law';
            }

            public function days(int $company, string $dataset): ?int
            {
                return $dataset === 'orders' ? 101 : null;
            }
        });
        $this->app->tag(['test.law'], 'fabric.keeps');
        $this->choose('orders', 40);
        $limit = $this->unattended($this->ours, fn () => $this->app->make(Retention::class)->limit((int) $this->ours->id, 'orders'));
        self::assertSame([101, 'invented_law', 40], [$limit->days, $limit->whose, $limit->own]);
        $this->artisan('premier:fabric-clear')->assertSuccessful();
        self::assertSame(['old', 'last', 'new'], $this->kept($this->shop));

        // Three days later the law lets two of them go, and an open case rests on one.
        $this->travelTo('2026-07-07 09:00:00');
        $this->app->bind('test.case', static fn (): HoldsFacts => new class implements HoldsFacts
        {
            public function why(): string
            {
                return 'open_case';
            }

            public function among(int $company, string $dataset, array $facts): array
            {
                return array_column(array_filter($facts, static fn (array $fact): bool => $fact['key'] === 'old'), 'id');
            }
        });
        $this->app->tag(['test.case'], 'fabric.holds');
        $this->artisan('premier:fabric-clear')->assertSuccessful();
        self::assertSame(['old', 'new'], $this->kept($this->shop));
        self::assertSame(['open_case' => 1], AuditLog::query()->withoutGlobalScopes()->where('action', 'enterprise.facts.cleared')->sole()->context['held_by']);
        self::assertCount(2, $this->states($this->shop, 'orders', 'old'), 'with every state it had');
    }

    #[Test]
    public function a_period_that_was_closed_keeps_what_was_told_of_its_days(): void
    {
        DB::table('legal_closing_periods')->insert([
            'legal_entity_id' => $this->ownBooks->id, 'scope' => ClosingPeriod::query()->getModel()->getAttribute('scope') ?? 'month', 'period_start' => '2026-03-01', 'period_end' => '2026-03-25', 'fiscal_year_start_month' => 1, 'fiscal_year_start_day' => 1,
            'label' => 'March', 'status' => 'approved', 'opened_by' => $this->insider->id, 'opened_at' => now(), 'prepared_by' => '[]', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $own = $this->sourceOf($this->ownBooks, 'own');
        $this->takeIn($own, 'orders', [$this->orderOf('old', '2026-03-25'), $this->orderOf('after', '2026-03-26')], Taking::FULL);
        $this->readingAs($this->insider, fn () => $this->app->make(Retention::class)->choose($this->ownBooks, 'orders', 30, 'A month is enough', $this->insider));
        $this->artisan('premier:fabric-clear')->assertSuccessful();
        self::assertSame(['old'], $this->kept($own));
    }

    #[Test]
    public function a_thing_that_stands_stays_however_old_and_only_states_nobody_can_ask_for_go(): void
    {
        $price = static fn (string $at, string $price): Row => new Row('v1', CarbonImmutable::parse($at), ['product_key' => 'p', 'state' => 'live', 'price' => $price]);
        $this->takeIn($this->shop, 'listings', [$price('2026-01-01T10:00:00Z', '1'), $price('2026-02-01T10:00:00Z', '2'), $price('2026-06-01T10:00:00Z', '3')]);
        $this->takeIn($this->shop, 'listings', [new Row('v2', CarbonImmutable::parse('2026-01-01T10:00:00Z'), ['product_key' => 'p', 'state' => 'live']), $this->gone('v2', '2026-02-01T10:00:00Z'), $this->gone('never', '2026-02-01T10:00:00Z')]);
        $this->choose('listings', 100);
        $this->artisan('premier:fabric-clear')->assertSuccessful();

        self::assertSame(['v1'], $this->kept($this->shop, 'listings'));
        // The price of February held when the first day that is kept began.
        self::assertSame([[2, false], [3, true]], $this->states($this->shop, 'listings', 'v1'));
        self::assertSame([], $this->states($this->shop, 'listings', 'v2'));
        self::assertSame([], $this->states($this->shop, 'listings', 'never'));
        // It is still told by its source with a moment long ago, and is taken in.
        self::assertSame([], $this->takeIn($this->shop, 'listings', new Row('v3', CarbonImmutable::parse('2025-01-01T10:00:00Z'), ['product_key' => 'p', 'state' => 'live']))->refused);
    }

    #[Test]
    public function how_long_is_chosen_with_the_right_for_ones_own_company_and_each_choice_is_kept(): void
    {
        $this->choose('orders', 100);
        $this->choose('orders', null);
        self::assertSame([[1, 100], [2, null]], DB::table('fabric_keep_rules')->where('legal_entity_id', $this->ours->id)->orderBy('version')->get()->map(static fn (object $rule): array => [$rule->version, $rule->days])->all());
        $this->artisan('premier:fabric-clear')->assertSuccessful();
        self::assertCount(3, $this->kept($this->shop));

        try {
            $this->choose('orders', 5);
            self::fail('five days were taken');
        } catch (InvalidArgumentException) {
        }

        foreach ([[$this->ours, User::factory()->create()], [$this->theirs, $this->insider]] as [$company, $by]) {
            foreach ([fn () => $this->app->make(Retention::class)->choose($company, 'orders', 100, 'Because', $by), fn () => $this->app->make(Forget::class)->person($company, 'email', 'a@mail.example', $by)] as $act) {
                try {
                    $this->readingAs($by, $act);
                    self::fail('somebody without the right or from outside was let');
                } catch (AuthorizationException) {
                }
            }
        }
    }

    #[Test]
    public function somebody_who_asks_to_be_forgotten_is_nobody_everywhere_in_that_company_and_stays_so(): void
    {
        $mail = 'someone@mail.example';
        $of = fn (string $key, string $who, string $state = 'placed'): Row => new Row($key, CarbonImmutable::parse($state === 'placed' ? '2026-07-01T10:00:00Z' : '2026-07-02T10:00:00Z'), ['placed_at' => '2026-07-01T09:00:00Z', 'state' => $state, 'total' => '5', 'customer' => $who]);
        [$them, $another] = [$this->customer($mail), $this->customer('another@mail.example')];

        foreach ([$this->shop, $this->other] as $shop) {
            $this->takeIn($shop, 'orders', [$of('a', $them), $of('a', $them, 'shipped'), $of('b', $another), $of('c', $them), $this->gone('c', '2026-07-03T10:00:00Z')]);
        }

        $this->takeIn($this->strange, 'orders', $of('a', $this->customer($mail, $this->theirs)));
        $met = $this->readingAs($this->insider, fn (): int => $this->app->make(Forget::class)->person($this->ours, 'email', ' SomeOne@mail.example', $this->insider));
        self::assertSame(12, $met, 'two facts and four states in each of the two shops');

        $all = json_encode(array_map(static fn (string $table): array => DB::table($table)->get()->all(), ['fabric_orders', 'fabric_records', 'audit_logs']), JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString($them, $all);
        self::assertStringNotContainsString($mail, $all);
        self::assertStringContainsString($another, $all);
        self::assertStringContainsString($this->customer($mail, $this->theirs), $all);
        $now = array_map(fn (ConnectSource $shop): string => $this->fact($shop, 'orders', 'a')->customer, [$this->shop, $this->other]);
        self::assertSame($now[0], $now[1], 'the figures still know that one customer bought twice');
        self::assertSame(12, AuditLog::query()->withoutGlobalScopes()->where('action', 'enterprise.facts.person_forgotten')->sole()->context['rows']);

        // The source is read again and says the same as before: nobody comes back by it.
        $this->assertTaken(['same' => 2], $this->takeIn($this->shop, 'orders', [$of('a', $them), $of('a', $them, 'shipped')]));
        $this->assertTaken(['changed' => 1], $this->takeIn($this->shop, 'orders', $of('c', $them), Taking::RECONCILE));
        self::assertSame($now[0], $this->fact($this->shop, 'orders', 'c')->customer);
        // A new order is a new customer.
        $this->takeIn($this->shop, 'orders', $of('d', $them));
        self::assertSame($them, $this->fact($this->shop, 'orders', 'd')->customer);
    }

    #[Test]
    public function a_customer_number_is_forgotten_in_every_shop_it_may_mean(): void
    {
        $row = $this->order('n', values: ['customer' => $this->customer('C-77')]);
        $this->takeIn($this->shop, 'orders', $row);
        $this->takeIn($this->other, 'orders', $row);
        self::assertSame(4, $this->readingAs($this->insider, fn (): int => $this->app->make(Forget::class)->person($this->ours, 'number', 'c-77', $this->insider)));
        self::assertStringStartsWith('x', $this->fact($this->other, 'orders', 'n')->customer);
    }

    #[Test]
    public function what_goes_on_stays_and_is_as_old_as_its_end(): void
    {
        $lasts = static fn (string $key, string $state, string $seen, array $more = []): Row => new Row($key, CarbonImmutable::parse($seen), ['state' => $state, 'price' => '9', 'started_at' => '2024-01-20T09:00:00Z', 'every' => 'month', ...$more]);
        $this->takeIn($this->shop, 'subscriptions', [
            $lasts('runs', 'active', '2024-02-01T10:00:00Z'),
            $lasts('ended lately', 'ended', '2026-01-20T10:00:00Z', ['ended_at' => '2026-01-20T10:00:00Z']),
            $lasts('ended long ago', 'ended', '2024-06-01T10:00:00Z', ['ended_at' => '2024-06-01T10:00:00Z']),
            $lasts('taken away', 'active', '2024-02-01T10:00:00Z'),
        ]);
        $this->takeIn($this->shop, 'subscriptions', $this->gone('taken away', '2024-03-01T10:00:00Z'));
        $this->choose('subscriptions', 365);
        self::assertSame(2, $this->app->make(Retention::class)->clear($this->ours)['subscriptions']['facts']);
        self::assertSame(['ended lately', 'runs'], DB::table('fabric_subscriptions')->where('legal_entity_id', $this->ours->id)->orderBy('key')->pluck('key')->all());

        // What went does not come back, and what goes on comes in however long ago it began.
        $taken = $this->takeIn($this->shop, 'subscriptions', [$lasts('ended long ago', 'ended', '2024-06-01T10:00:00Z', ['ended_at' => '2024-06-01T10:00:00Z']), $lasts('new here', 'active', '2026-03-01T10:00:00Z')]);
        self::assertSame([1, [['key' => 'ended long ago', 'why' => 'past_keeping', 'field' => 'started_at']]], [$taken->fresh, $taken->refused]);
    }

    #[Test]
    public function what_stands_goes_on_hearing_how_it_went(): void
    {
        $dispute = static fn (string $state, string $seen): Row => new Row('d', CarbonImmutable::parse($seen), ['state' => $state, 'amount' => '50', 'opened_at' => '2025-06-01T09:00:00Z']);
        $this->takeIn($this->shop, 'disputes', $dispute('open', '2025-06-01T10:00:00Z'));
        $this->takeIn($this->shop, 'orders', $this->orderOf('old', '2025-06-01'));
        $this->choose('disputes', 40);
        $this->choose('orders', 40);

        self::assertSame([], $this->takeIn($this->shop, 'disputes', $dispute('lost', now()->toIso8601String()))->refused);
        self::assertSame('lost', $this->fact($this->shop, 'disputes', 'd')->state);
        self::assertSame([], $this->takeIn($this->shop, 'orders', $this->orderOf('old', '2025-06-01', 'delivered'))->refused);
        self::assertSame('past_keeping', $this->takeIn($this->shop, 'orders', $this->orderOf('older', '2025-06-01'))->refused[0]['why']);
    }

    #[Test]
    public function every_state_and_end_of_what_goes_on_is_one_of_its_dataset(): void
    {
        foreach (Datasets::all() as $set) {
            foreach ($set->goesOn === null ? [] : [$set->goesOn] as $its) {
                self::assertSame([], array_diff($its->states, $set->fields[$its->field]->words), $set->key);

                foreach ($its->ends as $field) {
                    self::assertContains($set->fields[$field]->type, ['moment', 'day']);
                }

                $this->choose($set->key, 365);
            }
        }

        self::assertSame([], $this->app->make(Retention::class)->clear($this->ours));
    }

    #[Test]
    public function a_late_state_does_not_bring_back_whoever_was_forgotten_when_somebody_else_stands_there(): void
    {
        [$first, $second] = [$this->customer('ali@mail.example'), $this->customer('b@mail.example')];
        $this->takeIn($this->shop, 'orders', $this->order('1', '2026-03-02T10:00:00Z', ['customer' => $first]));
        $this->takeIn($this->shop, 'orders', $this->order('1', '2026-03-03T10:00:00Z', ['customer' => $second]));
        $this->unattended($this->ours, fn (): int => $this->app->make(Forget::class)->person($this->ours, 'email', 'ali@mail.example', $this->owner));

        $this->assertTaken(['same' => 1], $this->takeIn($this->shop, 'orders', $this->order('1', '2026-03-02T10:00:00Z', ['customer' => $first])));
        $this->assertTaken(['older' => 1], $this->takeIn($this->shop, 'orders', $this->order('1', '2026-03-02T11:00:00Z', ['customer' => $first, 'state' => 'confirmed'])));
        self::assertSame(0, DB::table('fabric_records')->where('legal_entity_id', $this->ours->id)->where(static fn ($its) => $its->where('person', $first)->orWhereRaw('body::text like ?', ["%{$first}%"]))->count());
        self::assertSame($second, $this->fact($this->shop, 'orders', '1')->customer);
    }

    #[Test]
    public function nobody_is_forgotten_by_a_dash(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->unattended($this->ours, fn (): int => $this->app->make(Forget::class)->person($this->ours, 'phone', '--', $this->owner));
    }
}
