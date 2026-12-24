<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Domain\Access\CompanyAuthorityDesk;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions as P;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolRefused;
use App\Domain\Ai\Tools\ToolRegistry;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Tax\CorporateTaxComputation;
use App\Domain\Legal\Tax\TaxType;
use App\Domain\Legal\Tax\VatReturn;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Models\Approval;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\LegalTaxLiabilityEvent;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsAnApprovedRule;
use Tests\Support\KeepsBooks;
use Tests\Support\KeepsBooksByHand;
use Tests\Support\LinksALegalEntity;
use Tests\Support\SignsInAfresh;
use Tests\TestCase;

/**
 * The rights of tax given for one company, on every address that can be read and in every tool of the assistant.
 *
 * Its reader works for two companies and for an entity that keeps its own books, and holds every permission
 * there is. The ones that are given company by company they hold for the first company alone, and no company
 * stands behind own books, so there they hold none. `RightOfOneCompanyTest` tries every way of naming the
 * others. Here nothing is named: the pages are opened with the first company chosen, and then with both.
 *
 * A page that is added tomorrow, asks only about the companies that were chosen and answers out of every
 * legal entity is found here, by its address.
 */
final class RightOfOneCompanyOnEveryPageTest extends TestCase
{
    use BuildsAnApprovedRule;
    use KeepsBooks;
    use KeepsBooksByHand;
    use LinksALegalEntity;
    use RefreshDatabase;
    use SignsInAfresh;

    /** What was given: the tax in the books of the first company, and its number. It has to be told somewhere, or nothing is held here. */
    private const GIVEN = ['111.11', 'FIRST-VAT-100'];

    /** Of the second: its tax in the books and by the rules, what was paid of it, the two companies in one sum, and its number. */
    private const OF_THE_SECOND = ['167.77', '166.65', '63.33', '278.88', 'SECOND-VAT-200'];

    /** Of the own books: what the authority set the tax on the profit at, what the rule makes of it, what was paid, and the number. */
    private const OF_THE_OWN_BOOKS = ['688.88', '743.10', '84.44', 'OWN-VAT-300'];

    private const YEAR = ['period_from' => '2026-01-01', 'period_to' => '2026-12-31'];

    private const QUARTER = ['period_from' => '2026-10-01', 'period_to' => '2026-12-31'];

    private const DAYS = ['from' => '2026-10-01', 'to' => '2026-12-31', 'range' => 'custom', 'start' => '2026-10-01', 'end' => '2026-12-31'];

    /** What a page has to be asked besides to answer at all, by the end of its address. */
    private const ASKED_BESIDES = [
        '/tax-working' => [['kind' => VatReturn::KIND], ['kind' => CorporateTaxComputation::KIND, 'from' => '2026-01-01']],
        '/tax-loss-schedule' => [['tax_type' => TaxType::CORPORATE_INCOME, 'from' => '2026-01-01']],
        '/analytics/query' => [['metrics' => ['tax_collected', 'tax_paid', 'tax_net']]],
        '/api/v1/search' => [['q' => 'VAT'], ['q' => 'Fixture']],
        '/legal/search' => [['q' => 'VAT'], ['q' => 'Fixture']],
        '/legal-knowledge' => [['q' => 'VAT']],
    ];

    /** A document is shown as it was issued, with its own tax between its amount without and with it. No sum of them is. */
    private const PRINTED_ON_A_DOCUMENT = ['/api/v1/invoices' => ['167.77']];

    private const REASON = 'Written in the letter of the invented authority.';

    private Company $first;

    private Company $second;

    private LegalEntity $own;

    private Jurisdiction $place;

    private User $owner;

    private User $reader;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(ThrottleRequests::class);
        $this->furnish();
    }

    /** The year 2026 is over. Every rate and every amount is invented. */
    private function furnish(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-01-10 09:00:00', 'Asia/Kuwait'));
        $this->seedPermissions();
        [, $this->first, $this->second] = $this->seedCompanies();
        // In one currency, or no page could add the two up.
        $this->second->update(['currency_code' => 'KWD']);
        $this->owner = $this->userWith([], isOwner: true);
        $this->place = Jurisdiction::query()->create(['code' => 'XA', 'level' => 'country', 'country_code' => 'XA', 'name' => 'Example country', 'name_ar' => 'بلد تجريبي']);
        $this->approvedRule($this->place, RuleOutcome::RATE, ['rate' => '5', 'unit' => 'percent', 'tax' => TaxType::VAT], key: 'vat.standard', packCode: 'FIX.vat');
        $this->approvedRule($this->place, RuleOutcome::RATE, ['rate' => '10', 'unit' => 'percent', 'tax' => TaxType::CORPORATE_INCOME],
            key: 'profit.whole', packCode: 'FIX.profit', topic: 'corporate_tax');

        foreach ([[$this->first, '2222.000', '111.110', 'FIRST-VAT-100'], [$this->second, '3333.000', '167.770', 'SECOND-VAT-200']] as [$company, $sold, $tax, $number]) {
            $this->registered($this->legalEntity($company, ['jurisdiction_id' => $this->place->id, 'country_code' => 'XA', 'functional_currency' => 'KWD', 'formation_date' => '2026-01-01']), $number);
            $this->openBook($company);
            $this->booksRead($company, '2027-01-09 22:00:00');
            $this->document($company, '2026-11-10', $sold, $tax);
        }

        $this->paid($this->entityOf($this->second), self::QUARTER + ['tax' => TaxType::VAT, 'amount' => '63.330', 'company_id' => $this->second->id]);
        $this->keepsItsOwnBooks();

        $this->reader = $this->userWith(array_values(array_diff(P::all(), P::givenByCompany())), [(int) $this->first->id, (int) $this->second->id]);
        UserLegalEntityAccess::query()->create(['user_id' => $this->reader->id, 'legal_entity_id' => $this->own->id, 'granted_by' => $this->owner->id]);

        foreach (P::givenByCompany() as $right) {
            [, $problems] = app(CompanyAuthorityDesk::class)->give($this->owner, $this->reader, $right, [(int) $this->first->id], 'They keep its tax', null, null);
            self::assertSame([], $problems, $right);
        }
    }

    /** A profit of 7,431 in a year of one entry, on which the authority set the tax at something else than the rule. */
    private function keepsItsOwnBooks(): void
    {
        $this->own = $this->legalEntity(null, ['jurisdiction_id' => $this->place->id, 'country_code' => 'XA', 'functional_currency' => 'KWD', 'formation_date' => '2026-01-01']);
        $this->registered($this->own, 'OWN-VAT-300');

        $this->counted($this->callAs($this->owner, 'POST', self::at($this->own, 'books/entries'), [
            'entry_date' => '2026-11-13', 'amount' => '7431', 'debit_name' => 'Bank', 'debit_type' => 'asset', 'credit_name' => 'Fees', 'credit_type' => 'income',
            'description' => 'Consulting', 'source_note' => 'Invented for this test',
        ]), $this->owner);

        foreach ([['2026-01', '2026-10'], ['2026-12', '2026-12']] as [$from, $until]) {
            $this->counted($this->callAs($this->owner, 'POST', self::at($this->own, 'books/quiet-months'), ['from' => $from, 'until' => $until, 'source_note' => 'The office was closed']), $this->owner);
        }

        $this->paid($this->own, self::YEAR + ['tax' => TaxType::CORPORATE_INCOME, 'amount' => '84.440']);
        $letter = LegalDocument::query()->withoutGlobalScopes()->create([
            'legal_entity_id' => $this->own->id, 'classification' => 'government_correspondence', 'title' => 'Fixture letter', 'title_ar' => 'خطاب اختباري', 'version' => 1, 'state' => 'active',
        ]);
        $this->callAs($this->owner, 'POST', self::at($this->own, 'tax-liability-events'), self::YEAR + [
            'jurisdiction_id' => $this->place->id, 'tax' => TaxType::CORPORATE_INCOME, 'kind' => LegalTaxLiabilityEvent::ASSESSED, 'amount' => '688.880', 'currency' => 'KWD',
            'happened_on' => '2027-01-05', 'document_id' => $letter->id, 'reason' => self::REASON,
        ])->assertCreated();
        $waiting = Approval::query()->withoutGlobalScopes()->where('status', Approval::PENDING)->sole();
        $this->callAs($this->userWith([], isOwner: true), 'POST', '/api/v1/legal/approvals/'.$waiting->id.'/approval', [
            'seen_digest' => $waiting->payload_digest, 'qualification' => 'Example qualification',
        ])->assertOk();
        self::assertSame(LegalTaxLiabilityEvent::STANDS, LegalTaxLiabilityEvent::query()->withoutGlobalScopes()->sole()->state);
    }

    #[Test]
    public function no_page_tells_what_was_not_given_for_another_company_or_for_own_books(): void
    {
        $told = [];
        $given = [];
        $read = 0;

        foreach ($this->everythingToRead() as $address) {
            $answer = $this->callAs($this->reader, 'GET', $address);
            $read += $answer->getStatusCode() === 200 ? 1 : 0;
            $said = (string) $answer->getContent();
            $told[$address] = array_values(array_diff(
                self::marksIn($said, [...self::OF_THE_SECOND, ...self::OF_THE_OWN_BOOKS]), self::PRINTED_ON_A_DOCUMENT[explode('?', $address)[0]] ?? [],
            ));
            $given = [...$given, ...self::marksIn($said, self::GIVEN)];
        }

        self::assertGreaterThan(250, $read, 'most of what is asked for is not answered, so nothing is held here');
        self::assertEqualsCanonicalizing(self::GIVEN, array_values(array_unique($given)), 'what was given is told nowhere, so nothing is held here');
        self::assertSame([], array_filter($told));
    }

    #[Test]
    public function no_tool_of_the_assistant_tells_it_either(): void
    {
        $told = [];
        $given = [];

        foreach ([[$this->first], [$this->first, $this->second]] as $chosen) {
            foreach (app(ToolRegistry::class)->keys() as $tool) {
                $said = $this->broughtBack($tool, $chosen);
                $told[$tool.' of '.count($chosen)] = self::marksIn($said, [...self::OF_THE_SECOND, ...self::OF_THE_OWN_BOOKS]);
                $given = [...$given, ...self::marksIn($said, self::GIVEN)];
            }
        }

        self::assertNotSame([], $given, 'what was given is told nowhere, so nothing is held here');
        self::assertSame([], array_filter($told));
    }

    /** The amounts are there to be told: an owner, who holds every right, is told each of them on the same addresses. */
    #[Test]
    public function an_owner_is_told_each_of_them_on_these_addresses(): void
    {
        $told = [];

        foreach ($this->everythingToRead() as $address) {
            if (preg_match('#/(registrations|tax-settlements|tax-reconciliation|tax-working|reports/tax_summary)\?#', $address) === 1) {
                $told[] = (string) $this->callAs($this->owner, 'GET', $address)->getContent();
            }
        }

        $all = [...self::GIVEN, ...self::OF_THE_SECOND, ...self::OF_THE_OWN_BOOKS];

        self::assertSame($all, self::marksIn(implode("\n", $told), $all));
    }

    // ------------------------------------------------------------------ helpers

    /**
     * Every address that is read, for each of the three entities and the two companies it can be about, with
     * the first company chosen and with both. Those that name another kind of record are left out: there is
     * none here.
     *
     * @return list<string>
     */
    private function everythingToRead(): array
    {
        $addresses = [];

        foreach ($this->pages() as $page => $asked) {
            $besides = array_values(array_filter(self::ASKED_BESIDES, static fn (string $end): bool => str_ends_with($page, $end), ARRAY_FILTER_USE_KEY))[0] ?? [[]];

            foreach ([(string) $this->first->id, 'all'] as $companies) {
                foreach ($besides as $more) {
                    $addresses[] = $page.'?'.http_build_query($more + $asked + ['companies' => $companies, 'entities' => 'all', 'until' => '2027-01-31'] + self::DAYS);
                }
            }
        }

        return $addresses;
    }

    /** @return array<string, array<string, int>> each address, and what is asked of it about the entity in it */
    private function pages(): array
    {
        $entities = [[$this->entityOf($this->first), $this->first], [$this->entityOf($this->second), $this->second], [$this->own, null]];
        $companies = [(string) $this->first->id, (string) $this->second->id];
        $pages = [];

        foreach (Route::getRoutes() as $route) {
            $page = '/'.$route->uri();

            if (! in_array('GET', $route->methods(), true) || ! str_starts_with($page, '/api/v1/')) {
                continue;
            }

            foreach (str_contains($page, '{entity}') ? $entities : [[null, null]] as [$entity, $company]) {
                $asked = $entity === null ? [] : array_filter(['jurisdiction_id' => (int) $this->place->id, 'company_id' => (int) $company?->id]);

                foreach (str_contains($page, '{company}') ? $companies : [''] as $named) {
                    $filled = strtr($page, ['{entity}' => (string) $entity?->id, '{company}' => $named]);

                    if (! str_contains($filled, '{')) {
                        $pages[$filled] = $asked;
                    }
                }
            }
        }

        // The books say what each account stands at, those of tax among them. Without one they would not add up.
        foreach (array_diff(ReportCatalogue::ids(), ['trial_balance', 'general_ledger', 'balance_sheet']) as $report) {
            $pages['/api/v1/reports/'.$report] = [];
        }

        return $pages;
    }

    /** @param  non-empty-list<Company>  $chosen */
    private function broughtBack(string $tool, array $chosen): string
    {
        $this->app->forgetScopedInstances();
        $this->actingAs($this->reader);
        $companies = app(CompanyContext::class)->resolve($this->reader, array_map(static fn (Company $one): int => (int) $one->id, $chosen));
        app(LegalEntityContext::class)->resolve($this->reader);

        try {
            $said = app(ToolRegistry::class)->invoke($tool, ['from' => '2026-10-01', 'to' => '2026-12-31'], new ToolContext($this->reader, $companies, 'en'))->payload();
        } catch (ToolRefused) {
            return '';
        }

        return (string) json_encode($said, JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param  list<string>  $marks
     * @return list<string>
     */
    private static function marksIn(string $said, array $marks): array
    {
        return array_values(array_filter($marks, static fn (string $mark): bool => str_contains($said, $mark)));
    }

    private function entityOf(Company $company): LegalEntity
    {
        return LegalEntity::query()->withoutLegalEntityScope()->findOrFail(DB::table('legal_entity_companies')->where('company_id', $company->id)->value('legal_entity_id'));
    }

    /** An entity's page or register, for everybody who may see it and whichever company is chosen. */
    private static function at(LegalEntity $entity, string $page): string
    {
        return '/api/v1/legal/entities/'.$entity->id.'/'.$page.'?companies=all&entities=all';
    }

    private function registered(LegalEntity $entity, string $number): void
    {
        DB::table('legal_entity_registrations')->insert([
            'legal_entity_id' => $entity->id, 'jurisdiction_id' => $this->place->id, 'kind' => 'vat', 'tax_domain' => TaxType::VAT, 'number' => $number, 'status' => 'active',
            'provenance' => 'asserted', 'effective_from' => '2026-01-01', 'effective_to' => '2027-06-30', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @param  array<string, mixed>  $what */
    private function paid(LegalEntity $entity, array $what): void
    {
        $this->callAs($this->owner, 'POST', self::at($entity, 'tax-payments'), $what + [
            'jurisdiction_id' => $this->place->id, 'currency' => 'KWD', 'paid_on' => '2027-01-08', 'reference' => 'FIX-'.$entity->id,
        ])->assertCreated();
    }
}
