<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Guard;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Strategy\Contracts\Severity;
use App\Domain\Strategy\Profile\Knowledge;
use App\Models\StrategyGuardian;
use App\Models\StrategyGuardianVersion;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/** The guardians of a company, and what somebody may set of them by themselves. */
final readonly class GuardianDesk
{
    public function __construct(private AuditLogger $audit, private Questions $questions) {}

    /**
     * All there are for this company, by the order they look in. One that was never touched watches as usual.
     *
     * @return Collection<int, StrategyGuardian>
     */
    public function of(Knowledge $who): Collection
    {
        $its = StrategyGuardian::query()->where('legal_entity_id', $who->company->id)->get()->keyBy('guardian');
        $there = $this->questions->guardiansOf($who->company);
        $missing = array_diff($there, $its->keys()->all());

        if ($missing !== []) {
            $now = now();
            StrategyGuardian::query()->insertOrIgnore(array_map(static fn (string $one): array => [
                'legal_entity_id' => $who->company->id, 'guardian' => $one, 'on_since' => $now, 'created_at' => $now, 'updated_at' => $now,
                ...array_map(static fn (mixed $value): mixed => is_array($value) ? '[]' : $value, Guardians::usual($one)), 'limits' => '{}',
            ], array_values($missing)));
            $its = StrategyGuardian::query()->where('legal_entity_id', $who->company->id)->get()->keyBy('guardian');
        }

        return self::inOrder($its->whereIn('guardian', $there));
    }

    /**
     * To read them. One that nobody set and that never looked stands there as it will begin, and is not
     * written down for being read.
     *
     * @return Collection<int, StrategyGuardian>
     */
    public function seen(Knowledge $who): Collection
    {
        $its = StrategyGuardian::query()->where('legal_entity_id', $who->company->id)->get()->keyBy('guardian');

        $there = $this->questions->guardiansOf($who->company);

        foreach (array_diff($there, $its->keys()->all()) as $one) {
            $its->put($one, (new StrategyGuardian)->forceFill(['legal_entity_id' => $who->company->id, 'guardian' => $one, 'version' => 1, 'on_since' => now(), 'limits' => [], 'struggles' => [], 'heard' => [], ...Guardians::usual($one)]));
        }

        return self::inOrder($its->whereIn('guardian', $there));
    }

    /**
     * @param  Collection<string, StrategyGuardian>  $its
     * @return Collection<int, StrategyGuardian>
     */
    private static function inOrder(Collection $its): Collection
    {
        return $its->sortBy(static fn (StrategyGuardian $one): array => [$one->priority, array_search($one->guardian, Guardians::EVERY, true)])->values()->toBase()
            ->pipe(static fn ($all): Collection => new Collection($all->all()));
    }

    public function one(Knowledge $who, string $guardian): StrategyGuardian
    {
        return $this->of($who)->firstOrFail('guardian', $guardian);
    }

    /**
     * How often it looks, whom it tells and what it may open by itself. What it finds is not changed here.
     *
     * @param  array<string, mixed>  $settings
     * @return array{0: StrategyGuardian|null, 1: list<string>}
     */
    public function set(StrategyGuardian $guardian, array $settings, string $because, User $by): array
    {
        $problems = $this->whyNot($guardian, $settings, $by);

        if ($problems !== []) {
            return [null, $problems];
        }

        return DB::transaction(function () use ($guardian, $settings, $because, $by): array {
            $held = StrategyGuardian::query()->lockForUpdate()->findOrFail($guardian->id);
            $was = Watching::settings($held);
            $changed = array_filter($settings, static fn (mixed $value, string $name): bool => $value !== $was[$name], ARRAY_FILTER_USE_BOTH);

            if ($changed === []) {
                return [null, ['nothing_changes']];
            }

            $held->forceFill([
                ...$changed, 'version' => $held->version + 1,
                ...(($changed['is_on'] ?? false) === true ? ['on_since' => now(), 'last_slot' => null] : []),
            ])->save();
            self::keepVersion($held, array_map(static fn (string $name): array => ['setting' => $name, 'was' => $was[$name], 'now' => $changed[$name]], array_keys($changed)), $because, (int) $by->id, null);
            $this->audit->log('strategy.guardian.changed', $held, array_map(static fn (string $name): array => ['from' => $was[$name], 'to' => $changed[$name]], array_combine(array_keys($changed), array_keys($changed))), actor: $by);

            return [$held, []];
        });
    }

    /** Asks for a look now. Whoever asks twice before it was made asked once. */
    public function lookNow(StrategyGuardian $guardian, User $by): void
    {
        DB::transaction(function () use ($guardian, $by): void {
            if (StrategyGuardian::query()->whereKey($guardian->id)->whereNull('asked_at')->update(['asked_at' => now(), 'asked_by' => $by->id]) > 0) {
                $this->audit->log('strategy.guardian.asked_to_look', $guardian, ['asked_at' => ['from' => null, 'to' => now()->toIso8601String()]], actor: $by);
            }
        });
    }

    /** @param  list<array{setting: string, was: mixed, now: mixed}>  $changes */
    public static function keepVersion(StrategyGuardian $guardian, array $changes, string $because, int $by, ?int $approval): void
    {
        StrategyGuardianVersion::query()->create([
            'legal_entity_id' => $guardian->legal_entity_id, 'guardian_id' => $guardian->id, 'version' => $guardian->version,
            'settings' => Watching::settings($guardian), 'changes' => $changes, 'because' => $because, 'changed_by' => $by, 'approval_id' => $approval,
        ]);
    }

    /**
     * @param  array<string, mixed>  $settings
     * @return list<string>
     */
    private function whyNot(StrategyGuardian $guardian, array $settings, User $by): array
    {
        $company = (int) $guardian->legal_entity_id;

        if (! CompanyAuthority::holdsForEntity($by, Permissions::STRATEGY_ADMINISTER, $company)) {
            return ['not_permitted'];
        }

        $told = $settings['told_to'] ?? [];
        $strangers = $told === [] ? 0 : count($told) - User::query()->whereKey($told)->where('is_active', true)->get()
            ->filter(static fn (User $one): bool => CompanyAuthority::holdsForEntity($one, Permissions::STRATEGY_VIEW, $company))->count();

        return array_values(array_filter([
            array_diff_key($settings, array_flip(Watching::SET_BY_ONE)) === [] ? null : 'goes_through_an_approval',
            isset($settings['tells_from']) && ! in_array($settings['tells_from'], Severity::ALL, true) ? 'no_such_severity' : null,
            $strangers > 0 ? 'may_not_be_told' : null,
        ]));
    }
}
