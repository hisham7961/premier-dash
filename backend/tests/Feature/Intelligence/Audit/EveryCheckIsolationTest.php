<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence\Audit;

use App\Domain\Analytics\Support\DateRange;
use App\Domain\Business\ExpenseCategory;
use App\Domain\Business\Subscriptions\SubscriptionSources;
use App\Domain\Intelligence\Audit\AuditScope;
use App\Domain\Intelligence\Audit\BooksAudit;
use App\Domain\Intelligence\Audit\CheckResult;
use App\Domain\Intelligence\Audit\DeductionLaw;
use App\Domain\Intelligence\Audit\DeductionRule;
use App\Domain\Intelligence\Audit\DeductionRules;
use App\Domain\Intelligence\Audit\ProductOnFile;
use App\Domain\Intelligence\Audit\ProductPapers;
use App\Domain\Intelligence\Audit\RelatedParties;
use App\Domain\Intelligence\Audit\RelatedParty;
use App\Models\Company;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\DefectiveBooks;
use Tests\Support\MirroredBooks;

/**
 * Every check, asked the same two questions: does it find the thing in the company that has it, and
 * does it say one word about it to a company that does not.
 *
 * `$sister` shares the Odoo account, so a query that forgets the company fails here. `$other` has
 * the same Odoo ids in a second account, so a join that forgets the account fails here.
 */
final class EveryCheckIsolationTest extends AuditTestCase
{
    /** Asks about two companies at once, so it has tests of its own. */
    private const ABOUT_TWO = ['intercompany_mirrors'];

    protected function setUp(): void
    {
        parent::setUp();
        SubscriptionSources::forget();

        $this->app->instance(DeductionRules::class, new class implements DeductionRules
        {
            public function during(int $companyId, string $from, string $to): DeductionLaw
            {
                return new DeductionLaw([new DeductionRule(
                    77,
                    ['en' => 'Invented rule', 'ar' => 'قاعدة مُختلَقة'],
                    ExpenseCategory::RENT,
                    ['en' => 'Invented requirement.', 'ar' => 'شرط مُختلَق.'],
                    null,
                    [[$from, $to]],
                )]);
            }
        });
    }

    /** @return array<string, array{0: string}> */
    public static function everyCheckThatCanFind(): array
    {
        return array_map(static fn (string $key): array => [$key], array_combine(array_keys(DefectiveBooks::defects()), array_keys(DefectiveBooks::defects())));
    }

    #[Test]
    #[DataProvider('everyCheckThatCanFind')]
    public function a_defect_is_found_where_it_is_and_nowhere_else(string $key): void
    {
        $this->prepareFor($key);
        $before = $this->examine($key, to: '2026-07-31');
        self::assertNotSame(CheckResult::FOUND, $before->status, 'An empty company has nothing wrong with it.');

        $this->defectsElsewhere($key);

        self::assertSame(CheckResult::FOUND, $this->examine($key, [$this->sister], to: '2026-07-31')->status, 'In the company beside it.');
        self::assertSame(CheckResult::FOUND, $this->examine($key, [$this->other], to: '2026-07-31')->status, 'In the other account.');
        self::assertEquals($before, $this->examine($key, to: '2026-07-31'), 'And the first company is told nothing.');
    }

    /** Its own finding, the same to the last figure whatever the two beside it hold. */
    #[Test]
    #[DataProvider('everyCheckThatCanFind')]
    public function a_finding_does_not_change_with_what_other_companies_hold(string $key): void
    {
        $this->prepareFor($key);
        DefectiveBooks::defects()[$key]($this->books);
        $alone = $this->examine($key, to: '2026-07-31', limit: 50);
        self::assertSame(CheckResult::FOUND, $alone->status);
        self::assertSame([(int) $this->home->id], array_values(array_unique(array_column($alone->evidence, 'company_id'))));

        $this->defectsElsewhere($key);

        self::assertEquals($alone, $this->examine($key, to: '2026-07-31', limit: 50));
    }

    /** A company nothing has ever been recorded for does not borrow the answer of a full one. */
    #[Test]
    #[DataProvider('everyCheckThatCanFind')]
    public function what_was_recorded_for_another_company_is_no_answer_for_this_one(string $key): void
    {
        $this->prepareFor($key);
        $empty = (new Company)->forceFill([
            'odoo_connection_id' => $this->home->odoo_connection_id, 'odoo_id' => 77, 'name' => 'Fixture Empty',
            'currency_code' => 'KWD', 'country_code' => 'KW', 'is_active' => true, 'sequence' => 9,
        ]);
        $empty->save();
        $before = $this->examine($key, [$empty], to: '2026-07-31');

        DefectiveBooks::defects()[$key]($this->books);

        self::assertSame(CheckResult::NOT_CHECKED, $before->status, 'Nothing was looked at: '.self::written($before->jsonSerialize()));
        self::assertEquals($before, $this->examine($key, [$empty], to: '2026-07-31'));
    }

    /**
     * A finding is told from an old one by the identity of its record, so each has one of its own.
     */
    #[Test]
    #[DataProvider('everyCheckThatCanFind')]
    public function what_is_found_can_be_recognised_the_next_time(string $key): void
    {
        $this->prepareFor($key);
        DefectiveBooks::defects()[$key]($this->books);

        $evidence = $this->examine($key, to: '2026-07-31', limit: 50)->evidence;
        $identities = array_column($evidence, 'identity');

        self::assertNotSame([], $evidence);
        self::assertCount(count($evidence), array_filter($identities, static fn (mixed $identity): bool => is_string($identity) && $identity !== ''));
        self::assertSame($identities, array_values(array_unique($identities)));

        foreach ($evidence as $row) {
            foreach (['kind', 'condition', 'reference', 'date', 'amount', 'currency', 'note', 'note_ar', 'values', 'odoo_id', 'months'] as $field) {
                self::assertArrayHasKey($field, $row);
            }

            self::assertTrue($row['amount'] === null || is_string($row['currency']), 'An amount without a currency is not an amount.');
        }
    }

    /**
     * One check reads the books of the company beside this one. What any other says is the same
     * whether or not a company is named there, so it may be shown to somebody who cannot open it.
     */
    #[Test]
    #[DataProvider('everyCheckThatCanFind')]
    public function a_company_named_beside_this_one_changes_no_answer(string $key): void
    {
        $this->prepareFor($key);
        DefectiveBooks::defects()[$key]($this->books);
        DefectiveBooks::defects()[$key]((new MirroredBooks($this->sister, 50000))->readEverything());

        $audit = app(BooksAudit::class);
        $check = $audit->check($key);
        self::assertNotNull($check);
        self::assertNotContains($key, $audit->betweenCompanies());

        $range = DateRange::of('2026-01-01', '2026-07-31');
        $home = [(int) $this->home->id];

        self::assertEquals(
            $audit->examine($check, new AuditScope($home, $range)),
            $audit->examine($check, new AuditScope($home, $range, besideIds: [(int) $this->sister->id])),
        );
    }

    #[Test]
    public function no_check_is_missing_from_this_test(): void
    {
        $keys = array_map(static fn ($check): string => $check->key(), app(BooksAudit::class)->checks());

        self::assertEqualsCanonicalizing($keys, [...array_keys(DefectiveBooks::defects()), ...self::ABOUT_TWO]);
        self::assertSame(self::ABOUT_TWO, app(BooksAudit::class)->betweenCompanies());
    }

    /** The run a close is held against does not read a company that was only named beside it. */
    #[Test]
    public function a_company_named_beside_the_scope_is_not_itself_examined(): void
    {
        DefectiveBooks::defects()['entries_balance']((new MirroredBooks($this->sister, 50000))->readEverything());
        $this->books->invoice('INV/1', '2026-03-10');

        $scope = new AuditScope([(int) $this->home->id], DateRange::of('2026-01-01', '2026-07-31'), besideIds: [(int) $this->sister->id]);
        $report = app(BooksAudit::class)->runForTheBooks($scope);

        self::assertSame([(int) $this->home->id], $report['companies']);
        self::assertContains('entries_balance', array_column($report['findings'], 'check'), 'Something was examined.');
        self::assertStringNotContainsString('OFF/1', self::written($report));
    }

    /** The same thing wrong in the company beside this one, and in the one with the same Odoo ids. */
    private function defectsElsewhere(string $key): void
    {
        DefectiveBooks::defects()[$key]((new MirroredBooks($this->sister, 50000))->readEverything());
        DefectiveBooks::defects()[$key]((new MirroredBooks($this->other))->readEverything());
    }

    /** What is true of a whole Odoo account, or of the register, before any company has a record. */
    private function prepareFor(string $key): void
    {
        if ($key === 'subscription_revenue') {
            $this->books->watched('2026-01-01', '2026-07-31');
            (new MirroredBooks($this->other))->watched('2026-01-01', '2026-07-31');
            SubscriptionSources::forget();
        }

        if ($key === 'bank_statement_agreement') {
            $this->books->read('bank_statements', 'bank_statement_lines');
        }

        if ($key === 'evidence_coverage') {
            $this->books->readPapers();
        }

        if ($key === 'related_party_transactions') {
            $this->app->instance(RelatedParties::class, new class implements RelatedParties
            {
                public function of(int $companyId, string $from, string $to): ?array
                {
                    return [new RelatedParty([4444, 4445], 'Fixture sister company', '2026-01-01', null)];
                }
            });
        }

        if ($key === 'sold_without_a_product_file') {
            $this->app->instance(ProductPapers::class, new class implements ProductPapers
            {
                public function of(int $companyId): array
                {
                    return [new ProductOnFile(DefectiveBooks::PRODUCT_ON_FILE, ['KW' => [['since' => null, 'until' => null, 'whole' => true]]])];
                }
            });
        }
    }
}
