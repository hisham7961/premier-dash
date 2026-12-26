<?php

declare(strict_types=1);

/**
 * Providers this platform knows of and does not read yet, each with the reason and what can be brought in as a file
 * until then. One with a manifest of its own needs no line here: the manifest comes first.
 *
 * `why` stands where the reader is still to be built, `blocked` where only somebody outside can go on: no public
 * documentation, a contract with the provider, a country.
 */
$notBuilt = ['en' => 'Its reader is not built yet.', 'ar' => 'قارئه لم يُبنَ بعد.'];

return [
    'zid' => ['names' => ['en' => 'Zid', 'ar' => 'زد'], 'area' => 'commerce', 'why' => $notBuilt, 'by_file' => ['orders', 'listings', 'payouts']],
    'salla' => ['names' => ['en' => 'Salla', 'ar' => 'سلة'], 'area' => 'commerce', 'why' => $notBuilt, 'by_file' => ['orders', 'listings', 'payouts']],
    'shopify' => ['names' => ['en' => 'Shopify', 'ar' => 'شوبيفاي'], 'area' => 'commerce', 'why' => $notBuilt, 'by_file' => ['orders', 'listings', 'payouts']],
    'woocommerce' => ['names' => ['en' => 'WooCommerce', 'ar' => 'ووكومرس'], 'area' => 'commerce', 'why' => $notBuilt, 'by_file' => ['orders', 'listings', 'payouts']],
    'magento' => ['names' => ['en' => 'Magento / Adobe Commerce', 'ar' => 'ماجنتو / أدوبي كومرس'], 'area' => 'commerce', 'why' => $notBuilt, 'by_file' => ['orders', 'listings', 'payouts']],
    'bigcommerce' => ['names' => ['en' => 'BigCommerce', 'ar' => 'بيغ كومرس'], 'area' => 'commerce', 'why' => $notBuilt, 'by_file' => ['orders', 'listings', 'payouts']],
    'amazon_seller' => ['names' => ['en' => 'Amazon (sellers)', 'ar' => 'أمازون (البائعون)'], 'area' => 'commerce', 'why' => $notBuilt, 'by_file' => ['orders', 'listings', 'payouts']],
    'noon' => ['names' => ['en' => 'noon', 'ar' => 'نون'], 'area' => 'commerce', 'why' => $notBuilt, 'by_file' => ['orders', 'listings', 'payouts']],
    'trendyol' => ['names' => ['en' => 'Trendyol', 'ar' => 'ترينديول'], 'area' => 'commerce', 'why' => $notBuilt, 'by_file' => ['orders', 'listings', 'payouts']],

    'meta_ads' => ['names' => ['en' => 'Meta Ads', 'ar' => 'إعلانات ميتا'], 'area' => 'marketing', 'why' => $notBuilt, 'by_file' => ['ad_days', 'campaigns']],
    'google_ads' => ['names' => ['en' => 'Google Ads', 'ar' => 'إعلانات جوجل'], 'area' => 'marketing', 'why' => $notBuilt, 'by_file' => ['ad_days', 'campaigns']],
    'snapchat_ads' => ['names' => ['en' => 'Snapchat Ads', 'ar' => 'إعلانات سناب شات'], 'area' => 'marketing', 'why' => $notBuilt, 'by_file' => ['ad_days', 'campaigns']],
    'tiktok_ads' => ['names' => ['en' => 'TikTok Ads', 'ar' => 'إعلانات تيك توك'], 'area' => 'marketing', 'why' => $notBuilt, 'by_file' => ['ad_days', 'campaigns']],
    'ga4' => ['names' => ['en' => 'Google Analytics 4', 'ar' => 'تحليلات جوجل 4'], 'area' => 'marketing', 'why' => $notBuilt, 'by_file' => ['ad_days', 'campaigns']],
    'search_console' => ['names' => ['en' => 'Google Search Console', 'ar' => 'جوجل سيرش كونسول'], 'area' => 'marketing', 'why' => $notBuilt, 'by_file' => ['ad_days', 'campaigns']],
    'microsoft_ads' => ['names' => ['en' => 'Microsoft Advertising', 'ar' => 'إعلانات مايكروسوفت'], 'area' => 'marketing', 'why' => $notBuilt, 'by_file' => ['ad_days', 'campaigns']],
    'apple_ads' => ['names' => ['en' => 'Apple Ads', 'ar' => 'إعلانات أبل'], 'area' => 'marketing', 'why' => $notBuilt, 'by_file' => ['ad_days', 'campaigns']],
    'amazon_ads' => ['names' => ['en' => 'Amazon Ads', 'ar' => 'إعلانات أمازون'], 'area' => 'marketing', 'why' => $notBuilt, 'by_file' => ['ad_days', 'campaigns']],

    'mercury' => ['names' => ['en' => 'Mercury', 'ar' => 'ميركوري'], 'area' => 'banking', 'why' => $notBuilt, 'by_file' => ['movements', 'balances']],
    'relay' => ['names' => ['en' => 'Relay', 'ar' => 'ريلاي'], 'area' => 'banking', 'why' => $notBuilt, 'by_file' => ['movements', 'balances']],
    'payoneer' => ['names' => ['en' => 'Payoneer', 'ar' => 'بايونير'], 'area' => 'banking', 'why' => $notBuilt, 'by_file' => ['movements', 'balances']],
    'wise' => ['names' => ['en' => 'Wise', 'ar' => 'وايز'], 'area' => 'banking', 'why' => $notBuilt, 'by_file' => ['movements', 'balances']],
    'mashreq' => ['names' => ['en' => 'Mashreq', 'ar' => 'بنك المشرق'], 'area' => 'banking', 'why' => $notBuilt, 'by_file' => ['movements', 'balances']],
    'wio' => ['names' => ['en' => 'Wio Bank', 'ar' => 'بنك ويو'], 'area' => 'banking', 'why' => $notBuilt, 'by_file' => ['movements', 'balances']],

    'myfatoorah' => ['names' => ['en' => 'MyFatoorah', 'ar' => 'ماي فاتورة'], 'area' => 'payments', 'why' => $notBuilt, 'by_file' => ['charges', 'payouts']],
    'tabby' => ['names' => ['en' => 'Tabby', 'ar' => 'تابي'], 'area' => 'payments', 'why' => $notBuilt, 'by_file' => ['charges', 'payouts']],
    'tamara' => ['names' => ['en' => 'Tamara', 'ar' => 'تمارا'], 'area' => 'payments', 'why' => $notBuilt, 'by_file' => ['charges', 'payouts']],
    'stripe' => ['names' => ['en' => 'Stripe', 'ar' => 'سترايب'], 'area' => 'payments', 'why' => $notBuilt, 'by_file' => ['charges', 'payouts']],
    'paypal' => ['names' => ['en' => 'PayPal', 'ar' => 'باي بال'], 'area' => 'payments', 'why' => $notBuilt, 'by_file' => ['charges', 'payouts']],

    'm5azn' => ['names' => ['en' => 'M5AZN', 'ar' => 'مخازن'], 'area' => 'logistics', 'why' => $notBuilt, 'by_file' => ['parcels', 'payouts']],
    'logestechs' => ['names' => ['en' => 'LogesTechs', 'ar' => 'لوجستكس'], 'area' => 'logistics', 'why' => $notBuilt, 'by_file' => ['parcels', 'payouts']],
    'torod' => ['names' => ['en' => 'Torod', 'ar' => 'طرود'], 'area' => 'logistics', 'why' => $notBuilt, 'by_file' => ['parcels', 'payouts']],
    'dhl' => ['names' => ['en' => 'DHL', 'ar' => 'دي إتش إل'], 'area' => 'logistics', 'why' => $notBuilt, 'by_file' => ['parcels', 'payouts']],
    'fedex' => ['names' => ['en' => 'FedEx', 'ar' => 'فيديكس'], 'area' => 'logistics', 'why' => $notBuilt, 'by_file' => ['parcels', 'payouts']],
    'aramex' => ['names' => ['en' => 'Aramex', 'ar' => 'أرامكس'], 'area' => 'logistics', 'why' => $notBuilt, 'by_file' => ['parcels', 'payouts']],
    'ups' => ['names' => ['en' => 'UPS', 'ar' => 'يو بي إس'], 'area' => 'logistics', 'why' => $notBuilt, 'by_file' => ['parcels', 'payouts']],
    'smsa' => ['names' => ['en' => 'SMSA', 'ar' => 'سمسا'], 'area' => 'logistics', 'why' => $notBuilt, 'by_file' => ['parcels', 'payouts']],

    'github' => ['names' => ['en' => 'GitHub', 'ar' => 'جيت هب'], 'area' => 'technology', 'why' => $notBuilt, 'by_file' => ['cost_lines', 'usage_days']],
    'gitlab' => ['names' => ['en' => 'GitLab', 'ar' => 'جيت لاب'], 'area' => 'technology', 'why' => $notBuilt, 'by_file' => ['cost_lines', 'usage_days']],
    'aws' => ['names' => ['en' => 'Amazon Web Services', 'ar' => 'خدمات أمازون السحابية'], 'area' => 'technology', 'why' => $notBuilt, 'by_file' => ['cost_lines', 'usage_days']],
    'cloudflare' => ['names' => ['en' => 'Cloudflare', 'ar' => 'كلاودفلير'], 'area' => 'technology', 'why' => $notBuilt, 'by_file' => ['cost_lines', 'usage_days']],
    'hetzner' => ['names' => ['en' => 'Hetzner', 'ar' => 'هتزنر'], 'area' => 'technology', 'why' => $notBuilt, 'by_file' => ['cost_lines', 'usage_days']],
    'digitalocean' => ['names' => ['en' => 'DigitalOcean', 'ar' => 'ديجيتال أوشن'], 'area' => 'technology', 'why' => $notBuilt, 'by_file' => ['cost_lines', 'usage_days']],
    'google_cloud' => ['names' => ['en' => 'Google Cloud', 'ar' => 'جوجل كلاود'], 'area' => 'technology', 'why' => $notBuilt, 'by_file' => ['cost_lines', 'usage_days']],
    'azure' => ['names' => ['en' => 'Microsoft Azure', 'ar' => 'مايكروسوفت أزور'], 'area' => 'technology', 'why' => $notBuilt, 'by_file' => ['cost_lines', 'usage_days']],
    'openai' => ['names' => ['en' => 'OpenAI', 'ar' => 'أوبن إيه آي'], 'area' => 'technology', 'why' => $notBuilt, 'by_file' => ['cost_lines', 'usage_days']],
    'anthropic' => ['names' => ['en' => 'Anthropic', 'ar' => 'أنثروبيك'], 'area' => 'technology', 'why' => $notBuilt, 'by_file' => ['cost_lines', 'usage_days']],
    'litellm' => ['names' => ['en' => 'LiteLLM', 'ar' => 'لايت إل إل إم'], 'area' => 'technology', 'why' => $notBuilt, 'by_file' => ['cost_lines', 'usage_days']],
    'google_play' => ['names' => ['en' => 'Google Play', 'ar' => 'جوجل بلاي'], 'area' => 'technology', 'why' => $notBuilt, 'by_file' => ['cost_lines', 'usage_days']],
    'app_store_connect' => ['names' => ['en' => 'App Store Connect', 'ar' => 'آب ستور كونكت'], 'area' => 'technology', 'why' => $notBuilt, 'by_file' => ['cost_lines', 'usage_days']],
    'sentry' => ['names' => ['en' => 'Sentry', 'ar' => 'سنتري'], 'area' => 'technology', 'why' => $notBuilt, 'by_file' => ['cost_lines', 'usage_days']],
    'grafana' => ['names' => ['en' => 'Grafana', 'ar' => 'جرافانا'], 'area' => 'technology', 'why' => $notBuilt, 'by_file' => ['cost_lines', 'usage_days']],
    'uptime_kuma' => ['names' => ['en' => 'Uptime Kuma', 'ar' => 'أب تايم كوما'], 'area' => 'technology', 'why' => $notBuilt, 'by_file' => ['cost_lines', 'usage_days']],
];
