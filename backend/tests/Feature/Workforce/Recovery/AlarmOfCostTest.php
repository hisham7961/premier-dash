<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Recovery;

use App\Domain\Access\Permissions as P;
use App\Domain\Notifications\NotificationTypes;
use App\Domain\Workforce\Recovery\Alarm;
use App\Models\Notification;
use App\Models\User;
use App\Models\WorkforceOffice;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\PaysForTheWorkforce;
use Tests\TestCase;

/** Spending far above the usual reaches whoever may stop an office, and its figures only whoever may read costs. */
final class AlarmOfCostTest extends TestCase
{
    use PaysForTheWorkforce;
    use RefreshDatabase;

    #[Test]
    public function how_many_times_the_usual_a_day_has_cost_is_told_only_to_whoever_may_read_costs(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-07-14 12:00', 'Asia/Kuwait'));
        $this->openTheBooksOfCost();
        $this->budget($this->oursOffice, '1000');
        $for = $this->employeeFor($this->oursOffice, $this->employ($this->oursOffice), null, $this->owner);
        // Twenty calls at 0.70 are 14 in fourteen days, so that a usual day is 1. Today costs 11.
        $this->travel(-3)->days();
        foreach (range(1, 20) as $call) {
            $this->paid($for, '0.7');
        }
        $this->travel(3)->days();
        $this->paid($for, '11');

        $told = [];
        foreach (['stops' => [P::WORKFORCE_STOP], 'reads' => [P::WORKFORCE_STOP, P::WORKFORCE_VIEW_COSTS], 'budgets' => [P::WORKFORCE_STOP, P::WORKFORCE_MANAGE_BUDGETS]] as $who => $rights) {
            $told[$who] = $this->userWith([P::WORKFORCE_VIEW, ...$rights], [$this->books['ours']->id]);
        }
        $this->inOffice($this->oursOffice, $this->owner, static fn (WorkforceOffice $office): int => app(Alarm::class)->look($office));
        $bell = static fn (User $one): string => Notification::query()->where('user_id', $one->id)->where('type', NotificationTypes::WORKFORCE_TROUBLE)->sole()->body;
        $page = fn (User $one): array => collect($this->callAs($one, 'GET', '/api/v1/workforce/offices/'.$this->oursOffice->id.'/health')->assertOk()->json('data.alarms'))->where('key', 'cost')->map(static fn (array $is): array => [$is['count'], $is['words']['en']])->sole();

        [$plain, $figure] = ['Spending today is far above that of a usual day. Whoever may read the costs sees the figures.', 'Today has cost at least 11 times a usual day.'];
        self::assertSame(['stops' => $plain, 'reads' => $figure, 'budgets' => $figure], array_map($bell, $told));
        self::assertSame(['stops' => [null, $plain], 'reads' => [11, $figure], 'budgets' => [11, $figure]], array_map($page, $told));
    }
}
