<?php

declare(strict_types=1);

namespace App\Domain\Connect\Manifest;

use App\Domain\Connect\Contracts\GivesManifests;
use App\Domain\Connect\Contracts\Refused;
use App\Models\ConnectAccount;
use InvalidArgumentException;

/** The manifest an account runs on: exactly the version it was given, wherever it comes from, and checked before it is used. */
final class Manifests
{
    public const TAG = 'connect.manifests';

    /** @var array<string, Manifest> */
    private array $read = [];

    /** @param  iterable<GivesManifests>  $from */
    public function __construct(private readonly iterable $from) {}

    public function of(ConnectAccount $account): Manifest
    {
        $key = "{$account->origin}:{$account->provider}:{$account->manifest_version}:{$account->legal_entity_id}";

        if ($account->manifest_version === null) {
            throw new Refused(Refused::NOT_ASKED, 'manifest_gone');
        }

        // One written here can be taken out of force at any moment, so it is looked up each time.
        return $account->origin === ConnectAccount::SHIPPED
            ? $this->read[$key] ??= $this->fresh($account->origin, $account->provider, $account->manifest_version, (int) $account->legal_entity_id)
            : $this->fresh($account->origin, $account->provider, $account->manifest_version, (int) $account->legal_entity_id);
    }

    /** The version in force for a new account, or null where there is none. */
    public function newest(string $origin, string $provider, int $company): ?Manifest
    {
        foreach ($this->from as $one) {
            $told = $one->origin() === $origin ? $one->find($provider, null, $company) : null;

            if ($told !== null) {
                return Manifest::of($told);
            }
        }

        return null;
    }

    /**
     * What says that its connector is not kept up any more, or null. The last version says it, for accounts on every version:
     * one that runs on the version before could never move to a version that reads nothing.
     */
    public function retired(ConnectAccount $account): ?Manifest
    {
        $last = $this->newest($account->origin, $account->provider, (int) $account->legal_entity_id);

        return $last?->whyRetired() === null ? null : $last;
    }

    /** Where a connector of this name comes from: with the platform, or written here for this company or shared with it. */
    public function originOf(string $provider, int $company): ?string
    {
        foreach ($this->from as $one) {
            if ($one->find($provider, null, $company) !== null) {
                return $one->origin();
            }
        }

        return null;
    }

    /** @return list<array{origin: string, manifest: Manifest}> */
    public function all(?int $company = null): array
    {
        $all = [];

        foreach ($this->from as $one) {
            foreach ($one->all($company) as $told) {
                if (ManifestCheck::problems($told) === []) {
                    $all[] = ['origin' => $one->origin(), 'manifest' => Manifest::of($told)];
                }
            }
        }

        return $all;
    }

    private function fresh(string $origin, string $provider, int $version, int $company): Manifest
    {
        foreach ($this->from as $one) {
            $told = $one->origin() === $origin ? $one->find($provider, $version, $company) : null;

            if ($told === null) {
                continue;
            }

            try {
                $manifest = Manifest::of($told);
            } catch (InvalidArgumentException) {
                throw new Refused(Refused::NOT_ASKED, 'manifest_faulty');
            }

            if ($manifest->key === $provider) {
                return $manifest;
            }
        }

        throw new Refused(Refused::NOT_ASKED, 'manifest_gone');
    }
}
