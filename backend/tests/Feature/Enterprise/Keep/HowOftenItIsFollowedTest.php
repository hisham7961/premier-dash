<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Keep;

use App\Domain\Access\Permissions as P;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AsksForFigures;
use Tests\Support\EnterpriseWorld;
use Tests\Support\KeepWorld;
use Tests\TestCase;

/** A case is held against the version that held when it began, and only in what a source tells of. */
final class HowOftenItIsFollowedTest extends TestCase
{
    use AsksForFigures;
    use EnterpriseWorld;
    use KeepWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheKeep([P::LEGAL_APPROVE_ACTIONS]);
    }

    #[Test]
    public function a_case_is_as_written_or_left_a_step_out_or_took_another_order_and_an_open_one_is_none_of_these(): void
    {
        $this->went('R-1', ['receive' => 9, 'inspect' => 8, 'refund' => 7], isOver: true);
        $this->went('R-2', ['receive' => 9, 'refund' => 7], isOver: true);
        $this->went('R-3', ['receive' => 9, 'refund' => 8, 'inspect' => 7], isOver: true);
        $this->went('R-4', ['receive' => 2], isOver: false);
        // At the same moment nobody knows which was first.
        $this->went('R-5', ['receive' => 9, 'refund' => 7, 'inspect' => 7], isOver: true);
        $id = $this->measured();

        $followed = $this->on('GET', 'procedures/'.$id)->assertOk()->json('data.followed');
        $this->assertSame(['as_written' => 2, 'skipped' => 1, 'other_order' => 1, 'still_open' => 1], array_column($followed['counts'], 'count', 'key'));
        $this->assertSame([['R-2', ['inspect']], ['R-3', ['refund']]], collect($followed['otherwise'])->sortBy('key')->map(static fn (array $one): array => [$one['key'], $one['steps']])->values()->all());
        // The step nobody tells of is named and counts against nobody.
        $this->assertSame(['Thank the customer.'], $followed['not_measured']);

        $row = self::cells($this->seen('procedures'), 'followed')['Take back an order'];
        $this->assertSame(['5', '2', '1', '1', '1'], [$row['cases'], $row['as_written'], $row['skipped'], $row['other_order'], $row['still_open']]);
    }

    #[Test]
    public function a_case_from_before_is_not_judged_by_what_was_written_later(): void
    {
        $this->went('R-1', ['receive' => 40, 'inspect' => 39, 'refund' => 38], isOver: true);
        $this->went('R-2', ['receive' => 5, 'refund' => 4], isOver: true);
        $id = $this->measured();
        DB::table('enterprise_procedure_versions')->where('enterprise_procedure_id', $id)->update(['from_day' => self::day(20)]);
        $followed = $this->on('GET', 'procedures/'.$id)->json('data.followed');
        $this->assertSame([1, 1], [$followed['cases'], $followed['before']]);
        $this->assertSame(['R-2'], array_column($followed['otherwise'], 'key'));
    }

    #[Test]
    public function where_no_source_tells_of_cases_it_is_not_said_to_be_followed(): void
    {
        $id = $this->measured();
        $this->assertSame([false, 'No source tells of cases of this process.'], [($its = $this->on('GET', 'procedures/'.$id)->json('data.followed'))['is_known'], $its['why']['text']]);
        $this->assertNull(self::block($this->seen('procedures'), 'followed'));

        // Cases of another company are none of this one.
        $this->takeIn($this->sources($this->theirs)['table'], 'case_events', [['key' => 'x', 'process' => 'return', 'case_key' => 'T-1', 'activity' => 'receive', 'at' => now()->subDay()->toIso8601String(), 'seen_at' => now()->toIso8601String()]]);
        $this->assertFalse($this->on('GET', 'procedures/'.$id)->json('data.followed.is_known'));
        $this->assertSame([], $this->on('GET', 'procedures/choices')->assertOk()->json('data.processes'));
    }

    private function measured(): int
    {
        $step = static fn (string $text, ?string $activity): array => ['text' => $text, 'activity' => $activity, 'is_must' => true];
        $id = $this->procedure(['process' => 'return', 'steps' => [$step('Take the parcel.', 'receive'), $step('Look at it.', 'inspect'), $step('Pay back.', 'refund'), $step('Thank the customer.', null)]]);
        DB::table('enterprise_procedure_versions')->where('enterprise_procedure_id', $id)->update(['from_day' => self::day(200)]);

        return $id;
    }

    /** @param  array<string, int>  $steps  how many days ago each was */
    private function went(string $case, array $steps, bool $isOver): void
    {
        $last = array_key_last($steps);
        $this->takeIn($this->at['table'], 'case_events', array_map(static fn (string $step, int $ago): array => [
            'key' => $case.$step, 'process' => 'return', 'case_key' => $case, 'activity' => $step, 'at' => now()->startOfHour()->subDays($ago)->toIso8601String(), 'seen_at' => now()->toIso8601String(), 'is_end' => $isOver && $step === $last,
        ], array_keys($steps), $steps));
    }
}
