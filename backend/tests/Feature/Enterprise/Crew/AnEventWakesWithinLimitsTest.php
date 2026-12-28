<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Crew;

use App\Domain\Connect\Contracts\SaysWhetherToRead;
use App\Domain\Fabric\Events\EventDraft;
use App\Domain\Fabric\Events\EventType;
use App\Domain\Fabric\Events\Hub;
use App\Domain\Fabric\Events\Turns;
use App\Domain\Workforce\Rhythm\TriggerCatalogue;
use App\Models\WorkforceHeard;
use App\Models\WorkforceOrder;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\RhythmOfAnOffice;
use Tests\TestCase;

/** What a connected system told wakes whoever has the skill for it, so often a day and no more, and in the office of its company alone. */
final class AnEventWakesWithinLimitsTest extends TestCase
{
    use RefreshDatabase;
    use RhythmOfAnOffice;

    #[Test]
    public function a_flood_of_one_company_ends_at_the_number_of_a_day_and_wakes_nobody_elsewhere(): void
    {
        $this->openTheRhythm();
        $this->travelTo(CarbonImmutable::parse('2027-07-14 09:00', 'Asia/Kuwait'));
        $this->app->instance(SaysWhetherToRead::class, new class implements SaysWhetherToRead
        {
            public function whyNot(int $company): ?string
            {
                return null;
            }
        });
        config(['premier.workforce.heard.a_day' => 2]);
        $this->skillsDo(['settlement_check' => self::found()]);
        $this->worker($this->oursOffice, ['triggers' => [TriggerCatalogue::SOURCE_TOLD]]);
        $this->worker($this->theirsOffice, ['triggers' => [TriggerCatalogue::SOURCE_TOLD]]);

        foreach (range(1, 3) as $time) {
            app(Hub::class)->tell(new EventDraft((int) $this->ours->id, EventType::PAYOUT_SHORT, 'payout-'.$time, CarbonImmutable::now(), ['amount' => '90.000', 'currency' => 'KWD']));

            for ($nth = 0; $nth < 60 && app(Turns::class)->slice((int) $this->ours->id); $nth++);

            $this->travel(11)->minutes();
            $this->theClockLooks();
            $this->aWorkerComes();
        }

        $heard = $this->pastTheDoors(static fn () => WorkforceHeard::query()->where('trigger', TriggerCatalogue::SOURCE_TOLD)->orderBy('id')->get());
        self::assertSame([['given', null], ['given', null], ['nothing', 'enough_for_today']], $heard->map(static fn (WorkforceHeard $one): array => [$one->state, $one->why])->all());
        self::assertSame([(int) $this->oursOffice->id], $heard->map(static fn (WorkforceHeard $one): int => (int) $one->office_id)->unique()->values()->all());

        // It is the work its skill is for, and what the provider wrote is in none of it.
        $orders = $this->pastTheDoors(static fn () => WorkforceOrder::query()->whateverItNeeds()->where('about', 'like', 'heard:%')->with('task')->get());
        self::assertSame(['heard:source_told:settlement_review'], $orders->pluck('about')->unique()->values()->all());
        self::assertStringNotContainsString('90.000', $orders->toJson());
    }
}
