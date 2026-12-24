<?php

declare(strict_types=1);

namespace App\Domain\Research;

/** What kind of publisher speaks on a page, and how far its word reaches. */
final class SourceKind
{
    public const UNKNOWN = 'unknown';

    public const OFFICIAL_STATISTICS = 'official_statistics';

    public const OFFICIAL_BODY = 'official_body';

    public const DIRECTORY = 'directory';

    public const COMPANY_SITE = 'company_site';

    public const CATALOGUE = 'catalogue';

    public const MARKETPLACE = 'marketplace';

    public const REVIEWS = 'reviews';

    public const AD_LIBRARY = 'ad_library';

    public const APP_STORE = 'app_store';

    public const VIDEO_CHANNEL = 'video_channel';

    public const SOCIAL = 'social';

    public const REPORT = 'report';

    public const NEWS = 'news';

    public const TRENDS = 'trends';

    /** @var array<string, list<string>> kind => what must not be read into it */
    private const LIMITS = [
        self::UNKNOWN => ['publisher_not_known'],
        self::OFFICIAL_STATISTICS => [],
        self::OFFICIAL_BODY => [],
        self::DIRECTORY => ['entries_made_by_the_listed'],
        self::COMPANY_SITE => ['says_it_of_itself'],
        self::CATALOGUE => ['says_it_of_itself'],
        self::MARKETPLACE => ['sellers_say_it'],
        self::REVIEWS => ['opinions_of_those_who_wrote'],
        self::AD_LIBRARY => ['no_spending_and_no_success'],
        self::APP_STORE => ['sellers_say_it', 'opinions_of_those_who_wrote'],
        self::VIDEO_CHANNEL => ['says_it_of_itself'],
        self::SOCIAL => ['says_it_of_itself', 'part_of_it_not_public'],
        self::REPORT => ['estimates_of_the_author'],
        self::NEWS => ['reported_by_others'],
        self::TRENDS => ['relative_interest_and_no_sales'],
    ];

    /** Platforms whose name says what they are. Everything else is said by a person. */
    private const KNOWN = [
        'api.worldbank.org' => self::OFFICIAL_STATISTICS,
        'apps.apple.com' => self::APP_STORE,
        'play.google.com' => self::APP_STORE,
        'www.youtube.com' => self::VIDEO_CHANNEL,
        'trends.google.com' => self::TRENDS,
        'adstransparency.google.com' => self::AD_LIBRARY,
        'www.instagram.com' => self::SOCIAL,
        'www.facebook.com' => self::SOCIAL,
        'www.linkedin.com' => self::SOCIAL,
        'www.tiktok.com' => self::SOCIAL,
        'x.com' => self::SOCIAL,
    ];

    /** @return list<string> */
    public static function all(): array
    {
        return array_keys(self::LIMITS);
    }

    /** @return list<string> */
    public static function limitsOf(string $kind): array
    {
        return self::LIMITS[$kind] ?? self::LIMITS[self::UNKNOWN];
    }

    public static function known(string $host): string
    {
        return self::KNOWN[$host] ?? self::UNKNOWN;
    }
}
