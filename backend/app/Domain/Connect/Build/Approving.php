<?php

declare(strict_types=1);

namespace App\Domain\Connect\Build;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalDigest;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Approvals\DecisionRule;
use App\Domain\Approvals\HearsWhenDropped;
use App\Domain\Approvals\NamesWhoPrepared;
use App\Domain\Approvals\WaitingChange;
use App\Models\Approval;
use App\Models\ConnectManifest;
use App\Models\User;

/**
 * A version of a connector comes into force by the yes of somebody who wrote nothing in it, in the one approval center.
 * The request holds the digest of the version, so a yes is about these very words. The version before it goes on for
 * the accounts that run on it.
 */
final readonly class Approving implements DecisionRule, HearsWhenDropped, NamesWhoPrepared
{
    public function __construct(private ApprovalGate $gate, private AuditLogger $audit) {}

    /** @throws NotBuilt */
    public function ask(ConnectManifest $one, User $by): void
    {
        [$request, $problems] = $this->gate->request(
            ApprovalOperation::ENTERPRISE_CONNECTOR_APPROVE, $by, self::asked($one), legalEntityId: (int) $one->legal_entity_id,
            subjectType: ConnectManifest::class, subjectId: (int) $one->id, subjectVersion: (string) $one->version, note: $one->because,
        );
        $request === null && throw new NotBuilt($problems);
        $one->forceFill(['approval_id' => $request->id])->save();
    }

    /** @return array<string, mixed> */
    public static function asked(ConnectManifest $one): array
    {
        $before = self::before($one);
        $difference = Difference::of($before?->told, $one->told);

        return [
            'connector' => $one->key, 'names' => $one->told['names'] ?? null, 'version' => $one->version, 'follows' => $before?->version, 'digest' => WrittenManifests::digestOf($one->told), ...Difference::inShort($one->told),
            'new' => array_count_values(array_column(array_filter($difference, static fn (array $its): bool => $its['what'] !== Difference::REST), 'what')), 'because' => $one->because,
        ];
    }

    /** What it is held against: while it waits, the version in force now, and afterwards the one it was approved over. */
    public static function before(ConnectManifest $one): ?ConnectManifest
    {
        $own = ConnectManifest::query()->withoutLegalEntityScope()->where('legal_entity_id', $one->legal_entity_id)->where('key', $one->key)->where('version', '<', $one->version);

        if ($one->state !== ConnectManifest::WAITING) {
            $follows = $one->loadMissing('approval')->approval?->payload['follows'] ?? null;

            return $follows === null ? null : $own->where('version', $follows)->first();
        }

        return $own->whereIn('state', [...ConnectManifest::USED, ConnectManifest::STOPPED])->orderByRaw("state = 'in_force' desc")->orderByDesc('version')->first();
    }

    public function entrusts(Approval $request, User $by): bool
    {
        return false;
    }

    public function preparers(Approval $request): array
    {
        return array_map(intval(...), (array) self::behind($request)?->authors);
    }

    public function objections(Approval $request, User $by, string $decision): array
    {
        $one = self::behind($request);

        if ($one === null || ! CompanyAuthority::holdsForEntity($by, Permissions::ENTERPRISE_APPROVE_CONNECTORS, (int) $request->legal_entity_id)) {
            return ['not_permitted'];
        }

        if ($decision !== Approval::APPROVED) {
            return [];
        }

        if ($one->state !== ConnectManifest::WAITING || $one->digest !== WrittenManifests::digestOf($one->told) || ! ApprovalDigest::matches(self::asked($one), (string) $request->payload_digest)) {
            return [WaitingChange::MOVED_SINCE];
        }

        // The contract may have become stricter since it was written.
        return Steps::problems($one->told) === [] ? [] : [WaitingChange::MOVED_SINCE];
    }

    public function decided(Approval $decided, User $by): void
    {
        $one = self::behind($decided, true);

        if ($one === null) {
            return;
        }

        if ($decided->isApproved()) {
            ConnectManifest::query()->withoutLegalEntityScope()->where('legal_entity_id', $one->legal_entity_id)->where('key', $one->key)->where('state', ConnectManifest::IN_FORCE)->update(['state' => ConnectManifest::REPLACED]);
        }

        $one->forceFill(['state' => $decided->isApproved() ? ConnectManifest::IN_FORCE : ConnectManifest::REFUSED, 'decided_by' => $by->id, 'decided_at' => now()])->save();
        $this->audit->log($decided->isApproved() ? 'enterprise.connector.approved' : 'enterprise.connector.refused', $one, [], self::named($one), $by);

        if ($decided->isApproved()) {
            $this->gate->consume(ApprovalOperation::ENTERPRISE_CONNECTOR_APPROVE, (int) $decided->id, $by, (array) $decided->payload, 'enterprise_connector:'.$one->id);
        }
    }

    public function dropped(Approval $request, ?User $by): void
    {
        $one = self::behind($request, true);

        if ($one !== null && $one->state === ConnectManifest::WAITING) {
            $one->forceFill(['state' => ConnectManifest::WITHDRAWN])->save();
            $this->audit->log('enterprise.connector.withdrawn', $one, [], self::named($one), $by);
        }
    }

    public static function behind(Approval $request, bool $lock = false): ?ConnectManifest
    {
        return $request->legal_entity_id === null || $request->subject_type !== ConnectManifest::class ? null
            : ConnectManifest::query()->withoutLegalEntityScope()->where('legal_entity_id', $request->legal_entity_id)->when($lock, static fn ($its) => $its->lockForUpdate())->find($request->subject_id);
    }

    /** @return array{connector: string, version: int} */
    public static function named(ConnectManifest $one): array
    {
        return ['connector' => $one->key, 'version' => (int) $one->version];
    }
}
