<?php

declare(strict_types=1);

namespace App\Domain\Research;

use Illuminate\Database\Eloquent\Model;

/** Reads on from a page inside its own site. The site map and the feeds come first. */
interface SiteReader
{
    /**
     * @param  Model  $from  a row of `research_page_versions`
     * @return list<PageRead> one for each page that was asked for, whatever came of it
     */
    public function follow(Model $from, LinkRule $rule, Allowance $allowance): array;
}
