<?php

declare(strict_types=1);

namespace Tests\Feature\Quality;

use App\Domain\Access\CompanyAuthorityDesk;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolRegistry;
use App\Domain\Legal\Capabilities\CapabilitySwitches;
use App\Domain\Legal\CrossBorder\CrossBorderVocabulary;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Tax\TaxType;
use App\Domain\Quality\Checks\TaxInAgreement;
use App\Domain\Quality\Finding;
use App\Domain\Quality\QualityScope;
use App\Domain\Quality\TaxAgreement;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\TaxedInASecondCountry;
use Tests\TestCase;

/**
 * Tax in the books beside tax by the approved rules, on the page that says how good the data is.
 *
 * Every rate is invented. In the quarter that ended last the books recorded 70 of tax on sales of 1,200,
 * and five in a hundred of that is 60.
 */
final class TaxAgreementTest extends TestCase
{
    use RefreshDatabase, TaxedInASecondCountry;

    /** Everything it takes to open the page and to see both halves of a tax. */
    private const MAY = [
        Permissions::ADMIN_VIEW, Permissions::REPORTS_VIEW_COMBINED, Permissions::ADMIN_VIEW_SYNC_HEALTH, Permissions::LEGAL_VIEW,
        Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE, Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_TAX, Permissions::TAX_VIEW_EXPOSURE,
        // What another condition of the centre needs, so that a reader of all of them is short of none.
        Permissions::FINANCE_VIEW_EXPENSES,
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->tradesInTwoCountries('2026-04-10 09:00:00');
    }

    #[Test]
    public function what_the_books_recorded_and_what_the_rules_come_to_stand_beside_each_other_where_they_differ(): void
    {
        [$finding] = $found = $this->found();

        self::assertCount(1, $found);
        self::assertSame([Finding::WARNING, Finding::MEDIUM, 'tax_figures'], [$finding->state, $finding->severity, $finding->dataset]);
        self::assertSame([
            'from' => '2026-01-01', 'to' => '2026-03-31', 'in_the_books' => '70.000 KWD', 'by_the_rules' => '60.000 KWD', 'apart' => '10.000 KWD',
            'periods_compared' => 1, 'periods_apart' => 1, 'periods_not_compared' => 0,
        ], $finding->evidence);
        self::assertSame([(int) $this->company->id, (int) $this->company->odoo_connection_id], [$finding->companyId, $finding->connectionId]);
        self::assertSame($this->page('/legal/tax-position/reconciliation'), $finding->link);

        // In both languages, and without saying which of the two is the wrong one.
        self::assertSame('Invented Entity: the amounts of value added tax in Fixtureland do not agree for one period', $finding->title['en']);
        self::assertSame('Invented Entity: مبالغ ضريبة القيمة المضافة في Fixtureland لا تتطابق في فترة واحدة', $finding->title['ar']);
        self::assertStringContainsString('January to March 2026', $finding->detail['en']);
        self::assertStringContainsString('either can be the wrong one', $finding->detail['en']);
        self::assertStringContainsString('يناير إلى مارس 2026', $finding->detail['ar']);
        self::assertStringContainsString('وقد يكون الخطأ في أي منهما', $finding->detail['ar']);
        self::assertNotSame('', $finding->remediation['ar']);
    }

    /** Two amounts less than one unit of their currency apart are one amount, rounded in two ways. */
    #[Test]
    public function what_rounding_makes_is_no_difference(): void
    {
        // 71.000 in the books, and five in a hundred of 1,419 is 70.950.
        $this->tradedWith('ZZ', '2026-02-20', '219.000', '1.000');
        [$agrees] = $found = $this->found();

        self::assertCount(1, $found);
        self::assertSame([Finding::HEALTHY, ['taxes' => 1, 'periods_compared' => 1]], [$agrees->state, $agrees->evidence]);

        // How far back that is, so that nobody takes it for every year there was.
        self::assertStringContainsString('At most 4 periods of each tax were looked at', $agrees->detail['en']);
        self::assertStringContainsString('في 4 فترات على الأكثر', $agrees->detail['ar']);

        // 71.400 against 72.450 is more than that.
        $this->tradedWith('ZZ', '2026-02-21', '30.000', '0.400');
        [$differs] = $this->found();

        self::assertSame([Finding::WARNING, '71.400 KWD', '72.450 KWD', '1.050 KWD'], [
            $differs->state, $differs->evidence['in_the_books'], $differs->evidence['by_the_rules'], $differs->evidence['apart'],
        ]);
    }

    /** Nothing sold and nothing recorded is no tax on both sides. */
    #[Test]
    public function a_quarter_without_a_sale_agrees(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-07-10 09:00:00', 'Asia/Kuwait'));
        $this->booksRead($this->company, '2026-07-09 22:00:00');

        [$only] = $found = $this->found();

        self::assertCount(1, $found);
        self::assertSame([Finding::HEALTHY, 1], [$only->state, $only->evidence['periods_compared']]);
    }

    /** Whether a sale falls under a registration abroad is for a rule or a person to say, and until then nothing agrees there. */
    #[Test]
    public function a_sale_that_may_fall_under_a_registration_abroad_leaves_that_country_open(): void
    {
        $this->registeredIn($this->other);
        $found = collect($this->found())->keyBy(static fn (Finding $one): string => $one->state);

        self::assertCount(2, $found);
        // Nothing is taken off the own country for it.
        self::assertSame('10.000 KWD', $found[Finding::WARNING]->evidence['apart']);
        self::assertStringContainsString('Otherland, January to March 2026. Whether these documents fall under Otherland is not settled: 1.', $found[Finding::UNKNOWN]->detail['en']);
        self::assertSame($this->page('/legal/tax-position'), $found[Finding::UNKNOWN]->link);
    }

    #[Test]
    public function documents_that_fall_under_a_registration_abroad_are_compared_there_and_leave_the_own_country_open_without_a_rule(): void
    {
        $this->registeredIn($this->other);
        $this->saidToFallIn('YY', $this->abroad, $this->bill);
        $found = collect($this->found())->keyBy(static fn (Finding $one): string => $one->state);

        self::assertCount(2, $found);

        // The own country's figures take the two in as well, so they measure nothing of what is recorded.
        $home = $found[Finding::UNKNOWN];
        self::assertSame(['from' => '2026-01-01', 'to' => '2026-03-31', 'periods_compared' => 0, 'periods_not_compared' => 1], $home->evidence);
        self::assertStringContainsString('2 documents of these days fall under the tax of another country', $home->detail['en']);
        self::assertStringContainsString('مستندان من هذه الأيام يخضعان لضريبة دولة أخرى', $home->detail['ar']);
        self::assertSame($this->page('/legal/tax-position/reconciliation'), $home->link);

        // 20 recorded on 200 at 12 to 1 is 240, and fifteen in a hundred of 2,400 is 360.
        $abroad = $found[Finding::WARNING];
        self::assertStringContainsString('Otherland', $abroad->title['en']);
        self::assertSame(['240.00 AED', '360.00 AED', '120.00 AED'], [$abroad->evidence['in_the_books'], $abroad->evidence['by_the_rules'], $abroad->evidence['apart']]);
        self::assertSame($this->page('/legal/tax-position'), $abroad->link);
    }

    #[Test]
    public function sales_abroad_that_a_rule_of_the_own_country_settles_leave_its_tax_on_sales_compared(): void
    {
        $this->registeredIn($this->other);
        $this->saidToFallIn('YY', $this->abroad);
        $this->approvedRule(
            $this->home, RuleOutcome::CROSS_BORDER_TREATMENT,
            ['question' => CrossBorderVocabulary::SALE_ABROAD, 'answer' => CrossBorderVocabulary::LEAVES_HOME],
            key: 'fixture.sale_abroad', packCode: 'FIX.sale_abroad', topic: 'customs_and_trade',
        );
        $found = collect($this->found());

        // 50.000 on 1,000.000 at five in a hundred, once the 200.000 is in neither half: nothing apart at home.
        self::assertSame([], $found->filter(static fn (Finding $one): bool => str_contains((string) json_encode($one->detail), 'fall under the tax of another country'))->all());
        self::assertSame(['120.00 AED'], $found->where('state', Finding::WARNING)->map(static fn (Finding $one): string => $one->evidence['apart'])->values()->all());
    }

    /** A business that holds tax back when it pays shows nothing on the documents, and that is no difference. */
    #[Test]
    public function tax_that_could_be_held_back_on_paying_is_unknown_and_not_a_difference(): void
    {
        $this->pack($this->home, 'withholding_tax', [
            'withholding.fixture' => [RuleOutcome::RATE, ['rate' => '10', 'unit' => 'percent', 'tax' => TaxType::WITHHOLDING]],
        ]);

        $found = collect($this->found())->keyBy(static fn (Finding $one): string => $one->state);

        self::assertCount(2, $found);
        self::assertSame('10.000 KWD', $found[Finding::WARNING]->evidence['apart']);
        self::assertStringContainsString('as they do where it is held back on paying', $found[Finding::UNKNOWN]->detail['en']);
        self::assertStringContainsString('كما يحدث حين تُستقطع الضريبة عند السداد', $found[Finding::UNKNOWN]->detail['ar']);
        self::assertSame($this->page('/legal/other-taxes/withholding'), $found[Finding::UNKNOWN]->link);
    }

    #[Test]
    public function a_company_without_books_or_without_any_tax_is_named_once_and_never_called_clean(): void
    {
        $bare = $this->place('XX', 'Thirdland');
        $this->entityIn('Entity without a tax', $bare, (int) $this->another()->id, 'AED');
        LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Entity without books', 'country_code' => 'ZZ', 'jurisdiction_id' => $this->home->id, 'functional_currency' => 'KWD',
        ]);

        $found = collect($this->found(companies: [$this->company, $this->another()]));
        $about = static fn (string $name): array => $found->filter(static fn (Finding $one): bool => str_contains($one->detail['en'], $name))->values()->all();

        self::assertCount(3, $found);
        self::assertNotContains(Finding::HEALTHY, $found->pluck('state')->all());

        [$untaxed] = $about('Entity without a tax');
        self::assertSame([Finding::UNKNOWN, (int) $this->another()->id], [$untaxed->state, $untaxed->companyId]);
        self::assertStringContainsString('That does not show that it owes nothing.', $untaxed->detail['en']);

        [$bookless] = $about('Entity without books');
        self::assertSame([Finding::UNKNOWN, null], [$bookless->state, $bookless->companyId]);
        self::assertStringContainsString('There are no books to read', $bookless->detail['en']);
    }

    #[Test]
    public function a_tax_whose_page_is_turned_off_is_left_aside_and_said_to_be(): void
    {
        $this->inScope($this->owner, [$this->company]);
        self::assertSame([], app(CapabilitySwitches::class)->decide('taxPosition', false, $this->owner, (int) $this->entity->id));
        [$only] = $found = $this->found();

        self::assertCount(1, $found);
        self::assertSame(Finding::UNKNOWN, $only->state);
        self::assertStringContainsString('are turned off, so nothing was compared', $only->detail['en']);
        self::assertStringContainsString('موقوفة، فلم يُقارن شيء', $only->detail['ar']);

        // Beside a company whose tax is looked at, it is one line of its own.
        $this->entityIn('Entity without a tax', $this->place('XX', 'Thirdland'), (int) $this->another()->id, 'AED');
        $said = array_map(static fn (Finding $one): string => $one->detail['en'], $this->found(companies: [$this->company, $this->another()]));

        self::assertCount(2, $said);
        self::assertContains('For one company in view a page of the tax figures is turned off, so the taxes on that page were not compared.', $said);
    }

    /** More than one answer has room for is counted, and nothing is called clean for having been looked at in part. */
    #[Test]
    public function what_there_was_no_room_for_is_counted(): void
    {
        $this->app->instance(TaxAgreement::class, new class implements TaxAgreement
        {
            public function mayBeToldTo(User $reader): bool
            {
                return true;
            }

            public function compared(array $companyIds): array
            {
                return ['companies' => 2, 'turned_off' => 0, 'withheld' => 0, 'taxes' => [], 'without' => [], 'left_out' => 3];
            }
        });

        [$only] = $found = $this->found();

        self::assertCount(1, $found);
        self::assertSame([Finding::UNKNOWN, ['taxes_not_compared' => 3]], [$only->state, $only->evidence]);
        self::assertStringContainsString('Choose one company to see them.', $only->detail['en']);
        self::assertStringContainsString('3 ضرائب', $only->detail['ar']);
    }

    #[Test]
    public function a_company_the_reader_was_not_given_is_in_none_of_it(): void
    {
        $reader = $this->userWith(self::MAY, [(int) $this->another()->id]);
        $told = json_encode($this->found($reader, [$this->another()]), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

        self::assertStringNotContainsString('Invented Entity', $told);
        self::assertStringNotContainsString('70.000', $told);

        $this->actingAs($reader)->getJson('/api/v1/admin/data-quality')->assertOk()->assertDontSee('Invented Entity')->assertDontSee('70.000 KWD');
    }

    #[Test]
    public function whoever_may_not_see_both_halves_of_a_tax_is_told_nothing_of_it(): void
    {
        $told = fn (array $permissions): array => $this->actingAs($this->userWith($permissions, [(int) $this->company->id]))
            ->getJson('/api/v1/admin/data-quality')->assertOk()->json('data');
        $of = static fn (array $page): array => array_values(array_filter(
            [...$page['confirmed'], ...$page['warnings'], ...$page['unknowns'], ...$page['healthy']],
            static fn (array $row): bool => $row['check'] === 'tax_agreement',
        ));

        $whole = $told(self::MAY);
        self::assertSame(['70.000 KWD'], array_column(array_column($of($whole), 'evidence'), 'in_the_books'));
        self::assertSame(0, $whole['methodology']['checks_not_permitted']);

        foreach ([Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE, Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_TAX, Permissions::TAX_VIEW_EXPOSURE] as $lacking) {
            $page = $told(array_values(array_diff(self::MAY, [$lacking])));

            self::assertSame([], $of($page), $lacking);
            self::assertStringNotContainsString('70.000 KWD', json_encode($page, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $lacking);
            // It is counted as one the reader may not see, and never as one that found nothing.
            self::assertGreaterThan(0, $page['methodology']['checks_not_permitted'], $lacking);
            self::assertSame($page['methodology']['conditions_total'], $page['methodology']['checks_run'] + $page['methodology']['checks_not_permitted'], $lacking);
        }
    }

    /**
     * No company stands behind the books an entity keeps itself, so what was given for a company opens nothing
     * in them, however the page was asked for.
     */
    #[Test]
    public function a_right_given_for_one_company_leaves_own_books_out_and_the_page_says_so(): void
    {
        $own = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Example Consulting', 'country_code' => 'ZZ', 'jurisdiction_id' => $this->home->id, 'functional_currency' => 'KWD', 'status' => 'active',
        ]);
        $lent = $this->userWith(array_values(array_diff(self::MAY, [Permissions::TAX_VIEW_EXPOSURE])), [(int) $this->company->id]);
        $whole = $this->userWith(self::MAY, [(int) $this->company->id]);
        [, $problems] = app(CompanyAuthorityDesk::class)->give($this->owner, $lent, Permissions::TAX_VIEW_EXPOSURE, [(int) $this->company->id], 'They keep its tax', null, null);
        self::assertSame([], $problems);

        foreach ([$lent, $whole] as $reader) {
            UserLegalEntityAccess::query()->create(['user_id' => $reader->id, 'legal_entity_id' => $own->id, 'granted_by' => $this->owner->id]);
        }

        $told = fn (User $reader): array => collect($this->actingAs($reader->fresh())->getJson('/api/v1/admin/data-quality?companies='.$this->company->id)->assertOk()->json('data'))
            ->only(['confirmed', 'warnings', 'unknowns', 'healthy'])->flatten(1)->where('check', 'tax_agreement')->values()->all();

        [$company, $left] = $found = $told($lent);

        self::assertCount(2, $found);
        self::assertSame([Finding::WARNING, '70.000 KWD'], [$company['state'], $company['evidence']['in_the_books']]);
        self::assertSame(Finding::UNKNOWN, $left['state']);
        self::assertSame('The taxes of one company in view were left out, because your permissions on tax were given for other companies.', $left['detail']['en']);
        self::assertStringContainsString('ضرائب شركة واحدة', $left['detail']['ar']);
        self::assertStringNotContainsString('Example Consulting', json_encode($found, JSON_THROW_ON_ERROR));

        // With their role they hold it for every company, and are told why there is nothing to compare.
        self::assertStringContainsString('Example Consulting: There are no books to read', json_encode($told($whole), JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function the_assistant_s_tool_for_imported_data_says_nothing_of_it(): void
    {
        $told = app(ToolRegistry::class)->invoke('data_quality', [], new ToolContext(
            $this->owner, app(CompanyContext::class)->resolve($this->owner), 'en', 'KWD',
        ));

        self::assertStringNotContainsString('tax_agreement', json_encode($told->data, JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function the_permission_this_module_cannot_import_is_the_one_of_recorded_tax(): void
    {
        self::assertSame(Permissions::FINANCE_VIEW_TAX, TaxAgreement::PERMISSION);
    }

    /** The other of the two companies of the fixture. */
    private function another(): Company
    {
        return Company::query()->whereKeyNot($this->company->id)->orderBy('id')->firstOrFail();
    }

    private function page(string $path): string
    {
        return $path.'?company='.$this->company->id.'&period=2026-Q1&entity='.$this->entity->id;
    }

    /** @param  list<Company>  $companies */
    private function inScope(User $reader, array $companies): void
    {
        $this->actingAs($reader);
        app(CompanyContext::class)->resolve($reader, array_map(static fn (Company $one): int => (int) $one->id, $companies));
        app(LegalEntityContext::class)->resolveAll($reader);
    }

    /**
     * @param  list<Company>|null  $companies
     * @return list<Finding>
     */
    private function found(?User $reader = null, ?array $companies = null): array
    {
        $reader ??= $this->owner;
        $companies ??= [$this->company];
        $this->inScope($reader, $companies);

        return (new TaxInAgreement)->run(QualityScope::of($reader, array_map(static fn (Company $one): int => (int) $one->id, $companies)));
    }
}
