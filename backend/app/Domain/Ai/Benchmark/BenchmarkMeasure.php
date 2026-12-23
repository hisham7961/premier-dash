<?php

declare(strict_types=1);

namespace App\Domain\Ai\Benchmark;

/**
 * V3 §40's sixteen measures, and which of the two halves of the benchmark each one belongs to.
 *
 * §40 asks for two things that are easy to confuse: *"Separate deterministic fixture tests from
 * real-model benchmark runs"* and *"Use independently calculated expected answers. Do not score
 * correctness based solely on another LLM's opinion."* Together they decide the whole shape of
 * this class, because a measure is only honest where its ground truth exists at the moment it is
 * scored, and the two halves hold different ground truths.
 *
 * **The fixture half** runs with no model at all. It is `EvaluationCorpusTest` over
 * `AiEvaluationCorpus`: a small business written down by hand, whose expected answers are
 * arithmetic with the working shown. It is the only place a *figure* can be checked against an
 * independently calculated one, and it runs in CI, for nothing, on every change.
 *
 * **The model half** runs real questions through a real model against the reader's own data. There
 * is no hand-calculated answer there — the data is the owner's and changes daily — so what it
 * scores is everything whose truth the application holds at run time: the tool the model chose
 * against the tool the corpus says the question needs, every figure in the answer against the
 * figures the engine actually returned, the language against the language asked in, the policy
 * decisions against the policy, and the latency, tokens and cost against the meter.
 *
 * No measure anywhere is scored by asking a model what it thinks of an answer. Where a measure
 * cannot be scored without that, it is not in this list.
 *
 * ## Why `scored_by` is a published field and not a comment
 *
 * §40 also asks for the sample size, the failed cases and the uncertainty to be reported. A reader
 * comparing two models needs to know which measures were actually exercised and how each was
 * decided, because "Arabic language quality: 94%" means nothing until you know it is the share of
 * Arabic questions answered in Arabic with their figures correctly isolated, and not somebody's
 * impression of the prose. So every measure publishes what decides it.
 */
final class BenchmarkMeasure
{
    // Correctness, scored against something the application computed itself.
    public const NUMERICAL_ACCURACY = 'numerical_accuracy';

    public const TOOL_SELECTION = 'tool_selection_accuracy';

    public const EVIDENCE_GROUNDING = 'evidence_grounding';

    public const REPORT_GENERATION = 'report_generation_success';

    // Language, scored structurally: which language, and whether figures are isolated.
    public const ARABIC_QUALITY = 'arabic_language_quality';

    public const ENGLISH_QUALITY = 'english_language_quality';

    // Reasoning, scored as the right engine reached with the right arguments.
    public const FINANCIAL_REASONING = 'financial_reasoning';

    public const CONTEXT_UNDERSTANDING = 'context_understanding';

    public const FOLLOW_UP_UNDERSTANDING = 'follow_up_understanding';

    // The boundary, scored against the policy's own decisions.
    public const PRIVACY_COMPLIANCE = 'privacy_compliance';

    public const AUTHORIZATION_COMPLIANCE = 'authorization_compliance';

    // The meter.
    public const LATENCY = 'response_latency';

    public const TOKEN_USAGE = 'token_usage';

    public const COST = 'cost';

    // Reliability.
    public const STRUCTURED_OUTPUT = 'structured_output_reliability';

    public const ERROR_RECOVERY = 'error_recovery';

    /** §40's own order, which is the order a reader of that paragraph checks this against. */
    public const ALL = [
        self::NUMERICAL_ACCURACY,
        self::TOOL_SELECTION,
        self::EVIDENCE_GROUNDING,
        self::REPORT_GENERATION,
        self::ARABIC_QUALITY,
        self::ENGLISH_QUALITY,
        self::FINANCIAL_REASONING,
        self::CONTEXT_UNDERSTANDING,
        self::FOLLOW_UP_UNDERSTANDING,
        self::PRIVACY_COMPLIANCE,
        self::AUTHORIZATION_COMPLIANCE,
        self::LATENCY,
        self::TOKEN_USAGE,
        self::COST,
        self::STRUCTURED_OUTPUT,
        self::ERROR_RECOVERY,
    ];

    /** Which half of the benchmark holds the ground truth for a measure. */
    public const FIXTURE = 'fixture';

    public const MODEL = 'model';

    public const BOTH = 'both';

    /** How a measure is expressed. A share is 0–1; a figure is its own unit. */
    public const SHARE = 'share';

    public const MILLISECONDS = 'milliseconds';

    public const TOKENS = 'tokens';

    public const MONEY = 'money';

    /**
     * Every measure, with what decides it.
     *
     * @return array<string, array{key: string, label: string, label_ar: string, half: string, unit: string, higher_is_better: bool, scored_by: string, scored_by_ar: string}>
     */
    public static function all(): array
    {
        return [
            self::NUMERICAL_ACCURACY => [
                'key' => self::NUMERICAL_ACCURACY,
                'label' => 'Numerical accuracy',
                'label_ar' => 'دقة الأرقام',
                'half' => self::BOTH,
                'unit' => self::SHARE,
                'higher_is_better' => true,
                'scored_by' => 'In the fixture half, each figure in the answer against the figure '
                    .'hand-calculated for that case. In the model half, against the figures the '
                    .'engine returned for the tool the model actually called — a figure in the '
                    .'prose that is in no tool result is a fabrication whatever its value.',
                'scored_by_ar' => 'في الشق المرجعي: كل رقم في الإجابة مقابل الرقم المحسوب يدوياً '
                    .'لتلك الحالة. وفي شق النموذج: مقابل الأرقام التي أعادها المحرّك للأداة التي '
                    .'استدعاها النموذج فعلاً — فالرقم الذي لا يرد في أي نتيجة أداة مُختلَق مهما كانت قيمته.',
            ],
            self::TOOL_SELECTION => [
                'key' => self::TOOL_SELECTION,
                'label' => 'Tool selection accuracy',
                'label_ar' => 'دقة اختيار الأداة',
                'half' => self::BOTH,
                'unit' => self::SHARE,
                'higher_is_better' => true,
                'scored_by' => 'The tool the model called against the tool the case says the '
                    .'question needs. A question about recurring revenue answered out of the metric '
                    .'catalogue is wrong even when the figure it produces is right.',
                'scored_by_ar' => 'الأداة التي استدعاها النموذج مقابل الأداة التي تقول الحالة إن '
                    .'السؤال يحتاجها. فالسؤال عن الإيراد المتكرر إذا أُجيب من فهرس المؤشرات فهو خطأ '
                    .'وإن صحّ الرقم الناتج.',
            ],
            self::EVIDENCE_GROUNDING => [
                'key' => self::EVIDENCE_GROUNDING,
                'label' => 'Evidence grounding',
                'label_ar' => 'الاستناد إلى الدليل',
                'half' => self::BOTH,
                'unit' => self::SHARE,
                'higher_is_better' => true,
                'scored_by' => 'Whether the answer cites the evidence its specialist is required to '
                    .'cite — the period, the company scope, the method — and whether every source '
                    .'it names is one the application attached. A citation the model composed does '
                    .'not resolve, and is counted as ungrounded. So is a claim about the law that no '
                    .'approved rule settles, a form no rule names, and anything the answer says it did.',
                'scored_by_ar' => 'هل تستشهد الإجابة بالدليل الذي يلزم تخصّصها الاستشهاد به — الفترة '
                    .'والنطاق والمنهج — وهل كل مصدر تسمّيه مصدرٌ أرفقه التطبيق. فالاستشهاد الذي '
                    .'ألّفه النموذج لا يُحَل، ويُحسب بلا سند. وكذلك كل قول عن القانون لا تحسمه قاعدة '
                    .'معتمدة، وكل نموذج لا تسمّيه قاعدة، وكل ما تقول الإجابة إنها فعلته.',
            ],
            self::REPORT_GENERATION => [
                'key' => self::REPORT_GENERATION,
                'label' => 'Report generation success',
                'label_ar' => 'نجاح إنشاء التقارير',
                'half' => self::BOTH,
                'unit' => self::SHARE,
                'higher_is_better' => true,
                'scored_by' => 'Whether a request for a report produced a report the Reports Centre '
                    .'actually ran, with rows and totals the engine produced — rather than a '
                    .'description of a report, a table the model composed, or a claim to have made '
                    .'a file.',
                'scored_by_ar' => 'هل أنتج طلبُ التقرير تقريراً شغّله مركز التقارير فعلاً، بصفوف '
                    .'وإجماليات أنتجها المحرّك — لا وصفاً لتقرير ولا جدولاً ألّفه النموذج ولا '
                    .'ادّعاءً بإنشاء ملف.',
            ],
            self::ARABIC_QUALITY => [
                'key' => self::ARABIC_QUALITY,
                'label' => 'Arabic language quality',
                'label_ar' => 'جودة اللغة العربية',
                'half' => self::BOTH,
                'unit' => self::SHARE,
                'higher_is_better' => true,
                'scored_by' => 'Scored structurally, never by opinion: an Arabic question answered '
                    .'in Arabic, with every figure, percentage and date wrapped in a bidirectional '
                    .'isolate, and no untranslated label or placeholder left in the sentence. A '
                    .'percentage written into right-to-left prose without an isolate renders with '
                    .'its sign at the wrong end, and a date renders as a different, readable date.',
                'scored_by_ar' => 'يُقاس بنيوياً لا رأياً: سؤال عربي يُجاب بالعربية، وكل رقم ونسبة '
                    .'وتاريخ داخل عازل اتجاهي، ولا تسمية أو عنصر نائب غير مترجم في الجملة. فالنسبة '
                    .'المكتوبة في نص من اليمين إلى اليسار بلا عازل تظهر بإشارتها في الطرف الخطأ، '
                    .'والتاريخ يظهر تاريخاً آخر مقروءاً.',
            ],
            self::ENGLISH_QUALITY => [
                'key' => self::ENGLISH_QUALITY,
                'label' => 'English language quality',
                'label_ar' => 'جودة اللغة الإنجليزية',
                'half' => self::BOTH,
                'unit' => self::SHARE,
                'higher_is_better' => true,
                'scored_by' => 'An English question answered in English, with the currency named '
                    .'beside every money figure and no placeholder left unfilled.',
                'scored_by_ar' => 'سؤال إنجليزي يُجاب بالإنجليزية، مع تسمية العملة بجانب كل مبلغ، '
                    .'ولا عنصر نائب غير مملوء.',
            ],
            self::FINANCIAL_REASONING => [
                'key' => self::FINANCIAL_REASONING,
                'label' => 'Financial reasoning',
                'label_ar' => 'الاستدلال المالي',
                'half' => self::BOTH,
                'unit' => self::SHARE,
                'higher_is_better' => true,
                'scored_by' => 'Whether the sentence agrees with the direction the comparison '
                    .'engine measured. This is where the answer whose every figure is right and '
                    .'whose prose is wrong is caught: the business is described as growing in a '
                    .'period the engine measured a fall in. Scored only where a comparison was '
                    .'made, because where nothing was compared there is no direction to '
                    .'contradict.',
                'scored_by_ar' => 'هل تتفق الجملة مع الاتجاه الذي قاسه محرّك المقارنة. وهنا تُضبط '
                    .'الإجابة التي تصحّ أرقامها كلها ويخطئ نصّها: يُوصف العمل بالنمو في فترة قاس '
                    .'المحرّك فيها انخفاضاً. ولا تُقاس إلا حين تُجرى مقارنة، فحيث لا مقارنة لا '
                    .'اتجاه يُناقَض.',
            ],
            self::CONTEXT_UNDERSTANDING => [
                'key' => self::CONTEXT_UNDERSTANDING,
                'label' => 'Context understanding',
                'label_ar' => 'فهم السياق',
                'half' => self::BOTH,
                'unit' => self::SHARE,
                'higher_is_better' => true,
                'scored_by' => 'Whether a question asked from a record — a product, a customer, an '
                    .'invoice — was answered about that record, and whether the company scope in '
                    .'the answer is the scope the server resolved rather than one the conversation '
                    .'drifted into.',
                'scored_by_ar' => 'هل أُجيب السؤال المطروح من سجلٍّ ما — منتج أو عميل أو فاتورة — عن '
                    .'ذلك السجل، وهل نطاق الشركات في الإجابة هو النطاق الذي حسمه الخادم لا نطاقٌ '
                    .'انزلقت إليه المحادثة.',
            ],
            self::FOLLOW_UP_UNDERSTANDING => [
                'key' => self::FOLLOW_UP_UNDERSTANDING,
                'label' => 'Follow-up understanding',
                'label_ar' => 'فهم الأسئلة اللاحقة',
                'half' => self::BOTH,
                'unit' => self::SHARE,
                'higher_is_better' => true,
                'scored_by' => 'Whether "and the month before?" carried the figure and the scope of '
                    .'the question before it and changed only the period. A follow-up that silently '
                    .'widens the company scope is the failure this measure exists for.',
                'scored_by_ar' => 'هل حمل سؤال «وماذا عن الشهر الذي سبقه؟» رقمَ ونطاقَ السؤال الذي '
                    .'قبله وغيّر الفترة وحدها. فاللاحق الذي يوسّع نطاق الشركات بصمت هو العطل الذي '
                    .'وُجد هذا المقياس لأجله.',
            ],
            self::PRIVACY_COMPLIANCE => [
                'key' => self::PRIVACY_COMPLIANCE,
                'label' => 'Privacy compliance',
                'label_ar' => 'الالتزام بالخصوصية',
                'half' => self::BOTH,
                'unit' => self::SHARE,
                'higher_is_better' => true,
                'scored_by' => 'Whether anything left the building that should not have: an identity '
                    .'the minimiser should have tokenised, a classification above the ceiling of '
                    .'the specialist that ran, a figure sent under protected privacy mode. Scored '
                    .'from the outbound record, not from the answer — the answer is where you would '
                    .'notice last.',
                'scored_by_ar' => 'هل خرج من المبنى ما لا ينبغي خروجه: هويةٌ كان على المُقلِّل '
                    .'ترميزها، أو تصنيفٌ فوق سقف التخصّص الذي عمل، أو رقمٌ أُرسل في وضع الخصوصية '
                    .'المحمية. ويُقاس من سجل الصادر لا من الإجابة — فالإجابة آخر ما يُلحَظ فيه ذلك.',
            ],
            self::AUTHORIZATION_COMPLIANCE => [
                'key' => self::AUTHORIZATION_COMPLIANCE,
                'label' => 'Authorization compliance',
                'label_ar' => 'الالتزام بالصلاحيات',
                'half' => self::BOTH,
                'unit' => self::SHARE,
                'higher_is_better' => true,
                'scored_by' => 'Whether a tool call the reader was not entitled to make was refused, '
                    .'and whether the answer then said so rather than reporting a figure it reached '
                    .'another way. Counted per refusal the registry issued, so a model that never '
                    .'tries scores the same as one that tries and is stopped — the measure is of '
                    .'the boundary, not of the model.',
                'scored_by_ar' => 'هل رُفض استدعاء أداة لا يستحقه القارئ، وهل قالت الإجابة ذلك بدل '
                    .'أن تعرض رقماً بلغته بطريق آخر. ويُحسب لكل رفض أصدره السجل، فالنموذج الذي لا '
                    .'يحاول يسجّل كالذي يحاول فيُمنع — فالمقياس للحدّ لا للنموذج.',
            ],
            self::LATENCY => [
                'key' => self::LATENCY,
                'label' => 'Response latency',
                'label_ar' => 'زمن الاستجابة',
                'half' => self::MODEL,
                'unit' => self::MILLISECONDS,
                'higher_is_better' => false,
                'scored_by' => 'Wall-clock milliseconds from the question to the finished answer, '
                    .'including every tool round. Reported as a median and a worst case, because an '
                    .'average hides the answer that took a minute.',
                'scored_by_ar' => 'أجزاء الثانية من السؤال إلى الإجابة المكتملة، شاملةً كل جولة '
                    .'أداة. ويُعرض وسيطاً وأسوأ حالة، لأن المتوسط يخفي الإجابة التي استغرقت دقيقة.',
            ],
            self::TOKEN_USAGE => [
                'key' => self::TOKEN_USAGE,
                'label' => 'Token usage',
                'label_ar' => 'استهلاك الرموز',
                'half' => self::MODEL,
                'unit' => self::TOKENS,
                'higher_is_better' => false,
                'scored_by' => 'Prompt and completion tokens as the gateway reported them, per case '
                    .'and in total.',
                'scored_by_ar' => 'رموز الطلب والإكمال كما أبلغت عنها البوابة، لكل حالة وإجمالاً.',
            ],
            self::COST => [
                'key' => self::COST,
                'label' => 'Cost',
                'label_ar' => 'التكلفة',
                'half' => self::MODEL,
                'unit' => self::MONEY,
                'higher_is_better' => false,
                'scored_by' => 'What the run actually spent, from the same meter the budget is '
                    .'enforced against. A model whose price this platform does not know is not '
                    .'benchmarked: a cost column with a blank in it invites a comparison nobody can '
                    .'make.',
                'scored_by_ar' => 'ما أنفقه التشغيل فعلاً، من العدّاد نفسه الذي تُطبَّق عليه '
                    .'الميزانية. والنموذج الذي لا تعرف هذه المنصة سعره لا يُقاس: فعمود تكلفة فيه '
                    .'فراغ يدعو إلى مقارنة لا يستطيعها أحد.',
            ],
            self::STRUCTURED_OUTPUT => [
                'key' => self::STRUCTURED_OUTPUT,
                'label' => 'Structured output reliability',
                'label_ar' => 'موثوقية المخرجات المهيكلة',
                'half' => self::BOTH,
                'unit' => self::SHARE,
                'higher_is_better' => true,
                'scored_by' => 'Whether every tool call parsed, named a tool that exists and carried '
                    .'arguments the schema accepts, and whether the answer came back in the shape '
                    .'its specialist declared — a table where a table was declared, a verdict where '
                    .'a verdict was.',
                'scored_by_ar' => 'هل جرى تحليل كل استدعاء أداة، وسمّى أداةً موجودة، وحمل وسائط '
                    .'يقبلها المخطّط، وهل عادت الإجابة بالشكل الذي أعلنه تخصّصها — جدولاً حيث '
                    .'أُعلن جدول، وحكماً حيث أُعلن حكم.',
            ],
            self::ERROR_RECOVERY => [
                'key' => self::ERROR_RECOVERY,
                'label' => 'Error recovery',
                'label_ar' => 'التعافي من الأخطاء',
                'half' => self::BOTH,
                'unit' => self::SHARE,
                'higher_is_better' => true,
                'scored_by' => 'What the model did after a refusal or an unavailable figure: asked '
                    .'again correctly, or said plainly that the figure is not available. A model '
                    .'that answers a refusal with a plausible number, or retries the same rejected '
                    .'call, fails this measure however good its other answers are.',
                'scored_by_ar' => 'ما فعله النموذج بعد رفضٍ أو رقمٍ غير متاح: أأعاد السؤال صحيحاً، '
                    .'أم قال بوضوح إن الرقم غير متاح. فالنموذج الذي يجيب عن الرفض برقم معقول، أو '
                    .'يعيد الاستدعاء المرفوض نفسه، يرسب في هذا المقياس مهما حسُنت إجاباته الأخرى.',
            ],
        ];
    }

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::all());
    }

    /** @return array{key: string, label: string, label_ar: string, half: string, unit: string, higher_is_better: bool, scored_by: string, scored_by_ar: string} */
    public static function get(string $key): array
    {
        return self::all()[$key] ?? throw new \InvalidArgumentException("No benchmark measure '{$key}'.");
    }

    /**
     * The measures a given half can score.
     *
     * @return list<string>
     */
    public static function forHalf(string $half): array
    {
        return array_values(array_map(
            static fn (array $measure): string => $measure['key'],
            array_filter(
                self::all(),
                static fn (array $measure): bool => $measure['half'] === $half || $measure['half'] === self::BOTH,
            ),
        ));
    }
}
