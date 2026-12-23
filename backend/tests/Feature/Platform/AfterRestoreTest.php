<?php

declare(strict_types=1);

namespace Tests\Feature\Platform;

use App\Domain\Platform\Restore\KeptInRedis;
use App\Models\AuditLog;
use App\Models\DeviceToken;
use App\Models\ReportExport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Horizon\Contracts\MasterSupervisorRepository;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * What a restore leaves behind, and that somebody who was signed out does not come back with it.
 *
 * Redis is shared by whatever else runs on the machine, so nothing here looks outside a lane and a
 * prefix of its own.
 */
final class AfterRestoreTest extends TestCase
{
    use RefreshDatabase;

    private const MINE = 'after-restore-test';

    protected function setUp(): void
    {
        parent::setUp();

        config(['horizon.defaults' => ['one' => ['queue' => [self::MINE]]]]);
        $this->mock(MasterSupervisorRepository::class)->shouldReceive('all')->andReturn([]);
    }

    #[Test]
    public function without_being_told_to_it_changes_nothing(): void
    {
        [$user, $export] = $this->leftBehind();

        $this->artisan('premier:after-restore')->expectsOutputToContain('Nothing was changed')->assertSuccessful();

        self::assertSame(1, $user->tokens()->count());
        self::assertNull(DeviceToken::query()->sole()->revoked_at);
        self::assertSame(ReportExport::RUNNING, $export->refresh()->status);
        self::assertFalse(AuditLog::query()->where('action', 'platform_installation.settled_after_restore')->exists());
    }

    #[Test]
    public function every_sign_in_that_came_back_with_the_backup_is_ended(): void
    {
        [$user, $export] = $this->leftBehind();

        $this->artisan('premier:after-restore --write')->assertSuccessful();

        self::assertSame(0, $user->tokens()->count());
        self::assertNotNull(DeviceToken::query()->sole()->revoked_at);
        self::assertSame(ReportExport::FAILED, $export->refresh()->status);
        self::assertTrue(AuditLog::query()->where('action', 'platform_installation.settled_after_restore')->exists());
    }

    #[Test]
    public function while_the_workers_run_it_refuses(): void
    {
        [$user] = $this->leftBehind();
        $this->mock(MasterSupervisorRepository::class)->shouldReceive('all')->andReturn([(object) ['name' => 'one']]);

        $this->artisan('premier:after-restore --write')->assertFailed();

        self::assertSame(1, $user->tokens()->count());
    }

    #[Test]
    public function a_database_of_an_earlier_release_is_named_and_left_alone(): void
    {
        [$user] = $this->leftBehind();
        DB::table('migrations')->orderByDesc('id')->limit(1)->delete();

        $this->artisan('premier:after-restore --write')->expectsOutputToContain('of an earlier release')->assertFailed();

        self::assertSame(1, $user->tokens()->count());
    }

    #[Test]
    public function a_held_place_is_let_go_and_a_session_beside_it_is_not_taken_for_one(): void
    {
        config(['cache.default' => 'redis', 'cache.prefix' => self::MINE.'-']);
        Cache::purge('redis');

        $slot = Cache::lock('odoo:sync:1:slot:1', 60);
        $session = Cache::lock(str_repeat('a', 40), 60);
        self::assertTrue($slot->get() && $session->get());

        $kept = app(KeptInRedis::class);
        self::assertSame(1, $kept->places()['readings of an Odoo account']);
        self::assertSame(1, $kept->letGo());
        self::assertSame(0, array_sum($kept->places()));
        self::assertFalse(Cache::lock(str_repeat('a', 40), 60)->get(), 'what is not a held place was taken away with them');

        $session->release();
    }

    /** @return array{User, ReportExport} */
    private function leftBehind(): array
    {
        $user = $this->userWith([]);
        $user->createToken('a telephone');
        DB::table('device_tokens')->insert(['user_id' => $user->id, 'token' => 'invented', 'token_hash' => hash('sha256', 'invented'), 'platform' => 'ios']);

        return [$user, ReportExport::query()->create([
            'user_id' => $user->id, 'report_key' => 'invented', 'format' => 'csv', 'filters' => [],
            'status' => ReportExport::RUNNING, 'download_token' => str_repeat('b', 64),
        ])];
    }
}
