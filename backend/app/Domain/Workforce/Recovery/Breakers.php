<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Recovery;

use App\Domain\Ai\Gateway\Breaker;
use App\Models\WorkforceRunStep;
use Carbon\CarbonImmutable;

/**
 * What did not answer several times one after another is left in peace for a while. The one of the models is that of
 * the shared gateway. That of a skill is counted from the steps of the runs, over all offices, so that ten offices do
 * not find out ten times that the same source is down.
 */
final readonly class Breakers
{
    /** Until when nothing should be asked of what this skill rests on, or null. */
    public function closedUntil(?string $skill): ?CarbonImmutable
    {
        $model = Breaker::opensIn();
        $ends = array_filter([$model === null ? null : now()->addSeconds($model)->toImmutable(), $skill === null ? null : $this->ofASkill($skill)]);

        return $ends === [] ? null : max($ends);
    }

    /** @return array<string, CarbonImmutable> the skills that are left in peace, and until when */
    public function open(): array
    {
        $since = now()->subMinutes($this->said('minutes'))->utc();
        $skills = WorkforceRunStep::query()->whateverTheOffice()->where('ended_at', '>=', $since)->where('state', WorkforceRunStep::FAILED)->whereNotNull('skill_key')->distinct()->pluck('skill_key');

        return $skills->mapWithKeys(fn (string $key): array => [$key => $this->ofASkill($key)])->filter()->all();
    }

    private function ofASkill(string $skill): ?CarbonImmutable
    {
        $last = WorkforceRunStep::query()->whateverTheOffice()->where('skill_key', $skill)->whereNotNull('ended_at')->whereIn('state', [WorkforceRunStep::DONE, WorkforceRunStep::FAILED])
            ->where('ended_at', '>=', now()->subMinutes($this->said('minutes'))->utc())->orderByDesc('ended_at')->orderByDesc('id')->limit($this->said('failures'))->get(['state', 'ended_at']);

        if ($last->count() < $this->said('failures') || $last->contains('state', WorkforceRunStep::DONE)) {
            return null;
        }

        $until = CarbonImmutable::instance($last->first()->ended_at)->addMinutes($this->said('rest_minutes'));

        return $until->isFuture() ? $until : null;
    }

    private function said(string $what): int
    {
        return (int) config('premier.workforce.recovery.breaker_'.$what);
    }
}
