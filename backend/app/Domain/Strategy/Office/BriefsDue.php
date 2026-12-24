<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Office;

use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Recurrence;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Models\LegalEntity;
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
    public function __construct(private FiguresOfTheDays $figures, private CompanyKnowledge $knowledge) {}

    /**
     * Of the company itself: not written at its hour or since, or written before the books were read that are there by now.
     *
     * @return list<array{kind: string, days: DateRange, at: CarbonImmutable}>
     */
    public function ofTheCompany(int $company, string $zone, CarbonImmutable $now): array
    {
        $since = StrategyCompany::query()->where('legal_entity_id', $company)->value('turned_at');
        $since = $since === null ? null : CarbonImmutable::parse($since);
        $due = [];

        foreach (BriefKinds::WITH_A_RHYTHM as $kind) {
            $turn = Recurrence::turn($kind, $now->setTimezone($zone), $since, ...BriefKinds::rhythmOfTheCompany($kind));

            if ($turn !== null) {
                $due[] = ['kind' => $kind, 'days' => BriefKinds::days($kind, $turn->dueAt), 'at' => $turn->dueAt];
            }
        }

        // The last edition of each. What it says is read only where it says that a figure waits.
        $written = $due === [] ? collect() : StrategyBrief::query()->whateverItNeeds()->where('legal_entity_id', $company)
            ->whereIn('slot', array_map(static fn (array $one): string => BriefKinds::slot($one['days']), $due))->orderBy('edition')
            ->select(['id', 'kind', 'slot', 'made_at'])->selectRaw("jsonb_path_exists(sections, '$[*].facts[*].waits[*]') as is_waiting")->get()
            ->keyBy(static fn (StrategyBrief $one): string => $one->kind.':'.$one->slot);

        return array_values(array_filter($due, function (array $one) use ($written, $company): bool {
            $last = $written->get($one['kind'].':'.BriefKinds::slot($one['days']));

            return $last === null || $last->made_at->lessThan($one['at']) || ($last->getAttribute('is_waiting') && $this->figures->mayTellMore(
                $this->knowledge->of(LegalEntity::query()->findOrFail($company)), StrategyBrief::query()->whateverItNeeds()->whereKey($last->id)->value('sections'), $one['days'],
            ));
        }));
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

                // The days somebody means go by their own calendar, and are days of the company: it waits until they are over there too.
                $days = BriefKinds::days($kind, $turn->dueAt);

                if ($days->endDate() < $today) {
                    $due[] = ['setting' => $setting, 'kind' => $kind, 'slot' => $turn->slot, 'days' => $days];
                }
            }
        }

        return $due;
    }
}
