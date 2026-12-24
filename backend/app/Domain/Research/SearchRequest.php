<?php

declare(strict_types=1);

namespace App\Domain\Research;

/** What is looked for on the public web. The words leave this platform, so only what is public may be in them. */
final readonly class SearchRequest
{
    public const PAGES = 'pages';

    public const NEWS = 'news';

    public const SHOPS = 'shops';

    /**
     * @param  string  $language  two letters
     * @param  string|null  $country  two letters, or null for no place in particular
     * @param  list<string>  $within  addresses the one who asks already has, looked through first. They are kept nowhere
     * @param  bool  $mayPay  whether a way that costs money may be asked where the free ones found too little
     */
    public function __construct(
        public string $words,
        public string $language,
        public ?string $country = null,
        public string $kind = self::PAGES,
        public int $most = 10,
        public array $within = [],
        public bool $mayPay = true,
    ) {}
}
