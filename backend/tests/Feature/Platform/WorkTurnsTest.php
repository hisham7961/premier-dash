<?php

declare(strict_types=1);

namespace Tests\Feature\Platform;

use App\Domain\Access\Book;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Support\WorkTurns;
use App\Models\Company;
use App\Models\WorkTurn;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Support\LinksALegalEntity;
use Tests\TestCase;

/** One turn of unattended work, taken by one worker, for one company. A worker is nobody and names whom it works for. */
final class WorkTurnsTest extends TestCase
{
    use LinksALegalEntity;
    use RefreshDatabase;

    private Company $company;

    private Company $other;

    private WorkTurns $turns;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();
        [, $this->company, $this->other] = $this->seedCompanies();
        $this->turns = app(WorkTurns::class);
        $this->travelTo(CarbonImmutable::parse('2026-12-14 04:00:00', 'UTC'));
    }

    #[Test]
    public function a_turn_is_taken_once_and_another_company_matter_or_slot_is_another_turn(): void
    {
        $here = Book::ofCompany($this->company);
        $entity = Book::ofEntity($this->legalEntity($this->company));

        self::assertNotNull($this->turns->claim('watch', $here, '2026-W51'));
        self::assertNull($this->turns->claim('watch', $here, '2026-W51'));
        self::assertNotNull($this->turns->claim('watch', $here, '2026-W51', 'brand:7'));
        self::assertNotNull($this->turns->claim('watch', $here, '2026-W52'));
        self::assertNotNull($this->turns->claim('guard', $here, '2026-W51'));
        self::assertNotNull($this->turns->claim('watch', Book::ofCompany($this->other), '2026-W51'));
        self::assertNotNull($this->turns->claim('watch', $entity, '2026-W51'));
        self::assertNull($this->turns->claim('watch', $entity, '2026-W51'));
        self::assertSame(6, WorkTurn::query()->withoutCompanyScope()->count());
    }

    /** The moment is kept as the moment, on whatever clock the caller read it. */
    #[Test]
    public function what_was_finished_is_not_done_again_and_keeps_what_came_of_it(): void
    {
        $turn = $this->turns->once('watch', Book::ofCompany($this->company), '2026-W51', static fn (): array => ['read' => 3], dueAt: CarbonImmutable::parse('2026-12-14 06:00', 'Asia/Kuwait'));

        self::assertSame([WorkTurn::FINISHED, ['read' => 3], '2026-12-14T03:00:00+00:00'], [$turn?->state, $turn->came_to, $this->row((int) $turn->id)->due_at->utc()->toIso8601String()]);
        self::assertSame([WorkTurn::FINISHED, ['read' => 3]], [$this->row((int) $turn->id)->state, $this->row((int) $turn->id)->came_to]);

        $this->travel(2)->days();
        self::assertNull($this->turns->once('watch', Book::ofCompany($this->company), '2026-W51', static fn (): array => throw new RuntimeException('done twice')));
    }

    #[Test]
    public function what_failed_is_taken_up_again_after_ten_minutes_and_three_times_in_all(): void
    {
        $here = Book::ofCompany($this->company);

        foreach ([1, 2, 3] as $time) {
            $turn = $this->turns->claim('watch', $here, '2026-W51');
            self::assertSame($time, $turn?->takes);
            self::assertTrue($this->turns->fail($turn, 'the_source_did_not_answer'));
            $this->travel(9)->minutes();
            self::assertNull($this->turns->claim('watch', $here, '2026-W51'), 'too soon');
            $this->travel(1)->minutes();
        }

        self::assertNull($this->turns->claim('watch', $here, '2026-W51'), 'often enough');
        self::assertSame([WorkTurn::FAILED, 'the_source_did_not_answer'], [$this->row((int) $turn->id)->state, $this->row((int) $turn->id)->why]);
    }

    /** Taken for dead after half an hour, it comes back late and finds the turn in other hands. */
    #[Test]
    public function a_worker_that_comes_back_late_does_not_write_over_what_another_made_of_the_turn(): void
    {
        $here = Book::ofCompany($this->company);
        $slow = $this->turns->claim('watch', $here, '2026-W51');
        $this->travel(30)->minutes();
        self::assertNull($this->turns->claim('watch', $here, '2026-W51'));
        $this->travel(1)->seconds();
        $quick = $this->turns->claim('watch', $here, '2026-W51');

        self::assertFalse($this->turns->finish($slow, ['by' => 'the slow one']));
        self::assertTrue($this->turns->finish($quick, ['by' => 'the quick one']));
        self::assertFalse($this->turns->fail($slow));
        self::assertSame(['by' => 'the quick one'], $this->row((int) $quick->id)->came_to);
    }

    #[Test]
    public function a_fault_is_on_the_record_and_goes_on_and_so_is_a_worker_that_was_killed(): void
    {
        $here = Book::ofCompany($this->company);

        try {
            $this->turns->once('watch', $here, '2026-W51', static fn (): array => throw new RuntimeException('no'));
            self::fail('the fault was kept back');
        } catch (RuntimeException) {
        }

        $this->turns->claim('guard', $here, '2026-W51');
        $this->turns->wasCutOff('guard', $here, '2026-W51');
        $this->turns->wasCutOff('guard', $here, 'never-taken');

        self::assertSame([WorkTurn::FAILED, WorkTurn::FAILED], WorkTurn::query()->withoutCompanyScope()->orderBy('id')->pluck('state')->all());
    }

    #[Test]
    public function a_turn_is_read_only_by_whoever_holds_the_company_or_the_entity_it_was_for(): void
    {
        $entity = $this->legalEntity($this->company);
        $this->turns->claim('watch', Book::ofCompany($this->company), '2026-W51');
        $this->turns->claim('watch', Book::ofCompany($this->other), '2026-W51');
        $this->turns->claim('watch', Book::ofEntity($entity), '2026-W51');
        $seen = function (Company $company): array {
            $reader = $this->userWith([], [$company->id]);
            $this->contextFor($reader);
            app(LegalEntityContext::class)->resolve($reader);

            return WorkTurn::query()->orderBy('id')->get()->map(static fn (WorkTurn $turn): array => [$turn->company_id, $turn->legal_entity_id])->all();
        };

        self::assertSame([[(int) $this->company->id, null], [null, (int) $entity->id]], $seen($this->company));
        self::assertSame([[(int) $this->other->id, null]], $seen($this->other));
    }

    private function row(int $id): WorkTurn
    {
        return WorkTurn::query()->withoutCompanyScope()->findOrFail($id);
    }
}
