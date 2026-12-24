<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Parties;

/**
 * A public address in the one form in which two of them are compared.
 *
 * A site of its own says whose it is by its name. On a network, a marketplace or an app store millions share
 * one name, and only the whole address tells them apart.
 */
final readonly class PublicPlace
{
    private const SHARED = 'instagram|facebook|fb|tiktok|twitter|x|youtube|youtu|linkedin|pinterest|snapchat|threads|telegram|t|wa|whatsapp|linktr'
        .'|amazon|noon|ebay|etsy|alibaba|aliexpress|talabat|jumia|souq|walmart|temu|shein|indiamart|salla|google|goo|apple|microsoft|huawei'
        .'|wikipedia|medium|github|trustpilot|tripadvisor|crunchbase|yelp|bayt|glassdoor|reddit|quora|vimeo|issuu|scribd';

    /** What says how somebody came to a page and not which page it is. An app is named by its `id`. */
    private const NAMES_THE_PAGE = ['id'];

    private function __construct(
        /** Without what only says that it is a website, or that it is the one for telephones. */
        public string $host,
        /** `instagram.com/a.shop`, without scheme and tracking. */
        public string $whole,
        public bool $isShared,
    ) {}

    /** Null for what is no web address. */
    public static function of(?string $address): ?self
    {
        $address = trim((string) $address);
        $parts = $address === '' ? false : parse_url(preg_match('#^[a-z][a-z0-9+.-]*://#i', $address) === 1 ? $address : 'https://'.$address);

        if (! is_array($parts) || ! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true) || ! str_contains($parts['host'] ?? '', '.')) {
            return null;
        }

        $host = mb_strtolower(rtrim($parts['host'], '.'));
        $host = (string) preg_replace('/^(?:www\d?|m|mobile)\.(?=[^.]+\.)/', '', idn_to_ascii($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46) ?: $host);
        $path = (string) preg_replace('#/(?:index|default)\.(?:html?|php|aspx?)$#i', '', rawurldecode($parts['path'] ?? ''));
        parse_str($parts['query'] ?? '', $asked);
        $asked = array_filter(array_intersect_key($asked, array_flip(self::NAMES_THE_PAGE)), is_string(...));

        return new self(
            $host,
            $host.mb_strtolower(rtrim((string) preg_replace('#/+#', '/', $path), '/')).($asked === [] ? '' : '?'.http_build_query($asked)),
            preg_match('/(?:^|\.)(?:'.self::SHARED.')\.(?:[a-z]{2,4}|com?\.[a-z]{2})$/', $host) === 1,
        );
    }

    /** The name of the site where it belongs to one owner, null on a place many share. */
    public function ownDomain(): ?string
    {
        return $this->isShared ? null : $this->host;
    }

    /** Whether an address names one party: its own site, or its own page on a place many share. */
    public function saysWho(): bool
    {
        return ! $this->isShared || $this->whole !== $this->host;
    }

    public function isTheSameAs(self $other): bool
    {
        return $this->isShared || $other->isShared ? $this->saysWho() && $this->whole === $other->whole : $this->host === $other->host;
    }
}
