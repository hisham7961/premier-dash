<?php

declare(strict_types=1);

namespace App\Domain\Odoo;

use App\Domain\Odoo\Exceptions\UnsafeOdooHostException;
use App\Domain\Odoo\Support\AuthorizedHosts;
use App\Models\OdooConnection;
use App\Models\OdooHostApproval;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Which host each Odoo account is permitted to reach — V3 §12's "explicit approval of custom
 * hosts".
 *
 * `HostGuard` answers "may this server reach this address at all": HTTPS, the port, the
 * configured allowlist, and the resolved address, re-resolved at request time so a host that
 * later points into the private range is still refused. That guard is unchanged and runs first.
 *
 * This answers a different question, which nothing answered before: "was this host approved for
 * *this account*?" The allowlist is one environment variable shared by every connection, so
 * adding a second account on its own domain makes that domain reachable by every connection on
 * the platform, including one whose API key belongs to another company. §12 asks for the hosts
 * to be approved explicitly; the allowlist is a deployment setting, not an approval, and it
 * records nobody.
 *
 * **This can only narrow.** Every check here runs after the guard has already said yes, and an
 * approval adds nothing to any allowlist. Approving `example.odoo.com` for one account does not
 * make it reachable by another, and does not make it reachable at all if the allowlist does not
 * already contain it: the owner still has to permit the host at the deployment level, and then
 * say which account may use it. Two keys for one door.
 */
final class HostApprovals
{
    /** The host part of a URL, lowercased, as the record stores it. */
    public static function hostOf(string $url): string
    {
        return strtolower((string) parse_url($url, PHP_URL_HOST));
    }

    /** The port an address leads to, the usual one where it names none. */
    public static function portOf(string $url): int
    {
        return (int) (parse_url($url, PHP_URL_PORT) ?? AuthorizedHosts::USUAL_PORT);
    }

    /**
     * The live approval covering this account's current base URL, or null.
     *
     * "Live" means not revoked. A `grandfathered` row counts: introducing this record was not
     * allowed to stop a mirror that was already synchronising.
     */
    public static function covering(OdooConnection $connection, ?string $url = null): ?OdooHostApproval
    {
        $host = self::hostOf($url ?? (string) $connection->base_url);

        if ($host === '') {
            return null;
        }

        return OdooHostApproval::query()
            ->where('odoo_connection_id', $connection->id)
            ->where('host', $host)
            ->whereNull('revoked_at')
            ->first();
    }

    public static function isApproved(OdooConnection $connection, ?string $url = null): bool
    {
        return self::covering($connection, $url) !== null;
    }

    /**
     * Refuse a request to a host this account has not been approved for.
     *
     * Called by `OdooClient` after `HostGuard::assertSafe()`, on every request rather than only
     * at save time, for the same reason the DNS check is re-run: the record can be revoked while
     * a connection is live, and a revocation that only took effect at the next save would not be
     * a revocation.
     *
     * @throws UnsafeOdooHostException
     */
    public static function assertApproved(OdooConnection $connection, string $url): void
    {
        if (self::isApproved($connection, $url)) {
            return;
        }

        $host = self::hostOf($url);

        throw new UnsafeOdooHostException(
            "Host [{$host}] has not been approved for the Odoo connection [{$connection->name}]. "
            .'Approve it under Approved hosts on the Odoo accounts page of Administration.',
            ['category' => 'host_not_approved'],
            messageAr: "لم يُعتمد المضيف [{$host}] لحساب أودو [{$connection->name}]. "
                .'اعتمده من «المضيفات المعتمدة» في صفحة حسابات أودو ضمن الإدارة.',
        );
    }

    /**
     * Put a host on the record for one account.
     *
     * Re-approving a revoked host revives that row rather than writing a second one, so the
     * history of one host on one account stays a single record with a single state.
     */
    public static function approve(
        OdooConnection $connection,
        string $host,
        ?User $approver,
        ?string $note = null,
    ): OdooHostApproval {
        $host = strtolower(trim($host));

        $approval = OdooHostApproval::query()->firstOrNew([
            'odoo_connection_id' => $connection->id,
            'host' => $host,
        ]);

        $approval->forceFill([
            'state' => OdooHostApproval::APPROVED,
            'approved_by' => $approver?->id,
            'approved_at' => CarbonImmutable::now(),
            'revoked_at' => null,
            'revoked_by' => null,
            'note' => $note ?? $approval->note,
        ])->save();

        return $approval;
    }

    /** Take a host off the record. The next request to it is refused, not the next save. */
    public static function revoke(OdooConnection $connection, string $host, ?User $actor): ?OdooHostApproval
    {
        $approval = OdooHostApproval::query()
            ->where('odoo_connection_id', $connection->id)
            ->where('host', strtolower(trim($host)))
            ->whereNull('revoked_at')
            ->first();

        $approval?->forceFill([
            'revoked_at' => CarbonImmutable::now(),
            'revoked_by' => $actor?->id,
        ])->save();

        return $approval;
    }

    /**
     * What to show an owner about this account's host.
     *
     * `approved_by_a_person` is the one that matters: a grandfathered row keeps the mirror
     * running and states that nobody has actually approved anything.
     *
     * @return array<string, mixed>
     */
    public static function describe(OdooConnection $connection): array
    {
        $host = self::hostOf((string) $connection->base_url);
        $port = self::portOf((string) $connection->base_url);
        $approval = self::covering($connection);

        return [
            'host' => $host === '' ? null : $host,
            // Only where it is not the usual one, which nobody types and nobody looks for.
            'port' => $port === AuthorizedHosts::USUAL_PORT ? null : $port,
            'approved' => $approval !== null,
            'state' => $approval?->state,
            'approved_by_a_person' => (bool) $approval?->wasApprovedByAPerson(),
            'approved_at' => $approval?->approved_at?->toIso8601String(),
            'note' => $approval?->note,
            'message' => match (true) {
                $approval === null => 'This host has not been approved for this connection. Until it is, requests to it are refused.',
                $approval->state === OdooHostApproval::GRANDFATHERED => 'This host was recorded when approval records were introduced, from the host the connection was already using. Nobody has approved it.',
                default => 'Approved.',
            },
            'message_ar' => match (true) {
                $approval === null => 'لم تتم الموافقة على هذا المضيف لهذا الاتصال. وحتى تتم الموافقة، تُرفض الطلبات الموجهة إليه.',
                $approval->state === OdooHostApproval::GRANDFATHERED => 'سُجّل هذا المضيف عند استحداث سجلات الموافقة، نقلاً عن المضيف الذي كان الاتصال يستخدمه بالفعل. ولم يوافق عليه أحد.',
                default => 'تمت الموافقة.',
            },
        ];
    }
}
