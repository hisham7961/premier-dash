<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Access\Permissions as P;
use App\Domain\Enterprise\Trust\LooksAround;
use App\Domain\Fabric\Contracts\Covered;
use App\Domain\Fabric\Contracts\Taking;
use App\Domain\Fabric\Contracts\TellsHowFarASourceGoes;
use App\Domain\Strategy\Center\InsideOneCompany;
use App\Models\ConnectRun;
use App\Models\ConnectSource;
use App\Models\ConnectStream;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Sources of {@see EnterpriseWorld} whose readings, contradictions and changes are played. Everything is invented. */
trait TrustWorld
{
    /** @var array<string, ConnectSource> the sources of `$ours` */
    private array $at = [];

    private function openTheTrust(): void
    {
        $this->openTheEnterprise([
            P::ENTERPRISE_VIEW_TRUST, P::ENTERPRISE_SET_AUTHORITY, P::ENTERPRISE_VIEW_COMMERCE, P::ENTERPRISE_VIEW_CUSTOMERS, P::ENTERPRISE_VIEW_TREASURY, P::ENTERPRISE_VIEW_SUPPLY, P::ENTERPRISE_VIEW_MARKETING, P::LEGAL_VIEW,
        ]);
        $this->everythingIsReadSince('2026-01-01');
        $this->at = $this->sources($this->ours);
    }

    /** @param  array<string|int, array{0: string, 1: string, 2?: array<string, mixed>}>  $orders  by key: the day, the total and whatever else is told */
    private function sold(string|ConnectSource $source, array $orders, ?int $run = null): void
    {
        $this->takeIn($source instanceof ConnectSource ? $source : $this->at[$source], 'orders', array_map(static fn (string|int $key, array $one): array => ($one[2] ?? []) + [
            'key' => (string) $key, 'seen_at' => $one[0].'T10:00:00Z', 'placed_at' => $one[0].'T10:00:00Z', 'state' => 'completed', 'payment_state' => 'paid', 'total' => $one[1], 'currency' => 'KWD',
        ], array_keys($orders), $orders), $run === null ? null : new Taking(Taking::INCREMENTAL, 'invented', 1, $run));
    }

    /**
     * A reading of the shop that came to its end, with what it met that nobody described and what it no longer had.
     *
     * @param  array<string, int>  $words
     * @param  list<string>  $missing
     */
    private function reading(string|ConnectSource $source, string $on, array $words = [], array $missing = [], string $dataset = 'orders', int $connector = 1): int
    {
        $source = $source instanceof ConnectSource ? $source : $this->at[$source];
        $stream = ConnectStream::query()->withoutGlobalScopes()->firstOrCreate(['legal_entity_id' => $source->legal_entity_id, 'connect_source_id' => $source->id, 'dataset' => $dataset], ['is_on' => true, 'every_minutes' => 60]);

        return (int) DB::table('connect_runs')->insertGetId([
            'legal_entity_id' => $source->legal_entity_id, 'connect_source_id' => $source->id, 'connect_stream_id' => $stream->id, 'connect_account_id' => $source->connect_account_id, 'lane' => ConnectRun::NEWS, 'mode' => 'incremental',
            'state' => ConnectRun::WHOLE, 'rows_seen' => 3, 'told' => json_encode(['words' => (object) $words, 'missing' => $missing], JSON_THROW_ON_ERROR), 'manifest_version' => $connector, 'began_at' => $on.' 10:00:00+00', 'ended_at' => $on.' 10:05:00+00', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function lookAround(?LegalEntity $company = null): void
    {
        $company ??= $this->ours;
        $this->app->forgetScopedInstances();
        app(InsideOneCompany::class)->run((int) $company->id, fn () => app(LooksAround::class)->in((int) $company->id));
        $this->app->forgetScopedInstances();
    }

    /** How far each source was read, instead of what the runs would say. */
    private function readings(Covered ...$told): void
    {
        $this->app->instance(TellsHowFarASourceGoes::class, new readonly class($told) implements TellsHowFarASourceGoes
        {
            /** @param  array<Covered>  $told */
            public function __construct(private array $told) {}

            public function of(int $source, string $dataset): Covered
            {
                return array_find($this->told, static fn (Covered $one): bool => $one->source === $source && $one->dataset === $dataset) ?? new Covered($source, $dataset, Covered::NOT_READ);
            }

            public function among(array $companies, ?string $dataset = null): array
            {
                $theirs = DB::table('connect_sources')->whereIn('legal_entity_id', $companies)->pluck('id')->all();

                return array_values(array_filter($this->told, static fn (Covered $one): bool => in_array($one->source, $theirs, true) && ($dataset === null || $one->dataset === $dataset)));
            }
        });
    }

    /** Two records of the two shops are one order. */
    private function tied(string $one, string $other): void
    {
        $thing = DB::table('fabric_entities')->insertGetId(['legal_entity_id' => $this->ours->id, 'kind' => 'order', 'created_at' => now(), 'updated_at' => now()]);

        foreach (['store' => $one, 'storeTwo' => $other] as $source => $key) {
            DB::table('fabric_entity_links')->insert(['legal_entity_id' => $this->ours->id, 'kind' => 'order', 'fabric_entity_id' => $thing, 'origin' => $this->of($source), 'connect_source_id' => $this->at[$source]->id, 'key' => $key, 'state' => 'linked',
                'way' => 'person', 'rule' => 'by_hand', 'sureness' => 'certain', 'mark' => str_repeat('0', 32), 'why' => 'Invented', 'decided_by' => $this->owner->id, 'decided_at' => now()]);
        }
    }

    /** Decided by two people, without the way through the approval center. */
    private function believed(string $fact, string $source, string $from = '2026-01-01', ?string $to = null, int $version = 1): void
    {
        $id = DB::table('fabric_authorities')->insertGetId(['legal_entity_id' => $this->ours->id, 'fact' => $fact, 'version' => $version, 'from_day' => $from, 'to_day' => $to, 'is_usual' => false, 'state' => 'stands', 'because' => 'Agreed by two people', 'proposed_by' => $this->insider->id, 'decided_by' => $this->owner->id, 'decided_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('fabric_authority_voices')->insert(['legal_entity_id' => $this->ours->id, 'fabric_authority_id' => $id, 'connect_source_id' => $this->at[$source]->id]);
    }

    /** @param  array<string, array{0: string, 1: string}>  $captures  by key: the day and the amount */
    private function captured(string $source, array $captures): void
    {
        $this->takeIn($this->at[$source], 'charges', array_map(static fn (string|int $key, array $one): array => ['key' => (string) $key, 'seen_at' => $one[0].'T10:00:00Z', 'made_at' => $one[0].'T10:00:00Z', 'state' => 'captured', 'amount' => $one[1], 'currency' => 'KWD'], array_keys($captures), $captures));
    }

    /** Given to the company at this moment and not before. */
    private function givenNow(string $source): void
    {
        ConnectSource::query()->withoutGlobalScopes()->whereKey($this->at[$source]->id)->update(['given_at' => now()]);
    }

    private function of(string $source): string
    {
        return 'source:'.$this->at[$source]->id;
    }

    private function address(string $what, ?LegalEntity $company = null): string
    {
        return '/api/v1/enterprise/companies/'.($company ?? $this->ours)->id.'/trust/'.$what;
    }

    /** @return array<string, mixed> */
    private function got(string $what, ?User $reader = null, string $key = 'data'): array
    {
        $this->app->forgetScopedInstances();

        return $this->actingAs($reader ?? $this->insider)->getJson($this->address($what))->assertOk()->json($key);
    }
}
