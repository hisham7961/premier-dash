<?php

declare(strict_types=1);

namespace App\Domain\Connect\Build;

use App\Domain\Connect\Manifest\ShippedManifests;

/**
 * What a system of the owner's own has to answer to be read here, by the kind of system. Each is a manifest of the
 * platform with a name and a version; a connector written here may begin as a copy of one. That a contract stands says
 * nothing of whether any system keeps it: that is known once one answered.
 */
final readonly class OwnContracts
{
    public const KEYS = ['own_shop', 'own_logistics', 'own_warehouse', 'supplier_portal', 'own_platform', 'own_marketing'];

    public function __construct(private ShippedManifests $shipped) {}

    /** @return array<string, array<string, mixed>> by key */
    public function all(): array
    {
        $all = [];

        foreach (self::KEYS as $key) {
            $told = $this->shipped->find($key, null, 0);
            $told === null || $all[$key] = $told;
        }

        return $all;
    }

    /** @return array<string, mixed>|null */
    public function find(string $key): ?array
    {
        return in_array($key, self::KEYS, true) ? $this->shipped->find($key, null, 0) : null;
    }
}
