<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Presence\Sites;

use App\Domain\Research\LinkRule;

/**
 * What a page of a shop is, told from its address, and which pages are never asked for.
 *
 * Asking for a cart, a checkout or an account can change something at the shop, or looks like a customer who
 * is none. That such a way exists is read off the pages that lead to it.
 */
final class PageKinds
{
    public const HOME = 'home';

    public const PRODUCT = 'product';

    public const CATALOGUE = 'catalogue';

    public const OFFERS = 'offers';

    public const POLICY = 'policy';

    public const HELP = 'help';

    public const OTHER = 'other';

    public const ALL = [self::HOME, self::PRODUCT, self::CATALOGUE, self::OFFERS, self::POLICY, self::HELP, self::OTHER];

    /** Over the path and what is asked behind it. */
    public const NEVER = '(?:/(?:cart|basket|bag|checkouts?|order|orders|pay|payment|account|my-account|login|log-in|signin|sign-in|signup|register|logout|wishlist|compare|admin|wp-admin|wp-login|api|search|'
        .'السلة|سلة|الدفع|حسابي|تسجيل)(?:[/?.#]|$)|[?&](?:add|add-to-cart|remove|action|q|s|sort|filter|session|token)[^=]*=)';

    private const BY_ADDRESS = [
        self::POLICY => '/(?:[^/]*(?:polic(?:y|ies)|terms|privacy|returns?|refunds?|shipping|delivery|warranty|سياسة|شروط|الخصوصية|الاسترجاع|الإرجاع|الاستبدال|الشحن|التوصيل)[^/]*)(?:[/?.]|$)',
        self::HELP => '/(?:faqs?|help|support|contact(?:-us)?|about(?:-us)?|customer-service|اتصل-بنا|تواصل-معنا|من-نحن|الأسئلة-الشائعة|المساعدة)(?:[/?.]|$)',
        self::OFFERS => '/(?:sales?|offers?|deals?|promotions?|clearance|عروض|العروض|تخفيضات)(?:[/?.-]|$)',
        self::PRODUCT => '/(?:products?|p|dp|items?|منتج|منتجات|المنتجات)/[^/?]+',
        self::CATALOGUE => '/(?:shop|store|collections?|categor(?:y|ies)|catalogue?|catalog|products?|brands?|المتجر|تصنيف|قسم|الأقسام|المنتجات)(?:[/?]|$)',
    ];

    /** Which promise to a customer a page of rules is about. */
    private const POLICIES = [
        'returns' => 'returns?|refunds?|exchange|استرجاع|إرجاع|ارجاع|استبدال',
        'shipping' => 'shipping|delivery|شحن|توصيل',
        'privacy' => 'privacy|خصوصية',
        'terms' => 'terms|conditions|شروط|أحكام',
        'contact' => 'contact|اتصل|تواصل',
    ];

    public static function of(string $address): string
    {
        $path = self::path($address);

        if ($path === '/') {
            return self::HOME;
        }

        return array_find_key(self::BY_ADDRESS, static fn (string $way): bool => preg_match('#'.$way.'#iu', $path) === 1) ?? self::OTHER;
    }

    public static function mayBeAskedFor(string $address): bool
    {
        return preg_match('#'.self::NEVER.'#iu', self::path($address)) !== 1;
    }

    public static function leadsToTheCheckout(string $address): bool
    {
        return preg_match('#/(?:cart|basket|bag|checkouts?|السلة|سلة|الدفع)(?:[/?.\#]|$)#iu', self::path($address)) === 1;
    }

    /**
     * A pattern for {@see LinkRule}: pages of these kinds and none of the ones that are never asked for.
     *
     * @return list<string>
     */
    public static function pattern(string ...$kinds): array
    {
        return array_values(array_map(static fn (string $kind): string => '^(?!.*'.self::NEVER.').*'.self::BY_ADDRESS[$kind], $kinds));
    }

    /** @return list<string> any page of the site that may be asked for */
    public static function anything(): array
    {
        return ['^(?!.*'.self::NEVER.').+'];
    }

    /** @return list<string> which promises a link is about, by its address and its words */
    public static function policiesIn(string $address, ?string $text): array
    {
        $said = rawurldecode($address).' '.$text;

        return array_keys(array_filter(self::POLICIES, static fn (string $way): bool => preg_match('#(?:'.$way.')#iu', $said) === 1));
    }

    /** @return list<string> */
    public static function policies(): array
    {
        return array_keys(self::POLICIES);
    }

    private static function path(string $address): string
    {
        $parts = parse_url($address);

        return rawurldecode(($parts['path'] ?? '') ?: '/').(isset($parts['query']) ? '?'.rawurldecode($parts['query']) : '');
    }
}
