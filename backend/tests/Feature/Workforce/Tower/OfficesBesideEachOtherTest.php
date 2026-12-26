<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Tower;

use App\Domain\Access\Permissions as P;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Workforce\Tower\OfficesBesideEachOther;
use App\Domain\Workforce\Tower\TellsTheTower;
use App\Domain\Workforce\Tower\Tower;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceHold;
use App\Models\WorkforceOffice;
use App\Models\WorkforceSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Support\PaysForTheWorkforce;
use Tests\TestCase;

/** The towers of several offices beside each other: each number is that of its own tower, and none is about two offices. */
final class OfficesBesideEachOtherTest extends TestCase
{
    use PaysForTheWorkforce;
    use RefreshDatabase;

    private const HERE = '/api/v1/workforce/mine/tower';

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheBooksOfCost();
        $this->travelTo(CarbonImmutable::parse('2027-07-14 10:00', 'Asia/Kuwait'));
        $this->livesIn($this->ours, 'ZY', 'Asia/Kuwait');
        // Nine in the evening of the day before.
        $this->livesIn($this->ownBooks, 'ZW', 'Pacific/Honolulu');
    }

    private function livesIn(LegalEntity $company, string $country, string $zone): void
    {
        $this->pastTheDoors(static function () use ($company, $country, $zone): void {
            $place = Jurisdiction::query()->updateOrCreate(['code' => $country], ['country_code' => $country, 'level' => 'country', 'name' => 'Country '.$country, 'name_ar' => 'بلد '.$country, 'timezone' => $zone]);
            $company->forceFill(['jurisdiction_id' => $place->id])->save();
        });
    }

    /** @return array<int, array<string, mixed>> by the number of the office, in the order they stand in */
    private function beside(User $who, int $page = 1): array
    {
        return array_column($this->callAs($who, 'GET', self::HERE.'?page='.$page)->assertOk()->json('data.offices'), null, 'id');
    }

    /** One of everything that is wrong or waits, in an office. */
    private function aBusyDay(WorkforceOffice $office): WorkforceDeployment
    {
        $one = $this->employ($office);
        $day = ['due_on' => '2027-07-14', 'due_zone' => 'Asia/Kuwait'];
        foreach ([
            ['stage' => 'running'], ['stage' => 'queued', 'due_at' => now()->subHour()] + $day, ['stage' => 'waiting', 'stage_reason' => 'after_another', 'due_at' => now()->addHours(3)] + $day,
            ['stage' => 'needs_answer', 'stage_reason' => 'needs_answer'], ['stage' => 'needs_approval', 'stage_reason' => 'it_spends'], ['stage' => 'failed', 'stage_reason' => 'went_wrong'], ['stage' => 'blocked', 'stage_reason' => 'no_budget'], ['stage' => 'completed'],
            // Of this one a reader without the right to margins is told nothing.
            ['stage' => 'in_review', 'needs' => [P::FINANCE_VIEW_PROFIT]],
        ] as $as) {
            $this->order($office, $one, $as + ['stage_at' => now()]);
        }

        $this->pastTheDoors(fn () => WorkforceSchedule::query()->forceCreate(['office_id' => $office->id, 'does' => 'work', 'deployment_id' => $one->id, 'on_behalf_of' => $this->insider->id, 'names' => ['en' => 'What is usual', 'ar' => 'العمل المعتاد'], 'every' => 'day', 'at' => '08:00', 'skill_key' => 'open_task',
            'state' => 'on', 'state_at' => now(), 'zone' => 'Asia/Kuwait', 'next_at' => now()->addHours(5), 'missed_in_a_row' => 2]));

        return $one;
    }

    private function somebodyAsks(LegalEntity $company): void
    {
        DB::table('approvals')->insert([
            'operation' => ApprovalOperation::WORKFORCE_BUDGET_RAISE, 'scope_kind' => 'legal_entity', 'legal_entity_id' => $company->id, 'payload' => '{"title":"More for July"}', 'payload_digest' => str_repeat('a', 64),
            'status' => 'pending', 'requested_by' => $this->insider->id, 'requested_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    #[Test]
    public function every_number_is_that_of_the_tower_of_its_office_for_every_reader(): void
    {
        $one = $this->aBusyDay($this->oursOffice);
        $this->aBusyDay($this->ownBooksOffice);
        $this->order($this->theirsOffice, null, ['stage' => 'failed', 'stage_reason' => 'went_wrong'], $this->stranger);
        $this->somebodyAsks($this->ours);
        $this->budget($this->oursOffice, '100');
        $this->paid($this->employeeFor($this->oursOffice, $one), '1.25');

        foreach ([$this->owner, $this->insider, $this->stranger, $this->half] as $who) {
            foreach ($this->beside($who) as $id => $row) {
                $tower = $this->callAs($who, 'GET', "/api/v1/workforce/offices/{$id}/tower")->assertOk()->json('data');
                self::assertNull($row['why']);
                self::assertSame($tower['cost_today'], $row['cost_today']);

                $keys = [];
                foreach ($row['counts'] as $group => $some) {
                    foreach ($some as $key => $count) {
                        $keys[] = "{$group}.{$key}";
                        self::assertSame($tower['counts'][$group][$key], $count, "{$group}.{$key} of the office {$id}");
                    }
                }
                self::assertEqualsCanonicalizing(OfficesBesideEachOther::COUNTS, $keys);
            }
        }

        // By hand, for whoever holds everything: eight of the nine are neither finished nor called off, two are stuck, one asks somebody.
        $told = $this->beside($this->owner)[$this->oursOffice->id];
        self::assertSame(['open' => 8, 'needs_answer' => 1, 'needs_approval' => 1, 'in_review' => 1, 'stuck' => 2, 'late' => 1, 'at_risk' => 1, 'done_today' => 1, 'failed_today' => 1], $told['counts']['work']);
        self::assertSame([['at_work' => 1, 'busy' => 1], 1, 1], [$told['counts']['employees'], $told['counts']['schedules']['missed'], $told['counts']['approvals']['for_you']]);
        self::assertSame('1.250000', $told['cost_today']['total']);
        self::assertSame(0, $this->beside($this->insider)[$this->oursOffice->id]['counts']['work']['in_review']);
    }

    #[Test]
    public function each_office_ends_its_day_by_its_own_clock_and_nothing_is_added_up(): void
    {
        // Two in the afternoon of yesterday in Kuwait, and one in the morning of the day it still is in Honolulu.
        foreach ([$this->oursOffice, $this->ownBooksOffice] as $office) {
            $this->order($office, $this->employ($office), ['stage' => 'failed', 'stage_reason' => 'went_wrong', 'stage_at' => CarbonImmutable::parse('2027-07-13 11:00', 'UTC')]);
        }

        $answer = $this->callAs($this->insider, 'GET', self::HERE)->assertOk()->json();
        $rows = array_column($answer['data']['offices'], null, 'id');
        self::assertSame([0, 1], [$rows[$this->oursOffice->id]['counts']['work']['failed_today'], $rows[$this->ownBooksOffice->id]['counts']['work']['failed_today']]);
        self::assertSame(['Asia/Kuwait', 'Pacific/Honolulu'], [$rows[$this->oursOffice->id]['zone'], $rows[$this->ownBooksOffice->id]['zone']]);
        self::assertSame([['clock', 'offices'], ['as_of', 'current_page', 'last_page', 'per_page', 'total']], [array_keys($answer['data']), collect($answer['meta'])->keys()->sort()->values()->all()]);
        self::assertSame(['late' => true, 'last' => null], $answer['data']['clock']);
    }

    #[Test]
    public function an_office_that_is_closed_to_the_reader_is_not_told_of_not_even_as_a_number(): void
    {
        $this->aBusyDay($this->twoBooksOffice);
        // Holds all of one company and one of the two books of another, so the office of both is closed as well.
        $seen = $this->callAs($this->half, 'GET', self::HERE)->assertOk();
        self::assertSame([$this->oursOffice->id], array_column($seen->json('data.offices'), 'id'));
        self::assertSame(1, $seen->json('meta.total'));

        $this->twoBooks->forceFill(['name' => 'Two Books of Nobody'])->save();
        $told = $this->callAs($this->half, 'GET', self::HERE)->getContent();
        self::assertStringNotContainsString('Two Books of Nobody', $told);
        self::assertStringNotContainsString('Harbour Group', $told);

        self::assertSame([$this->theirsOffice->id], array_keys($this->beside($this->stranger)));
        self::assertContains($this->callAs($this->adviser, 'GET', self::HERE)->getStatusCode(), [403, 404]);
        $this->callAs($this->userWith([P::STRATEGY_VIEW], [$this->books['ours']->id]), 'GET', self::HERE)->assertForbidden();
    }

    #[Test]
    public function what_today_cost_is_told_of_each_office_alone_and_said_as_withheld_to_whoever_may_not_see_it(): void
    {
        $this->budget($this->oursOffice, '100');
        $this->budget($this->twoBooksOffice, '100');
        $this->paid($this->employeeFor($this->oursOffice, $this->employ($this->oursOffice)), '0.75');
        $this->paid($this->employeeFor($this->twoBooksOffice, $this->employ($this->twoBooksOffice)), '9.99');

        $rows = $this->beside($this->insider);
        self::assertSame(['0.750000', '9.990000', '0.000000'], array_map(static fn (WorkforceOffice $one): string => $rows[$one->id]['cost_today']['total'], [$this->oursOffice, $this->twoBooksOffice, $this->groupOffice]));
        self::assertSame([null], array_values(array_unique(array_column($rows, 'cost_why'), SORT_REGULAR)));

        $without = $this->userWith([P::WORKFORCE_VIEW, P::DASHBOARD_VIEW], [$this->books['ours']->id, $this->books['gulf']->id, $this->books['riyadh']->id]);
        $rows = $this->beside($without);
        self::assertSame([$this->oursOffice->id, $this->twoBooksOffice->id], array_keys($rows));

        foreach ($rows as $row) {
            self::assertSame([null, 'its_costs_are_not_open_to_you'], [$row['cost_today'], $row['cost_why']['key']]);
        }
        self::assertStringNotContainsString('9.99', $this->callAs($without, 'GET', self::HERE)->getContent());
    }

    #[Test]
    public function an_office_that_is_off_or_rests_says_so_and_one_that_is_off_has_no_numbers(): void
    {
        $this->aBusyDay($this->oursOffice);
        $this->aBusyDay($this->ownBooksOffice);
        $this->putOffice($this->oursOffice, WorkforceOffice::OFF);
        $this->putOffice($this->ownBooksOffice, WorkforceOffice::STOPPED);
        $this->travel(5)->minutes();

        $rows = $this->beside($this->insider);
        self::assertSame(['off', null, null, null, 'the_office_is_off'], [$rows[$this->oursOffice->id]['state'], $rows[$this->oursOffice->id]['counts'], $rows[$this->oursOffice->id]['cost_today'], $rows[$this->oursOffice->id]['cost_why'], $rows[$this->oursOffice->id]['why']['key']]);
        self::assertSame(['scope' => 'office', 'kind' => 'stop', 'since' => now()->subMinutes(5)->toIso8601String()], $rows[$this->ownBooksOffice->id]['held']);
        self::assertSame(2, $rows[$this->ownBooksOffice->id]['counts']['work']['stuck']);
        self::assertNull($rows[$this->twoBooksOffice->id]['held']);
        // To whoever could not open it if it were on, it is as if there were none.
        self::assertSame([$this->theirsOffice->id], array_keys($this->beside($this->stranger)));

        $this->pastTheDoors(fn () => WorkforceHold::query()->forceCreate(['scope' => WorkforceHold::EVERYTHING, 'kind' => WorkforceHold::PAUSE, 'why' => 'Everything rests.', 'asked_by' => $this->owner->id, 'asked_at' => now(), 'ran' => []]));
        $rows = $this->beside($this->insider);
        self::assertSame(['everything', 'everything', null], [$rows[$this->ownBooksOffice->id]['held']['scope'], $rows[$this->twoBooksOffice->id]['held']['scope'], $rows[$this->oursOffice->id]['held']]);
    }

    #[Test]
    public function one_that_cannot_be_counted_says_so_and_the_others_are_told(): void
    {
        $this->aBusyDay($this->ownBooksOffice);
        $breaks = (int) $this->oursOffice->id;
        $this->app->when(Tower::class)->needs('$others')->give(fn (): array => [new class($breaks) implements TellsTheTower
        {
            public function __construct(private readonly int $breaks) {}

            public function group(): string
            {
                return 'projects';
            }

            public function counts(WorkforceOffice $office, User $reader): array
            {
                // It fails in the database, as a real one would.
                return (int) $office->id === $this->breaks ? ['stuck' => DB::table('there_is_no_such_table')->get()] : [];
            }

            public function lines(iterable $records, User $reader): array
            {
                throw new RuntimeException('Nobody asks for them.');
            }
        }]);

        $rows = $this->beside($this->insider);
        self::assertSame([null, 'it_could_not_be_counted'], [$rows[$this->oursOffice->id]['counts'], $rows[$this->oursOffice->id]['why']['key']]);
        self::assertSame(2, $rows[$this->ownBooksOffice->id]['counts']['work']['stuck']);
    }

    #[Test]
    public function they_stand_in_the_order_of_the_houses_and_in_pages(): void
    {
        config(['premier.workforce.picture.houses' => 2]);
        $houses = fn (int $page): array => array_column($this->callAs($this->insider, 'GET', '/api/v1/workforce/mine/houses?page='.$page)->json('data'), 'office_id');
        $first = $this->callAs($this->insider, 'GET', self::HERE)->assertOk();

        self::assertSame([[$this->groupOffice->id, $this->oursOffice->id], 1, 3, 2, 5], [array_column($first->json('data.offices'), 'id'), $first->json('meta.current_page'), $first->json('meta.last_page'), $first->json('meta.per_page'), $first->json('meta.total')]);
        self::assertSame(['group', 'Harbour Group', 'مجموعة الميناء'], [$first->json('data.offices.0.kind'), $first->json('data.offices.0.name'), $first->json('data.offices.0.name_ar')]);

        foreach ([1, 2, 3] as $page) {
            self::assertSame($houses($page), array_keys($this->beside($this->insider, $page)));
        }
    }
}
