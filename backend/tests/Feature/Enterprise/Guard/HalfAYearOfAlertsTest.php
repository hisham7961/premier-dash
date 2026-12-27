<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Guard;

use App\Domain\Fabric\Contracts\Covered;
use App\Models\ConnectAccount;
use App\Models\StrategyGuardRun;
use App\Models\StrategyIncident;
use App\Models\StrategyIncidentStep;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\MoneyOnItsWay;
use Tests\Support\WatchedByGuardians;
use Tests\TestCase;

/**
 * Twenty six weeks of an invented company that sells with the ups and downs of an ordinary shop. Four things
 * happen to it that somebody should hear of, and three that nobody should. What was raised is counted by week, and
 * stands in docs/v7/data/guard.md. Whoever moves a limit reads here what that costs in alerts.
 */
final class HalfAYearOfAlertsTest extends TestCase
{
    use MoneyOnItsWay;
    use RefreshDatabase;
    use WatchedByGuardians;

    private const FIRST_DAY = '2025-11-10';

    /** The first Monday somebody looks. */
    private const FIRST_LOOK = '2026-01-12';

    /** What really happened: from which day, until which day, and by what it may be called. */
    private const HAPPENED = [
        'the stores sold half' => ['2026-02-02', '2026-02-15', ['sales_fall']],
        'the payment company keeps more' => ['2026-04-06', '2026-07-12', ['fee_rose', 'margin_erodes']],
        'the goods cost more' => ['2026-05-04', '2026-07-12', ['margin_erodes', 'little_left']],
        'the right to read the stores ended' => ['2026-06-08', '2026-06-14', ['source_stands_still']],
    ];

    public function test_what_was_raised_by_week_and_how_much_of_it_was_right(): void
    {
        $this->watchFrom(self::FIRST_LOOK.' 07:00:00');
        $this->only(['sources', 'marketing', 'commerce', 'treasury', 'supply', 'enterprise']);
        $this->live(self::FIRST_DAY, '2026-01-11');
        [$byWeek, $seen, $right, $wrong, $found] = [[], 0, 0, [], []];

        for ($week = 1; $week <= 26; $week++) {
            $now = CarbonImmutable::parse(self::FIRST_LOOK.' 07:00', 'Asia/Kuwait')->addWeeks($week - 1);
            $this->travelTo($now);
            // Within one transaction nothing else counts the rows, and the database would look for each of them by hand.
            DB::statement('ANALYZE');

            if ($week > 1) {
                $this->live($now->subDays(7)->toDateString(), $now->subDay()->toDateString());
            }

            $this->sourceStands($now->toDateString());
            $this->look();
            $new = $this->unattended($this->ours, static fn () => StrategyIncidentStep::query()->where('id', '>', $seen)->whereIn('step', ['opened', 'reopened', 'worse', 'part_new'])->with('incident')->orderBy('id')->get());
            $seen = $this->unattended($this->ours, static fn (): int => (int) StrategyIncidentStep::query()->max('id'));

            foreach ($new as $step) {
                $of = $this->because($step->incident, $now);
                $found[$of ?? 'nothing'] ??= $week;

                // One matter is one alert of its week. That another guardian joined is written down and rings nobody.
                if ($step->step === 'part_new' || isset($byWeek[$week][$step->incident_id])) {
                    continue;
                }

                $byWeek[$week][$step->incident_id] = $step->incident->cause.(['reopened' => ' again', 'worse' => ' graver'][$step->step] ?? '').($of === null ? ' (wrong)' : '');

                if ($of === null) {
                    $wrong[] = "{$week}: {$step->incident->cause} {$step->incident->titled['en']}";
                } else {
                    $right++;
                }
            }
        }

        $this->written($byWeek, $right, count($wrong));
        self::assertSame(array_keys(self::HAPPENED), array_values(array_intersect(array_keys(self::HAPPENED), array_keys($found))), 'Each of the four is heard of: '.json_encode($byWeek));
        // Heard of soon enough to do something: the week after its first whole week, at the latest three weeks on where a month has to tell it.
        foreach (self::HAPPENED as $what => [$from]) {
            self::assertLessThanOrEqual(3, $found[$what] - (int) CarbonImmutable::parse(self::FIRST_LOOK)->diffInWeeks(CarbonImmutable::parse($from)) - 1, $what);
        }

        // Half the sales at the same advertising leave less of each: true, and told by the first alert already.
        self::assertLessThanOrEqual(2, count($wrong), implode("\n", $wrong));
        self::assertLessThanOrEqual(3, max(array_map(count(...), $byWeek)), 'No week buries whoever reads it.');
        $states = $this->unattended($this->ours, static fn (): array => StrategyGuardRun::query()->where('guardian', 'commerce')->orderBy('slot')->pluck('state')->countBy()->all());
        self::assertEquals(['done' => 25, 'held' => 1], $states, 'In the week the stores were silent it held its tongue.');
    }

    private function because(StrategyIncident $one, CarbonImmutable $now): ?string
    {
        // What one week tells is heard on the Monday after, and what a month tells while it is in the month.
        // Of two that go by one name it is the later.
        return array_find_key(array_reverse(self::HAPPENED, true), static fn (array $its): bool => in_array($one->cause, $its[2], true) && $now->toDateString() > $its[0] && $now->subDays(28)->toDateString() <= $its[1]);
    }

    /** What an ordinary week brings: more towards its end, never twice the same, and what happened on top of it. */
    private function live(string $from, string $to): void
    {
        $this->everyDay($from, $to, function (string $day): void {
            $at = CarbonImmutable::parse($day);
            $wave = (crc32($day) % 5) - 2;
            $orders = [1 => 5, 2 => 5, 3 => 5, 4 => 6, 5 => 8, 6 => 7, 7 => 5][$at->dayOfWeekIso] + intdiv($wave, 2);
            $is = static fn (string $one): bool => $day >= self::HAPPENED[$one][0] && $day <= self::HAPPENED[$one][1];
            $orders = match (true) {
                $is('the stores sold half') => intdiv($orders, 3),
                // One day of a promotion, and the days of the two feasts, when nobody shops.
                $day === '2026-01-23' => $orders * 3,
                $day >= '2026-03-20' && $day <= '2026-03-22', $day >= '2026-05-27' && $day <= '2026-05-30' => 1,
                default => $orders,
            };
            $total = number_format(10 + $wave * 0.3, 3, '.', '');
            $this->sells($day, $orders, $total, $is('the goods cost more') ? '6.500' : '4.000');
            $this->keeps($day, $orders, $is('the payment company keeps more') ? '0.900' : '0.250', $total);
            $this->spends($day, $day, number_format(9 + $wave * 0.5, 3, '.', ''));
        });
        $this->tied($this->ours, $from, $to);
    }

    private function sourceStands(string $day): void
    {
        [$from, $to] = self::HAPPENED['the right to read the stores ended'];
        $stands = $day > $from && $day <= CarbonImmutable::parse($to)->addDay()->toDateString();
        ConnectAccount::query()->withoutLegalEntityScope()->whereKey($this->of['store']->connect_account_id)->update(['state' => $stands ? ConnectAccount::NEEDS_AUTHORITY : ConnectAccount::ACTIVE]);
        $until = CarbonImmutable::parse($from.' 23:59:59', 'Asia/Kuwait');
        $this->reads($stands ? ['store' => static fn (int $source, string $dataset): Covered => new Covered($source, $dataset, Covered::HALTED, CarbonImmutable::parse('2025-01-01'), $until, wholeAt: $until)] : []);
    }

    /** @param  array<int, list<string>>  $byWeek */
    private function written(array $byWeek, int $right, int $wrong): void
    {
        if (getenv('GUARD_WRITES') !== false) {
            $rows = array_map(static fn (int $week): string => "| {$week} | ".count($byWeek[$week] ?? []).' | '.implode(', ', $byWeek[$week] ?? []).' |', range(1, 26));
            $took = $this->unattended($this->ours, static fn () => StrategyGuardRun::query()->where('state', 'done')->get()->groupBy('guardian')->map(static fn ($its, string $which): string => $which.' '.round($its->avg('worked_ms')).' ms, '.count($its->last()->checks).' questions')->implode('; '));
            file_put_contents((string) getenv('GUARD_WRITES'), implode("\n", $rows)."\nright {$right}, wrong {$wrong}\n{$took}\n");
        }
    }
}
