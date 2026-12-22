<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence\Audit;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Business\ExpenseCategory;
use App\Domain\Business\ExpenseClassification;
use App\Domain\Intelligence\Audit\BooksSweep;
use App\Domain\Intelligence\Audit\CheckResult;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Rules\RuleInputs;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Models\AccountingAccount;
use App\Models\BooksAuditFinding;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalRuleVersion;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\MirroredBooks;
use Tests\Support\SupersedesAnApprovedRule;

/**
 * Costs put forward as candidates by rules somebody approved.
 *
 * Every rule here is invented and belongs to no country. What is real is the way there: each was
 * cited, approved by a second person and published before it could put anything forward.
 */
final class DeductionLawTest extends AuditTestCase
{
    use SupersedesAnApprovedRule;

    private const FROM = '2026-01-01';

    private object $rent;

    private object $power;

    private Jurisdiction $country;

    private LegalEntity $entity;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rent = $this->books->account('expense', 'Fixture rent', '620000');
        $this->power = $this->books->account('expense', 'Fixture power', '630000');
        $this->classify($this->rent, ExpenseCategory::RENT);
        $this->classify($this->power, ExpenseCategory::UTILITIES);

        $this->country = $this->place('KW', 'country', 'KW');
        $this->entity = $this->answersFor($this->home, 'Fixture Entity', $this->country);
    }

    // ─── What a rule puts forward ───

    #[Test]
    public function without_an_approved_rule_no_cost_is_put_forward(): void
    {
        $this->books->bill('BILL/1', '2026-02-10', ['untaxed' => '300.000', 'account' => $this->rent]);

        self::assertSame([CheckResult::NOT_CHECKED, CheckResult::NO_RULE_IN_FORCE], $this->standing());
    }

    #[Test]
    public function a_rule_in_force_puts_its_own_kind_of_cost_forward_and_no_other(): void
    {
        $rule = $this->ruleOn('rent', ['restriction' => 'Half of it, by an invented law', 'restriction_ar' => 'نصفها، بموجب قانون مُختلَق']);
        $this->books->bill('BILL/1', '2026-02-10', ['untaxed' => '300.000', 'account' => $this->rent]);
        $this->books->bill('BILL/2', '2026-02-10', ['untaxed' => '90.000', 'account' => $this->power]);
        $this->books->bill('BILL/3', '2026-02-10', ['untaxed' => '10.000', 'account' => $this->books->account('expense', 'Fixture unnamed', '699000')]);

        $result = $this->examine('deduction_candidates');

        self::assertSame(['candidate_with_a_bill' => 1], $this->conditions($result));
        self::assertSame([['620000', '300.000000']], array_map(static fn (array $row): array => [$row['reference'], $row['amount']], $result->evidence));
        self::assertSame([(int) $rule->id], $result->evidence[0]['rule_version_ids']);
        self::assertSame([
            'Needs review',
            '300.000000',
            'The bills themselves are not held here, so what was bought and for whom has not been seen.',
            $rule->rule->title,
            'An invented lease',
            'Half of it, by an invented law',
        ], self::values($result->evidence[0]));
        self::assertSame(
            [$rule->rule->title_ar, 'عقد إيجار مُختلَق', 'نصفها، بموجب قانون مُختلَق'],
            array_column(array_slice($result->evidence[0]['values'], 3), 'value_ar'),
        );
        self::assertSame([1, 1], array_column($result->unjudged, 'count'), 'The account nobody classified, and the one of a kind no rule speaks about.');
    }

    /** A rule that began in March says nothing about what was paid in February. */
    #[Test]
    public function a_cost_counts_only_on_the_days_a_rule_was_in_force(): void
    {
        $this->ruleOn('rent', from: '2026-03-01');
        $this->books->bill('BILL/1', '2026-02-28', ['untaxed' => '300.000', 'account' => $this->rent]);
        $this->books->bill('BILL/2', '2026-03-01', ['untaxed' => '70.000', 'account' => $this->rent]);

        $result = $this->examine('deduction_candidates');

        self::assertSame([['620000', '70.000000', ['2026-03']]], self::told($result));
        self::assertSame(['Counted from', '2026-03-01'], [$result->evidence[0]['values'][5]['label'], $result->evidence[0]['values'][5]['value']]);
        self::assertSame([31 + 28], array_column($result->unjudged, 'count'), 'And how many days had no rule is said.');
    }

    /** The law of each day decides that day. One account is still one thing to look at. */
    #[Test]
    public function a_rule_and_the_one_that_replaced_it_make_one_candidate_resting_on_both(): void
    {
        $old = $this->ruleOn('rent');
        $new = $this->supersedeApprovedRule($old, self::cost('rent', ['evidence' => 'An invented stamped lease', 'evidence_ar' => 'عقد مختوم مُختلَق']), effectiveFrom: '2026-04-01');
        $this->books->bill('BILL/1', '2026-02-10', ['untaxed' => '300.000', 'account' => $this->rent]);

        $before = $this->examine('deduction_candidates');
        self::assertSame([(int) $old->id], $before->evidence[0]['rule_version_ids'], 'Nothing was posted under the new one.');

        $this->books->bill('BILL/2', '2026-05-10', ['untaxed' => '70.000', 'account' => $this->rent]);
        $both = $this->examine('deduction_candidates');

        self::assertSame([['620000', '370.000000', ['2026-02', '2026-05']]], self::told($both));
        self::assertSame([(int) $old->id, (int) $new->id], $both->evidence[0]['rule_version_ids']);
        self::assertSame(
            [
                ['The rule', $old->rule->title], ['What the rule asks for', 'An invented lease'], ['Counted to', '2026-03-31'],
                ['The rule', $new->rule->title], ['What the rule asks for', 'An invented stamped lease'], ['Counted from', '2026-04-01'],
            ],
            array_map(static fn (array $fact): array => [$fact['label'], $fact['value']], array_slice($both->evidence[0]['values'], 3)),
        );
        self::assertSame([], $both->unjudged, 'Between them they cover every day.');
    }

    // ─── Whose law ───

    #[Test]
    public function the_law_of_another_country_puts_nothing_forward_and_the_law_of_the_whole_country_reaches_its_parts(): void
    {
        $elsewhere = $this->place('AE', 'country', 'AE');
        $this->ruleOn('rent', at: $elsewhere);
        $this->books->bill('BILL/1', '2026-02-10', ['untaxed' => '300.000', 'account' => $this->rent]);

        self::assertSame([CheckResult::NOT_CHECKED, CheckResult::NO_RULE_IN_FORCE], $this->standing());

        $part = $this->place('AE-DU', 'emirate', 'AE', $elsewhere);
        $this->entity->forceFill(['jurisdiction_id' => $part->id])->save();

        self::assertSame(['620000'], $this->references($this->examine('deduction_candidates')));
    }

    #[Test]
    public function a_rule_nobody_approved_puts_nothing_forward(): void
    {
        $this->ruleOn('rent', activate: false);
        $this->books->bill('BILL/1', '2026-02-10', ['untaxed' => '300.000', 'account' => $this->rent]);

        self::assertSame([CheckResult::NOT_CHECKED, CheckResult::NO_RULE_IN_FORCE], $this->standing());
    }

    /** @return iterable<string, array{string}> */
    public static function booksNobodysLawIsKnownFor(): iterable
    {
        yield 'linked to no entity' => ['unlinked'];
        yield 'linked by somebody and verified by nobody' => ['proposed'];
        yield 'of an entity whose country nobody recorded' => ['nowhere'];
    }

    #[Test]
    #[DataProvider('booksNobodysLawIsKnownFor')]
    public function where_it_is_not_known_whose_law_applies_the_reason_is_that(string $how): void
    {
        $this->ruleOn('rent');
        $this->books->bill('BILL/1', '2026-02-10', ['untaxed' => '300.000', 'account' => $this->rent]);
        $link = DB::table('legal_entity_companies')->where('company_id', $this->home->id);

        match ($how) {
            'unlinked' => $link->delete(),
            'proposed' => $link->update(['link_state' => 'proposed', 'verified_by' => null, 'verified_at' => null]),
            'nowhere' => $this->entity->forceFill(['jurisdiction_id' => null])->save(),
        };

        $result = $this->examine('deduction_candidates');

        self::assertSame([CheckResult::NOT_CHECKED, CheckResult::NOT_CLASSIFIED], [$result->status, $result->code]);
        self::assertStringContainsString($how === 'nowhere' ? 'is not recorded' : 'not linked to a legal entity', $result->said['en']);
        self::assertStringNotContainsString('Fixture', self::written($result->said), 'It names no entity.');
    }

    // ─── What a rule turns on ───

    #[Test]
    public function a_rule_whose_condition_nobody_recorded_is_named_and_not_applied(): void
    {
        $rule = $this->ruleOn('rent', when: ['compare' => ['input' => 'staff', 'op' => '>=', 'value' => 10]]);
        $this->books->bill('BILL/1', '2026-02-10', ['untaxed' => '300.000', 'account' => $this->rent]);

        $result = $this->examine('deduction_candidates');

        self::assertSame([CheckResult::NOT_CHECKED, CheckResult::NOT_CLASSIFIED], [$result->status, $result->code]);
        self::assertStringContainsString($rule->rule->title, $result->said['en']);
        self::assertStringContainsString($rule->rule->title_ar, $result->said['ar']);
    }

    /** It is judged by what was on record at the end of each month, and by nothing recorded later. */
    #[Test]
    public function a_conditional_rule_counts_the_months_the_company_met_it(): void
    {
        $rule = $this->ruleOn('rent', when: ['compare' => ['input' => 'staff', 'op' => '>=', 'value' => 10]]);
        $this->books->bill('BILL/1', '2026-02-10', ['untaxed' => '300.000', 'account' => $this->rent]);
        $this->books->bill('BILL/2', '2026-04-10', ['untaxed' => '70.000', 'account' => $this->rent]);

        $this->staffOf(4, '2025-01-01', '2026-03-31');
        self::assertSame([CheckResult::NOT_CHECKED, CheckResult::NOT_CLASSIFIED], $this->standing(), 'April onwards is not known.');

        $this->staffOf(12, '2026-04-01');
        $result = $this->examine('deduction_candidates');

        self::assertSame([['620000', '70.000000', ['2026-04']]], self::told($result));
        self::assertSame([(int) $rule->id], $result->evidence[0]['rule_version_ids']);
        self::assertSame(['Counted from', '2026-04-01'], [$result->evidence[0]['values'][5]['label'], $result->evidence[0]['values'][5]['value']]);
        self::assertSame([31 + 28 + 31], array_column($result->unjudged, 'count'), 'Three months it did not meet it, and none left open.');
        // What is put before a reader of the books is the rule, never the fact that decided it.
        self::assertStringNotContainsString('Fixture Entity', self::written($result->evidence));
        self::assertStringNotContainsString('staff', self::written($result->evidence));
    }

    #[Test]
    public function a_company_the_rule_does_not_reach_has_no_candidates(): void
    {
        $this->ruleOn('rent', when: ['compare' => ['input' => 'staff', 'op' => '>=', 'value' => 10]]);
        $this->books->bill('BILL/1', '2026-02-10', ['untaxed' => '300.000', 'account' => $this->rent]);
        $this->staffOf(4, '2025-01-01');

        self::assertSame([CheckResult::NOT_CHECKED, CheckResult::NO_RULE_IN_FORCE], $this->standing());
    }

    /** Some of the period is settled and some is not. Both are said. */
    #[Test]
    public function what_is_settled_is_counted_and_what_is_not_is_named_beside_it(): void
    {
        $open = $this->ruleOn('utilities', when: ['compare' => ['input' => 'staff', 'op' => '>=', 'value' => 10]], publish: false);
        $this->ruleOn('rent', key: 'fixture.rent');
        $this->books->bill('BILL/1', '2026-02-10', ['untaxed' => '300.000', 'account' => $this->rent]);
        $this->books->bill('BILL/2', '2026-02-10', ['untaxed' => '70.000', 'account' => $this->power]);

        $result = $this->examine('deduction_candidates');

        self::assertSame(['620000'], $this->references($result));
        self::assertSame([1, 1], array_column($result->unjudged, 'count'), 'An account no settled rule speaks about, and the rule left open.');
        self::assertStringContainsString($open->rule->title, $result->unjudged[1]['en']);
    }

    /** Two versions claim every day. Taking either would be deciding between them. */
    #[Test]
    public function two_versions_that_claim_the_same_days_put_nothing_forward(): void
    {
        $this->contestedBy($this->ruleOn('rent'), self::cost('utilities'));
        $this->books->bill('BILL/1', '2026-02-10', ['untaxed' => '300.000', 'account' => $this->rent]);

        self::assertSame([CheckResult::NOT_CHECKED, CheckResult::NOT_CLASSIFIED], $this->standing());
    }

    // ─── Every night, for one company ───

    /** The queue runs as nobody. What it keeps is about the company it was given. */
    #[Test]
    public function the_nightly_run_puts_the_same_forward_and_another_companys_books_learn_nothing(): void
    {
        $this->ruleOn('rent');
        $this->books->bill('BILL/1', '2026-02-10', ['untaxed' => '300.000', 'account' => $this->rent]);

        // The same Odoo ids in another account, and a company beside it in this one.
        foreach ([$this->other, $this->sister] as $company) {
            $books = (new MirroredBooks($company, $company->is($this->other) ? 1000 : 50000))->readEverything();
            $theirs = $books->account('expense', 'Fixture rent', '62000'.$company->id);
            $this->classify($theirs, ExpenseCategory::RENT, $company);
            $books->bill('BILL/1', '2026-02-10', ['untaxed' => '900.000', 'account' => $theirs]);
        }

        $this->app->forgetInstance(LegalEntityContext::class);
        self::assertSame([], app(LegalEntityContext::class)->ids(), 'Nobody is signed in.');

        foreach ([$this->home, $this->other, $this->sister] as $company) {
            $sweeps = app(BooksSweep::class);
            $sweeps->advance($sweeps->openRecent((int) $company->id), 100);
        }

        $found = BooksAuditFinding::query()->withoutCompanyScope()->where('check_key', 'deduction_candidates')->get();

        self::assertSame(
            [[(int) $this->home->id, '620000', '300.000000']],
            $found->map(static fn (BooksAuditFinding $one): array => [(int) $one->company_id, $one->reference, $one->amount])->all(),
        );
    }

    // ─── The pieces ───

    /**
     * Each account put forward, what was posted to it, and in which months.
     *
     * @return list<array{0: string, 1: string, 2: list<string>}>
     */
    private static function told(CheckResult $result): array
    {
        return array_map(static fn (array $row): array => [$row['reference'], $row['amount'], $row['months']], $result->evidence);
    }

    /** @return array{0: string, 1: ?string} */
    private function standing(): array
    {
        $result = $this->examine('deduction_candidates');

        return [$result->status, $result->code];
    }

    /**
     * @param  array<string, mixed>  $with
     * @return array<string, mixed>
     */
    private static function cost(string $kind, array $with = []): array
    {
        return [
            'tax' => 'corporate_income',
            'scope' => $kind,
            'evidence' => 'An invented lease',
            'evidence_ar' => 'عقد إيجار مُختلَق',
            ...$with,
        ];
    }

    /**
     * @param  array<string, mixed>  $with
     * @param  array<string, mixed>  $when
     */
    private function ruleOn(
        string $cost,
        array $with = [],
        ?string $key = null,
        string $from = self::FROM,
        ?Jurisdiction $at = null,
        array $when = ['always' => true],
        bool $activate = true,
        bool $publish = true,
    ): LegalRuleVersion {
        return $this->approvedRule(
            $at ?? $this->country,
            RuleOutcome::DEDUCTIBLE_COST,
            self::cost($cost, $with),
            key: $key ?? 'fixture.deductible',
            topic: 'corporate_tax',
            effectiveFrom: $from,
            expression: $when,
            inputs: $when === ['always' => true] ? [] : ['staff' => [
                'type' => RuleInputs::INTEGER, 'source' => RuleInputs::FROM_FACT, 'fact_key' => LegalFactKey::EMPLOYEE_COUNT,
            ]],
            activate: $activate,
            publish: $publish,
        );
    }

    private function place(string $code, string $level, string $country, ?Jurisdiction $within = null): Jurisdiction
    {
        return Jurisdiction::query()->create([
            'code' => $code,
            'level' => $level,
            'country_code' => $country,
            'parent_id' => $within?->id,
            'name' => 'Fixture place '.$code,
            'name_ar' => 'مكان اختباري '.$code,
            'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]);
    }

    private function answersFor(Company $company, string $name, Jurisdiction $at): LegalEntity
    {
        $entity = LegalEntity::query()->withoutGlobalScopes()->create([
            'name' => $name, 'name_ar' => 'كيان اختباري', 'country_code' => $at->country_code, 'jurisdiction_id' => $at->id,
        ]);
        DB::table('legal_entity_companies')->insert([
            'legal_entity_id' => $entity->id,
            'company_id' => $company->id,
            'odoo_connection_id' => $company->odoo_connection_id,
            'link_state' => 'verified',
            'verified_by' => $this->userWith([])->id,
            'verified_at' => now(),
        ]);

        return $entity;
    }

    private function staffOf(int $count, string $from, ?string $until = null): void
    {
        DB::table('legal_entity_facts')->insert([
            'legal_entity_id' => $this->entity->id,
            'fact_key' => LegalFactKey::EMPLOYEE_COUNT,
            'value' => json_encode(['count' => $count]),
            'provenance' => LegalFactKey::ASSERTED,
            'effective_from' => $from,
            'effective_to' => $until,
        ]);
    }

    private function classify(object $account, string $category, ?Company $company = null): void
    {
        ExpenseClassification::assign($company ?? $this->home, AccountingAccount::query()->withoutGlobalScopes()->findOrFail($account->id), $category);
    }
}
