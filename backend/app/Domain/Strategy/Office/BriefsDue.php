<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Office;

use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Recurrence;
use App\Models\StrategyBrief;
use App\Models\StrategyBriefSetting;
use App\Models\StrategyCompany;
use Carbon\CarbonImmutable;

/**
 * Which briefs of a company are due at a moment: its own, on its own clock, and those people asked for, each on
 * the clock of the person. Whichever clock it is, the days a brief is about are days of the company.
 */
final readonly class BriefsDue
{
    /** @return list<array{kind: string, days: DateRange}> of the company itself, not written yet */
    public function ofTheCompany(int $company, string $zone, CarbonImmutable $now): array
    {
        $since = StrategyCompany::query()->where('legal_entity_id', $company)->value('turned_at');
        $since = $since === null ? null : CarbonImmutable::parse($since);
        $due = [];

        foreach (BriefKinds::WITH_A_RHYTHM as $kind) {
            $turn = Recurrence::turn($kind, $now->setTimezone($zone), $since, ...BriefKinds::rhythmOfTheCompany($kind));

            if ($turn !== null) {
                $due[] = ['kind' => $kind, 'days' => BriefKinds::days($kind, $turn->dueAt)];
            }
        }

        $written = $due === [] ? collect() : StrategyBrief::query()->whateverItNeeds()->where('legal_entity_id', $company)
            ->whereIn('slot', array_map(static fn (array $one): string => BriefKinds::slot($one['days']), $due))->get(['kind', 'slot'])
            ->mapWithKeys(static fn (StrategyBrief $one): array => [$one->kind.':'.$one->slot => true]);

        return array_values(array_filter($due, static fn (array $one): bool => ! $written->has($one['kind'].':'.BriefKinds::slot($one['days']))));
    }

    /** @return list<array{setting: StrategyBriefSetting, kind: string, slot: string, days: DateRange}> of people who were not told yet */
    public function ofPeople(int $company, string $zone, CarbonImmutable $now): array
    {
        $today = $now->setTimezone($zone)->toDateString();
        $due = [];

        foreach (StrategyBriefSetting::query()->where('legal_entity_id', $company)->with('user')->orderBy('id')->get() as $setting) {
            if ($setting->user === null || ($setting->paused_until !== null && $setting->paused_until->toDateString() >= $today)) {
                continue;
            }

            foreach (BriefSettings::rhythms($setting->rhythms) as $kind => $asks) {
                if (! $asks['is_on']) {
                    continue;
                }

                $turn = Recurrence::turn(
                    $kind, $now->setTimezone($setting->user->effectiveTimezone()), $asks['since'] === null ? null : CarbonImmutable::parse($asks['since']),
                    (int) $asks['hour'], $asks['weekday'], $asks['day'], $asks['month'],
                );

                if ($turn === null || ($setting->told[$kind] ?? null) === $turn->slot || ($kind === BriefKinds::DAILY && ! in_array($turn->dueAt->dayOfWeek, $asks['weekdays'], true))) {
                    continue;
                }

                $due[] = ['setting' => $setting, 'kind' => $kind, 'slot' => $turn->slot, 'days' => BriefKinds::days($kind, $turn->dueAt->setTimezone($zone))];
            }
        }

        return $due;
    }
}
