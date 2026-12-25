<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Costs;

use App\Domain\Workforce\Rhythm\TriggerCatalogue;
use App\Models\AiSpend;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\PaysForTheWorkforce;
use Tests\TestCase;

/** An employee who watches around the clock is one who starts when something happened, and not a call to a model that never ends. */
final class AnIdleOfficeCostsNothingTest extends TestCase
{
    use PaysForTheWorkforce;
    use RefreshDatabase;

    #[Test]
    public function a_day_of_watching_while_nothing_happens_asks_no_model_and_takes_no_money(): void
    {
        $this->openTheBooksOfCost();
        Http::fake();
        Http::preventStrayRequests();
        $this->budget($this->oursOffice, '50');
        // One that hears of everything there is to hear of, and may spend.
        $this->employ($this->oursOffice, ['level' => 2, 'triggers' => TriggerCatalogue::all(), 'budget' => ['day' => '5', 'currency' => 'USD']]);
        // Whatever any piece of the center put on the clock, by its command or its name.
        $clock = array_filter(app(Schedule::class)->events(), static fn (Event $one): bool => str_contains($one->command.$one->description, 'workforce'));

        foreach (range(1, 24) as $_) {
            $this->travel(1)->hours();

            foreach ($clock as $one) {
                $one->command === null ? $one->run($this->app) : $this->artisan((string) preg_replace("/^.*artisan'? /", '', $one->command))->assertSuccessful();
            }
        }

        self::assertSame([0, 0, 0], [AiSpend::query()->count(), DB::table('workforce_purses')->count(), DB::table('workforce_runs')->count()]);
        Http::assertNothingSent();
        $told = $this->callAs($this->insider, 'GET', "/api/v1/workforce/offices/{$this->oursOffice->id}/costs")->assertOk()->json('data');
        self::assertSame(['0.000000', 0], [$told['spent']['total'], $told['used']['calls']]);
        self::assertStringContainsString('فلا يُسأل أي نموذج', $told['watching']['ar']);
    }
}
