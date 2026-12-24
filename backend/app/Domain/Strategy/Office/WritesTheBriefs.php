<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Office;

use App\Domain\Strategy\Contracts\TakesATurn;
use App\Domain\Strategy\Contracts\Turn;
use App\Domain\Strategy\Contracts\TurnTold;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\StrategyBrief;
use App\Models\StrategyBriefSetting;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Writes the briefs that are due and tells whoever asked for them, at their hour.
 *
 * What is due is read from what was written and told, and not from the slot, so a turn that was cut off is made
 * up for by the next one, and what it had done already is not done again.
 */
final readonly class WritesTheBriefs implements TakesATurn
{
    public function __construct(private BriefsDue $due, private BriefMaker $maker, private BriefTelling $telling) {}

    public function name(): string
    {
        return 'strategy.office.briefs';
    }

    public function queue(): string
    {
        return 'strategy';
    }

    public function dueSlot(LegalEntity $company, CarbonImmutable $now): ?string
    {
        $at = $now->utc();

        return $this->due->ofTheCompany($company, $now) === [] && $this->due->ofPeople($company, $now) === []
            ? null : $at->format('Y-m-d\TH:').intdiv($at->minute, 10).'0';
    }

    public function take(Turn $turn): TurnTold
    {
        $now = CarbonImmutable::now();
        $counts = ['written' => 0, 'told' => 0, 'failed' => 0];
        $written = [];

        $write = function (string $kind, $days) use ($turn, &$written): StrategyBrief {
            return $written[$kind.BriefKinds::slot($days)] ??= $this->maker->make($turn->company, $kind, $days, StrategyBrief::BY_SCHEDULE);
        };

        $jobs = [
            ...array_map(fn (array $one): \Closure => function () use ($one, $write, &$counts): void {
                $write($one['kind'], $one['days']);
                $counts['written']++;
            }, $this->due->ofTheCompany($turn->company, $now)),
            ...array_map(fn (array $one): \Closure => function () use ($one, $write, $turn, &$counts): void {
                // Asked when it is told and not when it was wished for: whoever lost the company since is passed over.
                if (BriefTelling::mayRead($one['setting']->user, (int) $turn->company->id)) {
                    $this->telling->brief($turn->company, $write($one['kind'], $one['days']), $one['setting'], $one['slot']);
                    $counts['told']++;
                }

                self::remember($one['setting'], $one['kind'], $one['slot']);
            }, $this->due->ofPeople($turn->company, $now)),
        ];

        foreach ($jobs as $job) {
            if (! $turn->hasTimeLeft()) {
                return new TurnTold(TurnTold::PARTLY, counts: $counts);
            }

            try {
                $job();
            } catch (Throwable $e) {
                report($e);
                $counts['failed']++;
            }
        }

        return new TurnTold(
            match (true) {
                $counts['failed'] > 0 => TurnTold::PARTLY,
                $jobs === [] => TurnTold::NOTHING,
                default => TurnTold::DONE,
            },
            did: $counts['written'] + $counts['told'] === 0 ? [] : [Said::of('strategy_office.did', ['written' => (string) $counts['written'], 'told' => (string) $counts['told']])],
            couldNot: $counts['failed'] === 0 ? [] : [Said::of('strategy_office.could_not', ['count' => (string) $counts['failed']])],
            counts: $counts,
        );
    }

    private static function remember(StrategyBriefSetting $setting, string $kind, string $slot): void
    {
        DB::transaction(static function () use ($setting, $kind, $slot): void {
            $its = StrategyBriefSetting::query()->whereKey($setting->id)->lockForUpdate()->first();
            $its?->forceFill(['told' => [...$its->told, $kind => $slot]])->save();
        });
    }
}
