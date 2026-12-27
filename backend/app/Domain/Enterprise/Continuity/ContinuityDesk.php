<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Continuity;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\EntityClock;
use App\Domain\Fabric\Identity\DecisionRefused;
use App\Domain\Fabric\Reconcile\OneAtATime;
use App\Domain\Legal\Risk\RiskRegister;
use App\Models\EnterpriseDependency;
use App\Models\EnterpriseEssential;
use App\Models\LegalEntity;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** The only place where a person writes down what a company hangs on, says yes or no to what the center proposes, and opens a risk over it. Nothing here switches, orders or writes anything outside. */
final readonly class ContinuityDesk
{
    public function __construct(private AuditLogger $audit, private EntityClock $clock, private RiskRegister $risks) {}

    /**
     * @param  array{kind: string, name: string, weight?: ?string, share_of?: ?string, share?: ?string, bears_minutes?: ?int, note?: ?string}  $said
     *
     * @throws DecisionRefused
     */
    public function record(LegalEntity $company, array $said, User $by): EnterpriseEssential
    {
        return $this->alone($company, function () use ($company, $said, $by): EnterpriseEssential {
            // The same name twice would part what hangs on it in two.
            EnterpriseEssential::query()->where('legal_entity_id', $company->id)->where('kind', $said['kind'])->where('state', '<>', EnterpriseEssential::DROPPED)->whereRaw('lower(name) = lower(?)', [$said['name']])->exists() && throw new DecisionRefused('is_there_already', 409);
            $one = new EnterpriseEssential(['legal_entity_id' => $company->id, 'kind' => $said['kind'], 'key' => 'own:'.Str::lower((string) Str::ulid()), 'name' => $said['name'], 'state' => EnterpriseEssential::STANDS, 'told_by' => 'person', 'recorded_by' => $by->id, 'decided_by' => $by->id, 'decided_at' => now()]);
            $one->fill($this->said($company, $one, $said, $by))->save();
            $this->audit->log('enterprise.essential.recorded', $one, [], ['kind' => $one->kind], $by);

            return $one->refresh();
        });
    }

    /**
     * What somebody says of a thing: its weight, how much hangs on it, how long the work bears its absence.
     *
     * @param  array{name?: string, weight?: ?string, share_of?: ?string, share?: ?string, bears_minutes?: ?int, note?: ?string}  $said  what is not named stays
     *
     * @throws DecisionRefused
     */
    public function say(LegalEntity $company, int $thing, int $version, array $said, User $by): EnterpriseEssential
    {
        return $this->alone($company, function () use ($company, $thing, $version, $said, $by): EnterpriseEssential {
            $one = $this->seen(EnterpriseEssential::query(), $company, $thing, $version);
            $one->state === EnterpriseEssential::STANDS || throw new DecisionRefused('not_confirmed_yet');
            // The usual work has its name in both languages.
            str_starts_with($one->key, 'work:') || ! isset($said['name']) || $one->fill(['name' => $said['name']]);
            $one->fill($this->said($company, $one, $said, $by))->forceFill(['lock_version' => $version + 1])->save();
            $this->audit->log('enterprise.essential.changed', $one, [], ['kind' => $one->kind, 'parts' => array_keys($said)], $by);

            return $one->refresh();
        });
    }

    /**
     * Yes or no to several at once, each as it was seen: things, and what is between them. A tie whose side was never
     * confirmed cannot be.
     *
     * @param  array<int, int>  $things  the version that was seen by number
     * @param  array<int, int>  $ties
     *
     * @throws DecisionRefused
     */
    public function decide(LegalEntity $company, array $things, array $ties, bool $isYes, User $by): void
    {
        $this->alone($company, function () use ($company, $things, $ties, $isYes, $by): void {
            $state = ['state' => $isYes ? EnterpriseEssential::STANDS : EnterpriseEssential::DROPPED, 'decided_by' => $by->id, 'decided_at' => now()];

            foreach ($things as $id => $version) {
                $one = $this->seen(EnterpriseEssential::query(), $company, $id, $version);

                if (! $isYes) {
                    $one->plans()->whereNull('ended_at')->exists() && throw new DecisionRefused('a_plan_stands', 409);
                }

                $one->forceFill($state + ['lock_version' => $version + 1])->save();
                $this->audit->log($isYes ? 'enterprise.essential.confirmed' : 'enterprise.essential.dropped', $one, [], ['kind' => $one->kind], $by);
            }

            foreach ($ties as $id => $version) {
                $tie = $this->seen(EnterpriseDependency::query(), $company, $id, $version);
                $sides = EnterpriseEssential::query()->where('legal_entity_id', $company->id)->whereKey([$tie->essential_id, $tie->on_essential_id])->where('state', EnterpriseEssential::STANDS)->count();
                ! $isYes || $sides === 2 || throw new DecisionRefused('a_side_is_not_confirmed');
                $tie->forceFill($state + ['lock_version' => $version + 1])->save();
                $this->audit->log($isYes ? 'enterprise.dependency.confirmed' : 'enterprise.dependency.dropped', $tie, [], ['how' => $tie->how], $by);
            }
        });
    }

    /**
     * The first needs the second, or the second could do its work. Said again it is said anew, also where it was dropped.
     *
     * @throws DecisionRefused
     */
    public function tie(LegalEntity $company, int $thing, int $on, string $how, ?string $readiness, ?string $because, User $by): EnterpriseDependency
    {
        return $this->alone($company, function () use ($company, $thing, $on, $how, $readiness, $because, $by): EnterpriseDependency {
            $thing !== $on || throw new DecisionRefused('of_two_things');
            $both = EnterpriseEssential::query()->where('legal_entity_id', $company->id)->whereKey([$thing, $on])->get();
            $both->count() === 2 || throw new DecisionRefused('no_such_thing', 404);
            $both->every(static fn (EnterpriseEssential $one): bool => $one->state === EnterpriseEssential::STANDS) || throw new DecisionRefused('a_side_is_not_confirmed');
            $tie = EnterpriseDependency::query()->firstOrNew(['legal_entity_id' => $company->id, 'essential_id' => $thing, 'on_essential_id' => $on, 'how' => $how]);
            $tie->forceFill([
                'state' => EnterpriseEssential::STANDS, 'told_by' => $tie->told_by ?? 'person', 'readiness' => $how === EnterpriseDependency::INSTEAD ? $readiness ?? 'named' : null, 'because' => $because,
                'recorded_by' => $tie->recorded_by ?? $by->id, 'decided_by' => $by->id, 'decided_at' => now(), 'lock_version' => $tie->exists ? $tie->lock_version + 1 : 1,
            ])->save();
            $this->audit->log('enterprise.dependency.said', $tie, [], ['how' => $how, 'readiness' => $tie->readiness], $by);

            return $tie->refresh();
        });
    }

    /**
     * Opens a risk over a thing in the one register of risks, once. What it says is what is written down here and no more:
     * how likely it is, the person says.
     *
     * @throws DecisionRefused
     */
    public function risk(LegalEntity $company, int $thing, string $severity, string $likelihood, User $by): EnterpriseEssential
    {
        return $this->alone($company, function () use ($company, $thing, $severity, $likelihood, $by): EnterpriseEssential {
            $its = Depends::of([(int) $company->id])[(int) $company->id];
            $one = $its->things[$thing] ?? throw new DecisionRefused('no_such_thing', 404);
            $one->state === EnterpriseEssential::STANDS || throw new DecisionRefused('not_confirmed_yet');
            $one->legal_risk_id === null || throw new DecisionRefused('risk_is_there_already', 409);
            $name = Depends::named($one);
            $hanging = $its->inOneLine(array_keys($its->web->hangsOn($thing)), 10);
            $others = $its->inOneLine($its->web->instead($thing), 10);
            $words = static fn (string $in): string => implode(' ', array_filter([
                $hanging === null ? null : (string) __('enterprise_keep.risk.hangs', ['what' => $hanging->in($in)], $in),
                (string) __('enterprise_keep.risk.'.($others === null ? 'nothing_else' : 'instead'), ['what' => $others?->in($in) ?? ''], $in),
            ]));
            [$risk, $problems] = $this->risks->record([
                'legal_entity_id' => (int) $company->id, 'title' => mb_substr((string) __('enterprise_keep.risk.title', ['what' => $name->in('en')], 'en'), 0, 255), 'title_ar' => mb_substr((string) __('enterprise_keep.risk.title', ['what' => $name->in('ar')], 'ar'), 0, 255),
                'description' => $words('en'), 'description_ar' => $words('ar'), 'severity' => $severity, 'likelihood' => $likelihood, 'provenance' => 'asserted', 'detected_on' => $this->clock->today($company)->toDateString(),
            ], $by);
            $risk === null && throw new DecisionRefused('risk_not_taken');
            $one->forceFill(['legal_risk_id' => $risk->id, 'lock_version' => $one->lock_version + 1])->save();

            return $one->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $said
     * @return array<string, mixed>
     */
    private function said(LegalEntity $company, EnterpriseEssential $one, array $said, User $by): array
    {
        $kept = array_intersect_key($said, array_flip(['weight', 'note']));

        if (array_key_exists('bears_minutes', $said)) {
            $kept += ['bears_minutes' => $said['bears_minutes'], 'bears_said_by' => $said['bears_minutes'] === null ? null : $by->id];
        }

        if (array_key_exists('share', $said)) {
            $share = $said['share'];
            $of = $share === null ? null : $said['share_of'] ?? $one->share_of ?? throw new DecisionRefused('share_of_what');
            $kept += [
                'share' => $share, 'share_of' => $of, 'share_basis' => $share === null ? null : EnterpriseEssential::SAID, 'is_share_estimated' => false, 'share_from' => null,
                'share_to' => $share === null ? null : $this->clock->today($company)->toDateString(), 'share_said_by' => $share === null ? null : $by->id,
            ];
        }

        return $kept;
    }

    /**
     * @template T of EnterpriseEssential|EnterpriseDependency
     *
     * @param  Builder<T>  $query
     * @return T
     *
     * @throws DecisionRefused
     */
    private function seen(Builder $query, LegalEntity $company, int $id, int $version): EnterpriseEssential|EnterpriseDependency
    {
        $one = $query->where('legal_entity_id', $company->id)->lockForUpdate()->find($id) ?? throw new DecisionRefused('no_such_thing', 404);
        $one->lock_version === $version || throw new DecisionRefused('changed_meanwhile', 409);

        return $one;
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $does
     * @return T
     */
    private function alone(LegalEntity $company, Closure $does): mixed
    {
        return DB::transaction(static function () use ($company, $does): mixed {
            OneAtATime::forAPerson((int) $company->id);

            return $does();
        });
    }
}
