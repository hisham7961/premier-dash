<?php

declare(strict_types=1);

namespace App\Domain\Research\Search;

use App\Models\ResearchList;

/**
 * Searches that public bodies offer openly, as a feed, and whose robots file lets us ask. Tried on
 * 24 December 2026. They are offered on the page and are on for nobody until somebody adds them.
 */
final class KnownLists
{
    /** @return list<array{kind: string, name: string, address: string, language: string, country: string, finds: string}> */
    public static function all(): array
    {
        return [
            ['kind' => ResearchList::OPEN_SEARCH, 'name' => 'GOV.UK', 'address' => 'https://www.gov.uk/search/news-and-communications.atom?keywords={words}', 'language' => 'en', 'country' => 'GB', 'finds' => 'news'],
            ['kind' => ResearchList::OPEN_SEARCH, 'name' => 'Federal Register', 'address' => 'https://www.federalregister.gov/api/v1/documents.rss?conditions%5Bterm%5D={words}', 'language' => 'en', 'country' => 'US', 'finds' => 'pages'],
        ];
    }
}
