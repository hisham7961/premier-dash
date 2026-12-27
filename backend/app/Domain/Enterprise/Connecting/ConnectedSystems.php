<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Connecting;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Analytics\Support\AccountInWords;
use App\Domain\Analytics\Support\ProvenanceLine;
use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Manifest\Manifests;
use App\Domain\Connect\Runs\AccountState;
use App\Domain\Connect\Runs\Coverage;
use App\Domain\Connect\Runs\Health;
use App\Domain\Connect\Runs\InWords;
use App\Domain\Connect\Runs\Its;
use App\Domain\Fabric\Contracts\Covered;
use App\Domain\Legal\EntityBooks;
use App\Models\Company;
use App\Models\ConnectAccount;
use App\Models\ConnectSource;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Everything a company is told by: its accounts at providers, the sources it was given out of an account of another
 * company, the tables somebody brings, and its books in Odoo. How each does is asked where that is known, `Health` and
 * the account of Odoo itself, and nothing of it is judged a second time.
 */
final readonly class ConnectedSystems
{
    /** What the mirror reads of the stock, by the names of its steps. */
    private const STOCK = ['quants', 'stock_moves', 'lots', 'shipments', 'warehouses', 'locations'];

    public function __construct(private LegalEntityContext $entities, private Health $health, private Its $its, private Coverage $coverage, private Manifests $manifests, private ProvenanceLine $odoo) {}

    /**
     * @param  list<int>  $companies
     * @return list<ConnectedSystem> what needs somebody first, then by its area
     */
    public function of(array $companies): array
    {
        $all = [];

        foreach (LegalEntity::query()->whereKey($companies)->orderBy('id')->get() as $company) {
            array_push($all, ...$this->inOdoo($company), ...$this->entities->runOnly((int) $company->id, fn (): array => $this->atProviders($company)));
        }

        $order = array_flip(ConnectedSystem::STATES);
        usort($all, static fn (ConnectedSystem $one, ConnectedSystem $other): int => [! $one->needsSomebody(), $one->needsSomebody() ? $order[$one->state] : $one->area, $one->name] <=> [! $other->needsSomebody(), $other->needsSomebody() ? $order[$other->state] : $other->area, $other->name]);

        return $all;
    }

    /** @return list<ConnectedSystem> */
    private function atProviders(LegalEntity $company): array
    {
        $given = ConnectSource::query()->where('legal_entity_id', $company->id)->where('state', ConnectSource::GIVEN)->orderBy('name')->get();
        $sources = $given->groupBy('connect_account_id');
        // One a source came from can be held by another company: how it does is said of the source alone, and the account is not named.
        $accounts = ConnectAccount::query()->where('legal_entity_id', $company->id)->get()->concat($this->its->accounts($given->where('held_by', '<>', $company->id)))->sortBy([['name', 'asc'], ['id', 'asc']]);
        $does = $this->health->ofAll($accounts->where('origin', '<>', ConnectAccount::FILE), $given->whereIn('connect_account_id', $accounts->where('origin', '<>', ConnectAccount::FILE)->modelKeys()));

        return $accounts->map(fn (ConnectAccount $account): ConnectedSystem => $this->told($company, $account, $does[$account->id] ?? null, $its = $sources[$account->id] ?? new Collection, collect($does[$account->id]->covered ?? $its->flatMap(fn (ConnectSource $one): array => $this->coverage->brought($one))->all())))->values()->all();
    }

    /**
     * @param  Collection<int, ConnectSource>  $sources
     * @param  Collection<int, Covered>  $covered
     */
    private function told(LegalEntity $company, ConnectAccount $account, ?AccountState $does, Collection $sources, Collection $covered): ConnectedSystem
    {
        $isOurs = (int) $account->legal_entity_id === (int) $company->id;
        [$names, $area] = $this->provider($account);
        $name = $isOurs && $account->origin !== ConnectAccount::FILE ? $account->name : $sources->pluck('name')->implode(', ');
        $read = $covered->whereNotIn('state', [Covered::NOT_READ]);
        $reached = $read->whereNotNull('to');
        $its = [
            'company' => $company, 'key' => "account-{$account->id}-{$company->id}", 'name' => $name === '' ? $account->name : $name, 'provider' => $names, 'area' => $area,
            'since' => $reached->max('from'), 'until' => $reached->count() === $read->count() ? $reached->min('to') : null,
            'link' => match (true) {
                $account->origin === ConnectAccount::FILE => '/enterprise/integrations/files',
                $isOurs => "/enterprise/integrations/accounts/{$account->id}",
                default => "/enterprise/integrations/sources/{$sources->first()?->id}",
            }.'?entity='.$company->id,
        ];

        if ($account->origin === ConnectAccount::FILE) {
            return new ConnectedSystem(...$its, state: ConnectedSystem::BY_FILE, why: $reached->isEmpty() ? self::word('no_file_yet') : null, next: $reached->isEmpty() ? self::word('bring_a_file') : null, missing: [], rightEndsAt: null);
        }

        if ($does === null || $account->isOver()) {
            return new ConnectedSystem(...$its, state: ConnectedSystem::ENDED, why: InWords::why('state_'.$account->state), next: null, missing: [], rightEndsAt: null);
        }

        return new ConnectedSystem(
            ...$its, state: $does->state, why: InWords::why($does->why), next: $does->next === null ? null : InWords::of('next', $does->next),
            missing: self::missing($read), rightEndsAt: $isOurs ? $does->evidence['right_ends_at'] : null,
        );
    }

    /**
     * @param  Collection<int, Covered>  $read
     * @return list<array{en: string, ar: string}>
     */
    private static function missing(Collection $read): array
    {
        $counts = [
            'never' => $read->where('state', Covered::NEVER)->count(),
            'holes' => $read->sum(static fn (Covered $one): int => count($one->holes)),
            'late' => $read->where('state', Covered::LATE)->count(),
            'kept_aside' => (int) $read->sum('keptAside'),
        ];

        return array_values(array_map(
            static fn (string $what, int $count): array => ['en' => trans_choice("enterprise_center.connected.missing.{$what}", $count, ['count' => $count], 'en'), 'ar' => trans_choice("enterprise_center.connected.missing.{$what}", $count, ['count' => $count], 'ar')],
            array_keys($there = array_filter($counts)), $there,
        ));
    }

    /** @return array{0: array{en: string, ar: string}, 1: string} */
    private function provider(ConnectAccount $account): array
    {
        if ($account->origin === ConnectAccount::FILE) {
            return [InWords::both('enterprise_connect.account.origin.file'), 'file'];
        }

        try {
            $manifest = $this->manifests->of($account);

            return [['en' => $manifest->names['en'], 'ar' => $manifest->names['ar']], $manifest->area];
        } catch (Refused) {
            return [['en' => $account->provider, 'ar' => $account->provider], 'other'];
        }
    }

    /**
     * The accounts at Odoo behind the books of a company, as they stand where they are kept. Only the books this reader holds.
     *
     * @return list<ConnectedSystem>
     */
    private function inOdoo(LegalEntity $company): array
    {
        $books = EntityBooks::verifiedCompanies($company);
        $held = $books === [] ? new Collection : Company::query()->with('connection')->whereKey($books)->get()->whereNotNull('connection')->groupBy('odoo_connection_id');

        return $held->map(function (Collection $its) use ($company): ConnectedSystem {
            $account = $its->first()->connection;
            $now = $this->odoo->freshness($its->pluck('id')->map(intval(...))->values()->all());
            $at = $now['data_as_of'] ?? null;
            $trouble = AccountInWords::trouble($account);
            // Called healthy because it let somebody in, and nothing was read yet: nobody can say.
            $state = $at === null && $account->health_state === 'healthy' ? 'unknown' : (string) $account->health_state;

            return new ConnectedSystem(
                "odoo-{$account->id}-{$company->id}", $company, $account->name, ['en' => 'Odoo', 'ar' => 'Odoo'], 'books', in_array($state, ConnectedSystem::STATES, true) ? $state : 'unknown',
                $trouble === null ? ($at === null ? self::word('nothing_mirrored') : null) : ['code' => 'odoo'] + $trouble['title'], match (true) {
                    $trouble === null => null,
                    // Its words lead to what stands beside them on its own page, which is not here.
                    ($trouble['category'] ?? null) === 'unknown' => self::word('look_at_odoo'),
                    default => ['code' => 'odoo'] + $trouble['fix'],
                },
                null, $at === null ? null : CarbonImmutable::parse($at), $at === null ? [] : self::stockMissing($now), null, '/admin/odoo',
            );
        })->values()->all();
    }

    /**
     * The stock is read on its own rhythm beside the books, so its own delay is said by its name.
     *
     * @param  array{stale_models: list<string>, failing_models: list<string>, never_synced_models: list<string>}  $now
     * @return list<array{en: string, ar: string}>
     */
    private static function stockMissing(array $now): array
    {
        return match (true) {
            array_intersect($now['never_synced_models'], self::STOCK) !== [] => [InWords::both('enterprise_center.connected.stock.never')],
            array_intersect([...$now['stale_models'], ...$now['failing_models']], self::STOCK) !== [] => [InWords::both('enterprise_center.connected.stock.late')],
            default => [],
        };
    }

    /** @return array{code: string, en: string, ar: string} */
    private static function word(string $code): array
    {
        return ['code' => $code] + InWords::both("enterprise_center.connected.why.{$code}");
    }
}
