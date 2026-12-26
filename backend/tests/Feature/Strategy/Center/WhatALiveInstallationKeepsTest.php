<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Center;

use App\Domain\Access\Permissions as P;
use App\Domain\Strategy\Center\StrategySwitch;
use App\Models\AppSetting;
use App\Models\LegalEntity;
use App\Models\StrategyParty;
use App\Models\StrategyProfileVersion;
use App\Models\StrategyScoreModel;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\StrategyWorld;
use Tests\TestCase;

/** The center comes to an installation that is in use. Nothing there may be lost to it, and nothing invented may arrive with it. */
final class WhatALiveInstallationKeepsTest extends TestCase
{
    use RefreshDatabase;
    use StrategyWorld;

    #[Test]
    public function the_center_arrives_empty_and_turned_off(): void
    {
        foreach ($this->tables() as $table) {
            $this->assertSame(0, DB::table($table)->count(), $table);
        }

        $this->assertNull(AppSetting::get('strategy.center'));
        $this->assertFalse(app(StrategySwitch::class)->isOn());
        $this->assertGreaterThan(5, count($this->tables()));
    }

    /**
     * Taken out and put in again beside two accounts whose companies, orders and invoices have the same
     * numbers, and two companies of the same name.
     */
    #[Test]
    public function its_tables_go_and_come_back_and_no_record_beside_them_and_no_grant_is_touched(): void
    {
        $this->openTheStrategy([P::STRATEGY_ADMINISTER]);
        $this->mirror('ours')->invoice('INV/1', '2027-01-10');
        $this->mirror('riyadh')->invoice('INV/1', '2027-01-10');
        $this->fill($this->ours);
        $this->fill($this->theirs);

        $before = $this->whatStandsBeside();
        $this->assertGreaterThan(0, $before['invoices'][0]);
        $migrations = $this->migrations();

        foreach (array_reverse($migrations) as $one) {
            $one->down();
        }

        $this->assertSame([], $this->tables());
        $this->assertSame($before, $this->whatStandsBeside());

        foreach ($migrations as $one) {
            $one->up();
        }

        $this->assertSame($before, $this->whatStandsBeside());
        $this->assertTrue($this->insider->fresh()->hasPermission(P::STRATEGY_ADMINISTER));

        // It is off for every company again, and what is written now meets nothing of before.
        $this->assertFalse(app(StrategySwitch::class)->isOnFor($this->ours));
        $this->turnFor($this->ours, true);
        $this->fill($this->ours);
        $this->fill($this->theirs);
        $this->assertSame([1, 1], [$this->unattended($this->ours, fn () => StrategyParty::query()->count()), $this->unattended($this->theirs, fn () => StrategyParty::query()->count())]);
    }

    #[Test]
    public function turning_it_off_and_on_again_leaves_every_record_as_it_was(): void
    {
        $this->openTheStrategy([P::STRATEGY_ADMINISTER]);
        $this->fill($this->ours);
        $switch = app(StrategySwitch::class);
        $rows = fn (): array => array_map(static fn (string $table): string => $table === 'strategy_companies' ? '' : (string) DB::table($table)->orderBy('id')->get(), $this->tables());
        $before = $rows();

        $this->assertSame([[], []], [$switch->turn($this->ours, false, $this->owner, 'For a while'), $switch->turn($this->ours, true, $this->owner)]);
        $this->assertSame([[], []], [$switch->turn(null, false, $this->owner, 'For a while'), $switch->turn(null, true, $this->owner)]);

        $this->assertSame($before, $rows());
        $this->assertTrue($switch->isOnFor($this->ours));
    }

    private function fill(LegalEntity $company): void
    {
        $this->unattended($company, function () use ($company): void {
            StrategyProfileVersion::make($company, [], $this->owner);
            StrategyParty::query()->create(['legal_entity_id' => $company->id, 'name' => 'Amber House', 'domain' => 'amber.example', 'address' => 'https://amber.example', 'found_by' => 'rivals', 'aliases' => [], 'identifiers' => ['vat' => '1'], 'markets' => [], 'needs' => [], 'confidence' => ['level' => 'low', 'because' => []]]);
            StrategyScoreModel::query()->create(['legal_entity_id' => $company->id, 'model' => 'brand.health', 'version' => 2, 'weights' => ['a' => '1'], 'least_coverage' => '50', 'because' => 'Ours', 'changed_by' => $this->owner->id]);
        });
    }

    /** @return array<string, array{int, string}> how many rows, and a digest of all they say */
    private function whatStandsBeside(): array
    {
        $kept = [];

        foreach ([
            'users', 'permissions', 'roles', 'permission_role', 'permission_user', 'user_company_access', 'user_company_permissions', 'user_legal_entity_access',
            'user_entity_permissions', 'companies', 'odoo_connections', 'legal_entities', 'legal_entity_companies', 'invoices', 'app_settings',
            'personal_access_tokens', 'device_tokens', 'notification_rules', 'notifications', 'ai_conversations', 'report_schedules', 'report_exports', 'audit_logs',
        ] as $table) {
            // The names of the rights of the workforce and of the connectivity center go with their tables: no older release knows them. Whoever held one is in BackToTheReleaseBeforeTest.
            $rows = DB::table($table)->when($table === 'permissions', static fn (Builder $all): Builder => $all->where('key', 'not like', 'workforce.%')->where('key', 'not like', 'enterprise.%'))->selectRaw("{$table}::text as said")->get()->pluck('said')->sort()->values();
            $kept[$table] = [$rows->count(), hash('sha256', $rows->implode('
'))];
        }

        return $kept;
    }

    /** @return list<string> */
    private function tables(): array
    {
        return array_values(array_filter(Schema::getTableListing(Schema::getCurrentSchemaName(), schemaQualified: false), static fn (string $table): bool => preg_match('/^(?:strategy|research)_/', $table) === 1));
    }

    /** @return list<Migration> every migration of the center, whichever piece it came with, and those of the workforce and of the connectivity center, which stand on it and go before it */
    private function migrations(): array
    {
        $files = [
            ...array_filter(glob(database_path('migrations/2027_06_*.php')) ?: [], static fn (string $file): bool => preg_match('/(?:strategy|research)_/', (string) file_get_contents($file)) === 1),
            ...(glob(database_path('migrations/2027_07_*.php')) ?: []),
            ...(glob(database_path('migrations/2027_08_*.php')) ?: []),
        ];

        return array_values(array_map(static fn (string $file): Migration => require $file, $files));
    }
}
