<?php

declare(strict_types=1);

namespace App\Domain\Connect\Build;

use App\Domain\Connect\Contracts\GivesManifests;
use App\Domain\Connect\Manifest\Manifests;
use App\Models\ConnectAccount;

/**
 * Gives one description that is not in force to the reader and to the gate of a preview, and to nobody else: it is
 * handed over by hand and never tagged, so no account, run or message ever reads by it.
 *
 * @internal
 */
final readonly class Trial implements GivesManifests
{
    /** @param  array<string, mixed>  $told */
    public function __construct(private array $told, private string $origin = ConnectAccount::WRITTEN) {}

    /** @param  array<string, mixed>  $told */
    public static function of(array $told): Manifests
    {
        return new Manifests([new self($told)]);
    }

    public function origin(): string
    {
        return $this->origin;
    }

    public function all(?int $company = null): array
    {
        return [$this->told];
    }

    public function find(string $provider, ?int $version, int $company): ?array
    {
        return $provider === ($this->told['key'] ?? null) ? $this->told : null;
    }
}
