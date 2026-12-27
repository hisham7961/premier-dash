<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\WhatIf;

use App\Domain\Enterprise\WhatIf\Grounds\CommerceGround;
use App\Domain\Enterprise\WhatIf\Grounds\GroupGround;
use App\Domain\Enterprise\WhatIf\Grounds\MarketingGround;
use App\Domain\Enterprise\WhatIf\Grounds\OperationsGround;
use App\Domain\Enterprise\WhatIf\Grounds\SaasGround;
use App\Domain\Enterprise\WhatIf\Grounds\SupplyGround;
use App\Domain\Enterprise\WhatIf\Grounds\TreasuryGround;
use App\Domain\Intelligence\WhatIf\Models\ScenarioModels;
use App\Models\User;
use Illuminate\Contracts\Container\Container;

/** Which facts each model begins with, and whom its question is open to. */
final readonly class Grounds
{
    private const array ALL = [MarketingGround::class, CommerceGround::class, TreasuryGround::class, SupplyGround::class, SaasGround::class, OperationsGround::class, GroupGround::class];

    public function __construct(private Container $container) {}

    /** @return array<string, TellsAGround> by the key of its model */
    public function all(): array
    {
        $all = [];

        foreach (self::ALL as $one) {
            $ground = $this->container->make($one);
            $all[$ground->model()] = $ground;
        }

        return $all;
    }

    public function find(string $model): ?TellsAGround
    {
        return ScenarioModels::find($model) === null ? null : $this->all()[$model] ?? null;
    }

    /** @return array<string, TellsAGround> */
    public function openTo(User $reader): array
    {
        return array_filter($this->all(), static fn (TellsAGround $one): bool => $reader->firstMissing($one->permissions()) === null);
    }
}
