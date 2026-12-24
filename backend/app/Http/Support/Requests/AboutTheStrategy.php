<?php

declare(strict_types=1);

namespace App\Http\Support\Requests;

use App\Models\Approval;

/** A plan, a decision, a stage, a budget: whatever the strategic center asks a yes for, out of `WhatIsApproved`. */
final class AboutTheStrategy implements SaysWhatIsAsked
{
    public function say(Approval $request, array $asked, Said $said): void
    {
        $said->typed('about', $asked['title'] ?? null)
            ->typed('version', $asked['version'] ?? null)
            ->typed('reaches', $asked['scope'] ?? null)
            ->money('budget', $asked['budget'] ?? null, $asked['currency'] ?? null)
            ->items('assumptions', array_map(
                static fn (mixed $one): array => ['en' => (string) $one, 'ar' => (string) $one],
                (array) ($asked['assumptions'] ?? []),
            ))
            ->person('responsible', $asked['responsible_id'] ?? null)
            ->day('until', $asked['until'] ?? null);
    }
}
