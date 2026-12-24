<?php

declare(strict_types=1);

namespace App\Domain\Legal\Fetch\Search;

use App\Domain\Research\NamesItsPayer;

/**
 * Looks on the web for where the law of a place on one subject is published, through a model whose
 * provider searches.
 *
 * It is told a place, a subject and a language, and there is nowhere to tell it anything else. What comes
 * back is what the search returned and what the model says of it. Nothing of it was opened here.
 */
interface FindsOfficialPages
{
    /** What is missing before anything can be searched for, as one of the codes of {@see PagesFound}, or null. */
    public function whyNot(NamesItsPayer $for): ?string;

    /**
     * @param  string|null  $language  the code of the language the law is looked for in, or null for whatever it is published in
     * @param  string|null  $country  two letters, where the place is a country or lies in one
     * @param  NamesItsPayer  $for  what this may take, and who answers for what it costs
     */
    public function find(string $place, string $subject, ?string $language, ?string $country, NamesItsPayer $for): PagesFound;
}
