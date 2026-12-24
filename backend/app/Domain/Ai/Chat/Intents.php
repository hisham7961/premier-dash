<?php

declare(strict_types=1);

namespace App\Domain\Ai\Chat;

/**
 * The questions a module offers, written on the server.
 *
 * §33 names three of these — "Analyze this product", "Explain this sales decline", "Analyze
 * this customer" — and they are here rather than in each client's own translation file for two
 * reasons.
 *
 * The first is parity. §41 asks for the same behaviour on web and on both handsets. If each
 * client holds its own wording, the two drift the first time somebody edits one catalogue, and
 * the owner gets a different answer on their phone than on their desk for a question they
 * believe is the same question.
 *
 * The second is that a question text sent by a client is, from the server's point of view,
 * untrusted prose that will be handed to a model. Composing it here means the model receives
 * the product's own words. It changes nothing about safety — the registry re-authorises every
 * tool call whatever the prompt says — but it removes a channel nobody needs.
 *
 * A reader can still type whatever they like. These are the buttons, not the ceiling.
 */
final class Intents
{
    public const ANALYSE = 'analyse';

    public const EXPLAIN_CHANGE = 'explain_change';

    public const RISKS = 'risks';

    public const COMPARE_YEAR = 'compare_year';

    public const STANDING = 'standing';

    public const DUE = 'due';

    public const MISSING = 'missing';

    public const REVIEW = 'review';

    public const DRAFT_CONTRACT = 'draft_contract';

    /**
     * Which questions each subject offers, in the order they should be shown.
     *
     * A single order or invoice has no trend to explain, so it is not offered one: an action
     * that returns "there is nothing to compare" every time teaches the reader to ignore the
     * row of actions.
     *
     * @return array<string, list<string>>
     */
    public static function byKind(): array
    {
        return [
            AskedAbout::PRODUCT => [self::ANALYSE, self::EXPLAIN_CHANGE, self::COMPARE_YEAR, self::RISKS],
            AskedAbout::CUSTOMER => [self::ANALYSE, self::EXPLAIN_CHANGE, self::COMPARE_YEAR, self::RISKS],
            AskedAbout::SUPPLIER => [self::ANALYSE, self::COMPARE_YEAR, self::RISKS],
            AskedAbout::ORDER => [self::ANALYSE, self::RISKS],
            AskedAbout::INVOICE => [self::ANALYSE, self::RISKS],
            AskedAbout::DASHBOARD => [self::ANALYSE, self::EXPLAIN_CHANGE, self::COMPARE_YEAR, self::RISKS],
            AskedAbout::METRIC => [self::EXPLAIN_CHANGE, self::COMPARE_YEAR, self::ANALYSE],
            AskedAbout::REPORT => [self::ANALYSE, self::EXPLAIN_CHANGE],
            AskedAbout::LEGAL_ENTITY => [self::STANDING, self::DUE, self::MISSING, self::RISKS, self::DRAFT_CONTRACT],
            AskedAbout::AGREEMENT => [self::REVIEW],
            AskedAbout::STRATEGY_COMPANY => [self::EXPLAIN_CHANGE, self::RISKS],
        ];
    }

    public static function offeredFor(string $kind, string $intent): bool
    {
        return in_array($intent, self::byKind()[$kind] ?? [], true);
    }

    /**
     * The label on the button.
     *
     * @return array<string, array{en: string, ar: string}>
     */
    public static function labels(): array
    {
        return [
            self::ANALYSE => ['en' => 'Analyse this', 'ar' => 'حلّل هذا'],
            self::EXPLAIN_CHANGE => ['en' => 'Explain the change', 'ar' => 'فسّر التغيّر'],
            self::RISKS => ['en' => 'What should worry me?', 'ar' => 'ما الذي يستدعي الانتباه؟'],
            self::COMPARE_YEAR => ['en' => 'Against last year', 'ar' => 'مقارنة بالعام الماضي'],
            self::STANDING => ['en' => 'Where does it stand?', 'ar' => 'ما موقفها النظامي؟'],
            self::DUE => ['en' => 'What tax is due?', 'ar' => 'ما الضرائب المستحقة؟'],
            self::MISSING => ['en' => 'What is missing?', 'ar' => 'ما الناقص؟'],
            self::REVIEW => ['en' => 'What needs a second look?', 'ar' => 'ما الذي يحتاج إلى مراجعة؟'],
            self::DRAFT_CONTRACT => ['en' => 'Draft a contract', 'ar' => 'صياغة عقد'],
        ];
    }

    /**
     * The question itself.
     *
     * Written to be answerable: each one asks for figures the tools can actually fetch over
     * the period the screen is showing, and each one says what to do when they are missing.
     * A question that invites a narrative without numbers gets a narrative without numbers.
     */
    public static function question(string $intent, AskedAbout $about, bool $arabic = false): string
    {
        $noun = AskedAbout::nouns()[$about->kind][$arabic ? 'ar' : 'en'];

        if (in_array($about->kind, AskedAbout::OF_A_LEGAL_PERSON, true)) {
            return self::legal($intent, $about, $arabic);
        }

        if ($arabic) {
            return match ($intent) {
                self::ANALYSE => 'حلّل '.$noun.' المعروض أمامي خلال الفترة نفسها: ما أبرز ما تقوله الأرقام، '
                    .'وما الذي يستحق قراري؟ اعتمد على الأرقام المقاسة ولا تقدّر ما لا تستطيع قياسه.',
                self::EXPLAIN_CHANGE => 'هل تحرّك '.$noun.' خلال هذه الفترة مقارنة بالفترة السابقة لها، '
                    .'وبكم؟ ثم بيّن ما الذي يفسّر التحرّك من واقع الأرقام. إن لم تكفِ البيانات لتفسيره فقل ذلك صراحة.',
                self::RISKS => 'ما الذي يستدعي انتباهي في '.$noun.' خلال هذه الفترة؟ '
                    .'اذكر ما تسنده الأرقام فقط، ورتّبه بحسب أهميته، ولا تستنتج ما لا تثبته البيانات.',
                self::COMPARE_YEAR => 'قارن '.$noun.' في هذه الفترة بالفترة نفسها من العام الماضي: '
                    .'الفرق بالقيمة وبالنسبة. إن كانت الفترة ناقصة أو التاريخ غير مكتمل فقل ذلك بدل تقديم مقارنة مضلّلة.',
                default => 'حلّل '.$noun.' المعروض أمامي.',
            };
        }

        return match ($intent) {
            self::ANALYSE => 'Analyse the '.$noun.' on my screen over the same period: what do the figures '
                .'actually say, and what is worth a decision? Use measured figures and do not estimate '
                .'anything you cannot measure.',
            self::EXPLAIN_CHANGE => 'Has the '.$noun.' moved this period against the period before it, and by '
                .'how much? Then say what the figures show behind the move. If the data does not explain it, '
                .'say so rather than offering a reason.',
            self::RISKS => 'What about this '.$noun.' should concern me over this period? Only what the figures '
                .'support, ordered by what matters most, and nothing inferred beyond them.',
            self::COMPARE_YEAR => 'Compare this '.$noun.' with the same period last year: the difference in value '
                .'and in percent. If the period is partial or the history is incomplete, say so rather than '
                .'presenting a misleading comparison.',
            default => 'Analyse the '.$noun.' on my screen.',
        };
    }

    /**
     * What is asked of a legal record. Each question names the thing that must not be left out, since
     * a short answer about the law is the one that reads as if nothing were open.
     */
    private static function legal(string $intent, AskedAbout $about, bool $arabic): string
    {
        $from = $about->range->start->toDateString();
        $to = $about->range->end->toDateString();

        if ($arabic) {
            return match ($intent) {
                self::DUE => 'ما الضرائب المستحقة على هذه الشركة وما المتوقع منها من '.$from.' إلى '.$to.'؟ '
                    .'افصل بين المُرحَّل في الدفاتر والمحتسب هنا وما في الإقرار وما بقي، واذكر ما لا يمكن معرفته.',
                self::MISSING => 'ما الناقص لدى هذه الشركة من مستندات وتسجيلات وإقرارات وبيانات؟ '
                    .'اذكر ما يتوقف على كل نقص، وما تعذّر التحقق منه.',
                self::RISKS => 'ما المخاطر النظامية المسجَّلة على هذه الشركة؟ اذكر ما تسنده القواعد والسجلات فقط، '
                    .'ولا تجمع ما قد يُفرض مع ما فُرض.',
                self::REVIEW => 'ما البنود التي تستحق مراجعة في هذا العقد، وما الذي بُحث عنه ولم يوجد، وما الذي لم يؤكده أحد بعد؟',
                self::DRAFT_CONTRACT => 'أي عقود هذه الشركة يمكن أن تُعدّ له مسودة عقد من القوالب المعتمدة؟ اذكر ما يُملأ مما هو مسجّل '
                    .'وما يبقى مفتوحاً، وإن لم يوجد قالب مناسب فقل ذلك.',
                default => 'ما موقف هذه الشركة النظامي اليوم: ما المتأخر، وما الذي يحين خلال الأشهر الثلاثة القادمة، '
                    .'وما الذي تعذّر تقييمه؟',
            };
        }

        return match ($intent) {
            self::DUE => 'What tax is due and expected for this company from '.$from.' to '.$to.'? Keep apart what the '
                .'accounting posted, what is worked out here, what the return says and what is left, and say what cannot be known.',
            self::MISSING => 'Which documents, registrations, filings and facts are missing for this company? Say what each '
                .'one holds up, and what could not be checked.',
            self::RISKS => 'What legal risks are on record for this company? Only what the rules and the records support, '
                .'and never add what could be imposed to what was imposed.',
            self::REVIEW => 'Which clauses of this contract deserve a second look, which were looked for and not found, and '
                .'which has nobody confirmed yet?',
            self::DRAFT_CONTRACT => 'For which contracts of this company can the draft of a contract be begun from its approved '
                .'templates? Say what would be filled in from what is on record and what would stay open, and say so where no '
                .'template fits.',
            default => 'Where does this company stand with the law today: what is overdue, what falls due in the next three '
                .'months, and what could not be evaluated?',
        };
    }
}
