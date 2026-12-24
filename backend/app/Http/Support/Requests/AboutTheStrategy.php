<?php

declare(strict_types=1);

namespace App\Http\Support\Requests;

use App\Domain\Strategy\Said as Sentence;
use App\Models\Approval;

/** A plan, a decision, a stage, a budget: whatever the strategic center asks a yes for, out of `WhatIsApproved`. */
final class AboutTheStrategy implements SaysWhatIsAsked
{
    public function say(Approval $request, array $asked, Said $said): void
    {
        $said->typed('about', $asked['title'] ?? null)
            ->typed('version', $asked['version'] ?? null)
            ->typed('reaches', $asked['scope'] ?? null)
            ->items('to_know', [
                ...array_map(static fn (array $one): array => ['en' => ($its = Sentence::fromKept($one['said']))->in('en'), 'ar' => $its->in('ar')], $asked['to_know'] ?? []),
                ...(($asked['to_know_withheld'] ?? false) ? [$said->notShown()] : []),
            ])
            ->money('budget', $asked['budget'] ?? null, $asked['currency'] ?? null)
            ->items('assumptions', array_map(
                static fn (mixed $one): array => ['en' => (string) $one, 'ar' => (string) $one],
                (array) ($asked['assumptions'] ?? []),
            ))
            ->person('responsible', $asked['responsible_id'] ?? null)
            ->day('until', $asked['until'] ?? null);
    }
}
