<?php

declare(strict_types=1);

namespace App\Http\Support\Requests;

use App\Domain\Enterprise\Operations\AgreedInWords;
use App\Models\Approval;

/** How a process is meant to go and how long it may take, or what it should come to and who answers for it. */
final class AboutHowWorkRuns implements SaysWhatIsAsked
{
    public function say(Approval $request, array $asked, Said $said): void
    {
        $said->words('about', AgreedInWords::process($asked));

        if (($asked['about'] ?? null) === 'process') {
            foreach (AgreedInWords::definition($asked) as $label => $lines) {
                $said->items($label, $lines);
            }
        } else {
            $said->words('measure', AgreedInWords::measure($asked))->words('target', AgreedInWords::target($asked))->words('was', AgreedInWords::was($asked))->typed('answers_for_it', $asked['owner_name'] ?? null)->days('period', $asked['from'] ?? null, $asked['until'] ?? null);
        }

        $said->typed('why', $asked['why'] ?? null)->typed('version', $asked['version'] ?? null);
    }
}
