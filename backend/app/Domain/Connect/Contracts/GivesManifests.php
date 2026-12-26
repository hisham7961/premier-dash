<?php

declare(strict_types=1);

namespace App\Domain\Connect\Contracts;

/**
 * Where manifests come from, under the tag `connect.manifests`: the folder that comes with the platform, and the
 * table of those written here (`builder`). What comes from here is checked again before it is used.
 */
interface GivesManifests
{
    /** Which accounts it answers for: `shipped` or `written`. */
    public function origin(): string;

    /** @return list<array<string, mixed>> the newest version in force of each, of those a company may use */
    public function all(?int $company = null): array;

    /** @return array<string, mixed>|null one version, also an older one an account still runs on; null for the newest asks for the one in force */
    public function find(string $provider, ?int $version, int $company): ?array;
}
