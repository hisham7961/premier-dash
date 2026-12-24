<?php

declare(strict_types=1);

/** The words for how public pages were read, by the codes the reader gives. */
return [
    // How a page was found.
    'states' => [
        'read' => 'قُرئت',
        'unchanged' => 'قُرئت ولم يتغيّر فيها شيء',
        'moved' => 'انتقلت إلى عنوان آخر',
        'refused' => 'لم تُقرأ، بقواعدنا أو بقواعد الموقع',
        'blocked' => 'الموقع لا يسمح بقراءة الصفحة',
        'needs_a_browser' => 'تحتاج إلى متصفح لقراءتها',
        'gone' => 'لم تعد موجودة',
        'failed' => 'تعذّرت قراءتها',
        'paused' => 'لم تُطلب الآن',
        'over_budget' => 'نفد المسموح به',
    ],

    // Why a page was not read.
    'why' => [
        'research_is_off' => 'قراءة الصفحات العامة موقوفة على هذا الخادم.',
        'research_is_paused' => 'قراءة الصفحات العامة موقوفة مؤقتًا.',
        'host_is_paused' => 'أوقف أحدهم القراءة من هذا الموقع مؤقتًا.',
        'host_rests_after_errors' => 'ردّ الموقع بأخطاء عدة مرات، فتُرك فترة قبل المحاولة من جديد.',
        'host_is_not_asked_so_often' => 'طُلبت صفحة من هذا الموقع قبل قليل، وتُطلب هذه لاحقًا.',
        'being_read_already' => 'الصفحة قيد القراءة الآن.',
        'not_a_public_address' => 'هذا ليس عنوان صفحة عامة.',
        'address_without_end' => 'العنوان واحد من سلسلة لا تنتهي.',
        'not_encrypted' => 'الصفحة متاحة من دون تشفير فقط.',
        'address_is_not_public' => 'العنوان لا يؤدي إلى الإنترنت العام.',
        'one_of_our_own_systems' => 'العنوان يخص أحد أنظمتكم.',
        'host_is_excluded' => 'الموقع مستبعد.',
        'part_of_the_site_is_excluded' => 'هذا القسم من الموقع مستبعد.',
        'robots_file_forbids_it' => 'يطلب الموقع من القارئات الآلية ألا تفتح هذه الصفحة.',
        'robots_file_not_readable' => 'تعذّرت قراءة قواعد الموقع للقارئات الآلية، فلا يُقرأ منه شيء.',
        'site_reserves_its_text' => 'يحتفظ الموقع بحقوق نصه ولا يسمح بتحليله آليًا.',
        'too_large' => 'الصفحة أكبر من الحد المسموح.',
        'offered_as_a_download' => 'العنوان يقدّم ملفًا للتنزيل وليس صفحة.',
        'kind_of_file_not_read' => 'لا تُقرأ الملفات من هذا النوع.',
        'not_the_kind_it_says' => 'الملف من نوع غير الذي يعلنه الموقع.',
        'login' => 'الصفحة متاحة لمن يسجّل الدخول فقط.',
        'captcha' => 'يطلب الموقع إثبات أن القارئ إنسان.',
        'pay_wall' => 'الصفحة متاحة بمقابل.',
        'bot_defence' => 'يصدّ الموقع القارئات الآلية.',
        'forbidden_by_the_site' => 'لا يتيح الموقع هذه الصفحة.',
        'not_found' => 'لا توجد صفحة على هذا العنوان.',
        'taken_down' => 'يقول الموقع إنه أزال الصفحة.',
        'host_does_not_resolve' => 'لم يُعثر على موقع بهذا الاسم.',
        'timed_out' => 'تأخر الموقع في الرد.',
        'certificate_not_accepted' => 'شهادة الموقع غير صالحة.',
        'no_connection' => 'تعذّر الوصول إلى الموقع.',
        'did_not_complete' => 'انقطع الاتصال قبل اكتمال الصفحة.',
        'way_out_not_usable' => 'الوسيط المخصص لخروج البحث إلى الإنترنت غير معدّ إعدادًا صحيحًا على هذا الخادم.',
        'server_error' => 'ردّ الموقع بخطأ من جهته.',
        'site_asked_us_to_wait' => 'طلب الموقع الانتظار قبل المحاولة من جديد.',
        'answer_not_understood' => 'تعذّر فهم رد الموقع.',
        'too_many_redirects' => 'يحيل الموقع القارئ من عنوان إلى آخر بلا نهاية.',
        'redirect_without_a_target' => 'يحيل الموقع القارئ من دون أن يحدد إلى أين.',
        'letters_not_readable' => 'لا تذكر الصفحة ترميز حروفها.',
        'page_is_written_by_a_script' => 'الصفحة فارغة إلى أن يعمل نص برمجي فيها.',
        'pages_of_the_day_for_this_host' => 'بلغ عدد الصفحات المطلوبة من هذا الموقع اليوم حدّه.',
        'kept_copy_is_recent' => 'النسخة المحفوظة هنا حديثة بما يكفي.',
        'browser_is_busy' => 'المتصفح مشغول بصفحة أخرى، وستُطلب هذه لاحقاً.',
        'page_led_to_another_site' => 'نقل برنامجٌ في الصفحة القارئَ إلى موقع آخر، ولا يُتبع ذلك.',
        'browser_does_not_answer' => 'المتصفح المخصص لهذه الصفحات لا يجيب.',
        'browser_without_its_cell' => 'يعمل المتصفح دون العزل الذي يجب أن يفتح كل صفحة داخله.',
    ],

    // Why a search was not made, or what it leaves open.
    'search' => [
        'turned_off' => 'موقوف.',
        'browser_is_not_set_up' => 'لم يُجهَّز متصفح على هذا الخادم.',
        'no_lists_entered' => 'لم تُدخل أي قائمة عامة بعد.',
        'no_list_for_this_language_or_place' => 'لا يغطي هذه اللغة أو هذا المكان أو هذا النوع من الصفحات.',
        'list_address_not_usable' => 'عنوان القائمة غير صالح للاستعمال.',
        'no_addresses_given' => 'لم تُعطَ عناوين للشركة كي يُبحث فيها.',
        'no_key' => 'لم يُدخل مفتاح.',
        'no_price' => 'لم يكتب أحد كلفة البحث الواحد.',
        'searches_of_the_day_used_up' => 'استُنفدت عمليات البحث المسموح بها لليوم.',
        'key_not_accepted' => 'الخدمة لا تقبل المفتاح.',
        'service_did_not_answer' => 'لم تُجب الخدمة، أو أجابت بما لا يُقرأ.',
        'service_allows_no_more' => 'لا تسمح الخدمة بمزيد من البحث الآن.',
        'no_model_with_search' => 'لا يوجد نموذج متصل يستطيع البحث في الويب.',
        'no_budget' => 'لا توجد ميزانية تسمح بذلك.',
        'nobody_answers_for_the_cost' => 'لم يعد لمن شغّله حساب هنا، ويلزم أن يشغّله شخص آخر من جديد.',
        'words_may_not_go_out' => 'لا يجوز أن تخرج هذه الكلمات: فهي فارغة أو طويلة جداً أو فيها عنوان أو رقم طويل.',
        'only_free_ways_were_asked' => 'طُلب البحث بالطرق المجانية وحدها.',
        'only_known_places_were_searched' => 'بُحث في القوائم والعناوين المعروفة وحدها، لا في الويب كله.',
        'no_model_to_translate' => 'لا يوجد نموذج متصل يستطيع الترجمة.',
        'nothing_left_to_translate' => 'لم يبق هنا ما يُترجم.',
        'translation_changed_figures' => 'لم تحافظ الترجمة على أرقام الأصل، فلم تُحفظ.',
    ],

    // What an allowance ran out of.
    'used_up' => [
        'pages' => 'الصفحات',
        'bytes' => 'حجم البيانات',
        'seconds' => 'الوقت',
        'renders' => 'الصفحات المفتوحة في المتصفح',
        'searches' => 'عمليات البحث',
        'money' => 'المال',
    ],

    // What kind of publisher it is.
    'kinds' => [
        'unknown' => 'غير معروف',
        'official_statistics' => 'إحصاءات رسمية',
        'official_body' => 'جهة رسمية',
        'directory' => 'دليل أعمال',
        'company_site' => 'موقع شركة',
        'catalogue' => 'كتالوج',
        'marketplace' => 'سوق إلكترونية',
        'reviews' => 'تقييمات',
        'ad_library' => 'مكتبة إعلانات',
        'app_store' => 'متجر تطبيقات',
        'video_channel' => 'قناة فيديو',
        'social' => 'شبكة اجتماعية',
        'report' => 'تقرير قطاعي',
        'news' => 'أخبار',
        'trends' => 'اتجاهات البحث',
    ],

    // What must not be read into it.
    'limits' => [
        'publisher_not_known' => 'لم يحدد أحد بعد من ينشر هنا.',
        'entries_made_by_the_listed' => 'كثيرًا ما يكتب البيانات أصحابها المدرجون.',
        'says_it_of_itself' => 'الناشر يتحدث عن نفسه.',
        'sellers_say_it' => 'الأسعار والأوصاف من البائعين أنفسهم.',
        'opinions_of_those_who_wrote' => 'التقييمات آراء من كتبوها.',
        'no_spending_and_no_success' => 'تُظهر الإعلانات التي نُشرت، لا المبالغ المصروفة ولا نتائجها.',
        'part_of_it_not_public' => 'لا يُرى إلا المتاح من دون تسجيل دخول.',
        'estimates_of_the_author' => 'كثير من الأرقام تقديرات من الكاتب.',
        'reported_by_others' => 'منقول عن آخرين.',
        'relative_interest_and_no_sales' => 'المؤشر اهتمام نسبي، لا مبيعات ولا حصة سوقية.',
    ],

    // What is odd about a page.
    'signs' => [
        'has_hidden_text' => 'فيها نص لا يراه الزائر',
        'speaks_to_machines' => 'فيها عبارات موجهة إلى البرامج التي تقرؤها',
        'names_another_site_as_its_own' => 'تذكر موقعًا آخر على أنه عنوانها الأصلي',
        'says_it_is_another_site' => 'تدّعي أنها موقع آخر',
        'links_without_end' => 'تؤدي إلى عناوين لا تنتهي',
        'longer_than_is_kept' => 'أطول مما يُحفظ منها',
        'part_of_it_not_readable' => 'تعذّرت قراءة جزء منها',
    ],

    // Why a fact is not taken for sure.
    'doubts' => [
        'page_shows_another_price' => 'تعرض الصفحة للزائر سعرًا آخر',
        'far_from_the_last_reading' => 'بعيد جدًا عن السعر في القراءة السابقة',
        'page_says_two_things' => 'تذكر الصفحة قيمتين مختلفتين',
    ],

    // How a site stands with us.
    'standings' => [
        'open' => 'يُقرأ',
        'paused' => 'موقوف مؤقتًا',
        'excluded' => 'مستبعد',
    ],

    // Why somebody closed a site to us.
    'closed_because' => [
        'its_terms' => 'شروطه لا تسمح بذلك',
        'it_asked_us' => 'طلب الموقع ذلك',
        'not_trustworthy' => 'ما ينشره لا يوثق به',
        'harmful' => 'قد يكون ضارًا',
        'not_needed' => 'لا حاجة إليه',
        'being_looked_at' => 'قيد المراجعة',
    ],

    // How far a word reaches.
    'natures' => [
        'fact' => 'حقيقة من مصدر رسمي',
        'statement' => 'مذكور من الناشر',
        'claim' => 'ادعاء من الناشر',
        'opinion' => 'رأي',
        'measurement' => 'محسوب من الموقع',
        'estimate' => 'تقدير',
    ],

    // Why something was not saved.
    'not_saved' => 'لم يُحفظ شيء.',
    'problems' => [
        'list_address_not_usable' => 'عنوان القائمة غير صالح للاستعمال.',
        'list_is_there_already' => 'هذه القائمة مُدخلة من قبل.',
        'list_has_no_place_for_the_words' => 'يحتاج البحث المفتوح إلى {words} في عنوانه حيث توضع الكلمات، ولا يجوز ذلك في غيره.',
        'not_a_name' => 'هذا ليس اسم موقع عام.',
    ],
];
