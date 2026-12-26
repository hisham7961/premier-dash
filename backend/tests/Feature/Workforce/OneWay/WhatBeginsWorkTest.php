<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\OneWay;

use App\Models\StrategyGuardian;
use App\Models\StrategyIncident;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\TheOneWay;
use Tests\TestCase;

/** Work nobody gives by hand: what is due by the clock, and what an alert of the center wakes somebody for. */
final class WhatBeginsWorkTest extends TestCase
{
    use RefreshDatabase;
    use TheOneWay;

    #[Test]
    public function a_schedule_and_an_alert_begin_work_in_their_own_office_only(): void
    {
        $this->openTheWay();
        $team = [];

        foreach (['ours', 'theirs'] as $company) {
            $team[$company] = $this->in($company, function (): array {
                $this->does('writes', 'POST', 'departments', ['keys' => ['finance']]);

                return $this->comesToWork('financial_analyst', terms: ['triggers' => ['alert_raised']]);
            });
        }

        // Each morning at eight, written as a draft and turned on as it was read.
        $schedule = $this->does('gives', 'POST', 'schedules', ['deployment' => $team['ours']['id'], 'name' => 'The month each morning', 'every' => 'day', 'at' => '08:00', 'method' => 'finance_picture', 'purpose' => 'To know what is earned']);
        self::assertSame('on', $schedule['state']);
        $this->travelTo('2026-06-09 07:59:00 Asia/Kuwait');
        $this->theClockComesBy(0);
        self::assertSame(0, DB::table('workforce_orders')->count(), 'not before its time');
        $this->theClockComesBy(2);
        $this->theClockComesBy();
        $order = DB::table('workforce_orders')->sole();
        self::assertSame([$this->here()->id, 'scheduled', $this->who('gives')->id, 'in_review'], [$order->office_id, $order->kind, $order->on_behalf_of, $order->stage]);
        $this->theyAgree('it was due');

        $this->alertIn('ours');
        $this->theClockComesBy(5);
        $this->theClockComesBy();
        $heard = DB::table('workforce_heard')->sole();
        $woken = DB::table('workforce_orders')->where('id', '<>', $order->id)->sole();
        self::assertSame([$this->here()->id, 'given', [$woken->id]], [$heard->office_id, $heard->state, json_decode($heard->orders)]);
        self::assertSame([$this->here()->id, $team['ours']['id'], 'in_review'], [$woken->office_id, $woken->deployment_id, $woken->stage]);
        $this->theyAgree('it was woken', true);
        $this->in('theirs', function (): void {
            self::assertSame([], $this->does('gives', 'GET', 'orders'));
            self::assertSame([], $this->does('gives', 'GET', 'heard'));
            $this->theyAgree('nothing began here');
        });

        // Paused, the morning after passes; the same alert is told of once however often the clock looks.
        $this->does('gives', 'POST', "schedules/{$schedule['id']}/pause", ['why' => 'The books are closed', 'seen' => $this->does('gives', 'GET', 'schedules/'.$schedule['id'])['seen']]);
        $this->travelTo('2026-06-10 08:01:00 Asia/Kuwait');
        $this->theClockComesBy();
        self::assertSame(2, DB::table('workforce_orders')->count());
    }

    private function alertIn(string $company): void
    {
        $this->pastTheDoors(function () use ($company): void {
            $its = ['legal_entity_id' => $this->{$company}->id];
            $words = ['en' => 'Sales fell', 'ar' => 'انخفضت المبيعات'];
            $guardian = StrategyGuardian::query()->create($its + ['guardian' => 'revenue', 'cadence' => 'daily', 'hour' => 7, 'look_back_days' => 28, 'horizon_days' => 90, 'rest_hours' => 6, 'quiet_days' => 14]);
            StrategyIncident::query()->create($its + [
                'guardian_id' => $guardian->id, 'guardian' => 'revenue', 'cause' => 'sales_fall', 'key' => str_repeat('a', 64), 'severity' => 'critical', 'first_severity' => 'critical', 'urgency' => 'soon', 'direction' => 'down', 'needs' => [],
                'titled' => $words, 'told' => $words, 'confidence' => ['level' => 'low', 'because' => []], 'detectors' => ['revenue_shift'], 'digest' => str_repeat('a', 64), 'on_day' => now()->toDateString(), 'opened_at' => now(), 'last_seen_at' => now(), 'last_changed_at' => now(),
            ]);
        });
    }
}
