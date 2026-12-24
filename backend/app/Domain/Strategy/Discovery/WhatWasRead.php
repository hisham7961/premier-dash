<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Discovery;

use App\Domain\Research\Observations;
use App\Models\ResearchPageVersion;

/** Pages that were read, brought back by the numbers of their versions. What was let go of since is left out. */
final readonly class WhatWasRead
{
    public function __construct(private Observations $observations) {}

    /** @param  list<int>  $versionIds  in the order they were read */
    public function site(array $versionIds): ?SiteSeen
    {
        $found = ResearchPageVersion::query()->with('page.host')->whereKey($versionIds)->get()->keyBy('id');
        $versions = array_values(array_filter(array_map(static fn (int $id): ?ResearchPageVersion => $found[$id] ?? null, $versionIds)));

        return $versions === [] ? null : new SiteSeen($versions, array_merge(...array_map($this->observations->of(...), $versions)));
    }

    /** @param  list<int>  $versionIds
     * @return array<int, string> the public address of each */
    public static function addresses(array $versionIds): array
    {
        return ResearchPageVersion::query()->with('page:id,address')->whereKey(array_values(array_unique($versionIds)))->get(['id', 'research_page_id'])
            ->mapWithKeys(static fn (ResearchPageVersion $one): array => [(int) $one->id => (string) $one->page->address])->all();
    }
}
