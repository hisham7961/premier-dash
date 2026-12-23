<?php

declare(strict_types=1);

namespace Tests\Feature\Platform;

use App\Domain\Platform\ErrorCapture;
use App\Models\PlatformErrorEvent;
use App\Models\PlatformErrorGroup;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

/** The single occurrences of a fault go in time. What the fault says of itself does not change. */
final class PruneFaultEventsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['platform.errors.events_per_group' => 3, 'platform.errors.quiet_group_event_days' => 30]);
    }

    #[Test]
    public function the_newest_stay_and_the_count_of_the_fault_does_not_move(): void
    {
        $this->happens(5);

        $this->artisan('premier:prune-fault-events --dry-run')->assertSuccessful();
        self::assertSame(5, PlatformErrorEvent::query()->count());

        $newest = PlatformErrorEvent::query()->orderByDesc('id')->limit(3)->pluck('id')->all();

        $this->artisan('premier:prune-fault-events')->assertSuccessful();

        self::assertEqualsCanonicalizing($newest, PlatformErrorEvent::query()->pluck('id')->all());
        self::assertSame(5, (int) PlatformErrorGroup::query()->firstOrFail()->occurrences);
    }

    #[Test]
    public function how_many_people_a_fault_reached_is_not_forgotten(): void
    {
        [$first, $second] = [User::factory()->create(), User::factory()->create()];

        // From one line of code: a fault is known again by the line that asked.
        $happens = fn (int $times, User $to) => $this->happens($times, $to);

        $happens(2, $first);
        $happens(6, $second);
        $this->artisan('premier:prune-fault-events')->assertSuccessful();

        self::assertSame(4, PlatformErrorEvent::query()->count(), 'three newest and the last one of the first person');

        $happens(1, $second);

        self::assertSame(2, (int) PlatformErrorGroup::query()->sole()->affected_users);
    }

    #[Test]
    public function only_a_fault_somebody_settled_loses_its_occurrences_by_their_age(): void
    {
        $this->happens(2);
        $this->travel(31)->days();

        $this->artisan('premier:prune-fault-events')->assertSuccessful();
        self::assertSame(2, PlatformErrorEvent::query()->count(), 'it is still open');

        PlatformErrorGroup::query()->firstOrFail()->forceFill([
            'state' => PlatformErrorGroup::RESOLVED, 'state_changed_by' => User::factory()->create()->id, 'state_changed_at' => now(),
        ])->save();

        $this->artisan('premier:prune-fault-events')->assertSuccessful();

        self::assertSame(0, PlatformErrorEvent::query()->count());
        self::assertSame(2, (int) PlatformErrorGroup::query()->firstOrFail()->occurrences);
        $this->travelBack();
    }

    private function happens(int $times, ?User $to = null): void
    {
        for ($at = 0; $at < $times; $at++) {
            app(ErrorCapture::class)->exception(new RuntimeException('The page did not answer'), user: $to);
        }
    }
}
