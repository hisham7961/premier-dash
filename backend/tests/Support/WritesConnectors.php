<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Access\Permissions as P;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Connect\Build\Builder;
use App\Domain\Connect\Build\WrittenManifests;
use App\Domain\Connect\Manifest\Manifests;
use App\Domain\Connect\Manifest\ShippedManifests;
use App\Models\ConnectManifest;
use App\Models\ConnectProposal;
use App\Models\LegalEntity;
use App\Models\User;

/** Two people who write connectors for ours and one who approves them. Every system in it is invented. */
trait WritesConnectors
{
    private User $approver;

    private User $secondWriter;

    private function openTheBuilder(): void
    {
        $this->openTheEnterprise([P::ENTERPRISE_BUILD_CONNECTORS, P::ENTERPRISE_CONNECT]);
        $this->openTheWire();
        $this->app->instance(Manifests::class, new Manifests([new ShippedManifests(resource_path('connect')), app(WrittenManifests::class)]));
        $this->approver = $this->userWith([P::STRATEGY_VIEW, P::ENTERPRISE_VIEW, P::ENTERPRISE_APPROVE_CONNECTORS, P::ENTERPRISE_ADMINISTER, P::REPORTS_VIEW_COMBINED], [$this->books['ours']->id]);
        $this->secondWriter = $this->userWith([P::STRATEGY_VIEW, P::ENTERPRISE_VIEW, P::ENTERPRISE_BUILD_CONNECTORS, P::ENTERPRISE_APPROVE_CONNECTORS], [$this->books['ours']->id]);
    }

    private function at(string $path, ?LegalEntity $company = null): string
    {
        return '/api/v1/enterprise/companies/'.($company ?? $this->ours)->id.'/builder/'.$path;
    }

    /** What a small invented system tells: movements of stock would be too much, so it is its orders. @return array<string, mixed> */
    private static function small(): array
    {
        return [
            'names' => ['en' => 'Invented desk', 'ar' => 'مكتب مخترع'], 'area' => 'own', 'api' => ['version' => '1', 'read_on' => '2026-12-26', 'documents' => ['of' => 'https://desk.example/docs']],
            'settings' => [], 'hosts' => ['api.desk.example'],
            'auth' => ['kind' => 'bearer', 'secrets' => [['key' => 'token', 'names' => ['en' => 'Reading key', 'ar' => 'مفتاح القراءة']]], 'reads' => ['orders.read'], 'how' => ['en' => 'Ask whoever looks after the desk for a key that only reads.', 'ar' => 'اطلب من المسؤول عن المكتب مفتاحاً للقراءة فقط.']],
            'probe' => ['path' => '/v1/me', 'must' => ['id'], 'name' => 'name'], 'sources' => ['kind' => 'store', 'one' => ['key' => 'id', 'name' => 'name', 'currency' => 'currency', 'zone' => 'zone']],
            'limits' => ['every_ms' => 100, 'again_after' => 'Retry-After'],
            'datasets' => ['orders' => [
                'ask' => ['path' => '/v1/orders', 'query' => ['cursor' => '{cursor}', 'since' => '{since}', 'limit' => '{size}'], 'size' => 50], 'rows' => 'orders',
                'pages' => ['kind' => 'cursor', 'param' => 'cursor', 'next' => 'next'], 'by' => ['kind' => 'changed', 'overlap_minutes' => 10, 'as' => 'iso'], 'days' => ['back' => 30], 'every_minutes' => ['least' => 15, 'usual' => 60],
                'map' => ['key' => 'id', 'seen_at' => 'changed_at', 'number' => 'number', 'placed_at' => 'placed_at', 'state' => ['state', 'one_of' => ['open' => 'placed', 'sent' => 'shipped']], 'currency' => 'currency', 'total' => ['total', 'money']],
            ]],
        ];
    }

    /** An answer of it. @param array<string, mixed> ...$as */
    private static function answer(array ...$as): string
    {
        $row = static fn (int $nth, array $one): array => $one + ['id' => "o-{$nth}", 'number' => (string) (1000 + $nth), 'changed_at' => '2027-01-05T10:00:00Z', 'placed_at' => '2027-01-05T09:00:00Z', 'state' => 'open', 'currency' => 'KWD', 'total' => '12.500'];

        return (string) json_encode(['orders' => array_map($row, range(1, max(1, count($as))), $as ?: [[]]), 'next' => null]);
    }

    /** @param  array<string, mixed>|null  $told */
    private function written(string $name = 'desk', ?array $told = null, ?User $by = null, ?LegalEntity $company = null): ConnectProposal
    {
        [$told, $by, $company] = [$told ?? self::small(), $by ?? $this->insider, $company ?? $this->ours];

        return $this->inCompany($company, $by, function () use ($name, $told, $by, $company): ConnectProposal {
            $one = app(Builder::class)->begin($company, $name, $told['names'], $by);
            $one->update(['told' => ['key' => $one->key, 'version' => 1] + $told]);

            return $one->refresh();
        });
    }

    private function handedIn(ConnectProposal $one, ?User $by = null): ConnectManifest
    {
        $by ??= $this->insider;

        return $this->inCompany($this->whose($one), $by, static fn (): ConnectManifest => app(Builder::class)->handIn($one->refresh(), 'Invented reason', $one->lock_version, $by));
    }

    private function approved(ConnectManifest $one, ?User $by = null): ConnectManifest
    {
        $by ??= $this->approver;
        [, $problems] = $this->inCompany($this->whose($one), $by, static fn (): array => app(ApprovalGate::class)->approve((int) $one->approval_id, $by, (string) $one->approval->payload_digest));
        self::assertSame([], $problems);

        return $one->refresh();
    }

    private function whose(ConnectProposal|ConnectManifest $one): LegalEntity
    {
        return [$this->ours->id => $this->ours, $this->theirs->id => $this->theirs][$one->legal_entity_id];
    }

    private function inForce(string $name = 'desk', ?array $told = null): ConnectManifest
    {
        return $this->approved($this->handedIn($this->written($name, $told)));
    }
}
