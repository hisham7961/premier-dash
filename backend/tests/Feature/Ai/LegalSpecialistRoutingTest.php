<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Agents\AgentRegistry;
use App\Domain\Ai\Agents\ExecutiveRoles;
use App\Domain\Ai\Agents\TaskClassifier;
use App\Domain\Ai\Tools\ToolContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Where a legal question goes, decided in PHP before anything leaves the building.
 *
 * §27's ten question kinds, asked in both languages. The failure this guards against is not a
 * crash: it is a confident answer from the wrong engine. "What corrective action should we take
 * on the overdue return?" contains "what should we", which `decisions` claims; "prepare the file
 * for our accountant" contains "file", which `report` claims. Either would be answered by a
 * specialist with no legal tool in its subset — fluently, and from nothing.
 *
 * The second half of the file is the regression guard, and it matters more than the first. A new
 * vocabulary group placed at the top of `EXPLICIT` can silently take questions away from
 * specialists that have answered them correctly for two versions, so the ordinary finance and tax
 * questions are asserted to be exactly where they were.
 */
final class LegalSpecialistRoutingTest extends TestCase
{
    use RefreshDatabase;

    private int $companyId = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [, $first] = $this->seedCompanies();
        $this->companyId = (int) $first->id;
    }

    /**
     * The owner's ten, in English and in Arabic.
     *
     * @return iterable<string, array{string, string}>
     */
    public static function legalQuestions(): iterable
    {
        yield 'standing, en' => ['What is our current legal standing?', 'legal_standing'];
        yield 'standing, ar' => ['ما الموقف القانوني الحالي لشركتنا؟', 'legal_standing'];

        yield 'tax due, en' => ['What tax obligation do we have this year?', 'legal_tax_due'];
        yield 'tax due, ar' => ['ما الالتزام الضريبي علينا هذا العام؟', 'legal_tax_due'];

        yield 'obligations, en' => ['Which obligations are overdue and which are coming up?', 'legal_obligations'];
        yield 'obligations, ar' => ['ما الالتزامات المتأخرة وما القادم منها؟', 'legal_obligations'];

        yield 'documents, en' => ['Which documents are missing for the licence renewal?', 'legal_documents'];
        yield 'documents, ar' => ['ما المستندات الناقصة لتجديد الرخصة؟', 'legal_documents'];

        yield 'law, en' => ['Which law applies to a branch in Dubai?', 'legal_law'];
        yield 'law, ar' => ['أي قانون ينطبق على فرع في دبي؟', 'legal_law'];

        yield 'contract, en' => ['Please review this contract before we sign it.', 'legal_contract'];
        yield 'contract, ar' => ['أرجو مراجعة العقد قبل التوقيع عليه.', 'legal_contract'];

        yield 'expansion, en' => ['What do we need to open a company in Saudi Arabia?', 'legal_expansion'];
        yield 'expansion, ar' => ['ماذا نحتاج لفتح شركة في السعودية؟', 'legal_expansion'];

        yield 'workpapers, en' => ['Put together the audit file for our accountant.', 'legal_workpapers'];
        yield 'workpapers, ar' => ['جهّز ملف المحاسب للسنة الماضية.', 'legal_workpapers'];

        yield 'risk, en' => ['What are our legal risks right now?', 'legal_risk'];
        yield 'risk, ar' => ['ما المخاطر القانونية لدينا الآن؟', 'legal_risk'];

        yield 'remediation, en' => ['What corrective action closes the gap?', 'legal_remediation'];
        yield 'remediation, ar' => ['ما الإجراء التصحيحي الذي يغلق الثغرة؟', 'legal_remediation'];
    }

    #[Test]
    #[DataProvider('legalQuestions')]
    public function each_of_the_ten_legal_questions_reaches_the_legal_specialist(string $question, string $task): void
    {
        $class = (new TaskClassifier)->classify($question, $this->legalReader(), null, [], []);

        self::assertSame($task, $class->task, $question);
        self::assertSame(AgentRegistry::LEGAL, $class->agent->key, $question);
        self::assertSame('the question names the task', $class->why);
    }

    /**
     * A reader without `legal.view` is not told legal tooling exists.
     *
     * The question still classifies to a legal task and then falls back at the permission step,
     * which is the existing behaviour for every specialist: the generalist answers, under the
     * reader's own ceiling, with no legal tool in its subset and no refusal that would reveal one
     * was available.
     */
    #[Test]
    public function a_reader_without_legal_view_falls_back_to_the_generalist(): void
    {
        $reader = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->companyId]);

        $class = (new TaskClassifier)->classify(
            'What is our current legal standing?',
            new ToolContext($reader, app(CompanyContext::class)->resolve($reader, null), 'en'),
            null,
            [],
            [],
        );

        self::assertSame('unclassified', $class->task);
        self::assertSame(AgentRegistry::FALLBACK, $class->agent->key);
        self::assertNotContains('legal_standing', $class->agent->tools);
    }

    /**
     * The regression guard: the finance and tax questions that already worked still work.
     *
     * @return iterable<string, array{string, string, string}>
     */
    public static function questionsThatMustNotMove(): iterable
    {
        yield 'collected tax' => ['How much tax did we collect last quarter?', 'tax', AgentRegistry::TAX];
        yield 'tax by rate' => ['Break down the tax by rate for this year.', 'tax', AgentRegistry::TAX];
        yield 'margin' => ['What was our margin last month?', 'profitability', AgentRegistry::CFO];
        yield 'cash plan' => ['Show me the cash flow forecast for the next 90 days.', 'cash_planning', AgentRegistry::CASH_PLANNING];
        yield 'books audit' => ['Audit the books for last month.', 'audit', AgentRegistry::AUDIT];
        yield 'a report' => ['Generate a sales report as a spreadsheet.', 'report', AgentRegistry::REPORT];
        yield 'recommendation' => ['What should I do about the slow-moving stock?', 'decisions', AgentRegistry::DECISIONS];
        yield 'freshness' => ['Is the data up to date?', 'freshness', AgentRegistry::DATA_QUALITY];
    }

    #[Test]
    #[DataProvider('questionsThatMustNotMove')]
    public function the_legal_vocabulary_does_not_take_an_existing_question(
        string $question,
        string $task,
        string $agent,
    ): void {
        $class = (new TaskClassifier)->classify($question, $this->legalReader(), null, [], []);

        self::assertSame($task, $class->task, $question);
        self::assertSame($agent, $class->agent->key, $question);
    }

    /** Every legal task key resolves to the one legal profile, and to no other. */
    #[Test]
    public function the_ten_legal_tasks_resolve_to_exactly_one_profile(): void
    {
        $legal = AgentRegistry::get(AgentRegistry::LEGAL);

        self::assertCount(10, $legal->tasks);

        foreach ($legal->tasks as $task) {
            self::assertSame(AgentRegistry::LEGAL, AgentRegistry::forTask($task)->key, $task);
        }

        // And no other profile claims one of them — the registry's own test checks this globally,
        // and this states it for the ten by name so a later profile that claims `legal_risk`
        // fails here with the task named rather than in a general collision count.
        foreach (AgentRegistry::all() as $key => $profile) {
            if ($key === AgentRegistry::LEGAL) {
                continue;
            }

            self::assertSame(
                [],
                array_values(array_intersect($profile->tasks, $legal->tasks)),
                $key.' claims a legal task',
            );
        }
    }

    /**
     * §30's six executive roles each resolve to a declared profile, and the two new ones are
     * served by the single legal profile rather than by two more of their own.
     */
    #[Test]
    public function every_executive_role_resolves_to_a_declared_profile(): void
    {
        $keys = AgentRegistry::keys();

        self::assertSame(ExecutiveRoles::ROLES, array_keys(ExecutiveRoles::all()));

        foreach (ExecutiveRoles::all() as $role => $declaration) {
            self::assertContains($declaration['primary'], $keys, $role.' names a primary profile that does not exist');
            self::assertContains($declaration['primary'], $declaration['profiles'], $role);
            self::assertNotSame('', $declaration['label_ar'], $role.' has no Arabic name');

            foreach ($declaration['profiles'] as $profile) {
                self::assertContains($profile, $keys, $role.' names '.$profile.', which does not exist');
            }
        }

        self::assertSame(
            AgentRegistry::LEGAL,
            ExecutiveRoles::all()[ExecutiveRoles::COMPLIANCE_OFFICER]['primary'],
        );
        self::assertSame(
            AgentRegistry::LEGAL,
            ExecutiveRoles::all()[ExecutiveRoles::RISK_ANALYST]['primary'],
        );

        // The no-duplication property, stated as a count: V4 adds one profile, not three, and V5 one.
        self::assertCount(23, $keys);
    }

    private function legalReader(): ToolContext
    {
        $reader = $this->userWithEverything([$this->companyId]);

        return new ToolContext($reader, app(CompanyContext::class)->resolve($reader, null), 'en');
    }
}
