<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Office;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Strategy\Center\CompaniesInReach;
use App\Models\LegalEntity;
use App\Models\StrategyBriefSetting;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * When somebody wants which brief, in which order and language, and who is asked when they do not answer.
 *
 * Until somebody says so nobody is sent a brief: it is there to be read. Something critical is told to whoever
 * may read of it, unless they turned that off.
 */
final readonly class BriefSettings
{
    private const RHYTHM = ['is_on' => false, 'hour' => 7, 'weekdays' => null, 'weekday' => null, 'day' => null, 'month' => null, 'since' => null];

    private const FIRST = [
        BriefKinds::DAILY => ['weekdays' => [0, 1, 2, 3, 4, 5, 6]], BriefKinds::WEEKLY => ['weekday' => 0], BriefKinds::MONTHLY => ['day' => 1],
        BriefKinds::QUARTERLY => ['day' => 1, 'month' => 1], BriefKinds::ANNUAL => ['day' => 1, 'month' => 1],
    ];

    /** What a brief of a company is made of, by the names its parts speak under and a reader puts in their own order. */
    public const SECTIONS = ['books', 'guard', 'happened', 'plans', 'board', 'chances', 'rivals', 'presence', 'markets', 'look', 'know', 'officer'];

    public function __construct(private EntityClock $clock, private AuditLogger $audit) {}

    public function of(int $company, User $person): StrategyBriefSetting
    {
        return StrategyBriefSetting::query()->where('legal_entity_id', $company)->where('user_id', $person->id)->first()
            ?? new StrategyBriefSetting(['legal_entity_id' => $company, 'user_id' => $person->id, 'rhythms' => self::rhythms([]), 'told' => [], 'puts_first' => [], 'tells_from' => 'critical']);
    }

    /**
     * @param  array<string, mixed>  $rhythms
     * @return array<string, array<string, mixed>> every kind, with what was not said as it is at first
     */
    public static function rhythms(array $rhythms): array
    {
        $all = [];

        foreach (BriefKinds::WITH_A_RHYTHM as $kind) {
            $asks = [...self::RHYTHM, ...self::FIRST[$kind]];
            $all[$kind] = [...$asks, ...array_filter(array_intersect_key($rhythms[$kind] ?? [], $asks), static fn (mixed $one): bool => $one !== null)];
        }

        return $all;
    }

    /**
     * A form sends back what it was given: the day that is kept already is no news, and is taken even once it has gone.
     *
     * @param  array<string, mixed>  $said  only what changes
     * @return array{0: StrategyBriefSetting, 1: list<string>}
     */
    public function set(int $company, User $person, array $said): array
    {
        $problems = [];

        $paused = $said['paused_until'] ?? null;

        if ($paused !== null && $paused < $this->today($company) && $paused !== $this->of($company, $person)->paused_until?->toDateString()) {
            $problems[] = 'the_day_has_gone';
        }

        if (($said['stand_in_id'] ?? null) !== null && ! $this->couldStandIn($company, $person, (int) $said['stand_in_id'])) {
            $problems[] = 'nobody_who_may_see_it';
        }

        if ($problems !== []) {
            return [$this->of($company, $person), $problems];
        }

        return DB::transaction(function () use ($company, $person, $said): array {
            StrategyBriefSetting::query()->createOrFirst(['legal_entity_id' => $company, 'user_id' => $person->id], ['rhythms' => self::rhythms([])]);
            $setting = StrategyBriefSetting::query()->where('legal_entity_id', $company)->where('user_id', $person->id)->lockForUpdate()->firstOrFail();
            $before = $setting->only(['rhythms', 'puts_first', 'language', 'tells_from', 'answer_within_hours', 'stand_in_id', 'paused_until']);
            $was = $setting->rhythms;

            if (isset($said['rhythms'])) {
                $now = self::rhythms(array_replace_recursive($was, array_map(static fn (array $one): array => array_diff_key($one, ['since' => null, 'weekdays' => null]), $said['rhythms'])));

                foreach ($now as $kind => $one) {
                    $now[$kind]['weekdays'] = isset($said['rhythms'][$kind]['weekdays']) ? array_values(array_unique($said['rhythms'][$kind]['weekdays'])) : ($was[$kind]['weekdays'] ?? $one['weekdays']);
                    // What fell due on a day before somebody asked for it is not made up for.
                    $now[$kind]['since'] = ! $one['is_on'] ? null : (($was[$kind]['is_on'] ?? false) ? $was[$kind]['since'] : now()->utc()->toIso8601String());
                }

                $setting->rhythms = $now;
            }

            $setting->forceFill(array_intersect_key($said, array_flip(['puts_first', 'language', 'tells_from', 'answer_within_hours', 'stand_in_id', 'paused_until'])))->save();
            $this->audit->logChange('strategy.brief_settings.changed', $setting, $before, $person);

            return [$setting->refresh(), []];
        });
    }

    /** Until when nobody writes to them. A pause that is over is none. */
    public function pausedUntil(StrategyBriefSetting $setting): ?string
    {
        $day = $setting->paused_until?->toDateString();

        return $day === null || $day < $this->today((int) $setting->legal_entity_id) ? null : $day;
    }

    private function today(int $company): string
    {
        return $this->clock->today(LegalEntity::query()->findOrFail($company))->toDateString();
    }

    /**
     * Whoever could be asked in somebody's place: people who may read of this company in the center.
     *
     * @return list<array{id: int, name: string}>
     */
    public function people(int $company, User $but): array
    {
        return array_values(BriefTelling::readersOf($company)->where('id', '!=', $but->id)->sortBy('name')
            ->map(static fn (User $one): array => ['id' => (int) $one->id, 'name' => $one->name])->all());
    }

    private function couldStandIn(int $company, User $person, int $other): bool
    {
        $one = User::query()->find($other);

        return $one !== null && $other !== (int) $person->id && $one->is_active && CompaniesInReach::whyNot($one, $company) === null
            && CompanyAuthority::holdsForEntity($one, Permissions::STRATEGY_VIEW, $company);
    }
}
