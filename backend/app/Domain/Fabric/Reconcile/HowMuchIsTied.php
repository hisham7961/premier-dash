<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Reconcile;

use App\Domain\Access\EntityClock;
use App\Domain\Fabric\Contracts\Agreement as SoManyOfSoMany;
use App\Domain\Fabric\Contracts\SaysWhatAgrees;
use App\Domain\Fabric\Contracts\Span;
use App\Domain\Support\ReadOnce;
use App\Models\FabricCase;
use App\Models\FabricTieLook;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;

/**
 * How many of the things of a dataset hang together with what they should lead to, over the days that are looked at each
 * night. What has nothing it could be tied to is not among them, and a company nobody looked at yet is not said to agree.
 */
final readonly class HowMuchIsTied implements SaysWhatAgrees
{
    public function __construct(private EntityClock $clock) {}

    public function of(int $company, string $dataset, ?Span $days = null): ?SoManyOfSoMany
    {
        if (! in_array($dataset, Agreed::datasets(), true) || ! self::wasLookedAt($company)) {
            return null;
        }

        [$tied, $cannot, $all] = [0, 0, 0];

        foreach (Agreed::of($company, $dataset, $days ?? $this->nightly($company)) as $one) {
            [$tied, $cannot, $all] = [$tied + $one->tied, $cannot + $one->cannot, $all + $one->count];
        }

        return $all <= $cannot ? null : new SoManyOfSoMany($tied, $all - $cannot, $cannot);
    }

    public function withoutEvidence(int $company): ?int
    {
        return self::wasLookedAt($company)
            ? FabricCase::query()->where('legal_entity_id', $company)->whereIn('state', FabricCase::UNSETTLED)->where('reason', 'not_enough_evidence')->count() : null;
    }

    private function nightly(int $company): Span
    {
        $today = ReadOnce::of('today in '.$company, fn (): CarbonImmutable => $this->clock->today(LegalEntity::query()->findOrFail($company)));

        return new Span($today->subDays(Reconciling::NIGHTLY_DAYS), $today);
    }

    private static function wasLookedAt(int $company): bool
    {
        return ReadOnce::of('whether anything was tied in '.$company, static fn (): bool => FabricTieLook::query()->whereKey($company)->whereNotNull('looked_at')->exists());
    }
}
