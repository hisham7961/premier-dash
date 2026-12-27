<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Guard;

use App\Domain\Analytics\Support\DateRange;
use App\Domain\Platform\Upgrade\WorkSetAside;
use App\Domain\Strategy\Guard\Finding;
use App\Domain\Strategy\Guard\Guardians;
use App\Domain\Strategy\Guard\IncidentBook;
use App\Domain\Strategy\Guard\Question;
use App\Domain\Strategy\Guard\Questions;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Models\StrategyGuardian;
use App\Models\StrategyGuardRun;
use App\Models\StrategyIncident;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\WatchedByGuardians;
use Tests\TestCase;

/**
 * A fall in sales that the guardian of revenue sees in the books and the one of commerce in the stores is one matter. The
 * release before knows the first of them and none of the parts, and may find the same matter by itself while it runs.
 */
final class AMatterBothReleasesSeeTest extends TestCase
{
    use RefreshDatabase;
    use WatchedByGuardians;

    private const TABLES = ['strategy_guardians', 'strategy_guard_runs', 'strategy_incidents', 'strategy_findings', 'strategy_incident_steps', 'strategy_remedies', 'tasks', 'approvals', 'approval_events', 'notifications'];

    /** A word the release before does not have, wherever it stands. */
    private const NEW = '/enterprise[._]|part_new|part_over|store_sales|"(?:commerce|marketing|treasury)"/';

    /** @return array<string, array{bool}> */
    public static function whoSawItFirst(): array
    {
        return ['the guardian of revenue' => [true], 'the guardian of commerce' => [false]];
    }

    #[DataProvider('whoSawItFirst')]
    public function test_the_release_before_reads_the_part_of_its_own_guardian_and_afterwards_both_are_there(bool $isRevenue): void
    {
        $this->fallsInTheStores();
        $isRevenue && $this->revenueSeesIt();
        $this->look();
        $isRevenue || $this->revenueSeesIt();
        $one = $this->incident('sales_fall');
        self::assertCount(2, $one->parts);
        $this->artisan('premier:upgrade')->assertSuccessful();
        $before = $this->kept();

        $this->artisan('premier:before-older-release --write')->assertSuccessful();
        $told = DB::table('strategy_incidents')->where('id', $one->id)->first();
        self::assertSame(['revenue', 'Less was invoiced'], [$told->guardian, json_decode($told->titled, true)['en']]);
        self::assertSame('revenue', DB::table('strategy_guardians')->where('id', $told->guardian_id)->value('guardian'));
        self::assertSame(['sales.view'], json_decode($told->needs, true));
        self::assertCount(1, json_decode($told->detectors, true));
        self::assertSame(1, DB::table('strategy_findings')->where('incident_id', $one->id)->count(), 'What was asked of the stores waits.');
        unset($told->parts);
        self::assertDoesNotMatchRegularExpression(self::NEW, json_encode([$told, DB::table('strategy_incident_steps')->get(), DB::table('strategy_findings')->get(), DB::table('notifications')->get()]));

        $this->artisan('premier:upgrade')->assertSuccessful();
        self::assertSame($before, $this->kept());
    }

    public function test_what_somebody_decided_there_holds_and_the_parts_are_there_again(): void
    {
        $this->fallsInTheStores();
        $this->look();
        $this->revenueSeesIt();
        $one = $this->incident('sales_fall');
        $this->artisan('premier:before-older-release --write')->assertSuccessful();
        DB::table('strategy_incidents')->where('id', $one->id)->update(['state' => 'closed', 'closed_at' => now(), 'closed_why' => 'right', 'verdict' => 'right', 'severity' => 'low', 'first_severity' => 'low']);

        $this->artisan('premier:upgrade')->assertSuccessful();
        $now = $this->incident('sales_fall');
        self::assertSame([$one->id, 'closed', 'right', 'low', 'commerce'], [$now->id, $now->state, $now->verdict, $now->severity, $now->guardian]);
        self::assertSame(['commerce', 'revenue'], collect($now->parts)->keys()->sort()->values()->all());
        self::assertCount(2, $now->detectors);
        self::assertSame(2, $this->findingsOf($now));
    }

    public function test_what_it_finds_again_by_itself_becomes_one_matter_with_the_one_that_waited(): void
    {
        $this->fallsInTheStores();
        $this->look();
        $one = $this->incident('sales_fall');
        $this->artisan('premier:before-older-release --write')->assertSuccessful();
        self::assertNull($this->incident('sales_fall'), 'None of its guardians has a part in it.');

        // That release writes no parts, and makes no guardian it has no name for.
        $this->revenueSeesIt();
        DB::table('strategy_guardian_versions')->whereIn('guardian_id', DB::table('strategy_guardians')->whereIn('guardian', Guardians::CONNECTED)->select('id'))->delete();
        DB::table('strategy_guardians')->whereIn('guardian', Guardians::CONNECTED)->delete();
        $theirs = $this->incident('sales_fall');
        DB::table('strategy_incidents')->where('id', $theirs->id)->update(['parts' => null, 'state' => 'taken', 'holder_id' => $this->insider->id]);
        DB::table('notifications')->insert(['user_id' => $this->insider->id, 'type' => 'strategy_incident', 'title' => 'Less was invoiced', 'dedupe_key' => 'theirs', 'deep_link' => "/strategy/incidents/{$theirs->id}?entity={$this->ours->id}", 'created_at' => now(), 'updated_at' => now()]);

        $this->artisan('premier:upgrade')->assertSuccessful();
        $all = $this->unattended($this->ours, static fn () => StrategyIncident::query()->where('cause', 'sales_fall')->get());
        self::assertSame([$one->id], $all->pluck('id')->all());
        self::assertSame([$one->key, 'taken', $this->insider->id, 'Less was invoiced', 2], [$all[0]->key, $all[0]->state, $all[0]->holder_id, $all[0]->titled['en'], $all[0]->seen_times]);
        // What that release found is the part of the guardian that found it there.
        self::assertSame(['commerce', 'revenue'], collect($all[0]->parts)->keys()->sort()->values()->all());
        self::assertSame(2, $this->findingsOf($all[0]));
        self::assertSame("/strategy/incidents/{$one->id}?entity={$this->ours->id}", DB::table('notifications')->where('dedupe_key', 'theirs')->value('deep_link'));
        // And it goes on: the next look of both is the same matter.
        $this->travel(1)->days();
        $this->look();
        self::assertSame(1, $this->unattended($this->ours, static fn (): int => StrategyIncident::query()->where('cause', 'sales_fall')->count()));
    }

    public function test_work_requests_and_notices_about_what_only_a_new_guardian_saw_wait_with_it(): void
    {
        $this->fallsInTheStores();
        $this->look();
        $one = $this->incident('sales_fall');
        $ways = DB::table('strategy_remedies')->where('incident_id', $one->id)->pluck('id', 'way');
        $this->callAs($this->insider, 'POST', $this->guardAt("/remedies/{$ways['call_who_buys_less']}/choose"), ['because' => 'Ask them.', 'holder_id' => $this->insider->id, 'due_on' => '2026-06-20'])->assertOk()->assertJsonPath('data.state', 'underway');
        $this->callAs($this->insider, 'POST', $this->guardAt("/remedies/{$ways['run_an_offer']}/choose"), ['because' => 'June is quiet.', 'holder_id' => $this->insider->id, 'due_on' => '2026-06-20'])->assertOk()->assertJsonPath('data.state', 'waiting');
        DB::table('tasks')->insert(['kind' => 'general', 'title' => 'Its own', 'scope_kind' => 'legal_entity', 'legal_entity_id' => $this->ours->id, 'state' => 'open', 'origin' => 'person', 'created_at' => now(), 'updated_at' => now()]);
        $this->artisan('premier:upgrade')->assertSuccessful();
        $before = $this->kept();
        self::assertGreaterThan(0, DB::table('approvals')->where('subject_type', 'strategy_remedies')->count());
        self::assertGreaterThan(0, DB::table('notifications')->where('deep_link', 'like', "/strategy/incidents/{$one->id}?%")->count());

        $this->artisan('premier:before-older-release --write')->assertSuccessful();
        self::assertSame(['general'], DB::table('tasks')->pluck('kind')->all());
        self::assertSame(0, DB::table('approvals')->where('subject_type', 'strategy_remedies')->count());
        self::assertSame(0, DB::table('notifications')->where('deep_link', 'like', '/strategy/incidents/%')->count());

        $this->artisan('premier:upgrade')->assertSuccessful();
        self::assertSame($before, $this->kept());
    }

    public function test_where_the_schema_goes_back_as_well_the_part_of_its_own_guardian_stays(): void
    {
        $this->fallsInTheStores();
        $this->look();
        $this->revenueSeesIt();
        $one = $this->incident('sales_fall');
        $guard = require database_path('migrations/2027_08_27_090000_the_guardians_of_connected_companies_share_what_they_see.php');
        $guard->down();
        WorkSetAside::letGo(WorkSetAside::TO_V6);

        self::assertSame(0, DB::table('strategy_guardians')->whereIn('guardian', Guardians::CONNECTED)->count());
        self::assertSame(['revenue'], DB::table('strategy_incidents')->where('id', $one->id)->pluck('guardian')->all());
        self::assertSame(1, DB::table('strategy_findings')->where('incident_id', $one->id)->count());
        self::assertDoesNotMatchRegularExpression(self::NEW, json_encode([DB::table('strategy_incidents')->get(), DB::table('strategy_incident_steps')->get()]));
    }

    /** @return array<string, array{bool}> */
    public static function howItStoodThere(): array
    {
        return ['open, and its guardian was turned off since' => [false], 'over' => [true]];
    }

    #[DataProvider('howItStoodThere')]
    public function test_a_matter_from_before_that_a_new_guardian_goes_on_with_is_there_again_as_its_own_last_said_it(bool $isOver): void
    {
        $this->fallsInTheStores();
        $this->revenueSeesIt();
        // As the release before leaves it: without parts.
        $its = DB::table('strategy_incidents')->where('cause', 'sales_fall');
        (clone $its)->update(['parts' => null] + ($isOver ? ['state' => 'settled', 'closed_at' => now()->subDay(), 'closed_why' => 'not_found_any_more', 'news' => null] : []));
        DB::table('notifications')->insert(['user_id' => $this->insider->id, 'type' => 'strategy_incident', 'title' => 'Less was invoiced', 'dedupe_key' => 'from before', 'deep_link' => '/strategy/incidents/'.(clone $its)->value('id').'?entity='.$this->ours->id, 'created_at' => now(), 'updated_at' => now()]);
        $columns = ['id', 'guardian_id', 'guardian', 'state', 'severity', 'titled', 'told', 'needs', 'detectors', 'events', 'digest', 'closed_at', 'closed_why'];
        $was = (clone $its)->first($columns);
        DB::table('strategy_guardians')->where('guardian', 'revenue')->update(['is_on' => false]);
        $this->travel(1)->days();
        $this->look();
        $one = $this->incident('sales_fall');
        self::assertSame([$was->id, 'open', ['commerce']], [$one->id, $one->state, array_keys($one->parts)]);
        self::assertNotSame('Less was invoiced', $one->titled['en']);
        $this->artisan('premier:upgrade')->assertSuccessful();
        $before = $this->kept();

        $this->artisan('premier:before-older-release --write')->assertSuccessful();
        self::assertEquals($was, (clone $its)->first($columns));
        self::assertSame(1, DB::table('strategy_findings')->where('incident_id', $was->id)->count());
        self::assertSame(1, DB::table('notifications')->where('dedupe_key', 'from before')->count());
        $this->artisan('premier:upgrade')->assertSuccessful();
        self::assertSame($before, $this->kept());

        // And where the schema goes back as well, in the order the ways back run.
        (require database_path('migrations/2027_08_30_090000_what_a_guardian_of_before_said_stays_where_another_takes_its_matter_over.php'))->down();
        (require database_path('migrations/2027_08_27_090000_the_guardians_of_connected_companies_share_what_they_see.php'))->down();
        WorkSetAside::letGo(WorkSetAside::TO_V6);
        self::assertEquals($was, (clone $its)->first($columns));
        self::assertSame(1, DB::table('strategy_findings')->where('incident_id', $was->id)->count());
        self::assertSame(1, DB::table('notifications')->where('dedupe_key', 'from before')->count());
    }

    public function test_a_matter_from_before_is_not_over_because_only_a_new_guardian_sees_it_no_more(): void
    {
        $this->fallsInTheStores();
        $this->revenueSeesIt();
        DB::table('strategy_incidents')->where('cause', 'sales_fall')->update(['parts' => null]);
        $this->look();
        $one = $this->incident('sales_fall');
        self::assertSame(['commerce', 'revenue'], collect($one->parts)->keys()->sort()->values()->all());
        self::assertSame('Less was invoiced', $one->parts['revenue']['titled']['en']);

        $commerce = $this->unattended($this->ours, static fn () => StrategyGuardian::query()->where('guardian', 'commerce')->firstOrFail());
        $this->unattended($this->ours, static fn (): int => app(IncidentBook::class)->settle($commerce, ['sales_fall'], []));
        $one = $this->incident('sales_fall');
        self::assertSame(['open', ['revenue'], 'Less was invoiced'], [$one->state, array_keys($one->parts), $one->titled['en']]);
    }

    private function fallsInTheStores(): void
    {
        $this->watchFrom();
        $this->everyDay('2026-04-01', '2026-06-14', fn (string $day) => $this->sells($day, 2, $day >= '2026-06-08' ? '3.000' : '10.000', '1.000'));
        $this->only('commerce');
    }

    /** The guardian of revenue finds the same in the books, by the way it writes down what it finds. */
    private function revenueSeesIt(): void
    {
        $this->turnOn('revenue');
        $this->unattended($this->ours, function (): void {
            $who = app(CompanyKnowledge::class)->of($this->ours);
            $guardian = StrategyGuardian::query()->where('guardian', 'revenue')->firstOrFail();
            $question = array_find(app(Questions::class)->all(), static fn (Question $one): bool => $one->guardian === 'revenue' && $one->cause === 'sales_fall');
            $run = StrategyGuardRun::query()->create(['legal_entity_id' => $this->ours->id, 'guardian_id' => $guardian->id, 'guardian' => 'revenue', 'slot' => 'by-hand', 'state' => 'done', 'guardian_version' => 1, 'because' => 'asked', 'days_from' => '2026-06-08', 'days_to' => '2026-06-14', 'ahead_to' => '2026-07-14', 'started_at' => now(), 'finished_at' => now()]);
            app(IncidentBook::class)->record($who, $guardian, $run, [new Finding($question, 'high', 'down', ['en' => 'Less was invoiced', 'ar' => 'انخفض ما صدر من فواتير'], ['en' => 'A third less.', 'ar' => 'أقل بالثلث.'], ['en' => 'Compared', 'ar' => 'بالمقارنة'],
                null, [], [], [], ['sales.view'], null, DateRange::of('2026-06-08', '2026-06-14'))], []);
        });
    }

    private function findingsOf(StrategyIncident $one): int
    {
        return DB::table('strategy_findings')->where('incident_id', $one->id)->count();
    }

    /** @return array<string, list<string>> */
    private function kept(): array
    {
        return array_combine(self::TABLES, array_map(static fn (string $table): array => DB::table($table)->selectRaw("to_jsonb({$table}) as said")->pluck('said')->sort()->values()->all(), self::TABLES));
    }
}
