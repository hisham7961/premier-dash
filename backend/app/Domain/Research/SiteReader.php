<?php

declare(strict_types=1);

namespace App\Domain\Research;

use App\Models\ResearchPageVersion;

/** Reads on from a page inside its own site. The site map and the feeds come first. */
interface SiteReader
{
    /**
     * @return list<PageRead> one for each page that was asked for, whatever came of it
     */
    public function follow(ResearchPageVersion $from, LinkRule $rule, Allowance $allowance): array;

    /**
     * What the site itself names, newest first: its site maps and feeds, and then the links of the page. None of
     * the pages named is read. The patterns of the rule are not asked for here; who asks chooses by title and day.
     *
     * @return list<array{to: string, text: ?string, rel: string, on?: ?string}>
     */
    public function named(ResearchPageVersion $from, LinkRule $rule, Allowance $allowance): array;
}
