<?php

declare(strict_types=1);

namespace App\Http\Support\Requests;

use App\Models\Approval;

/**
 * What a contract promises is to be held against its words. Requests are read by people who may not open the contract, so
 * the request names no partner and no number: whoever may read it finds the passage beside the numbers on the page.
 */
final class AboutATerm implements SaysWhatIsAsked
{
    public function say(Approval $request, array $asked, Said $said): void
    {
        $said->typed('number', $asked['term'] ?? null)->typed('version', $asked['version'] ?? null);
    }
}
