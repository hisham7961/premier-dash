<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Costs;

use App\Domain\Access\Permissions as P;
use App\Domain\Research\Allowance;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\PursesOfRuns;
use App\Domain\Workforce\Costs\Amounts;
use App\Domain\Workforce\Costs\OfficeLedger;
use App\Domain\Workforce\Costs\PagesAndPlaces;
use App\Domain\Workforce\Costs\WhyNot;
use App\Models\AiSpend;
use App\Models\WorkforceOrder;
use App\Models\WorkforcePurse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\PaysForTheWorkforce;
use Tests\TestCase;

/** Work cut from other work stays under everything that stands above it, whoever does it and whatever they may read. */
final class LimitsOfTheWholeHoldForEveryPartTest extends TestCase
{
    use PaysForTheWorkforce;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-03-20 09:00:00');
        $this->openTheBooksOfCost();
        $this->budget($this->oursOffice, '100');
    }

    /** @return array<string, array{0: list<string>}> */
    public static function needs(): array
    {
        return ['a whole anybody may read' => [[]], 'a whole that needs a right the person lacks' => [[P::FINANCE_PLAN_CASH]]];
    }

    /** @param  list<string>  $needs */
    #[Test]
    #[DataProvider('needs')]
    public function the_money_the_project_and_the_urgency_of_the_whole_hold_for_a_piece(array $needs): void
    {
        $layla = $this->employ($this->oursOffice);
        $whole = $this->order($this->oursOffice, $layla, ['limits' => ['money' => '0.5', 'currency' => 'USD'], 'needs' => $needs, 'project_id' => 5, 'priority' => 'low']);
        $piece = $this->order($this->oursOffice, $layla, ['parent_id' => $whole->id, 'depth' => 1, 'priority' => 'urgent']);
        $acting = $this->employeeFor($this->oursOffice, $layla, $piece);

        $this->refused(fn () => $this->held($acting));
        // Four tenths of a dollar are within the half, and are written for the project of the whole.
        $row = $this->paid($acting, '0.4', 400_000);
        self::assertSame([5, [(int) $piece->id, (int) $whole->id]], [(int) $row->workforce_project_id, $row->workforce_orders]);

        // A dollar for the whole office, of which the last fifth is for urgent work. Eight tenths are there, four are taken.
        $this->budget($this->oursOffice, '1', ['when_near' => 'urgent_only']);
        $whole->update(['limits' => []]);
        $this->refused(fn () => $this->held($acting, 500_000));
        $this->held($acting, 400_000);
    }

    #[Test]
    public function a_piece_is_under_the_budget_of_every_project_it_was_cut_from(): void
    {
        $layla = $this->employ($this->oursOffice);
        $first = $this->order($this->oursOffice, $layla);
        $second = $this->order($this->oursOffice, $layla, ['parent_id' => $first->id, 'depth' => 1, 'project_id' => 77]);
        $this->budget($this->oursOffice, '0.5', ['scope' => 'project', 'target' => 77, 'limits' => ['pages' => ['month' => 3]]]);
        $without = $this->employeeFor($this->oursOffice, $layla, $this->order($this->oursOffice, $layla, ['parent_id' => $second->id, 'depth' => 2]));
        $another = $this->employeeFor($this->oursOffice, $layla, $this->order($this->oursOffice, $layla, ['parent_id' => $second->id, 'depth' => 2, 'project_id' => 78]));

        foreach ([$without, $another] as $acting) {
            $this->refused(fn () => $this->held($acting));
        }

        // Two tenths for each. Together they are four of the five there are.
        self::assertSame([77, 78], [(int) $this->paid($without, '0.2', 200_000)->workforce_project_id, (int) $this->paid($another, '0.2', 200_000)->workforce_project_id]);
        $this->refused(fn () => $this->held($another, 200_000));
        // The first of them is above the project and is not held to it.
        $this->held($this->employeeFor($this->oursOffice, $layla, $first));

        // What the project came to is told with everything that was cut from it, and each line stands under one project.
        $told = $this->inOffice($this->oursOffice, $this->owner, fn (): array => [
            app(OfficeLedger::class)->sum(app(OfficeLedger::class)->rows($this->oursOffice, 'project', 77))['total'],
            AiSpend::query()->where('workforce_project_id', 77)->count(),
        ]);
        self::assertSame(['0.400000', 1], $told);
        self::assertSame([2, 1], [$this->pagesTaken($without, 2), $this->pagesTaken($another, 2)], 'Three pages a month are for the project, however it is cut.');
    }

    #[Test]
    public function an_order_has_its_pages_once_for_all_its_runs_and_all_its_pieces(): void
    {
        $layla = $this->employ($this->oursOffice);
        $whole = $this->order($this->oursOffice, $layla, ['limits' => ['pages' => 4], 'needs' => [P::FINANCE_PLAN_CASH]]);
        $piece = $this->order($this->oursOffice, $layla, ['parent_id' => $whole->id, 'depth' => 1, 'limits' => ['pages' => 3]]);
        [$forWhole, $forPiece] = array_map(fn (WorkforceOrder $one) => $this->employeeFor($this->oursOffice, $layla, $one), [$whole, $piece]);

        // One of four for the whole, then two of the three of the piece, and one more, which is the last of both.
        self::assertSame([1, 2, 1, 0], [$this->pagesTaken($forWhole, 1), $this->pagesTaken($forPiece, 2), $this->pagesTaken($forPiece, 9), $this->pagesTaken($forWhole, 9)]);
        self::assertSame(4, (int) $this->inOffice($this->oursOffice, $this->owner, static fn () => WorkforcePurse::query()->sum('pages')));

        $next = $this->atWork($forPiece, fn () => app(PursesOfRuns::class)->open($forPiece, new Amounts('0', 'USD', tokens: 0, pages: 1, calls: 0, seconds: 0)));
        self::assertSame(WhyNot::OUT_OF_PAGES, $next->why());
    }

    /** How many pages a new run gets of those it wants. */
    private function pagesTaken(ActingFor $acting, int $wants): int
    {
        return $this->atWork($acting, static function () use ($acting, $wants): int {
            $purse = app(PursesOfRuns::class)->open($acting, new Amounts('0', 'USD', tokens: 0, pages: 0, calls: 0, seconds: 0));
            $taken = 0;

            while ($taken < $wants && app(PagesAndPlaces::class)->take(Allowance::PAGES, 1) === null) {
                $taken++;
            }

            $purse->close();

            return $taken;
        });
    }
}
