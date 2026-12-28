<?php

declare(strict_types=1);

namespace App\Http\Support\Requests;

use App\Models\Approval;

/** What asking an account may cost in a month, and why somebody wants it asked at all. */
final class AboutWhatAskingCosts implements SaysWhatIsAsked
{
    public function say(Approval $request, array $asked, Said $said): void
    {
        $said->typed('what', $asked['title'] ?? null)->money('budget_of_a_month', $asked['amount'] ?? null, $asked['currency'] ?? null)
            ->typed('version', $asked['version'] ?? null)->typed('why', $asked['why'] ?? null);
    }
}
