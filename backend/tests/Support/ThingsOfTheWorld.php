<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Fabric\Contracts\Reference;
use App\Domain\Fabric\Identity\Decision;
use App\Domain\Fabric\Identity\Matcher;
use App\Domain\Fabric\Identity\Proposed;
use App\Domain\Fabric\Identity\Things;
use App\Domain\Fabric\Intake\Persons;
use App\Models\ConnectSource;
use App\Models\FabricEntity;
use App\Models\FabricEntityLink;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** What the sources of {@see EnterpriseWorld} tell of articles, customers and orders, and what is asked about them. All of it is invented. */
trait ThingsOfTheWorld
{
    /** An article on offer. A real bar code by its check digit, of nobody. */
    private const string BAR_CODE = '9501101530003';

    /** @param  array<string, mixed>  $as */
    private function offers(ConnectSource $source, string $key, array $as = []): void
    {
        $this->takeIn($source, 'listings', [['key' => $key, 'product_key' => $key, 'name' => 'Article '.$key, 'state' => 'live', 'price' => '5', 'currency' => 'KWD', ...$as]]);
    }

    /**
     * @param  array<string, mixed>  $as
     * @param  list<array<string, mixed>>  $lines
     */
    private function sells(ConnectSource $source, string $key, array $as = [], array $lines = []): void
    {
        $this->takeIn($source, 'orders', [['key' => $key, 'number' => $key, 'placed_at' => '2026-03-02T09:00:00Z', 'state' => 'completed', 'currency' => 'KWD', 'total' => '12.500', ...$as, 'children' => ['order_lines' => $lines]]]);
    }

    private function customerOf(LegalEntity $company, string $value): string
    {
        return $this->unattended($company, fn (): string => $this->app->make(Persons::class)->digest((int) $company->id, 'customer', $value));
    }

    private function look(LegalEntity $company, string $kind): Proposed
    {
        return $this->unattended($company, fn (): Proposed => $this->app->make(Matcher::class)->propose((int) $company->id, $kind));
    }

    /** Which thing a key hangs on, by its number. */
    private function thingOf(LegalEntity $company, string $kind, ConnectSource|string $origin, string $key): ?int
    {
        return $this->unattended($company, static fn (): ?int => Things::linkedTo(new Reference($kind, $origin instanceof ConnectSource ? 'source:'.$origin->id : $origin, $key))?->id);
    }

    /** @return Collection<int, FabricEntityLink> */
    private function questions(LegalEntity $company, string $state = FabricEntityLink::PROPOSED): Collection
    {
        return $this->unattended($company, static fn (): Collection => FabricEntityLink::query()->where('state', $state)->whereNull('valid_to')->orderBy('id')->get()->toBase());
    }

    private function thing(int $id): FabricEntity
    {
        return FabricEntity::query()->withoutLegalEntityScope()->findOrFail($id);
    }

    private function decides(int $thing, string $why = 'The packs were laid side by side', ?User $by = null, ?int $lock = null): Decision
    {
        return new Decision($by ?? $this->owner, $why, $lock ?? $this->thing($thing)->lock_version);
    }

    /** @return array<string, int> which key hangs where, for every one that hangs */
    private function hanging(LegalEntity $company, string $kind): array
    {
        return DB::table('fabric_entity_links')->where('legal_entity_id', $company->id)->where('kind', $kind)->where('state', 'linked')->whereNull('valid_to')->orderBy('origin')->orderBy('key')->get()
            ->mapWithKeys(static fn (object $one): array => [$one->origin.'|'.$one->key => (int) $one->fabric_entity_id])->all();
    }
}
