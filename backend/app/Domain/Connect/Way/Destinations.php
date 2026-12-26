<?php

declare(strict_types=1);

namespace App\Domain\Connect\Way;

use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Manifest\Manifest;
use App\Domain\Connect\Manifest\ManifestCheck;
use App\Models\ConnectAccount;
use App\Models\ConnectHost;

/**
 * Which hosts an account may ask. Those a manifest of the platform names stand as they are. One that a person typed,
 * as the whole name of a system of their own or in a manifest written here, was approved for the company by somebody else.
 */
final class Destinations
{
    /**
     * @param  ?string  $written  as the question names it, null for the first of the manifest
     *
     * @throws Refused
     */
    public function host(ConnectAccount $account, Manifest $manifest, ?string $written): string
    {
        $written ??= $manifest->hosts[0];
        $host = $manifest->hostsFor(self::settings($account, $manifest))[$written] ?? '';

        if (! ManifestCheck::isAName($host)) {
            throw new Refused(Refused::NOT_ASKED, 'host_not_named');
        }

        if ($this->needsApproval($account, $written) && ! ConnectHost::query()->where('host', $host)->where('state', ConnectHost::APPROVED)->exists()) {
            throw new Refused(Refused::NOT_ASKED, 'host_not_approved');
        }

        return $host;
    }

    public function needsApproval(ConnectAccount $account, string $written): bool
    {
        return $account->origin !== ConnectAccount::SHIPPED || Manifest::ownHost($written) !== null;
    }

    /** @return array<string, string> what was typed for this account, only what its manifest asks for */
    public static function settings(ConnectAccount $account, Manifest $manifest): array
    {
        return array_map(strval(...), array_filter(array_intersect_key((array) $account->settings, $manifest->settings), is_scalar(...)));
    }
}
