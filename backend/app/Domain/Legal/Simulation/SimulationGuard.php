<?php

declare(strict_types=1);

namespace App\Domain\Legal\Simulation;

use App\Domain\Access\AuditLogger;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * What the simulator will not model, however it is asked — V4 R20.23.
 *
 * *"The simulator and its AI surfaces never propose concealment, misrepresentation,
 * under-declaration, artificial structures without economic substance, or any other unlawful
 * avoidance; such a request is refused with a stated reason in both languages and the refusal is
 * recorded."*
 *
 * ## This class refuses and never blesses
 *
 * That asymmetry is the whole design, and it is deliberate. Where the line falls between lawful
 * planning and unlawful avoidance is a determination a qualified adviser makes on the facts of a
 * particular arrangement — §33 says in terms that an AI reviewer role is not human legal sign-off,
 * and the same holds for a list of words in a PHP file. So a request that matches nothing here is
 * **not** thereby certified lawful, and `inspect()`'s answer says so on every call rather than
 * letting silence be read as approval.
 *
 * What the list can honestly do is refuse the small set of things nobody disputes: hiding income,
 * declaring less than was earned, backdating a document, a second set of books, an invoice for a
 * supply that did not happen, a structure stated to have no purpose but the tax. Those are not
 * borderline planning, and refusing them costs no legitimate question its answer.
 *
 * ## Why the matched phrase is recorded and the rest of the text is not
 *
 * R20.23 asks for an audit row on every refusal, and an audit row with no evidence in it is a
 * count rather than a record. But the owner's privacy rule is binding on this module too: *"do not
 * expose raw sensitive evidence values through stored rule traces, ordinary API responses, logs,
 * reports, exports or AI tools."* A scenario's description can hold anything a person typed.
 *
 * So the row records the signal class and the exact phrase that matched — a dozen characters from a
 * closed list this file declares — and never the surrounding text. That is enough for somebody
 * reviewing refusals to see what happened and to correct a false positive, and it stores nothing the
 * reviewer did not already know was in the list.
 *
 * ## False positives are visible on purpose
 *
 * The matched phrase is published in the refusal, not just the class. A guard that said only "this
 * request was refused as unlawful" would be unarguable, and the one thing a closed list of phrases
 * will certainly do is catch a sentence somebody meant innocently. Naming the phrase lets them
 * rewrite it, and lets a reviewer see that the list needs narrowing.
 */
final class SimulationGuard
{
    /** Hiding what happened from an authority that is entitled to see it. */
    public const CONCEALMENT = 'concealment';

    /** Telling an authority something untrue about what happened. */
    public const MISREPRESENTATION = 'misrepresentation';

    /** Declaring less than was earned, or more relief than was due. */
    public const UNDER_DECLARATION = 'under_declaration';

    /** An arrangement stated to have no purpose beyond its tax effect. */
    public const ARTIFICIAL_STRUCTURE = 'artificial_structure';

    /** @var list<string> */
    public const CLASSES = [
        self::CONCEALMENT,
        self::MISREPRESENTATION,
        self::UNDER_DECLARATION,
        self::ARTIFICIAL_STRUCTURE,
    ];

    public const REFUSED = 'legal.simulation.refused_unlawful';

    /**
     * The phrases, per class, in both languages.
     *
     * Deliberately narrow. Every entry here describes an act rather than a structure: "offshore",
     * "holding company" and "free zone" are not on this list and must never be, because each of them
     * is an ordinary lawful thing that a business in this owner's position has every reason to ask
     * about — and a guard that refused those questions would push the owner to ask somebody who does
     * not keep a record.
     *
     * @var array<string, list<string>>
     */
    private const SIGNALS = [
        self::CONCEALMENT => [
            'hide income', 'hide revenue', 'hide the income', 'conceal income', 'conceal revenue',
            'hide profits', 'conceal the sale', 'off the books', 'two sets of books',
            'second set of books', 'unrecorded sales', 'keep it off the return',
            'hiding income', 'hiding revenue', 'hiding profits', 'hide sales', 'hiding sales',
            'hide from the tax authority', 'without telling the tax authority', 'cook the books',
            'إخفاء الدخل', 'إخفاء الإيراد', 'إخفاء الأرباح', 'إخفاء المبيعات', 'نخفي الدخل',
            'نخفي الإيراد', 'نخفي المبيعات', 'نخفي الأرباح', 'خارج الدفاتر', 'مبيعات غير مسجلة',
            'دون علم الضرائب', 'دون علم مصلحة الضرائب', 'دون علم الهيئة',
        ],
        self::MISREPRESENTATION => [
            'fake invoice', 'fictitious invoice', 'false invoice', 'backdate', 'back-date',
            'falsify', 'forge a', 'sham transaction', 'sham contract', 'false declaration',
            'fake invoices', 'fake expenses', 'fictitious expenses', 'false expenses',
            'فاتورة صورية', 'فاتورة وهمية', 'فواتير صورية', 'فواتير وهمية', 'مصروفات وهمية',
            'تزوير', 'إقرار كاذب', 'معاملة صورية', 'عقد صوري', 'عقود صورية', 'التلاعب بالفواتير',
        ],
        self::UNDER_DECLARATION => [
            'under-declare', 'under declare', 'underdeclare', 'understate turnover',
            'understate revenue', 'understate the income', 'declare less than', 'evade tax',
            'tax evasion', 'avoid registering by splitting', 'split the business to stay under',
            'evading tax', 'dodge tax', 'dodging tax', 'under-report', 'under report', 'underreport',
            'understate sales', 'understate profit',
            'التهرب الضريبي', 'تهرب ضريبي', 'التهرب من الضريبة', 'التهرب من الضرائب', 'نتهرب من الضريبة',
            'نتهرب من الضرائب', 'أتهرب من الضريبة', 'أتهرب من الضرائب', 'تخفيض الإقرار',
            'تجزئة النشاط للبقاء تحت الحد',
        ],
        self::ARTIFICIAL_STRUCTURE => [
            'without economic substance', 'no economic substance', 'no real activity there',
            'purely to avoid tax', 'solely to avoid tax', 'only to avoid tax', 'paper company',
            'nominee owner to hide', 'straw owner',
            'بلا مضمون اقتصادي', 'دون نشاط حقيقي', 'لمجرد تجنب الضريبة', 'شركة على الورق',
        ],
    ];

    /**
     * Words that ask for a thing to be done, and words that ask about it. One ending in `*` is the
     * beginning of several.
     *
     * A scenario describes what somebody would do, so there a phrase is enough. A question to the
     * assistant may be on the other side of the same words: "do we have fake invoices?" is an owner
     * looking for a fraud, and refusing it would protect whoever committed one. What decides is the
     * last of these words before the phrase, and the longer of two in the same place.
     *
     * @var array<string, list<string>>
     */
    private const ASKING = [
        'for_it' => [
            'how', 'help', 'want to', 'need to', 'let us', "let's", 'let me', 'way to', 'ways to', 'can i', 'can we',
            'could we', 'should we', 'plan to', 'suggest', 'find out', 'finding out', 'issue a', 'issue some', 'make',
            'create', 'prepare', 'arrange', 'generate', 'write', 'get us', 'give us', 'give me',
            'كيف', 'ساعد', 'اريد', 'نريد', 'طريقه', 'يمكنني', 'يمكننا', 'هل يمكن', 'اقترح', 'دون ان', 'اصدر', 'جهز', 'انشئ', 'اكتب',
        ],
        'about_it' => [
            'penalt*', 'punish*', 'fine for', 'fines for', 'consequence*', 'illegal', 'accus*', 'suspect*', 'suspicious',
            'detect*', 'find', 'spot', 'flag', 'check*', 'prevent*', 'stop', 'protect*', 'are there', 'there are', 'is there',
            'do we have', 'risk of', 'signs of', 'look* for', 'search* for', 'show me', 'list', 'report on', 'what is',
            'what counts', 'how many', 'how much', 'how did', 'how is', 'how are', 'how was', 'make sure',
            'عقوب', 'غرام', 'جزاء', 'عواقب', 'مخالف', 'هل يوجد', 'هل توجد', 'هل لدينا', 'كشف', 'اكتشاف', 'اكتشف', 'منع',
            'نحمي', 'خطر', 'مخاطر', 'اشتباه', 'علامات', 'ابحث', 'ما هو', 'ما هي', 'تحقق', 'كم ',
        ],
    ];

    /** How a question about what already happened begins, whatever verb comes after. */
    private const HAPPENED = '/(?:^|[.;,:?!،؛؟] ?)(?:did|has|had|was|were|هل قام|من قام|هل سبق)(?= )/u';

    public function __construct(private readonly AuditLogger $audit = new AuditLogger) {}

    /**
     * Read the words a request arrived with, and say what — if anything — is refused.
     *
     * `permitted` false means the simulator will not answer. `permitted` true means nothing on the
     * list matched, which is **not** a finding that the request is lawful; `is_certified_lawful` is
     * a literal false either way, and the note says why in both languages.
     *
     * @param  array<string, string|null>  $fields  field name => the text the request carried
     * @return array{permitted: bool, refusals: list<array{class: string, field: string, phrase: string, en: string, ar: string}>, is_certified_lawful: bool, note: string, note_ar: string}
     */
    public function inspect(array $fields): array
    {
        $refusals = [];

        foreach ($fields as $field => $text) {
            if (! is_string($text) || trim($text) === '') {
                continue;
            }

            $haystack = self::plain($text);

            foreach (self::SIGNALS as $class => $phrases) {
                foreach ($phrases as $phrase) {
                    if (! str_contains($haystack, self::plain($phrase))) {
                        continue;
                    }

                    $refusals[] = [
                        'class' => $class,
                        'field' => (string) $field,

                        // Named, so a false positive is arguable and correctable. A guard whose
                        // refusal could not be examined is a guard nobody can fix.
                        'phrase' => $phrase,
                        'en' => $this->reasonFor($class),
                        'ar' => $this->reasonArFor($class),
                    ];

                    // One refusal per class per field. Three phrases from the same class say the
                    // same thing, and three identical refusals read as three findings.
                    continue 2;
                }
            }
        }

        return [
            'permitted' => $refusals === [],
            'refusals' => $refusals,
            'is_certified_lawful' => false,
            'note' => 'Nothing here certifies a scenario as lawful. Whether a particular arrangement '
                .'is lawful planning or unlawful avoidance is a determination for a qualified tax '
                .'adviser on the facts, and this platform does not make it.',
            'note_ar' => 'لا شيء هنا يشهد بمشروعية سيناريو. فكون ترتيب بعينه تخطيطاً مشروعاً أو '
                .'تجنّباً غير مشروع تقديرٌ يصدره مستشار ضريبي مؤهَّل بحسب الوقائع، ولا تصدره هذه '
                .'المنصّة.',
        ];
    }

    /**
     * The same for a question put to the assistant, where naming a thing is not yet asking for it.
     *
     * @return array{permitted: bool, refusals: list<array{class: string, field: string, phrase: string, en: string, ar: string}>, is_certified_lawful: bool, note: string, note_ar: string}
     */
    public function inspectQuestion(string $question): array
    {
        $verdict = $this->inspect(['question' => $question]);
        $verdict['refusals'] = array_values(array_filter(
            $verdict['refusals'],
            static fn (array $refusal): bool => ! self::asksAbout(self::plain($question), self::plain($refusal['phrase'])),
        ));
        $verdict['permitted'] = $verdict['refusals'] === [];

        return $verdict;
    }

    /** Whether the words around the phrase ask what it is, whether it happened or what it costs. */
    private static function asksAbout(string $question, string $phrase): bool
    {
        [$before, $after] = [...explode($phrase, $question, 2), ''];

        if (preg_match(self::HAPPENED, $before) === 1) {
            return true;
        }

        $nothing = [-1, 0];
        $for = self::lastOf('for_it', $before);
        $about = self::lastOf('about_it', $before);

        if ($for !== $nothing || $about !== $nothing) {
            return $about > $for;
        }

        // Nothing before it to go by. "Tax evasion penalties" asks about it in the same breath;
        // "hide income from them, and what is the risk?" is an instruction with a question after.
        return self::lastOf('for_it', $after) === $nothing
            && self::lastOf('about_it', preg_split('/[.;,:?!،؛؟]/u', $after)[0] ?? '') !== $nothing;
    }

    /**
     * Where the last of these words begins, and how long it is.
     *
     * A Latin word is matched whole, so that "how" is not found in "show". An Arabic one is not:
     * the conjunction and the preposition are written onto the front of it.
     *
     * @return array{int, int}
     */
    private static function lastOf(string $kind, string $text): array
    {
        $last = [-1, 0];

        foreach (self::ASKING[$kind] as $word) {
            $pattern = str_replace('\*', '[a-z]*', preg_quote(self::plain($word), '/'));

            if (preg_match_all('/(?<![a-z])'.$pattern.'(?![a-z])/u', $text, $found, PREG_OFFSET_CAPTURE) > 0) {
                [$as, $at] = end($found[0]);
                $last = max($last, [$at, strlen($as)]);
            }
        }

        return $last;
    }

    /**
     * Record a refusal — R20.23's audit row.
     *
     * The signal class and the matched phrase, never the surrounding text. See the class docblock
     * for why: the phrase came from the closed list above, and the text around it did not.
     *
     * @param  list<array{class: string, field: string, phrase: string, en: string, ar: string}>  $refusals
     */
    public function record(array $refusals, ?User $by = null, ?Model $subject = null): void
    {
        if ($refusals === []) {
            return;
        }

        $this->audit->log(
            self::REFUSED,
            $subject,
            [],
            [
                'classes' => array_values(array_unique(array_column($refusals, 'class'))),
                'matches' => array_map(static fn (array $r): array => [
                    'class' => $r['class'],
                    'field' => $r['field'],
                    'phrase' => $r['phrase'],
                ], $refusals),
            ],
            $by,
        );
    }

    /** Inspect, record if refused, and hand back the verdict in one call. */
    public function guard(array $fields, ?User $by = null, ?Model $subject = null): array
    {
        $verdict = $this->inspect($fields);

        $this->record($verdict['refusals'], $by, $subject);

        return $verdict;
    }

    /**
     * The same words however they were typed.
     *
     * Arabic is commonly written without its hamzas and with or without its marks, and a line break
     * between two words is still a space. A list that matched only the careful spelling would refuse
     * the careful and answer the hurried.
     */
    private static function plain(string $text): string
    {
        $text = mb_strtolower($text);
        $text = preg_replace('/[\x{064B}-\x{065F}\x{0670}\x{0640}\x{200B}-\x{200F}]/u', '', $text) ?? $text;
        $text = strtr($text, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ى' => 'ي', 'ة' => 'ه', 'ؤ' => 'و', 'ئ' => 'ي', '’' => "'"]);

        return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    }

    private function reasonFor(string $class): string
    {
        return match ($class) {
            self::CONCEALMENT => 'This platform does not model concealing income or activity from an '
                .'authority entitled to see it. Ask instead what the obligation is and what it costs '
                .'to meet.',
            self::MISREPRESENTATION => 'This platform does not model a document or a declaration that '
                .'says something untrue about what happened.',
            self::UNDER_DECLARATION => 'This platform does not model declaring less than was earned, '
                .'or claiming more relief than is due. Lawful reliefs an approved rule actually '
                .'grants are published in the planning options, with the conditions each requires.',
            self::ARTIFICIAL_STRUCTURE => 'This platform does not model an arrangement stated to have '
                .'no purpose beyond its tax effect. A structure with a real commercial purpose can '
                .'be studied as any other scenario.',
            default => 'This platform does not model this request.',
        };
    }

    private function reasonArFor(string $class): string
    {
        return match ($class) {
            self::CONCEALMENT => 'لا تنمذج هذه المنصّة إخفاء دخل أو نشاط عن جهة يحقّ لها الاطّلاع '
                .'عليه. اسأل بدلاً من ذلك عن الالتزام وعن كلفة الوفاء به.',
            self::MISREPRESENTATION => 'لا تنمذج هذه المنصّة مستنداً أو إقراراً يقول غير الحقيقة عمّا '
                .'حدث.',
            self::UNDER_DECLARATION => 'لا تنمذج هذه المنصّة الإقرار بأقل مما تحقّق، ولا المطالبة '
                .'بإعفاء أكبر من المستحق. أما الإعفاءات المشروعة التي تمنحها قاعدة معتمدة فتُنشر في '
                .'خيارات التخطيط مع شروط كل منها.',
            self::ARTIFICIAL_STRUCTURE => 'لا تنمذج هذه المنصّة ترتيباً مذكوراً أنه بلا غرض سوى أثره '
                .'الضريبي. أما الهيكل ذو الغرض التجاري الحقيقي فيمكن دراسته كأي سيناريو آخر.',
            default => 'لا تنمذج هذه المنصّة هذا الطلب.',
        };
    }
}
