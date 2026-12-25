<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Contracts;

use App\Domain\Access\Permissions as P;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\Capabilities;
use App\Domain\Workforce\Contracts\Deliverables;
use App\Domain\Workforce\Contracts\Gates;
use App\Domain\Workforce\Contracts\Ledger;
use App\Domain\Workforce\Contracts\Purses;
use App\Domain\Workforce\Contracts\Runner;
use App\Domain\Workforce\Contracts\SkillDesk;
use App\Domain\Workforce\Contracts\StateMapping;
use App\Domain\Workforce\Contracts\Trials;
use App\Domain\Workforce\Costs\Amounts;
use App\Domain\Workforce\Missing;
use App\Domain\Workforce\Skills\Figure;
use App\Domain\Workforce\Skills\SkillDefinition;
use App\Domain\Workforce\Skills\SkillResult;
use App\Models\WorkforceDeploymentVersion;
use App\Providers\WorkforceServiceProvider;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\WorkforceWorld;
use Tests\TestCase;

/** What the pieces of the module answer one another, before the piece that answers for real is there. */
final class UntilAPieceStandsTest extends TestCase
{
    use RefreshDatabase;
    use WorkforceWorld;

    #[Test]
    public function every_contract_has_an_answer_from_the_first_day(): void
    {
        $contracts = array_map(static fn (string $file): string => 'App\\Domain\\Workforce\\Contracts\\'.basename($file, '.php'), glob(app_path('Domain/Workforce/Contracts/*.php')) ?: []);
        // A skill is one of many, and is found through their catalogue. So is what the search asks, by its tag.
        $contracts = array_values(array_diff($contracts, ['App\\Domain\\Workforce\\Contracts\\Skill', 'App\\Domain\\Workforce\\Contracts\\Searched']));

        $this->assertEqualsCanonicalizing($contracts, array_keys(WorkforceServiceProvider::UNTIL_THEN));

        foreach ($contracts as $contract) {
            $this->assertInstanceOf($contract, app($contract));
        }

        foreach (WorkforceServiceProvider::UNTIL_THEN as $contract => $answer) {
            $this->assertInstanceOf($contract, app($answer));
        }
    }

    #[Test]
    public function what_is_missing_allows_nothing_passes_nothing_and_knows_nothing(): void
    {
        $this->openTheOffices();
        $deployment = $this->employ($this->oursOffice);
        $order = $this->order($this->oursOffice, $deployment);
        $acting = ActingFor::employee($deployment, $this->insider, $this->oursOffice, [P::FINANCE_VIEW], $order);
        $of = static fn (string $contract, string $answer): object => app()->bind($contract, $answer) ?? app($contract);

        $this->assertSame([SkillResult::REFUSED, 'skills_are_not_there'], [($use = $of(SkillDesk::class, Missing\NoSkills::class)->use($acting, 'cash.outlook', []))->state, $use->why]);
        $this->assertFalse($of(Capabilities::class, Missing\NobodyDecides::class)->of($acting, 'read_records')->allowed);
        $this->assertFalse($of(Gates::class, Missing\NoGates::class)->before($acting, $order)->passed);
        $this->assertNull($of(Runner::class, Missing\NoWork::class)->begin($order, $acting)->run);
        $this->assertNull($of(Deliverables::class, Missing\NoWork::class)->passed($order));
        $this->assertSame('unknown', $of(StateMapping::class, Missing\NothingDrawn::class)->ofAnEmployee($deployment, $this->insider)->state);

        // Never tested is not failed, and nobody measured is not nought.
        $version = $this->pastTheDoors(static fn (): WorkforceDeploymentVersion => WorkforceDeploymentVersion::query()->findOrFail($deployment->version_id));
        $this->assertNull($of(Trials::class, Missing\NoAcademy::class)->last($version)->passed);
        $bill = $of(Ledger::class, Missing\NoMoney::class)->of($this->oursOffice, 'order', (int) $order->id);
        $this->assertSame([[], null, 'costs_are_not_told'], [$bill->actual, $bill->used, $bill->unknown]);

        // Work that is known to be free goes on without a budget, and nothing else does.
        $purse = $of(Purses::class, Missing\NoMoney::class)->open($acting, new Amounts);
        $this->assertTrue($purse->allows(Amounts::nothing()));
        $this->assertFalse($purse->allows(new Amounts));
        $this->assertFalse($purse->allows(new Amounts(tokens: 1, pages: 0, calls: 0)));
        $this->assertFalse($purse->allows(new Amounts('0.01', 'KWD', 0, 0, 0)));
    }

    #[Test]
    public function a_figure_has_an_amount_or_a_reason_and_a_result_that_is_not_done_says_why(): void
    {
        $label = ['en' => 'Cash', 'ar' => 'النقد'];
        $this->assertSame('12.500', (new Figure('cash', $label, '12.500', currency: 'KWD'))->toArray()['value']);
        $words = ['en' => 'Look at the cash', 'ar' => 'النظر في النقد'];

        $this->refuses(static fn () => new Figure('cash', $label, null));
        $this->refuses(static fn () => new Figure('cash', $label, '0', unknown: 'not_measured'));
        $this->refuses(static fn () => new SkillResult(SkillResult::NOTHING_FOUND));
        $this->refuses(static fn () => new Amounts('5.00'));
        $this->refuses(static fn () => new SkillDefinition('cash.outlook', 1, $words, $words, ['finance'], [], [], [], 'internal'));
        $this->refuses(static fn () => new SkillDefinition('cash.outlook', 1, $words, $words, ['finance'], [], [], [P::FINANCE_VIEW], 'internal', effect: 'publish'));
    }

    private function refuses(Closure $wrong): void
    {
        try {
            $wrong();
            $this->fail('It was let.');
        } catch (InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }
    }
}
