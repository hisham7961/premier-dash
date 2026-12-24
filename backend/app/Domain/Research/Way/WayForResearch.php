<?php

declare(strict_types=1);

namespace App\Domain\Research\Way;

use App\Domain\Support\AddressRefused;
use App\Domain\Support\PublicRequest;

/** How research goes out: straight to the judged address, or through the one proxy the operator named for it. */
final class WayForResearch
{
    /**
     * Our own check of the address comes first either way.
     *
     * A proxy that opens what passes through it signs for the name it was asked for, and has nothing to
     * sign for an address. Where the operator says so it is asked for the name. Then its own judgement of
     * the address is the one that holds.
     *
     * @return array<string, mixed> for `Http::withOptions()`
     *
     * @throws AddressRefused
     */
    public static function to(string $url): array
    {
        $named = trim((string) config('premier.research.egress_proxy'));
        $authority = trim((string) config('premier.research.egress_authority'));
        $options = app(PublicRequest::class)->optionsFor($url, $named === '' ? null : $named);

        if ($named !== '' && config('premier.research.egress_by_name')) {
            $options['curl'] = [];
        }

        return [...$options, 'verify' => $authority === '' ? true : $authority];
    }
}
