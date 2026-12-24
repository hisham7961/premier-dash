<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Presence;

use App\Domain\Strategy\Contracts\Change;
use App\Domain\Strategy\Contracts\HearsOfAChange;
use App\Jobs\Strategy\TakeInAPageAboutUs;
use App\Jobs\Strategy\ThinkOfPresence;
use App\Models\LegalEntity;
use App\Models\ResearchObservation;
use App\Models\ResearchPage;

/** Another profile of the company, or a public page somebody read for it. */
final readonly class HearsOfPresence implements HearsOfAChange
{
    public function changed(LegalEntity $company, Change $change): void
    {
        if ($change->kind === Change::PROFILE) {
            ThinkOfPresence::dispatch((int) $company->id);
        }

        if ($change->kind !== Change::PUBLIC || $change->recordId === null) {
            return;
        }

        $version = match ($change->recordType) {
            'research_page_versions' => $change->recordId,
            'research_observations' => ResearchObservation::query()->whereKey($change->recordId)->value('research_page_version_id'),
            'research_pages' => ResearchPage::query()->find($change->recordId)?->newestVersion()?->id,
            default => null,
        };
        $version === null || TakeInAPageAboutUs::dispatch((int) $company->id, (int) $version);
    }
}
