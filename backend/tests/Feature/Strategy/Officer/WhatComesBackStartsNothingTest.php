<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Officer;

use App\Domain\Strategy\Discovery\GoesOnLooking;
use App\Domain\Strategy\Officer\Duties;
use App\Domain\Strategy\Officer\Pausing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\OfficerWorld;
use Tests\Support\RestoresFromACopy;
use Tests\TestCase;

/** A company put back from a copy of forty days ago, whose center somebody turns on again, and what a stop leaves of a pause. */
final class WhatComesBackStartsNothingTest extends TestCase
{
    use OfficerWorld;
    use RefreshDatabase;
    use RestoresFromACopy;

    #[Test]
    public function after_a_restore_the_adviser_is_stopped_until_a_new_mandate_and_neither_old_work_nor_an_old_yes_is_taken_up(): void
    {
        Storage::fake('local');
        $this->openTheOfficer();
        $this->piece('strategy.rivals.read');
        $this->piece('strategy.chances.look');
        $this->mandate(['duties' => [Duties::PUBLIC_RESEARCH => 'off', Duties::OPPORTUNITY_DISCOVERY => 'asks']]);
        $this->tick();
        self::assertSame('waits_for_a_yes', $this->states()['strategy.chances.look']);
        // Somebody had said yes to it, and no worker had come to it yet.
        DB::table('strategy_officer_steps')->where('part', 'strategy.chances.look')->update(['answered_by' => $this->second->id, 'answered_at' => now()]);
        $its = ['legal_entity_id' => $this->ours->id];
        DB::table('strategy_research_runs')->insert($its + [
            'kind' => 'competitor', 'aim' => json_encode(['kind' => 'competitor']), 'aim_digest' => str_repeat('a', 64), 'asked_on' => '2027-06-01', 'state' => 'waiting', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $opens = array_map(static fn (string $table): array => [$table, DB::table($table)->where($its)->get()->map(static fn (object $row): array => (array) $row)->all()], ['legal_entity_companies', 'user_legal_entity_access']);
        $this->takeACopy();
        $this->lose($this->ours->id);
        $this->travel(40)->days();

        [$code, $said] = $this->restoreEntity($this->ours->id, ['--write' => true, '--by' => $this->owner->email]);

        self::assertSame(0, $code, $said);
        self::assertStringContainsString('has its adviser stopped (1)', $said);
        self::assertSame(['stopped'], DB::table('strategy_research_runs')->where($its)->pluck('state')->all());
        self::assertSame(['stopped'], DB::table('strategy_officer_runs')->where($its)->pluck('state')->all());
        $step = DB::table('strategy_officer_steps')->where($its)->where('part', 'strategy.chances.look')->sole();
        self::assertSame(['left_out', 'it_was_stopped', null, null], [$step->state, $step->why, $step->answered_by, $step->answered_at]);

        // A person ties it to its company and lets people in again, and turns the center on.
        foreach ($opens as [$table, $rows]) {
            DB::table($table)->insertOrIgnore($rows);
        }

        $this->turnFor($this->ours, true);
        $this->worked = [];
        $this->tick();

        self::assertSame([], $this->worked);
        self::assertNull($this->unattended($this->ours, fn (): ?string => app(GoesOnLooking::class)->dueSlot($this->ours, now()->toImmutable())));
        $told = $this->callAs($this->insider, 'GET', $this->officer())->assertOk()->json('data');
        self::assertSame(['stopped', true, false], [$told['state'], $told['may']['propose'], $told['may']['resume']]);

        // With a mandate approved anew it goes on, and by that one.
        $this->mandate(['duties' => [Duties::PUBLIC_RESEARCH => 'off', Duties::OPPORTUNITY_DISCOVERY => 'asks']]);
        $this->tick();
        self::assertSame([], $this->worked);
        self::assertSame(1, DB::table('strategy_officer_steps')->where($its)->where('part', 'strategy.chances.look')->where('state', 'waits_for_a_yes')->count());
    }

    #[Test]
    public function without_a_mandate_in_the_copy_the_usual_one_holds_as_before(): void
    {
        Storage::fake('local');
        $this->openTheOfficer();
        $this->takeACopy();
        $this->lose($this->ours->id);

        [$code, $said] = $this->restoreEntity($this->ours->id, ['--write' => true, '--by' => $this->owner->email]);

        self::assertSame(0, $code, $said);
        self::assertSame([false, false], array_map(fn (string $column): bool => DB::table('strategy_companies')->where('legal_entity_id', $this->ours->id)->value($column), ['is_on', 'is_stopped']));
    }

    #[Test]
    public function a_pause_set_before_a_stop_holds_after_the_new_mandate_until_it_is_taken_off_or_its_day_comes(): void
    {
        $this->openTheOfficer();
        $this->piece('strategy.chances.look');
        $pausing = app(Pausing::class);
        $as = fn (\Closure $act): mixed => $this->unattended($this->ours, $act);
        self::assertSame([], $as(fn (): array => $pausing->pause($this->ours->id, null, 'We move house', $this->insider)));
        self::assertSame([], $as(fn (): array => $pausing->stop($this->ours->id, 'Not like this', $this->insider)));

        $this->mandate();
        $this->tick();

        self::assertSame([], $this->worked);
        $told = $this->callAs($this->insider, 'GET', $this->officer())->assertOk()->json('data');
        self::assertSame(['paused', 'We move house', '2027-06-01T09:00:00+00:00', true], [$told['state'], $told['pause']['because'], $told['pause']['since'], $told['may']['resume']]);
        self::assertSame([], $as(fn (): array => $pausing->goOn($this->ours->id, $this->insider)));
        $this->tick();
        self::assertSame(['strategy.chances.look'], $this->worked);

        // One whose last day has gone by while it was stopped is over.
        self::assertSame([], $as(fn (): array => $pausing->pause($this->ours->id, '2027-06-02', 'Two days', $this->insider)));
        self::assertSame([], $as(fn (): array => $pausing->stop($this->ours->id, null, $this->insider)));
        $this->travel(5)->days();
        $this->mandate();
        self::assertNotContains($this->callAs($this->insider, 'GET', $this->officer())->assertOk()->json('data.state'), ['paused', 'stopped']);
    }
}
