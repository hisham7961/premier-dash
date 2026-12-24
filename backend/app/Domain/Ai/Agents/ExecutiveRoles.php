<?php

declare(strict_types=1);

namespace App\Domain\Ai\Agents;

/**
 * The six executive roles the owner names, and the declared profile that serves each.
 *
 * §30, verbatim in substance: the AI Chief Legal & Compliance Officer should work together with
 * *"the platform's other AI roles — CFO, Business Analyst, Tax Advisor, Compliance Officer,
 * Internal Auditor, Risk Analyst"* — rather than alone. The constraint attached to it is negative
 * and it is the reason this file is a map and not six new classes: *"do not duplicate
 * responsibilities and do not create independent agents where the existing shared services
 * already perform the role."*
 *
 * ## What this answers, and what it refuses to answer with
 *
 * Four of the six were already declared before V4: `cfo`, `tax`, `audit`, and the
 * business-analyst work spread across `executive`, `decisions` and `statistics`. Two were not —
 * a Compliance Officer and a Risk Analyst — and the obvious move was to declare two more
 * profiles for them. That is the move this map exists to avoid.
 *
 * Both are served by the one `legal` profile, through its `legal_standing`/`legal_obligations`
 * and `legal_risk` task keys. The precedent is explicit: V3 §41's Supplier Intelligence role was
 * answered by *renaming* the purchasing profile rather than adding a 22nd, because two profiles
 * claiming one task makes which specialist answered depend on declaration order — and
 * `AgentRegistry::forTask()` walks the profiles in that order. A `compliance` profile and a
 * `risk` profile would each have had to claim a legal task key, and §27's R27.1 asks for exactly
 * one new entry. One profile, ten task keys, six roles served.
 *
 * ## Why the primary is named and the spread is listed beside it
 *
 * A role that genuinely spans more than one profile says so. The Business Analyst's work is
 * `executive` for the broad question, `decisions` for what the findings call for and
 * `statistics` for a distribution; collapsing that to one key would be tidier and would be a
 * lie about where the question goes. `profiles` is therefore the list of every profile that
 * serves the role, `primary` is the one a question in that role's own words reaches first, and
 * a test asserts every key in both resolves in `AgentRegistry::keys()`.
 *
 * This is a description of the registry, not a second registry. Nothing routes through it: it is
 * what a reader is shown when they ask which roles exist, and what a test reads instead of a
 * hand-kept copy of the same six names.
 */
final class ExecutiveRoles
{
    public const CFO = 'ai_cfo';

    public const BUSINESS_ANALYST = 'ai_business_analyst';

    public const TAX_ADVISOR = 'ai_tax_advisor';

    public const COMPLIANCE_OFFICER = 'ai_compliance_officer';

    public const INTERNAL_AUDITOR = 'ai_internal_auditor';

    public const RISK_ANALYST = 'ai_risk_analyst';

    /** The adviser of the strategic center. It came after the six, and it is served by one profile like them. */
    public const STRATEGY_OFFICER = 'ai_strategy_officer';

    /** @var list<string> The owner's six, in the order he wrote them, and the adviser on strategy. */
    public const ROLES = [
        self::CFO,
        self::BUSINESS_ANALYST,
        self::TAX_ADVISOR,
        self::COMPLIANCE_OFFICER,
        self::INTERNAL_AUDITOR,
        self::RISK_ANALYST,
        self::STRATEGY_OFFICER,
    ];

    /**
     * Role => what it is called, which profiles serve it, and which one answers first.
     *
     * @return array<string, array{label: string, label_ar: string, primary: string,
     *                             profiles: list<string>, note: array{en: string, ar: string}}>
     */
    public static function all(): array
    {
        return [
            self::CFO => [
                'label' => 'AI CFO',
                'label_ar' => 'المدير المالي الذكي',
                'primary' => AgentRegistry::CFO,
                'profiles' => [AgentRegistry::CFO, AgentRegistry::CASH_PLANNING],
                'note' => [
                    'en' => 'Profit, margin and the cash position, and the forward cash statement '
                        .'the planning specialist reads from the same engine.',
                    'ar' => 'الربح والهامش والمركز النقدي، وبيان النقد المستقبلي الذي يقرؤه '
                        .'أخصائي التخطيط من المحرك نفسه.',
                ],
            ],
            self::BUSINESS_ANALYST => [
                'label' => 'AI Business Analyst',
                'label_ar' => 'محلل الأعمال الذكي',
                'primary' => AgentRegistry::EXECUTIVE,
                'profiles' => [
                    AgentRegistry::EXECUTIVE,
                    AgentRegistry::DECISIONS,
                    AgentRegistry::STATISTICS,
                    AgentRegistry::CONCENTRATION,
                ],
                'note' => [
                    'en' => 'Spread across four profiles rather than collapsed into one: the broad '
                        .'question, what the findings call for, a distribution, and concentration '
                        .'are different questions answered by different tools.',
                    'ar' => 'موزَّع على أربعة ملفات بدل دمجه في واحد: السؤال العام، وما تستدعيه '
                        .'النتائج، والتوزيع، والتركّز أسئلة مختلفة تجيب عنها أدوات مختلفة.',
                ],
            ],
            self::TAX_ADVISOR => [
                'label' => 'AI Tax Advisor',
                'label_ar' => 'المستشار الضريبي الذكي',
                'primary' => AgentRegistry::TAX,
                'profiles' => [AgentRegistry::TAX, AgentRegistry::LEGAL],
                'note' => [
                    'en' => 'The tax specialist reports what Odoo recorded; the legal officer '
                        .'reports statutory liability modelled on approved rule versions. Two '
                        .'profiles because they are two different figures, and a modelled '
                        .'liability may never be presented as a posted amount.',
                    'ar' => 'يُبلِّغ الأخصائي الضريبي بما سجّله أودو؛ ويُبلِّغ المسؤول القانوني '
                        .'بالالتزام النظامي المُنمذَج على نسخ قواعد معتمدة. ملفان لأنهما رقمان '
                        .'مختلفان، ولا يجوز تقديم التزام مُنمذَج على أنه مبلغ مُرحَّل.',
                ],
            ],
            self::COMPLIANCE_OFFICER => [
                'label' => 'AI Compliance Officer',
                'label_ar' => 'مسؤول الامتثال الذكي',
                'primary' => AgentRegistry::LEGAL,
                'profiles' => [AgentRegistry::LEGAL],
                'note' => [
                    'en' => 'Served by the one legal profile rather than a second one of its own. '
                        .'A compliance profile would have had to claim a legal task key, and two '
                        .'profiles claiming one task makes the answer depend on declaration order.',
                    'ar' => 'يخدمه الملف القانوني الواحد بدل ملف ثانٍ خاص به. فملف امتثال كان '
                        .'سيضطر لادّعاء مفتاح مهمة قانونية، وادّعاء ملفين لمهمة واحدة يجعل '
                        .'الإجابة رهينة ترتيب التصريح.',
                ],
            ],
            self::INTERNAL_AUDITOR => [
                'label' => 'AI Internal Auditor',
                'label_ar' => 'المدقق الداخلي الذكي',
                'primary' => AgentRegistry::AUDIT,
                'profiles' => [AgentRegistry::AUDIT, AgentRegistry::DATA_QUALITY],
                'note' => [
                    'en' => 'Checks the figures against the engine and the data behind them against '
                        .'the quality conditions. It does not agree with an answer: a second model '
                        .'agreeing is not verification.',
                    'ar' => 'يفحص الأرقام مقابل المحرك والبيانات خلفها مقابل شروط الجودة. ولا '
                        .'يكتفي بالموافقة على إجابة: فموافقة نموذج ثانٍ ليست تحقّقاً.',
                ],
            ],
            self::RISK_ANALYST => [
                'label' => 'AI Risk Analyst',
                'label_ar' => 'محلل المخاطر الذكي',
                'primary' => AgentRegistry::LEGAL,
                'profiles' => [AgentRegistry::LEGAL],
                'note' => [
                    'en' => 'Legal and regulatory exposure, through the legal officer\'s risk task '
                        .'and the risk register. A potential penalty and an imposed one are separate '
                        .'figures and are never summed.',
                    'ar' => 'التعرُّض القانوني والتنظيمي، عبر مهمة المخاطر لدى المسؤول القانوني '
                        .'وسجلّ المخاطر. والغرامة المحتملة والمفروضة رقمان منفصلان لا يُجمعان.',
                ],
            ],
            self::STRATEGY_OFFICER => [
                'label' => 'Strategy adviser',
                'label_ar' => 'مستشار الاستراتيجية',
                'primary' => AgentRegistry::STRATEGY,
                'profiles' => [AgentRegistry::STRATEGY],
                'note' => [
                    'en' => 'What the strategic center knows of one company: competitors, markets, opportunities, '
                        .'incidents, plans and what waits for a decision. It proposes, and a person decides.',
                    'ar' => 'ما يعرفه المركز الاستراتيجي عن شركة واحدة: المنافسون والأسواق والفرص والحوادث '
                        .'والخطط وما ينتظر قرارًا. هو يقترح، والقرار لشخص.',
                ],
            ],
        ];
    }

    /** Every profile key any role names, de-duplicated. @return list<string> */
    public static function profileKeys(): array
    {
        $keys = [];

        foreach (self::all() as $role) {
            foreach ($role['profiles'] as $key) {
                $keys[$key] = true;
            }
        }

        return array_keys($keys);
    }
}
