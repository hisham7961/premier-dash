<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Guard;

use App\Domain\Platform\Upgrade\WorkSetAside;
use App\Domain\Strategy\Guard\Guardians;
use App\Models\StrategyIncident;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\WatchedByGuardians;
use Tests\TestCase;

/** While an older release runs, the guardians it has no name for and what they found wait beside it, and come back whole. */
final class AnOlderReleaseKnowsNoneOfItTest extends TestCase
{
    use RefreshDatabase;
    use WatchedByGuardians;

    private const TABLES = [
        'strategy_guardians', 'strategy_guardian_versions', 'strategy_guardian_proposals', 'strategy_guard_runs', 'strategy_incidents', 'strategy_findings', 'strategy_incident_steps', 'strategy_remedies',
    ];

    /** @return array<string, array{string}> */
    public static function older(): array
    {
        return ['V6' => [WorkSetAside::TO_V6], 'V5' => [WorkSetAside::TO_V5]];
    }

    #[DataProvider('older')]
    public function test_the_guardians_of_connected_areas_and_their_matters_wait_and_come_back_as_they_were(string $to): void
    {
        $this->watchFrom();
        $this->everyDay('2026-04-01', '2026-06-14', fn (string $day) => $this->sells($day, 2, $day >= '2026-06-08' ? '3.000' : '10.000', '1.000'));
        $this->turnOn('commerce');
        $this->look();
        self::assertContains('sales_fall', $this->open());
        // Somebody said of an older guardian's matter that it was not worth it: a word that release has not either.
        $this->unattended($this->ours, static fn () => StrategyIncident::query()->where('guardian', 'commerce')->update(['state' => 'closed', 'verdict' => 'not_worth_it', 'closed_at' => now()]));
        $this->artisan('premier:upgrade')->assertSuccessful();
        $before = $this->kept();

        self::assertSame(0, $this->artisanCode('premier:before-older-release --write --to='.$to));
        self::assertSame(0, DB::table('strategy_guardians')->whereIn('guardian', Guardians::CONNECTED)->count());
        self::assertSame(0, DB::table('strategy_incidents')->where(static fn ($its) => $its->whereIn('guardian', Guardians::CONNECTED)->orWhere('verdict', 'not_worth_it'))->count());
        self::assertGreaterThan(0, DB::table('strategy_guardians')->count(), 'The ones it knows go on.');

        self::assertSame(0, $this->artisanCode('premier:upgrade'));
        self::assertSame($before, $this->kept());
    }

    /** @return array<string, list<string>> */
    private function kept(): array
    {
        return array_combine(self::TABLES, array_map(static fn (string $table): array => DB::table($table)->selectRaw("to_jsonb({$table}) as said")->pluck('said')->sort()->values()->all(), self::TABLES));
    }

    private function artisanCode(string $command): int
    {
        return Artisan::call($command);
    }
}
