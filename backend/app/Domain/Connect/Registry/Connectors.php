<?php

declare(strict_types=1);

namespace App\Domain\Connect\Registry;

use App\Domain\Connect\Build\WrittenManifests;
use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Manifest\Manifest;
use App\Domain\Connect\Manifest\Manifests;
use App\Domain\Connect\Manifest\ShippedManifests;
use App\Models\ConnectAccount;
use App\Models\ConnectEvidence;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Every provider this platform knows of, and how far each is proven. The state is worked out each time from what
 * there is: a manifest that passes its check, a proof that names exactly this manifest, what an account of the
 * companies in scope read and a person confirmed. Nobody can type it, and another version begins anew.
 *
 * It says nothing of how a connection does: a connector can be proven and an account of it have lost its right.
 */
final readonly class Connectors
{
    public function __construct(private Manifests $manifests, private ShippedManifests $shipped, private WrittenManifests $written) {}

    /** @return array<string, Connector> by key; what is only known of comes after what is built */
    public function all(?int $company = null): array
    {
        $evidence = ConnectEvidence::query()->get(['provider', 'manifest_digest', 'kind', 'dataset', 'confirmed_at'])->groupBy('provider');
        $accounts = ConnectAccount::query()->where('state', ConnectAccount::ACTIVE)->get(['id', 'provider', 'answered_at', 'failing_since', 'failing_why'])->groupBy('provider');
        $all = [];

        foreach ($this->manifests->all($company) as ['origin' => $origin, 'manifest' => $manifest]) {
            [$state, $why] = $this->stateOf($company, $origin, $manifest, $evidence->get($manifest->key, collect()), $accounts->get($manifest->key, collect()));
            $retired = $manifest->told['retired'] ?? null;
            $all[$manifest->key] = new Connector($manifest->key, $manifest->names, $manifest->area, $origin, $state, $why, $manifest, is_array($retired) ? array_intersect_key($retired, ['en' => 1, 'ar' => 1]) : null);
        }

        foreach ($this->known() as $key => $one) {
            $all[$key] ??= new Connector($key, $one['names'], $one['area'], ConnectAccount::SHIPPED, isset($one['blocked']) ? Connector::BLOCKED : Connector::CATALOGUED, [], null, $one['blocked'] ?? $one['why'], $one['by_file'] ?? []);
        }

        return $all;
    }

    /**
     * @param  Collection<int, ConnectEvidence>  $evidence
     * @param  Collection<int, ConnectAccount>  $accounts
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function stateOf(?int $company, string $origin, Manifest $manifest, Collection $evidence, Collection $accounts): array
    {
        if ($manifest->whyRetired() !== null) {
            return [Connector::RETIRED, []];
        }

        $digest = $manifest->digest();
        $seen = $evidence->where('manifest_digest', $digest);
        $live = $seen->where('kind', ConnectEvidence::LIVE);
        $sandbox = $seen->where('kind', ConnectEvidence::SANDBOX);
        $proof = $this->triedOn($company, $origin, $manifest);
        $isTried = $proof !== null;
        // It once read, and now every account of it meets another answer than the manifest tells of: the provider has changed.
        $broken = $accounts->filter(static fn (ConnectAccount $one): bool => $one->failing_since !== null && in_array($one->failing_why, [Refused::BAD_QUESTION, Refused::NOT_AN_ANSWER, Refused::ERROR_INSIDE], true));

        return match (true) {
            ($live->isNotEmpty() || $sandbox->isNotEmpty()) && $broken->isNotEmpty() && $broken->count() === $accounts->count() => [Connector::DEGRADED, ['accounts' => $broken->count(), 'since' => $broken->min('failing_since')?->toIso8601String()]],
            $live->isNotEmpty() => [Connector::LIVE_VERIFIED, self::told($live)],
            $sandbox->isNotEmpty() => [Connector::SANDBOX_VERIFIED, self::told($sandbox)],
            $isTried => [Connector::FIXTURE_TESTED, ['answers' => $proof['answers'] ?? null]],
            default => [Connector::IMPLEMENTED, []],
        };
    }

    /**
     * @param  Collection<int, ConnectEvidence>  $evidence
     * @return array<string, mixed>
     */
    private static function told(Collection $evidence): array
    {
        return ['datasets' => $evidence->pluck('dataset')->unique()->sort()->values()->all(), 'confirmed_at' => $evidence->max('confirmed_at')?->toIso8601String()];
    }

    /**
     * The proof that exactly this manifest read the answers invented for it, or null where there is none.
     *
     * @return array{manifest: string, answers: int}|null
     */
    public function triedOn(?int $company, string $origin, Manifest $manifest): ?array
    {
        if ($origin === ConnectAccount::WRITTEN) {
            return $this->triedHere($company, $manifest);
        }

        // An older version that accounts still run on keeps its proof beside it.
        foreach ([self::proofOf($manifest->key), self::proofOf("{$manifest->key}.v{$manifest->version}")] as $at) {
            $proof = is_file($at) ? json_decode((string) file_get_contents($at), true) : null;

            if (is_array($proof) && ($proof['manifest'] ?? null) === $manifest->digest()) {
                return $proof;
            }
        }

        return null;
    }

    /** One written here is tried when an example was read by every one of its datasets as they were approved, with nothing they ask left out. @return array{manifest: string, answers: int}|null */
    private function triedHere(?int $company, Manifest $manifest): ?array
    {
        $proven = $this->written->among($company, static fn (Builder $its): ?array => $its->where('key', $manifest->key)->where('version', $manifest->version)->first(['id', 'proven'])?->proven) ?? [];

        return array_diff_key($manifest->datasets, array_filter((array) $proven, static fn (array $one): bool => $one['taken'] > 0 && ($one['without'] ?? []) === [])) === [] ? ['manifest' => $manifest->digest(), 'answers' => count((array) $proven)] : null;
    }

    /** Where it is written that the invented answers of a manifest passed, by the test that plays them. */
    public static function proofOf(string $key): string
    {
        return config('premier.connect.proof')."/{$key}.json";
    }

    /** Those the catalogue names and nobody has built. @return array<string, array{names: array{en: string, ar: string}, area: string, why?: array{en: string, ar: string}, blocked?: array{en: string, ar: string}, by_file?: list<string>}> */
    public function known(): array
    {
        $file = $this->shipped->folder.'/'.ShippedManifests::CATALOGUE.'.php';

        return is_file($file) ? require $file : [];
    }
}
