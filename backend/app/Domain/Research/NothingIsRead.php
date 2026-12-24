<?php

declare(strict_types=1);

namespace App\Domain\Research;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/** While no reader is set up: nothing is fetched, and that is the answer. */
final readonly class NothingIsRead implements Observations, PageReader, SiteReader, WebSearch
{
    public function read(PageRequest $request, Allowance $allowance): PageRead
    {
        return new PageRead(PageRead::PAUSED, 'research_is_off', null, null, null, CarbonImmutable::now());
    }

    public function follow(Model $from, LinkRule $rule, Allowance $allowance): array
    {
        return [];
    }

    public function named(Model $from, LinkRule $rule, Allowance $allowance): NamedLinks
    {
        return new NamedLinks([], false);
    }

    public function find(SearchRequest $request, Allowance $allowance): SearchAnswer
    {
        return new SearchAnswer(SearchAnswer::NO_PROVIDER, reason: 'research_is_off');
    }

    public function of(Model $version): array
    {
        return [];
    }
}
