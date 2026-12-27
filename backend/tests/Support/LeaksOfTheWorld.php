<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Enterprise\Assurance\Leaks;
use App\Models\EnterpriseLeak;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Testing\TestResponse;

/** Orders, subscriptions and bills of an invented shop, and what seems to be missing of them. With {@see ImprovementsOfTheWorld}. */
trait LeaksOfTheWorld
{
    private function lookForIt(?LegalEntity $at = null): void
    {
        $this->app->forgetScopedInstances();
        $at ??= $this->ownBooks;
        $this->unattended($at, static fn () => app(Leaks::class)->look($at));
    }

    /** @return list<string> */
    private function leaks(?LegalEntity $of = null): array
    {
        return EnterpriseLeak::query()->withoutGlobalScopes()->where('legal_entity_id', ($of ?? $this->ownBooks)->id)->orderBy('kind')->orderBy('about_key')->get()
            ->map(static fn (EnterpriseLeak $one): string => "{$one->kind} {$one->about_key} | {$one->state}: {$one->reason} ".self::inPlain($one->exposure).' '.$one->money().($one->recovered === null || bccomp($one->recovered, '0', 6) === 0 ? '' : ', back '.self::inPlain($one->recovered)))->all();
    }

    private function leak(int $id, ?User $by = null, ?LegalEntity $at = null): TestResponse
    {
        $this->app->forgetScopedInstances();

        return $this->actingAs($by ?? $this->insider)->getJson('/api/v1/enterprise/companies/'.($at ?? $this->ownBooks)->id.'/leaks/'.$id);
    }

    /** @return array<string, mixed> */
    private function see(string $area = 'treasury', ?User $by = null, array $with = []): array
    {
        $this->app->forgetScopedInstances();
        $told = $this->actingAs($by ?? $this->insider)->getJson("/api/v1/enterprise/views/{$area}.leaks?".http_build_query(['companies' => $this->ownBooks->id, ...self::DAYS, ...$with]))->assertOk()->json('data');
        self::assertStringNotContainsString('block_failed', json_encode($told['gaps']));
        $told['blocks'] = array_column($told['blocks'], null, 'key');

        return $told;
    }

    /** @param  array<string, mixed>  $as */
    private function subscribed(array $as): void
    {
        $this->takeIn($this->at['store'], 'subscriptions', [$as + ['key' => 'sub-1', 'seen_at' => '2026-05-15T00:00:00Z', 'state' => 'active', 'started_at' => '2026-03-01T00:00:00Z', 'from_at' => '2026-05-01T00:00:00Z', 'to_at' => '2026-06-01T00:00:00Z', 'price' => '30', 'reduction' => '0', 'is_tax_inside' => true, 'currency' => 'KWD', 'every' => 'month', 'every_count' => 1]]);
    }

    /** @param  array<string, mixed>  $as */
    private function billed(string $key, string $total, ?string $from, array $as): void
    {
        $this->takeIn($this->at['store'], 'bills', [$as + ['key' => $key, 'seen_at' => '2026-05-16T06:00:00Z', 'subscription_key' => 'sub-1', 'issued_at' => '2026-05-01T08:00:00Z', 'total' => $total, 'currency' => 'KWD', 'from_day' => $from, 'to_day' => $from === null ? null : '2026-06-01']]);
    }
}
