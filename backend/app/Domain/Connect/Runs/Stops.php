<?php

declare(strict_types=1);

namespace App\Domain\Connect\Runs;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Manifest\Manifests;
use App\Models\AppSetting;
use App\Models\ConnectAccount;
use App\Models\ConnectStop;
use App\Models\LegalEntity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The stops of reading: of one account, of a provider, of an area or of everything, in one company or for the whole installation.
 *
 * The gate asks before every single question, so nothing leaves once a stop stands. Rights that were given stay, a
 * reading under way keeps its place, and it goes on only when somebody says so or the time they named is over.
 */
final readonly class Stops
{
    /** Where the stops of the whole installation stand: of everything under `*`, otherwise by provider. */
    private const EVERYWHERE = 'enterprise.reading_stops';

    public const EVERYTHING = '*';

    public function __construct(private AuditLogger $audit, private LegalEntityContext $entities, private Manifests $manifests) {}

    /** Whether nothing may be asked of this account, for the company that holds it or for the one a source of it belongs to. */
    public function holds(ConnectAccount $account, ?int $company = null): bool
    {
        $company ??= (int) $account->legal_entity_id;

        return $this->holding([(int) $account->legal_entity_id, $company])($account, $company);
    }

    /**
     * The same question for whoever has it of many accounts: what stands is read once.
     *
     * @param  list<int>  $companies  every company that is asked about, those that hold the accounts among them
     * @return \Closure(ConnectAccount, int): bool
     */
    public function holding(array $companies): \Closure
    {
        $everywhere = $this->everywhere();
        $standing = isset($everywhere[self::EVERYTHING]) ? collect() : $this->entities->runUnscoped(static fn () => ConnectStop::query()->standing()->whereIn('legal_entity_id', array_unique($companies))
            ->get(['legal_entity_id', 'scope', 'provider', 'connect_account_id', 'area']))->toBase()->groupBy('legal_entity_id');

        return fn (ConnectAccount $account, int $company): bool => isset($everywhere[self::EVERYTHING]) || isset($everywhere[$account->provider])
            || array_any([(int) $account->legal_entity_id, $company], fn (int $one): bool => ($standing[$one] ?? collect())->contains(fn (ConnectStop $stop): bool => match ($stop->scope) {
                ConnectStop::COMPANY => true,
                ConnectStop::PROVIDER => $stop->provider === $account->provider,
                ConnectStop::ACCOUNT => (int) $stop->connect_account_id === (int) $account->id,
                ConnectStop::AREA => $this->isOf($account, (string) $stop->area),
                default => false,
            }));
    }

    /** One whose connector cannot be looked up any more is of every area: where it is not clear nothing is asked. */
    private function isOf(ConnectAccount $account, string $area): bool
    {
        try {
            return $account->origin !== ConnectAccount::FILE && $this->manifests->of($account)->area === $area;
        } catch (Refused) {
            return true;
        }
    }

    /**
     * Those of these companies all of whose reading is stopped. It is told wherever the center says that work is stopped.
     *
     * @param  list<int>  $companies
     * @return list<int>
     */
    public function among(array $companies): array
    {
        if (isset($this->everywhere()[self::EVERYTHING])) {
            return $companies;
        }

        $stopped = $companies === [] ? [] : $this->entities->runUnscoped(static fn (): array => ConnectStop::query()->standing()->where('scope', ConnectStop::COMPANY)
            ->whereIn('legal_entity_id', $companies)->distinct()->pluck('legal_entity_id')->map(intval(...))->all());

        return array_values(array_intersect($companies, $stopped));
    }

    /** @return array<string, array{why: string, since: string, until: ?string, by: int}> what is stopped for the whole installation, by provider or under `*` */
    public function everywhere(): array
    {
        return array_filter((array) AppSetting::get(self::EVERYWHERE, []), static fn (mixed $one): bool => is_array($one)
            && ($one['until'] === null || CarbonImmutable::parse($one['until'])->isFuture()));
    }

    /** Stop everything of a company, one of its accounts, or a provider or an area in it. Asked twice it is the same stop, with the later words. */
    public function stop(LegalEntity $company, ConnectAccount|string|null $what, string $why, ?CarbonImmutable $until, User $by, ?string $area = null): ConnectStop
    {
        return $this->entities->runOnly((int) $company->id, fn (): ConnectStop => DB::transaction(function () use ($company, $what, $why, $until, $by, $area): ConnectStop {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ["connect:stops:{$company->id}"]);
            $about = [
                'legal_entity_id' => (int) $company->id,
                'scope' => match (true) {
                    $area !== null => ConnectStop::AREA,
                    $what === null => ConnectStop::COMPANY,
                    is_string($what) => ConnectStop::PROVIDER,
                    default => ConnectStop::ACCOUNT,
                },
                'connect_account_id' => $what instanceof ConnectAccount ? (int) $what->id : null,
                'provider' => is_string($what) ? $what : null,
                'area' => $area,
            ];
            $said = ['why' => $why, 'until' => $until, 'stopped_by' => (int) $by->id, 'stopped_at' => now()];
            $stop = ConnectStop::query()->where($about)->whereNull('lifted_at')->first();
            $stop === null ? $stop = ConnectStop::query()->create($about + $said) : $stop->update($said);
            $this->audit->log('enterprise.runs.stopped', $stop, context: $this->facts($stop), actor: $by);

            return $stop->refresh();
        }));
    }

    /** It goes on. What was halted by it is put into the line again by whoever looks what is due. */
    public function lift(ConnectStop $stop, ?string $why, User $by): ConnectStop
    {
        return $this->entities->runOnly((int) $stop->legal_entity_id, fn (): ConnectStop => DB::transaction(function () use ($stop, $why, $by): ConnectStop {
            $now = ConnectStop::query()->lockForUpdate()->findOrFail($stop->id);

            if ($now->lifted_at === null) {
                $now->update(['lifted_at' => now(), 'lifted_by' => (int) $by->id, 'lifted_why' => $why]);
                $this->audit->log('enterprise.runs.let_go_on', $now, context: $this->facts($now), actor: $by);
            }

            return $now;
        }));
    }

    /** Stop a provider, or with none named everything, in every company there is and will be. */
    public function stopEverywhere(?string $provider, string $why, ?CarbonImmutable $until, User $by): void
    {
        $this->settle($provider, ['why' => $why, 'since' => now()->toIso8601String(), 'until' => $until?->toIso8601String(), 'by' => (int) $by->id], 'enterprise.runs.stopped_everywhere', $by);
    }

    public function liftEverywhere(?string $provider, User $by): void
    {
        $this->settle($provider, null, 'enterprise.runs.let_go_on_everywhere', $by);
    }

    /** @param  ?array{why: string, since: string, until: ?string, by: int}  $said */
    private function settle(?string $provider, ?array $said, string $action, User $by): void
    {
        DB::transaction(function () use ($provider, $said, $action, $by): void {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', [self::EVERYWHERE]);
            $stands = $this->everywhere();
            $what = $provider ?? self::EVERYTHING;

            if ($said === null && ! isset($stands[$what])) {
                return;
            }

            $stands = array_diff_key($stands, [$what => true]) + ($said === null ? [] : [$what => $said]);
            AppSetting::set(self::EVERYWHERE, $stands, 'enterprise', userId: (int) $by->id);
            $this->audit->log($action, context: ['provider' => $provider, 'until' => $said['until'] ?? null], actor: $by);
        });
    }

    /** @return array<string, mixed> what the trail says: what a person typed stands with the stop */
    private function facts(ConnectStop $stop): array
    {
        return ['legal_entity_id' => (int) $stop->legal_entity_id, 'scope' => $stop->scope, 'account' => $stop->connect_account_id, 'provider' => $stop->provider, 'area' => $stop->area, 'until' => $stop->until?->toIso8601String()];
    }
}
