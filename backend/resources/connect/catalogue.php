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

    'relay' => ['names' => ['en' => 'Relay', 'ar' => 'ريلاي'], 'area' => 'banking', 'by_file' => ['movements', 'balances'], 'blocked' => [
        'en' => 'Relay offers no public interface. Its help page of 11 August 2026 says so and asks businesses that need one to tell its Customer Experience team. Until then export the transactions in Relay and bring them in as a file.',
        'ar' => 'لا توفّر ريلاي واجهة عامة. تذكر صفحة المساعدة لديها بتاريخ 11 أغسطس 2026 ذلك وتطلب ممن يحتاجها مراسلة فريق خدمة العملاء. حتى ذلك الحين صدّر الحركات من ريلاي وأدخلها كملف.',
    ]],
    'payoneer' => ['names' => ['en' => 'Payoneer', 'ar' => 'بايونير'], 'area' => 'banking', 'by_file' => ['movements', 'balances'], 'blocked' => [
        'en' => 'Payoneer gives the number and secret of an application only to those it accepts, and its documentation cannot be read without its site letting one in. Ask your account manager at Payoneer for an application with the right to read alone, for balances and transactions of your own account. Until then download the transactions report and bring it in as a file.',
        'ar' => 'لا تمنح بايونير رقم التطبيق وسرّه إلا لمن تقبله، ولا يمكن قراءة وثائقها دون إذن موقعها. اطلب من مدير حسابك في بايونير تطبيقًا بصلاحية القراءة فقط لأرصدة حسابك وحركاته. حتى ذلك الحين نزّل تقرير الحركات وأدخله كملف.',
    ]],
    'mashreq' => ['names' => ['en' => 'Mashreq', 'ar' => 'بنك المشرق'], 'area' => 'banking', 'by_file' => ['movements', 'balances'], 'blocked' => [
        'en' => 'Mashreq gives its interface for statements and balances to corporate customers it has taken on for it: the client ID, the secret and the address come from the bank. Ask your relationship manager for Account Statement and Account Balance, for reading only and without Payment Initiation. Until then bring in the statement as a file, best as MT940.',
        'ar' => 'يتيح بنك المشرق واجهة الكشوف والأرصدة للشركات التي سجّلها لهذه الخدمة: معرّف العميل والسر والعنوان تأتي من البنك. اطلب من مدير علاقتك خدمتي Account Statement وAccount Balance للقراءة فقط ودون Payment Initiation. حتى ذلك الحين أدخل كشف الحساب كملف، والأفضل بصيغة MT940.',
    ]],
    'wio' => ['names' => ['en' => 'Wio Bank', 'ar' => 'بنك ويو'], 'area' => 'banking', 'by_file' => ['movements', 'balances'], 'blocked' => [
        'en' => 'Wio publishes no documentation of an interface for its business customers. Ask the support in the Wio Business app whether one that only reads can be had for your company. Until then download the statement for a period in the app, which costs nothing, and bring it in as a file.',
        'ar' => 'لا ينشر بنك ويو وثائق لواجهة تخص عملاءه من الشركات. اسأل الدعم في تطبيق Wio Business إن كان يمكن إتاحة واجهة للقراءة فقط لشركتك. حتى ذلك الحين نزّل كشف الفترة من التطبيق مجانًا وأدخله كملف.',
    ]],
    'local_banks' => ['names' => ['en' => 'Another bank', 'ar' => 'بنك آخر'], 'area' => 'banking', 'by_file' => ['movements', 'balances'], 'blocked' => [
        'en' => 'Banks give an interface to a company by a contract of their own, each in its own way. Ask your bank for a statement as a file each day or each month: MT940, CAMT.053, OFX, Excel or CSV can be brought in. If it offers an interface that only reads, send its documents to the administrator, who can describe it here.',
        'ar' => 'تمنح البنوك الواجهة للشركة بعقد خاص، ولكل بنك طريقته. اطلب من بنكك كشف الحساب كملف يوميًا أو شهريًا: يمكن إدخال MT940 وCAMT.053 وOFX وExcel وCSV. إن أتاح واجهة للقراءة فقط، فأرسل وثائقها إلى مدير النظام ليصفها هنا.',
    ]],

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
