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

    // Systems of the company itself. Each is read by the contract for its kind once it answers, and by file until then.
    'lynomia' => ['names' => ['en' => 'Lynomia', 'ar' => 'لينوميا'], 'area' => 'own', 'why' => [
        'en' => 'It does not answer questions yet. Its contract is ready: "A platform of one\'s own" (own_platform), version v1, in docs/v7/OWN_SYSTEMS_CONTRACT.md, with an example of every answer. Bring its subscriptions and costs in as files until then.',
        'ar' => 'لا يجيب عن الأسئلة بعد. عقده جاهز: «منصة خاصة بك» (own_platform) بالإصدار v1 في docs/v7/OWN_SYSTEMS_CONTRACT.md مع مثال لكل إجابة. استورد اشتراكاته وتكاليفه ملفات حتى ذلك الحين.',
    ], 'by_file' => ['subscriptions', 'cost_lines']],
    'store_syria' => ['names' => ['en' => 'Store Syria', 'ar' => 'متجر سوريا'], 'area' => 'own', 'why' => [
        'en' => 'It does not answer questions yet. Its contract is ready: "A shop or interface of one\'s own" (own_shop), version v1, in docs/v7/OWN_SYSTEMS_CONTRACT.md, with an example of every answer. Bring its orders in as a file until then.',
        'ar' => 'لا يجيب عن الأسئلة بعد. عقده جاهز: «متجر أو واجهة خاصة بك» (own_shop) بالإصدار v1 في docs/v7/OWN_SYSTEMS_CONTRACT.md مع مثال لكل إجابة. استورد طلباته ملفًا حتى ذلك الحين.',
    ], 'by_file' => ['orders', 'stock', 'payouts']],
    'delivery_syria' => ['names' => ['en' => 'Delivery Syria', 'ar' => 'توصيل سوريا'], 'area' => 'own', 'why' => [
        'en' => 'It does not answer questions yet. Its contract is ready: "A delivery system of one\'s own" (own_logistics), version v1, in docs/v7/OWN_SYSTEMS_CONTRACT.md, with an example of every answer. Bring its parcels and settlements in as files until then.',
        'ar' => 'لا يجيب عن الأسئلة بعد. عقده جاهز: «نظام توصيل خاص بك» (own_logistics) بالإصدار v1 في docs/v7/OWN_SYSTEMS_CONTRACT.md مع مثال لكل إجابة. استورد شحناته وتسوياته ملفات حتى ذلك الحين.',
    ], 'by_file' => ['parcels', 'payouts']],

    'tiktok_ads' => ['names' => ['en' => 'TikTok Ads', 'ar' => 'إعلانات تيك توك'], 'area' => 'marketing', 'why' => [
        'en' => 'Its reader is not built yet. TikTok shows the documentation of what it answers only inside its developer portal, so the reader would have been guessed. Bring in the report of the Ads Manager as a file until then.',
        'ar' => 'قارئه لم يُبنَ بعد. لا تعرض تيك توك توثيق إجاباتها إلا داخل بوابة المطورين، ولا نبني على التخمين. استورد تقرير مدير الإعلانات ملفًا حتى ذلك الحين.',
    ], 'by_file' => ['ad_days', 'campaigns']],
    'microsoft_ads' => ['names' => ['en' => 'Microsoft Advertising', 'ar' => 'إعلانات مايكروسوفت'], 'area' => 'marketing', 'why' => [
        'en' => 'Its reader is not built yet. Microsoft writes the days into a file and does not say in its documentation at which address it lies, and only addresses named beforehand are asked from here. Bring in the report of Microsoft Advertising as a file until then.',
        'ar' => 'قارئه لم يُبنَ بعد. تكتب مايكروسوفت الأيام في ملف ولا تذكر في توثيقها عنوان المكان الذي تضعه فيه، ونحن لا نسأل إلا عناوين معروفة مسبقًا. استورد تقرير Microsoft Advertising ملفًا حتى ذلك الحين.',
    ], 'by_file' => ['ad_days', 'campaigns']],
    'amazon_ads' => ['names' => ['en' => 'Amazon Ads', 'ar' => 'إعلانات أمازون'], 'area' => 'marketing', 'why' => [
        'en' => 'Its reader is not built yet. Amazon writes the days into a file and does not say in its documentation at which address it lies for Europe and the Middle East, and only addresses named beforehand are asked from here. Bring in the report of Amazon Ads as a file until then.',
        'ar' => 'قارئه لم يُبنَ بعد. تكتب أمازون الأيام في ملف ولا تذكر في توثيقها عنوان المكان الذي تضعه فيه لأوروبا والشرق الأوسط، ونحن لا نسأل إلا عناوين معروفة مسبقًا. استورد تقرير إعلانات أمازون ملفًا حتى ذلك الحين.',
    ], 'by_file' => ['ad_days', 'campaigns']],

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
        'en' => 'Wio publishes no documentation of an interface for its business customers. Ask the support in the Wio Business app whether one that only reads can be had for your company. Until then download the statement for a period in the app and bring it in as a file.',
        'ar' => 'لا ينشر بنك ويو وثائق لواجهة تخص عملاءه من الشركات. اسأل الدعم في تطبيق Wio Business إن كان يمكن إتاحة واجهة للقراءة فقط لشركتك. حتى ذلك الحين نزّل كشف الفترة من التطبيق وأدخله كملف.',
    ]],
    'local_banks' => ['names' => ['en' => 'Another bank', 'ar' => 'بنك آخر'], 'area' => 'banking', 'by_file' => ['movements', 'balances'], 'blocked' => [
        'en' => 'Banks give an interface to a company by a contract of their own, each in its own way. Ask your bank for a statement as a file each day or each month: MT940, CAMT.053, OFX, Excel or CSV can be brought in. If it offers an interface that only reads, send its documents to the administrator, who can describe it here.',
        'ar' => 'تمنح البنوك الواجهة للشركة بعقد خاص، ولكل بنك طريقته. اطلب من بنكك كشف الحساب كملف يوميًا أو شهريًا: يمكن إدخال MT940 وCAMT.053 وOFX وExcel وCSV. إن أتاح واجهة للقراءة فقط، فأرسل وثائقها إلى مدير النظام ليصفها هنا.',
    ]],

    'm5azn' => ['names' => ['en' => 'M5AZN', 'ar' => 'مخازن'], 'area' => 'logistics', 'by_file' => ['parcels', 'stock', 'payouts'], 'blocked' => [
        'en' => 'M5AZN publishes no documentation of an interface: its shops are joined from its own panel. Ask its support or your account manager for an interface that only reads shipments with their states, stock by warehouse and the cash paid out, together with its description and a key for this platform alone. Until then export the shipments, the stock and the cash statement from the panel and bring them in as files.',
        'ar' => 'لا تنشر مخازن وثائق لواجهة، والمتاجر تُربط من لوحتها. اطلب من الدعم أو من مدير حسابك واجهة للقراءة فقط تشمل الشحنات وحالاتها والمخزون في كل مستودع والمبالغ المحوَّلة، مع وصفها ومفتاح لهذه المنصة وحدها. حتى ذلك الحين صدّر الشحنات والمخزون وكشف التحصيل من اللوحة وأدخلها كملفات.',
    ]],
    'torod' => ['names' => ['en' => 'Torod', 'ar' => 'طرود'], 'area' => 'logistics', 'by_file' => ['parcels', 'payouts'], 'blocked' => [
        'en' => 'The documentation of Torod cannot be read from here: its page shows no content. Ask Torod for the description of its orders and tracking questions, and for a key that cannot create or cancel a shipment. Until then export the orders from its panel and bring them in as a file.',
        'ar' => 'لا يمكن قراءة وثائق طرود من هنا، فصفحتها لا تعرض أي محتوى. اطلب من طرود وصف أسئلة الطلبات والتتبع ومفتاحًا لا يستطيع إنشاء شحنة أو إلغاءها. حتى ذلك الحين صدّر الطلبات من لوحتها وأدخلها كملف.',
    ]],
    'aramex' => ['names' => ['en' => 'Aramex', 'ar' => 'أرامكس'], 'area' => 'logistics', 'by_file' => ['parcels', 'payouts'], 'blocked' => [
        'en' => 'Aramex describes its tracking to customers only: what its update codes mean stands in a manual its site does not hand out, and each question carries the name and password of the account. Ask your account manager for the manual of the Shipments Tracking API with the list of update codes, and for a user that can only track. Until then bring in the shipment report and the COD statement as files.',
        'ar' => 'تصف أرامكس خدمة التتبع لعملائها فقط: معاني رموز التحديث في دليل لا يتيحه موقعها، وكل سؤال يحمل اسم الحساب وكلمة مروره. اطلب من مدير حسابك دليل Shipments Tracking API مع قائمة رموز التحديث ومستخدمًا للتتبع فقط. حتى ذلك الحين أدخل تقرير الشحنات وكشف التحصيل كملفات.',
    ]],
    'smsa' => ['names' => ['en' => 'SMSA', 'ar' => 'سمسا'], 'area' => 'logistics', 'by_file' => ['parcels', 'payouts'], 'blocked' => [
        'en' => 'SMSA gives the description of its interface to customers with a contract, and what can be read in the open names its questions and not its answers. Ask your account manager for the documentation of tracking with the list of its states, and for a key that only tracks. Until then bring in the shipment report and the COD statement as files.',
        'ar' => 'تعطي سمسا وصف واجهتها للعملاء المتعاقدين، والمتاح للعموم يذكر الأسئلة ولا يصف الإجابات. اطلب من مدير حسابك وثائق التتبع مع قائمة الحالات ومفتاحًا للتتبع فقط. حتى ذلك الحين أدخل تقرير الشحنات وكشف التحصيل كملفات.',
    ]],
    'noon_fulfilment' => ['names' => ['en' => 'Fulfilled by noon', 'ar' => 'تخزين نون (FBN)'], 'area' => 'logistics', 'by_file' => ['stock', 'parcels'], 'blocked' => [
        'en' => 'noon describes questions about orders and about stock that lies with the seller, and none about what lies in its own warehouses. The orders and the payouts of noon are read by its own connector. For the stock in its warehouses export the inventory report in Seller Lab and bring it in as a file, or ask your account manager at noon for a described question about it.',
        'ar' => 'تصف نون أسئلة عن الطلبات وعن المخزون الموجود لدى البائع، ولا تصف سؤالًا عمّا في مستودعاتها. طلبات نون ومدفوعاتها يقرأها موصلها. أما مخزون مستودعاتها فصدّر تقرير المخزون من Seller Lab وأدخله كملف، أو اطلب من مدير حسابك في نون سؤالًا موصوفًا عنه.',
    ]],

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
