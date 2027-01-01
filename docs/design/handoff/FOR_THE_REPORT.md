# لتقرير المالك (يُجمَع أثناء العمل)

## خلل كان في الإصدار الحالي V7 وأُصلح في الواجهة (دون تغيير الخادم)
- ملف من صفحة في مركز المؤسسة (PDF/Excel/CSV): كان الخادم يردّ كل طلب 422 لأن الشركات كانت في متن الطلب لا في عنوانه. أُصلح في الويب (2dcb0d993) والهاتف (525445d5c)، ومثبَّت باختبار.
- أسئلة «ماذا لو» لمركز المؤسسة من الهاتف: مردودة 422 للسبب نفسه (التجربة والحفظ والإعادة والعرض على المجلس والحذف). أُصلح (e662ed09c). جُرّب على الخادم: المتن وحده 422، والعنوان 200، في الإصدارين.

## أمور في الخادم لم تُمَسّ (قرار المالك)
- الإيراد نفسه يُقاس على فترة سابقة مختلفة: الرئيسية −10.73٪ واللوحة الخاصة +14.43٪ (`/dashboard` و`/dashboards/{id}/render`).
- رموز محفوظة تظهر كما هي بالعربية: supply.returns (faulty, did_not_like, wrong_size, arrived_late, damaged)، supply.delivery (refused, home, gulf)، paid_search, last_click، Owner, Medium, Skin care.
- جمل إنجليزية تقول الواحد جمعًا: "1 days late"، "for the 1 days left" (strategy_spend.php:75).
- treasury.ahead: «6,509,886 د.ك في الدفاتر» والخط الأسبوعي تحته يبدأ قرب −4.5M بلا نقطة لليوم.
- الأرقام المختصرة تُقطع ولا تُقرَّب (−6,593,918 ← −6.5M): كذلك في الإصدار السابق، قاعدة في lib/money.js والهاتف.

## ملفات خادم تختلف عن V7 (جلسات سابقة)
BoundedProgram.php (حد الذاكرة بـprlimit) · WorkbookClaims.php (تعليق) · SecurityHeaders.php (خطوط الواجهة من الخادم نفسه) · composer (مكتبة الجداول 4.33.2) · كلمتان في lang: enterprise_commerce by_chance، enterprise_tower law. SiteState.php (وسط المنافسين، بإذن المالك ١ يناير). المسارات والإعدادات وقاعدة البيانات كما هي.

## صدق القياس
- أجهزة: محاكي أندرويد ومحاكي آيفون 17 (iOS 26.5)، لا جهاز حقيقي.
- إطارات المبنى على أجهزة GitHub بلا بطاقة رسوم: لا تقول شيئًا عن جهاز حقيقي.
- SecurityOfTheCenterTest: حلقة ['proof','device','look'] (اختبار الأسرار يستثني وظائف الإثبات).
- (server, not touched) Collections of the same days: 701,569.670 on home, 700,885.550 on Payments and on one's own dashboard; both are the server's answers, the same in V7. One of the payments has no word from Odoo on whether it is a transfer between own accounts.
- In the app a paper's correction, saving its details etc. send the same requests as before (tried by hand in both releases).
- `GET …/enterprise/…/tower.health` answers 500 to the reader of marketing alone (enterprise front page): a fault of the server, so in V7 as well; not touched (dn1).
- Faults that came back (`/admin/errors`): the server names them `has_regressed`, both clients read `is_regressed`, so neither V7's page nor its app ever showed one as come back. The web page takes the server's name now; the app with piece mc0.
- The first day of the house (nothing written yet about the law, the strategy, the offices): 79 of 270 pages were one small line at the top of an empty page; to be settled in the shared part (dp0) and looked at again.

## السرعة (قياس وقت المعالج في خيط المتصفح الرئيسي، على هذه الآلة، ملي ثانية)
- السبب الأول: ما يكتب الأرقام والتواريخ كان يُصنع من جديد في كل مرة؛ الثاني: كل صفحة كانت تبحث عن ٣٠٠ عنوان بين كل الصفحات مرتين. الرئيسية ٦٣٧ → ٤١٠ (V7: ٣٣٩). الباقي ١٫٠–١٫٧ ضعف V7، لأن الصفحات الجديدة ضعف العناصر (رسوم).
- الرقم الأول يُسأل عنه قبل غيره ويُرسم قبل ما تحته (الرئيسية والمالية). جدول GitHub: 52668951094 قبل، 52734833244 بعد.
- مبنى المكاتب: من ≈13 إلى ≈240 صورة في ست ثوانٍ على آلة بلا بطاقة رسوم. شريط الفلاتر كان يُجمّد المتصفح عند عروض معيّنة (في التصميم الجديد وحده، أُصلح قبل أن يخرج).

## ما تغيّر في كل صفحة ولا يُرى في صورة واحدة
- رأس الصفحة: 1440: المؤسسة 252→201، القانون 234→209، الاستراتيجية 193→137، المكاتب 257→185 بكسل حتى أول قطعة.
- كل نافذة تُنهي أو تحذف تقول باسم ماذا (كانت «إزالة؟» بلا اسم في نحو ٢٥ موضعًا).
- ما لم يُكتب بعد: نصف الصفحات الفارغة تقول ما الذي يملؤها وتضع زره.
- الدول بالعربية في الصفحات العربية (كانت بالإنجليزية في الإحصاء والمستكشف).
- الزمن من اليسار إلى اليمين في اللغتين؛ وسائر الصفحة مع القراءة.
- النماذج تقول عند كل خانة ما الذي ينقصها، وتأخذ القارئ إلى أول خانة ناقصة؛ والنافذة التي تعاين أو تقارن فقط لا تقول «حُفظ».
- اللون الليموني لمن بيده أن يتصرف وحده: من لا يملك الصلاحية يرى القطعة نفسها بلون الانتظار (العنبر)، فلا يُطلب منه ما ليس له.
- مبدّل الشركات والأيام لا يظهر حيث لا يغيّر شيئًا (التعاريف، الإشعارات، الإعدادات، المراكز الثلاثة لها مبدّلها).
- اختيار شركة أخرى وسجلٌّ مفتوح يعود إلى قائمة سجلات الشركة المختارة (`e5518f757`؛ V7 كان يُبقي سجل الشركة الأولى مفتوحًا تحت اسم الثانية).
- في اليد: الشركات في صف واحد يتحرك، واسم الشركة كامل، وأول رقم أقرب إلى الأعلى؛ والعدد الذي يقود الصفحة كبير كما في سطح المكتب.
- أسماء الحقول مسموعة عند صناديقها في التطبيق؛ الاختيارات كاملة في اليد؛ الأسماء اللاتينية معلنة بلغتها لقارئ الشاشة.

## في الخادم، قيل بعد القطع ولم يُمَسّ
- صفوف ملفات XLSX نصوص لا أرقام؛ الورقة العربية لا تبدأ من اليمين؛ لا رأس ثابت؛ العملة غير مذكورة؛ رؤوس PDF الكحلية (يعمل dp0 على القوالب، والأرقام في الخادم).
- عنوان رسالة يقول «شركة» مرتين؛ كلمات عربية من الخادم على صفحات إنجليزية (legal_advisers)؛ أسماء منتجات إنجليزية يصنعها الخادم في تمارين الأكاديمية العربية؛ جموع إنجليزية ("None of the 1 lines…")؛ strategy_plans.php "Looked at again…".

- (server, not touched) A review of the money by the assistants says `executives.because.sales_taxed_abroad` as a code where no rule settles the sales taxed abroad: the sentence stands in `lang/{en,ar}/executives.php` under `finding` and is asked for under `because`. Mend: the same line under `because` in both files.

- أسماء أسطر إصدارات الموصِّل (`/enterprise/connectors/versions/…`) مفاتيح يكتبها الخادم كما هي؛ لم تُلمس.
- أكبر قطعة في `/legal` على الهاتف 2348 ← 3020: كانت أكبر قطعة عنوان الصفحة وهي خالية، وهي الآن جوابها؛ والجواب نفسه يصل أبكر (3146 ← 2239) والصفحة تكتمل أبكر (3653 ← 3042).

## من جولة «ماذا لو» (dg0، ٣٠ ديسمبر) — كله في الخادم ولم يُلمس
- سيناريوهان محفوظان أو أكثر يجيبان 500 خارج الإنتاج (`Desk.php` ≈ سطر 112 يحمّل `user` ولا يحمّل `follows`)؛ في الإنتاج لا يظهر لأن التحميل الكسول مسموح هناك.
- ملف إعادة الطلب بالإنجليزية يكتب الرمز `not_assessable`، وملف الميزانيات بالعربية يكتب `on_track` و`company` و`over` رموزًا بين كلمات عربية. وملفات التوقعات بالعربية ليست من اليمين إلى اليسار.

## السرعة وثبات الصفحة أثناء الفتح
- شيفرة الصفحة تُطلب مع سؤال «من القارئ» لا بعده، ومن لحظة الضغط على الرابط؛ وعنوان المركز `/workforce` يجلب غرفته الأولى معه.
- قياس GitHub 52780607518 فوق `88a49ba15` (متصفح مستقل لكل فتح، وسط خمس فتحات، بالملي ثانية، قبل ← بعد). سطح المكتب: أول صورة 840 ← 656، أكبر قطعة 1172 ← 1124، آخر جواب 1122 ← 1140، اكتمالها 1195 ← 1203، المنقول 1314 ← 1034 ك.ب. الهاتف: 1600 ← 988، 2316 ← 1812، 2115 ← 1600، 2313 ← 2217.
- الأبطأ من قبل: `/strategy` على سطح المكتب (أكبر قطعة 1732 ← 1840، آخر جواب 1619 ← 2321): الصفحة تسأل ستة أسئلة بدل واحد لأنها تعرض الأهداف والصحة والحراسة والفرص والقرارات معًا. `/` على سطح المكتب 1176 ← 1276.
- عمل المتصفح: سطح المكتب 451 ← 542، الهاتف 1735 ← 1930 (رسوم أكثر). إطارات غرف المكاتب 29٪ ← 72٪ (سطح المكتب)، 51٪ ← 69٪ (الهاتف).
- لا شيء يتحرك أثناء الفتح: عند 1440 من ٢٦٨ صفحة كانت ٤٦ فوق ٠٫٠٥ في أول جولة، والآن `/legal/workspace` وحدها (0.03–0.08)؛ عند 390 كانت ١٣٦ من ٢٧٠، والآن `/legal/workspace` وحدها (0.073). في الإصدار السابق `/enterprise` 0.277 والآن 0.011. جولة أخيرة كاملة في الختام.
- (server) strategic-health ≈2 s and guard ≈1.3 s on this machine: the slowest answers behind the front page of the strategy, the same in V7.

## Faults of the server that stood in V7 already (found while the pages were remade; nothing of the server was touched)
- `backend/app/Domain/Strategy/Planning/AnalysisDrawn.php:155` and `:168`: a "growth and share" analysis (`bcg`) of a company that has sales answers 500, when it is begun and whenever it is opened: `ResultRow` is an object and is read as an array. Confirmed by reading both; the file is the same as in V7. The page shows the refusal of an answer and every other kind of analysis works. A mend of four places on a branch of its own, for the owner to allow. (Nexora begins from the same code: it wants the mend as well.)
  The mend is written and tried (`scratchpad/server-mends/analysis-drawn.patch`: the class and one test, `AnalysesTest`, 11 pass). It was in the design branch for an hour on 30 December (`e16bec1e9`, by the designer of ds2) and is taken out again: the owner's word is that the answers of the server stay as they are, and a mend goes on a branch of its own.
- `backend/app/Domain/Strategy/Planning/AnalysisLook.php:138` reads a `ResultRow` as an array as well: "Look at the figures" (`POST analyses/{id}/look`) of an analysis of the forces in a market answers 500 once the company has buyers or suppliers and the reader may see them. The same mend: `static fn (ResultRow $row)` with `$row->metrics[$metric]`, and a test.
- Papers in Arabic part the names of companies with a Latin comma (`implode(', ', …)` in `ReportMeta`, `PortfolioController`, `ReorderController`, `AnalyticsController`, as in V7): one word of the owner, together with the two mends above.

## قطع فارغة أكثر من نصفها، والملفات (٣٠ ديسمبر)
- فحص `look/room` يعدّ القطع التي أكثر من نصفها فراغ (من ١٠٥٦ صفحة/مقاسًا): تُسلَّم لأصحابها ويُعاد العدّ في الختام؛ يُذكر ما بقي بصدق.
- الأرقام المخزّنة في صناديق النماذج تبقى كما خزّنها الخادم (بلا فواصل آلاف) لأنها ما يُرسل ثانية.
- ملفات لا يصفها الخادم للورق: `Portfolio.export`، و`FilingDocument.download`، وCSV الخاص بـ`Reconciliation.export` بلا علامة ترميز؛ أُذن لـdp0 بأن يصلح تخطيط الورق والعلامة وحدهما دون أي رقم. يُراجع عند الختام ما صار.
- أسطر إصدارات الموصِّل مفاتيح خام من الخادم.
- قاعدة ما يجده كل قارئ: يُذكر ما كشفه `look/rights` وما أُعيد.

## القياس الثاني للسرعة (GitHub، التشغيل 52796754381، وسط خمس مرات، قبل ← بعد، ملي ثانية)
- الحاسوب ١٤٤٠، الصفحة الوسطى: أول صورة 576 ← 436، أكبر ما يُرى 772 ← 772، الجواب 810 ← 748، اكتمال الصفحة 849 ← 820، المُرسَل 1314 ← 1024 كيلوبايت، الأسئلة 56 ← 62، عمل المعالج 337 ← 385، التحرّك 0.001 ← 0.010، انتظام الحركة 100 ← 100.
- أكبر ما يُرى بالصفحة (الحاسوب): الرئيسية 840 ← 892، المالية 816 ← 772، الطلبات 576 ← 732، العملاء 668 ← 836، المخزون 752 ← 656، التقارير 816 ← 644، التحليلات 728 ← 644، القانون 736 ← 504، الاستراتيجية 1204 ← 1184 (الجواب 1107 ← 1305)، القوى العاملة 772 ← 824 (انتظام الحركة 29 ← 82)، المركز المتصل 828 ← 852 (التحرّك 0.277 ← 0.013)، الإعدادات 692 ← 692.
- الهاتف ٣٩٠، الوسطى: أول صورة 1088 ← 648، أكبر ما يُرى 1600 ← 1260، الجواب 1440 ← 1065، الاكتمال 1619 ← 1482، عمل المعالج 1254 ← 1258، الانتظام 100 ← 99. القانون 1580 ← 1764، القوى العاملة انتظام 28 ← 69، المالية انتظام 100 ← 90.
- القياس الأسبق (52780607518): الحاسوب أول صورة 840 ← 656 وأكبر ما يُرى 1172 ← 1124؛ الهاتف 1600 ← 988 و2316 ← 1812.
- يُقال بصدق: أبطأ قليلًا في أكبر ما يُرى على الحاسوب: الطلبات والعملاء والرئيسية والقوى العاملة؛ وعلى الهاتف القانون. يُعاد القياس في الختام.

## في الخادم، قيل بعد القطع (تتمة)
- حركة بنك قُرئت من ملف يسمّيها الخادم برمز من حروف وأرقام (`f:05f7d0c6…`) لا باسم يعرفه الناس؛ يظهر كذلك في الحالة 27 وفي نافذة ربطها، ويحتاج اسمًا من الخادم (dn2، ٣٠ ديسمبر).
- عنوان سجل واحد يبدأ باسم نوعه بصيغة الجمع: «طلبات المتجر ord-1042» / "Orders of a store ord-1042"؛ صيغة المفرد تأتي من الخادم (dn2، ٣٠ ديسمبر).
- `/workforce/work` يتجاهل `overdue=1` في العنوان: `/tasks` يجيب بـ71 عملًا معها وبدونها، مع أن `WorkforceInABrief.php` يصل إليها بهذا الشرط (dw0، ٣٠ ديسمبر).
- «عبر الحدود» (CrossBorderScreen): جملة الخادم «لم تُزامَن هذه البيانات من أودو بعد» تُقرأ قبل «آخر قراءة للدفاتر في 31 ديسمبر 2026» مباشرةً، والثانية تنقض الأولى. الجملة من `Unavailable.php`، فلم تُلمس.

## أعطال في V7 أُصلحت في الواجهتين (٣٠ ديسمبر، مساءً)
- ما يقع بين منتصف الليل والثالثة فجراً بتوقيت الكويت كان يُكتب في مواضع قليلة بتاريخ اليوم السابق (يوم اعتماد الموازنة، ويوم تأكيد شكل الملف، وآخر قراءة للمخزون في شاشات السوق). يُقرأ اليوم الآن بساعة الشركة في الواجهتين، ويحرسه اختبار في كل منهما (١ يناير).
- الصفحة المغلقة على قارئ في المركز القانوني كانت تقول «لم يُحفظ هذا. الأسباب مذكورة أدناه.» بلا أسباب؛ صارت تقول السبب الذي يرسله الخادم («هذا الجزء من الدفاتر ليس ضمن صلاحيتك.») على الويب والتطبيق.
- فحص ما يجده كل قارئ (٢٦ قارئًا، ٣٥٢ عنوانًا، ٩٬١٥٢ فتحة في الإصدارين؛ التشغيل 52805932836): لا صفحة أُغلقت ولا رقم ضاع على قارئ كان يراه. ما وُجد: الرئيسية والمالية كانتا تسألان عمّا لا يحقّ للقارئ فيُرفض؛ لم تعودا تسألان.
- الجولة الثانية لفحص القرّاء فوق `0d0486fb8` (التشغيل 52820462124، نجح): بقي سؤال مرفوض واحد في المالية لمن لا يملك `dashboard.view` (محرّك الأرقام كله خلف هذا الحق)، فلم تعد الصفحة تسأله؛ وقائمة التجارب الفارغة كانت بلا زر «كتابة تجربة» فعاد. ما سواه كلمات طُويت أو قُسمت على صفوف.

- التطبيق، تبديل الشركة (١ يناير ٢٠٢٧): ١٦ صفحة (٧ في مكتب الموظفين، ٧ في الشركات المرتبطة، ٢ في الاستراتيجية) كانت تُبقي جواب الشركة السابقة تحت اسم الجديدة حتى تجيب، وفي بعضها إلى أن تُغلق الصفحة. سبع منها فيها شيء من ذلك في V7 أيضاً. هو عرضٌ لا صلاحيات: الخادم يسأل عن الحق في كل طلب. اختبارٌ عام يبدّل الشركة في كل صفحة تُفتح من دون سجل (`another_choice_test.dart`).
- التطبيق، العلامات التجارية: قاعدة «بحسب الفئة» لم تكن تُحفظ من التطبيق في V7 (يريد الخادم رقم الفئة وحسابها، وكان التطبيق يرسل الكلمات المكتوبة). تُحفظ الآن كما في الويب.

## فحص كل جملة في القاموس (٣٠ ديسمبر، مساءً)
- الويب: 49٬045 جملة عربية قبل، 53٬290 الآن. لم يعد يسمّيها شيء في الشيفرة: نحو تسعين، قُرئت واحدة واحدة؛ ست منها ضاعت حقًا (غرض خمس صفحات وسطر في دفتر الضريبة) وعادت، والباقي صار رسمًا أو كلمة أخرى لها المعنى نفسه.
- التطبيق: 31٬112 قبل، 31٬561 الآن؛ لم يعد يسمّيها شيء: ١٥، تُراجع مع شاشاتها.
- يُعاد الفحصان في الختام (`docs/design/handoff/set/`).

## فحص البيت الفارغ (جديد، ٣٠ ديسمبر ليلًا)
- مؤسسة لم يُكتب فيها إلا القليل: تُفتح كل صفحة في الإصدارين ويُقارن ما يمكن فعله فيها. وُجد حتى الآن: «كتابة تجربة» في صفحة التجارب، و«جداول فارغة للتعبئة» في صفحة الملفات؛ عادا.
- وعاد أيضًا: «أضف مصدراً» في سجل المصادر الرسمية الفارغ، ومعنى كل صنف من أصناف الحسابات قبل نقل أول حساب، وجملة «تُحصى كل ساعة» في صفحة الأخطاء.
- عطل حقيقي وُجد به وأُصلح: `/legal/other-taxes/withholding` كانت لا تعرض قائمة مستندات الموردين حيث لا قاعدة معتمدة تذكر نسبة (الضريبة `null` من الخادم)؛ لا يظهر في العالم المختلق الكامل لأن لكل مستند فيه قاعدة. صار له اختبار.
- سجل الأعطال نفسه (`platform_error_events`) يُقرأ بعد كل مشي: لا عطل آخر من الواجهة في ٢٧٠ عنوانًا.
- التطبيق: الكلمات الـ١٥ التي لا يسمّيها شيء قُرئت في شاشاتها كلها: يُقال المعنى نفسه بكلمات أخرى، ولا شيء ضاع.
- قرّاء الجولة الثانية: كل ما بقي نُظر فيه في الصفحات نفسها؛ لا شيء آخر ضاع.

- Faults of V7 mended on the web (31 Dec): `/legal/filings` — choosing a stage at which no filing stands said "No filing has been opened for this entity yet" and took the choice away; now it says that none stands there and keeps the choice (with its test).
- Words of the server that stay as they are (PHP): "1 things keep customers out." and "The law is not settled for: OM." (a plural of one, a bare country code) in the strategy's briefs and cases.
- The same (PHP), told by the second machine on 31 December, found at 17:40: `evidence_standing.stands` in `backend/lang/ar/monitoring.php:212` says «مقبول، وما زال يُثبت الوفاء.» ("accepted, and still proves that it was met") where the English says "Accepted, and still proves it." On evidence that shows that a duty was *not* met (seen in the app at `/legal/obligations/12`) the Arabic contradicts the line above it. A mend of one line, for instance «مقبول، وما زال يُعتدّ به.», that waits for the owner with the others.
- A board that is made in Arabic from a pattern takes the pattern's Arabic name into its English name as well, so an English reader sees Arabic (`create()` of `DashboardBuilderPage.vue`). The release before does the same; mending it changes what is sent, so it waits for the owner's word.
- The app sends no limit for "ends soon" of a licence: 409 days and 25 days have the same weight in the server's answer.

## Held again, and seen on older browsers (31 December, noon)
- الفحوص: قرأ ثلاثة لم يبنوا الصفحات كل اختبار تغيّر مقابل الإصدار السابق، فسمّوا ٢٥ فحصًا صارت تسأل أقل مما كانت. أُعيدت كلها إلى صرامتها أو أشد (الويب والتطبيق وفحص خط النشر)، وأثبت آخر لم يكتبها أن كل واحد منها يمسك خطأً وُضع عمدًا ثم أُزيل. وبها أُصلحت صفحتان: `/legal/monitoring` تقول يوم كل فحص حيث اختلفت الأيام، و`/cash-flow` تُبقي صف الفترة التي لا يُعرف فيها رقم؛ وفي رسوم التطبيق يُهشَّر التقدير تحت الصفر أيضًا.
- المتصفحات الأقدم: نحو ٧٠ ملفًا من الصفحات الجديدة كانت تطلب من المتصفح دالة (`groupBy`) لا يعرفها آيفون يقف عند iOS 16 (وكل Safari قبل 17.4)، فتبقى صفحات كالمتابعة والمراجعات والذاكرة شبه فارغة هناك. الإصدار السابق طلبها في ملفين فقط. تُعطى الآن للمتصفح قبل أي شيء (`platform/older.js`)، وفحص جديد يمنع طلب ما هو أحدث من المتصفحات التي يُبنى لها الموقع (ربيع 2023 فما بعد: Safari 16.4 وChrome 111 وFirefox 114). رُئي في متصفح نُزعت منه هذه الدوال: ست صفحات تفتح كاملة، وكانت أربع منها تنكسر.
- التطبيق: شاشة المنافس وشاشة ما يبيعه تقرآن الآن أيضًا عنوانين كانت صفحة الويب للشيء نفسه تقرأهما من قبل (`rival-changes` و`rival-comparisons`). قراءة فقط، بالصلاحيات نفسها، ولم يتغير شيء في الخادم.

## In the server, named by the judges of 1 January and left alone

- **رقم خاطئ في الخادم، أُصلح بإذن المالك (١ يناير ٢٠٢٧).** «بجانب المنافسين» في صفحة موقعنا (الويب والتطبيق): وسط المنافسين كان يُحسب خطأً، ويُبنى عليه «أفضل من وسط ما لديهم» أو «أقل». ثلاثة منافسين عند ١٠٠٪ كانوا يعطون ٤٩، واثنان أعطيا ٣٠٧ في اختبار. الآن ١٠٠ و«مثل وسط ما لديهم». الملف `app/Domain/Strategy/Presence/Sites/SiteState.php` (سطر واحد: `map(intval(...))` كانت تمرّر رقم السجل أساساً للعدد)، واختباره في `ReadingOurSitesTest`. تقرأ المقارنة نفسها «قوة العلامة» في جزء الموضع، فتُحسب صحيحة من الآن، وما حُفظ من درجات سابقة يبقى كما حُفظ. المواضع الأخرى التي تستعمل العبارة نفسها (٢٧٤) قُرئت كلها: قيمها أعداد صحيحة أصلاً فلا يصيبها الخطأ. وجده حكم `ms2`.
- Request 447 of the centre of the companies prints a key instead of its words in Arabic (`enterprise_keep.minutes`), where English says "1440 minutes". The dictionaries of both languages have the word (`lasts.minutes`), so the sentence was written down with a key that no dictionary holds.
- Counted sentences that lack the form of their number: "1 days ago", "394 يوم", "1 things keep customers out." (`backend/lang/en/strategy_presence.php:241`); and in Arabic a per cent sign that stands before its figure.
- `lang/ar/enterprise_whatif.php`, `demand_is_assumed`: a space stands before the per cent sign ("% 6"), so the sign can fall on the other side of the figure. The same in the release before.
- A reader without the right is told which right is wanting only where the server's list of pages (`EnterprisePages.php`) holds the page; `project_plans`, `project_plan` and `creative_themes` answer 404 at `auth/pages/NAME`, and there the page says in general that it is not open to them. The same in the release before.
- The list of kept scenarios of the business (`Desk::list` in `app/Domain/Enterprise/WhatIf`) loads who kept each and not whom it follows. In production that is one question to the database more for each scenario; wherever lazy loading is refused (tests, the machines of the work) two kept scenarios make `views/what-if` answer 500. The same in the release before.
- The sentence of the cash outlook (`treasury.outlook`) speaks of "the last two columns"; the app draws no columns there. The same in the release before.

## Acts that no longer stand where the server would refuse them

- The app, TaxWorkingsScreen (`ml1`): the button that keeps a working stands for whoever may keep one (`tax.prepare_calculations`), as on the web; before, everybody saw it and the server refused the others.

## Acts that stand at one more place in the app

The same act, for the same right, with the same questions first; nothing was taken from where it stood. Every piece names its own in the hand-in; so far: a source that nobody can open is looked at anew from the coverage as well (`ms1`, CoverageScreen, "Look now"); the finds are answered on their own page alone, for the list cannot say that values disagree or that a find may be the same as another; the one matter that comes first in My work, and the oldest approval, answered where they stand (`ml2`, InboxScreen, ApprovalsScreen); a proof attached to an agreement from the list of the agreements (`ml3`, AgreementsScreen); the first product without a kind classified on the lime piece (`ml1`, SupplyKindsScreen), what a rule still asks for recorded on it (FilingAdjustmentsScreen), and the payment of the tax that leads (TaxLedgerScreen), each with the sheet of its row; "Ask about the treaty" beside the rate it would change (`ml1`, TaxWithholdingScreen). To be told to the owner, who may want one of them back on its page alone.

On AccountRolesScreen a role is given from its field on the board as well as from the account; on TaxSettingsScreen the first tax without a line is decided on the lime piece as well; on HostsScreen a waiting server is approved, declined or taken away there as well; on AccountScreen a storage that waits is answered on the piece beside the lead (`mn2`, `ml1`, `ms1`). The same sheets, addresses and rights each time.

On IncidentsScreen the gravest incident that nobody has is taken from the list as well (`ms3`): the same address with the same empty body, for the same right (`strategy.prepare`), and only after a sheet that names the incident, says what was found and how sure that is; on its own page it is still one press.

On FilesScreen a file is brought at each source that takes one, as well as at the top of the page. On FileScreen leaving a file out is asked once more by its name before it is done, as on the web (`ms1`).
- `premier:ai-corpus --check` in the pipeline compares a file whose days are counted from today (`resources/ai/evaluation-corpus.json`), so it fails on the first day of every month until the file is written anew. Written anew on 1 January 2027; the command should be given a day of its own (the owner's word is needed: it is PHP).
- سؤال للمالك (لم يُغيَّر، كما في الإصدار السابق): «أكبر فرق» في صفحة المطابقة مع أودو (الويب والتطبيق) يُختار بالرقم المجرّد بين مبالغ بعملات مختلفة (د.إ، ر.س، د.ك، دولار)، فقد لا يكون الأكبر قيمةً. الاقتراح: أن يُقال لكل عملة. تعريف، فلا يُمسّ بلا إذنه.
- التطبيق، إضافة مستخدم: كان الدور يبدأ على «مالك» (أول ما يرسله الخادم)، فمن يضغط حفظ بلا انتباه يعطي كل الصلاحيات. صار التطبيق يطلب اختيار الدور كما يفعل الويب (يُنجزه القطاع الرابع، ١ يناير). وإيقاف مستخدم في التطبيق يسأل أولاً كما في الويب.
- On a paper for going into a market (`strategy/chances/PaperScreen`), "Give out as a task" stands at the next step as well.
- كلام يأتي من الخادم وليس صحيحاً، تُرك كما هو في الإصدار السابق لأنه يحتاج إذن المالك: «orders.how» في `backend/lang/*/enterprise_commerce.php` تقول إن الصفوف مرتّبة بما بقي، وهي مرتّبة باليوم. وتوقعات الاستراتيجية ترجع لمن لا يملك الصلاحية قائمةً فارغة بلا سبب، فتقول الصفحة «لم تُعمل توقعات بعد»، وهذا غير صحيح له، في الويب والتطبيق معاً. والسبب الطويل في ورقة الميزانية (`Budget.export`) جملة من الخادم أيضاً.
