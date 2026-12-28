<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions as P;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolRefused;
use App\Domain\Ai\Tools\ToolRegistry;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Tax\TaxDomain;
use App\Domain\Reporting\Definition\LegalReports;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Domain\Reporting\Definition\ReportDefinition;
use App\Domain\Reporting\Definition\ReportPackages;
use App\Models\ReportExport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\PreparesFilings;
use Tests\TestCase;

/**
 * Every door of tax against every permission of tax.
 *
 * In November the invented company was charged 15.000 of tax on 300.000 it bought abroad, which only its
 * books know. 39.000 is left to pay and 21.000 to hold back, which only the rules say. It has a tax
 * number, a registration for the tax and a licence. So what a door shows can be told apart by what it
 * shows, and each permission is taken away on its own to see what goes with it.
 *
 * A door added tomorrow without a permission of its own fails here, by name.
 */
final class TaxDoorsTest extends TestCase
{
    use PreparesFilings;
    use RefreshDatabase;

    private const IN_THE_BOOKS = '15.000';

    private const BY_THE_RULES = '39.000';

    private const BOUGHT_ABROAD = '300.000';

    private const HELD_BACK = '21.000';

    private const TAX_NUMBER = 'FIX-100200300';

    private const REGISTRATION = 'VAT-555000';

    private const LICENCE = 'LIC-777';

    /** What the registration is called where it is not known by its number. */
    private const WHICH_TAX = 'VAT registration';

    private const BOOKS = [P::FINANCE_VIEW_TAX, P::TAX_VIEW_EXPOSURE];

    private const RULES = [P::LEGAL_VIEW_FINANCIAL_EXPOSURE, P::TAX_VIEW_EXPOSURE];

    private const BOTH = [P::FINANCE_VIEW_TAX, P::LEGAL_VIEW_FINANCIAL_EXPOSURE, P::TAX_VIEW_EXPOSURE];

    private const NUMBERS = [P::TAX_VIEW_REGISTRATIONS];

    /** Whatever leaves as a file takes these two besides. */
    private const TO_TAKE_ALONG = [P::REPORTS_EXPORT, P::TAX_EXPORT];

    /** What is taken away from a reader who holds everything else, one at a time. */
    private const KEYS = [P::FINANCE_VIEW_TAX, P::LEGAL_VIEW_FINANCIAL_EXPOSURE, P::TAX_VIEW_EXPOSURE, P::TAX_VIEW_REGISTRATIONS, P::TAX_EXPORT];

    /** The addresses that ask at the door, by what they ask for beside what opens the part they are in. */
    private const AT_THE_DOOR = [
        P::TAX_VIEW_REGISTRATIONS => ['legal.across.tax-registrations', 'legal.entities.tax-registrations', 'tax.changes.reject', 'tax.changes.show', 'tax.changes.withdraw', 'tax.settings'],
        P::TAX_VIEW_EXPOSURE => [
            'legal.across.tax-settlements', 'legal.entities.tax-adjustments.index', 'legal.entities.tax-alternatives', 'legal.entities.tax-credits.index', 'legal.entities.tax-lateness',
            'legal.entities.tax-loss-schedule', 'legal.entities.tax-period-results.index', 'legal.entities.tax-provisions.index', 'legal.entities.tax-settlements.index',
            'legal.entities.tax-withheld-abroad.index', 'legal.entities.taxes-abroad', 'legal.modules.stays',
        ],
        P::TAX_VIEW_REGISTRATIONS.' + '.P::TAX_VIEW_EXPOSURE => ['tax.consistency'],
        P::TAX_VIEW_REGISTRATIONS.' + '.P::TAX_APPROVE_SETTINGS => ['tax.changes.approve'],
        P::TAX_MANAGE_SETTINGS => ['tax.category.assign'],
        // Which of the two depends on what is changed, and `TaxSetUpWaitsTest` holds that.
        P::TAX_MANAGE_SETTINGS.'|'.P::TAX_MANAGE_REGISTRATIONS => ['tax.settings.update'],
        P::LEGAL_MANAGE_ENTITIES.'|'.P::TAX_MANAGE_REGISTRATIONS => ['legal.entities.registrations.store', 'legal.entities.registrations.update', 'legal.entities.registrations.verify'],
        P::TAX_PREPARE_CALCULATIONS => [
            'legal.entities.arrangements.withholding', 'legal.entities.audit-runs.advance', 'legal.entities.audit-runs.store', 'legal.entities.tax-adjustments.store',
            'legal.entities.tax-book-entries.store', 'legal.entities.tax-credits.store', 'legal.entities.tax-liability-events.store', 'legal.entities.tax-payments.store',
            'legal.entities.tax-period-results.store', 'legal.entities.tax-place-figures.store', 'legal.entities.tax-provisions.store', 'legal.entities.tax-refund-claims.store', 'legal.entities.tax-standing.ask',
            'legal.entities.tax-withheld-abroad.store', 'legal.entities.tax-workings.store', 'legal.entities.transfer-pricing.approval.request', 'legal.entities.transfer-pricing.store', 'legal.entities.transfer-pricing.update',
            'legal.tax-adjustments.destroy', 'legal.tax-book-entries.destroy', 'legal.tax-book-entries.document', 'legal.tax-credits.approval', 'legal.tax-credits.release-approval', 'legal.tax-credits.supersede',
            'legal.tax-credits.withdraw', 'legal.tax-liability-events.destroy', 'legal.tax-payments.destroy', 'legal.tax-payments.document', 'legal.tax-period-results.approval',
            'legal.tax-period-results.release-approval', 'legal.tax-period-results.supersede', 'legal.tax-period-results.withdraw', 'legal.tax-place-figures.destroy', 'legal.tax-provisions.approval',
            'legal.tax-provisions.release-approval', 'legal.tax-provisions.supersede', 'legal.tax-provisions.withdraw', 'legal.tax-refund-claims.steps.store',
        ],
        P::TAX_REVIEW_CALCULATIONS => [
            'legal.entities.tax-standing.conclusion.request', 'legal.entities.tax-standing.conclusion.store', 'legal.entities.transfer-pricing.approve', 'legal.tax-credits.approve',
            'legal.tax-credits.reject', 'legal.tax-credits.release', 'legal.tax-period-results.approve', 'legal.tax-period-results.reject', 'legal.tax-period-results.release',
            'legal.tax-provisions.approve', 'legal.tax-provisions.reject', 'legal.tax-provisions.release',
        ],
        P::TAX_PREPARE_RETURNS => [
            'legal.filings.amendments.store', 'legal.filings.answers', 'legal.filings.approval.request', 'legal.filings.documents.store', 'legal.filings.review.decide',
            'legal.filings.review.request', 'legal.filings.store', 'legal.filings.submissions.outcome', 'legal.filings.submissions.receipt', 'legal.filings.submissions.store', 'legal.filings.update',
        ],
        P::TAX_APPROVE_RETURNS => ['legal.filings.approval.decide', 'legal.filings.external-approval.request', 'legal.filings.submissions.check', 'legal.filings.submit'],
        P::TAX_EXPORT => ['legal.tax-workings.workpaper'],
    ];

    /** The addresses about tax that ask for none of them, and what makes that right. */
    private const HOLDS_NOTHING_OF_A_COMPANY = [
        'legal.entities.tax-registers' => 'says which registers of tax are in use',
        'legal.entities.tax-workings.index' => 'names each kept working by its kind and its days',
        'legal.entities.filing-options' => 'names the forms and the authorities a return can be made for',
        'legal.filings.index' => 'names each return by its form, its days and where it stands',
        'legal.filings.submission.gate' => 'says whether anything can be sent at all',
        'legal.filing-forms.' => 'the form of an authority, which is the same for everybody',
        'legal.filing-layouts.' => 'how an authority wants a form\'s file laid out, which is the same for everybody',
        'legal.taxonomies.' => 'the taxonomy of an authority, which is the same for everybody',
        'legal.filing-connections.' => 'where an authority would be reached',
        'legal.entities.risks.fine.tax-register' => 'puts a fine on the register of its tax and shows nothing of it. The controller asks for `tax.prepare_calculations`, and `FineOfARiskTest` holds that',
    ];

    /** @var array<string, User> */
    private array $readers = [];

    private int $period;

    private int $filing;

    private int $working;

    protected function setUp(): void
    {
        parent::setUp();

        $this->furnish();
    }

    /** November closed, a return begun and a working kept. The bill from abroad is read the day after. */
    private function furnish(): void
    {
        $this->seedAFilingDesk();

        foreach ([['vat', TaxDomain::VAT, self::REGISTRATION], ['commercial_licence', null, self::LICENCE]] as [$kind, $domain, $number]) {
            DB::table('legal_entity_registrations')->insert([
                'legal_entity_id' => $this->entity->id, 'jurisdiction_id' => $this->jurisdiction->id, 'kind' => $kind, 'tax_domain' => $domain, 'number' => $number,
                'status' => 'active', 'provenance' => 'asserted', 'effective_to' => '2027-01-05', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $this->period = $this->signedPeriod($this->owner, $this->company, 'month', '2026-11-30');
        $this->filing = $this->filledFiling();
        $this->working = (int) $this->callAs($this->owner, 'POST', '/api/v1/legal/entities/'.$this->entity->id.'/tax-workings', [
            'kind' => 'vat_return', 'company_id' => $this->company->id, 'from' => '2026-11-01', 'to' => '2026-11-30',
        ])->assertCreated()->json('data.id');

        DB::table('partners')->insert([
            'odoo_connection_id' => $this->company->odoo_connection_id, 'odoo_id' => 77001, 'company_id' => $this->company->id, 'name' => 'Fixture supplier',
            'display_name' => 'Fixture supplier', 'is_company' => true, 'is_customer' => false, 'is_supplier' => true, 'customer_rank' => 0, 'supplier_rank' => 1,
            'country_code' => 'XX', 'active' => true, 'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('invoices')->where('company_id', $this->company->id)->where('move_type', 'in_invoice')->update(['partner_odoo_id' => 77001]);
        $this->approvedRule($this->jurisdiction, RuleOutcome::RATE, ['rate' => '7', 'unit' => 'percent', 'tax' => 'withholding'],
            key: 'withholding.services', packCode: 'FIX.withholding', topic: 'withholding_tax');
    }

    // ------------------------------------------------------------------ the doors

    /** What an address asks for is read off the router, so a new one is in this table or fails. */
    #[Test]
    public function every_address_of_tax_asks_for_a_permission_of_its_own_or_judges_each_figure(): void
    {
        $asks = [];
        $silent = [];

        foreach (Route::getRoutes() as $route) {
            $name = self::nameOf($route);

            if (($ofTax = self::ofTaxOn($route)) !== []) {
                $asks[implode(' + ', $ofTax)][] = $name;
            } elseif (preg_match('~/(tax|filing|taxonom)[a-z-]*(/|$)~', $route->uri()) === 1) {
                $silent[] = $name;
            }
        }

        ksort($asks);
        $expected = self::AT_THE_DOOR;
        ksort($expected);
        self::assertEqualsCanonicalizing(array_keys($expected), array_keys($asks));

        foreach ($expected as $permission => $names) {
            self::assertEqualsCanonicalizing($names, $asks[$permission], $permission);
        }

        $judged = [...array_keys($this->pages()), 'legal.filings.documents.download'];
        $open = array_filter($silent, static fn (string $name): bool => ! in_array($name, $judged, true)
            && array_filter(array_keys(self::HOLDS_NOTHING_OF_A_COMPANY), static fn (string $one): bool => $name === $one || (str_ends_with($one, '.') && str_starts_with($name, $one))) === []);
        self::assertSame([], array_values($open), 'these are about tax, ask for no permission of tax, and nobody says why. Try them in pages(), or say it');
    }

    /** With every other permission in hand. An address that names a record finds none here, so those are left to the table. */
    #[Test]
    public function an_address_that_asks_at_the_door_is_closed_without_what_it_asks_for(): void
    {
        $tried = 0;

        foreach (Route::getRoutes() as $route) {
            foreach (self::ofTaxOn($route) as $any) {
                if (preg_match('/\{(?!entity|company|module)\w+\}/', $route->uri()) === 1) {
                    continue;
                }

                $address = '/'.strtr($route->uri(), ['{entity}' => (string) $this->entity->id, '{company}' => (string) $this->company->id, '{module}' => 'tax_ledger']);

                foreach (array_diff($route->methods(), ['HEAD']) as $verb) {
                    self::assertSame(403, $this->callAs($this->without(...explode('|', $any)), $verb, $address)->getStatusCode(), "{$verb} {$address} without {$any}");
                    $tried++;
                }
            }
        }

        self::assertGreaterThan(25, $tried);
    }

    #[Test]
    public function a_page_shows_each_figure_to_whoever_holds_its_permissions_and_withholds_that_one_from_the_rest(): void
    {
        foreach ($this->pages() as $name => [$address, $costs]) {
            $shown = fn (User $reader): array => $this->shownTo($reader, $address, array_keys($costs));
            self::assertSame(array_keys($costs), $shown($this->without()), "{$name} shows what it is here for");

            foreach (self::KEYS as $permission) {
                $left = array_keys(array_filter($costs, static fn (array $needs): bool => ! in_array($permission, $needs, true)));
                self::assertSame($left, $shown($this->without($permission)), "{$name} without {$permission}");
            }

            self::assertSame([], $shown($this->readers['legal.view'] ??= $this->userWith([P::LEGAL_VIEW], [(int) $this->company->id])), "{$name} with legal.view alone");
        }
    }

    /**
     * Every address that can be read and every tool of the assistant, asked by somebody who holds all
     * there is but the two permissions to see tax. A page added tomorrow that shows it anyway is found
     * here, by its address.
     */
    #[Test]
    public function nothing_that_can_be_read_shows_tax_to_whoever_lacks_both_permissions_to_see_it(): void
    {
        $reader = $this->without(P::TAX_VIEW_EXPOSURE, P::TAX_VIEW_REGISTRATIONS);
        $found = [];
        $read = 0;

        foreach ($this->everythingToRead() as $address) {
            $answer = $this->callAs($reader, 'GET', $address);
            $read += $answer->getStatusCode() === 200 ? 1 : 0;
            $found[$address] = self::taxIn(json_decode((string) $answer->getContent(), true));
        }

        foreach (app(ToolRegistry::class)->keys() as $tool) {
            $found[$tool] = self::taxIn($this->broughtBack($tool, ['from' => '2026-11-01', 'to' => '2026-11-30'], $reader));
        }

        self::assertGreaterThan(250, $read, 'most of what is asked for is not answered, so nothing is held here');
        self::assertSame([], array_filter($found));
    }

    #[Test]
    public function a_file_with_tax_in_it_takes_what_its_page_takes_and_the_permission_to_take_tax_along(): void
    {
        $november = ['range' => 'custom', 'start' => '2026-11-01', 'end' => '2026-11-30', 'format' => 'csv'];
        $entity = '/api/v1/legal/entities/'.$this->entity->id;

        foreach ([
            'a tax report' => ['/api/v1/exports', ['report' => 'tax_summary'] + $november, self::BOOKS],
            'the review of the settings' => ['/api/v1/exports', ['report' => 'tax_settings_review'] + $november, [...self::BOOKS, ...self::NUMBERS]],
            'an analysis of a tax figure' => ['/api/v1/analytics/query/export', ['metrics' => ['tax_paid']] + $november, self::BOOKS],
            'a tax working' => ['/api/v1/legal/tax-workings/'.$this->working.'/workpaper', [], self::BOTH],
            // The form of this return asks for the tax number.
            'the document of a return' => [self::FILINGS.'/'.$this->filing.'/documents', ['format' => 'csv'], [...self::BOTH, ...self::NUMBERS]],
            'the package of a close' => ['/api/v1/legal/closing/periods/'.$this->period.'/packages', ['kind' => ReportPackages::AUDIT], self::BOTH],
            'a pack for an adviser' => [$entity.'/advisor-packs', ['purpose' => 'audit', 'from' => '2026-11-01', 'to' => '2026-11-30'], self::BOTH],
        ] as $what => [$address, $asked, $needs]) {
            $needs = [...$needs, ...self::TO_TAKE_ALONG];

            foreach ($needs as $permission) {
                $made = (int) ReportExport::query()->count();
                $answer = $this->callAs($this->without($permission), 'POST', $address, $asked)->assertForbidden();
                self::assertSame($made, (int) ReportExport::query()->count(), "{$what} was written without {$permission}");

                if (P::isAboutTax($permission)) {
                    self::assertStringContainsString(P::catalogue()[$permission][1], (string) json_encode($answer->json(), JSON_UNESCAPED_UNICODE), "{$what} does not say that it needs {$permission}");
                }
            }

            $rest = array_values(array_diff(self::KEYS, $needs));
            self::assertContains($this->callAs($this->without(...$rest), 'POST', $address, $asked)->getStatusCode(), [201, 202], "{$what} asks for more than it holds");
        }

        // The finished document asks again, whoever comes for it.
        $kept = '/api/v1/legal/filings/documents/'.$this->lastDocumentOf($this->filing)->id.'/download';
        $this->callAs($this->without(), 'GET', $kept)->assertOk();

        foreach ([...self::BOTH, ...self::NUMBERS, ...self::TO_TAKE_ALONG] as $permission) {
            $this->callAs($this->without($permission), 'GET', $kept)->assertForbidden();
        }
    }

    /** Somebody who may see it and not take it along is given the rest of the file, and told what is not in it. */
    #[Test]
    public function a_register_that_can_do_without_its_tax_numbers_leaves_them_out_and_says_so(): void
    {
        $register = function (User $by): string {
            $made = $this->callAs($by, 'POST', '/api/v1/exports', ['report' => 'legal_licences', 'format' => 'csv'])->assertSuccessful()->json('data.id');

            return (string) ReportExport::query()->findOrFail($made)->file()?->contents();
        };

        $whole = $register($this->without());
        self::assertStringContainsString(self::REGISTRATION, $whole);
        self::assertStringContainsString(self::LICENCE, $whole);

        foreach ([P::TAX_VIEW_REGISTRATIONS, P::TAX_EXPORT] as $permission) {
            $part = $register($this->without($permission));
            self::assertStringNotContainsString(self::REGISTRATION, $part, $permission);
            self::assertStringContainsString(self::LICENCE, $part, $permission);
            self::assertStringContainsString(P::catalogue()[$permission][1], $part, 'what is missing is said in the file');
        }
    }

    #[Test]
    public function the_assistant_looks_up_no_more_than_the_page_shows(): void
    {
        $november = ['from' => '2026-11-01', 'to' => '2026-11-30'];

        foreach ([
            'legal_tax_due' => [$november, [self::IN_THE_BOOKS => self::BOOKS, self::BY_THE_RULES => self::RULES]],
            'legal_standing' => [[], [self::REGISTRATION => self::NUMBERS, self::LICENCE => []]],
        ] as $tool => [$asked, $costs]) {
            self::assertSame(array_keys($costs), $this->lookedUp($tool, $asked, $this->without(), array_keys($costs)), $tool);

            foreach (self::KEYS as $permission) {
                // What is owed takes the books for what was handed in, so nothing is left without them.
                $left = array_keys(array_filter($costs, static fn (array $needs): bool => ! in_array($permission, $needs, true)
                    && ! ($tool === 'legal_tax_due' && $permission === P::FINANCE_VIEW_TAX)));
                self::assertSame($left, $this->lookedUp($tool, $asked, $this->without($permission), array_keys($costs)), "{$tool} without {$permission}");
            }
        }
    }

    // ------------------------------------------------------------------ what is declared

    /** Each report and figure whose name or place says that it is about tax, read off the catalogues. */
    #[Test]
    public function every_report_and_figure_of_tax_is_closed_without_each_of_its_permissions(): void
    {
        // The tax on one sale or one bill belongs to that document, and opens with it.
        $ofADocument = ['revenue_incl_tax', 'sales_tax', 'invoiced_revenue_incl_tax', 'invoiced_total_incl_tax', 'invoice_tax', 'purchase_cost_incl_tax', 'store_tax'];
        $figures = array_values(array_filter(MetricRegistry::ids(), static fn (string $id): bool => str_contains($id, 'tax') && ! in_array($id, $ofADocument, true)));
        // Beside the returns stand two about what related companies sold each other and at what price. They hold no tax.
        $reports = array_values(array_filter(ReportCatalogue::all(), static fn (ReportDefinition $one): bool => in_array($one->category, ['tax', 'returns'], true)
            && ! in_array($one->id, [LegalReports::RELATED_PARTY, LegalReports::TRANSFER_PRICING], true)));
        self::assertGreaterThan(6, count($figures));
        self::assertGreaterThan(17, count($reports));

        foreach (self::BOOKS as $permission) {
            self::assertSame([], MetricRegistry::readableBy($this->without($permission), $figures), $permission);
        }

        self::assertSame($figures, MetricRegistry::readableBy($this->without(P::TAX_VIEW_REGISTRATIONS, P::TAX_EXPORT), $figures));

        foreach ($reports as $report) {
            $needs = [...self::BOOKS, ...($report->category === 'returns' ? [P::LEGAL_VIEW_FINANCIAL_EXPOSURE] : []), ...($report->id === 'tax_settings_review' ? self::NUMBERS : [])];

            foreach (self::KEYS as $permission) {
                self::assertSame(! in_array($permission, $needs, true), $report->permits($this->without($permission)), "{$report->id} without {$permission}");
            }

            self::assertFalse($report->permitsFile($this->without(P::TAX_EXPORT)), $report->id);
        }
    }

    /** An amount of tax takes two permissions. Whoever asks for the old one by itself asks for too little. */
    #[Test]
    public function nothing_opens_tax_with_the_permission_that_opened_it_before(): void
    {
        /** Where an estimate is asked for by that one alone, and what it is an estimate of. */
        $notOfTax = [
            'Domain/Enterprise/Tower/AffairsOfLaw.php' => 'legal costs, handed to the tower of the law. What that says of tax is asked for in it',
            'Domain/Legal/Risk/RiskDisclosure.php' => 'a penalty',
            'Domain/Legal/Expansion/ComparisonMatrix.php' => 'what it costs to set up in a place',
            'Domain/Legal/CrossBorder/ArrangementView.php' => 'the share of a cost that falls to a related company',
            'Domain/Legal/Simulation/SimulationDisclosure.php' => 'a penalty. What it says of tax is asked for beside it',
            'Http/Controllers/Api/V1/Legal/LegalControlTowerController.php' => 'legal costs. What it says of tax is asked for in the tower',
            'Http/Support/LegalCostBudget.php' => 'legal costs and fines that are still to be paid',
            'Http/Support/Requests/Said.php' => 'a fine an authority decided',
            'Providers/Legal/LegalCostsInCash.php' => 'legal costs',
        ];
        $found = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path(), \FilesystemIterator::SKIP_DOTS)) as $file) {
            $code = $file->getExtension() === 'php' ? (string) php_strip_whitespace($file->getPathname()) : '';

            if (preg_match('/(?:hasPermission|hasAnyPermission|->can)\(\s*Permissions::(FINANCE_VIEW_TAX|LEGAL_VIEW_FINANCIAL_EXPOSURE)\s*\)/', $code, $asked) === 1) {
                $found[str_replace(app_path().'/', '', $file->getPathname())] = $asked[1];
            }
        }

        self::assertSame([], array_keys($found, 'FINANCE_VIEW_TAX', true), 'ask mayReadFiguresOf() or TaxDisclosure');
        self::assertEqualsCanonicalizing(array_keys($notOfTax), array_keys($found), 'an amount of tax is asked for through TaxDisclosure. Say here what this one is, if it is none');
    }

    // ------------------------------------------------------------------ helpers

    /**
     * The pages that open with something else and judge each figure on its own, by the name of their
     * address: where they are, and what each thing they show costs.
     *
     * @return array<string, array{0: string, 1: array<string, list<string>>}>
     */
    private function pages(): array
    {
        $entity = 'legal/entities/'.$this->entity->id;
        $november = http_build_query([
            'company_id' => $this->company->id, 'jurisdiction_id' => $this->jurisdiction->id, 'from' => '2026-11-01', 'to' => '2026-11-30', 'until' => '2026-12-31',
        ]);
        $range = 'range=custom&start=2026-11-01&end=2026-11-30';

        return [
            'legal.entities.tax-position' => [$entity.'/tax-position?'.$november, [self::IN_THE_BOOKS => self::BOOKS]],
            'legal.entities.tax-reconciliation' => [$entity.'/tax-reconciliation?'.$november, [self::IN_THE_BOOKS => self::BOOKS, self::BY_THE_RULES => self::RULES]],
            'legal.entities.other-taxes' => [$entity.'/other-taxes?'.$november, [self::BOUGHT_ABROAD => self::BOOKS, self::HELD_BACK => self::RULES]],
            'legal.entities.tax-withholding' => [$entity.'/tax-withholding?'.$november, [self::BOUGHT_ABROAD => self::BOOKS, self::HELD_BACK => self::RULES]],
            'legal.entities.filing-draft' => [$entity.'/filing-draft?'.$november, [self::IN_THE_BOOKS => self::BOOKS]],
            'legal.entities.tax-working' => [$entity.'/tax-working?kind=vat_return&'.$november, [self::IN_THE_BOOKS => self::BOTH, self::BY_THE_RULES => self::BOTH]],
            'legal.tax-workings.show' => ['legal/tax-workings/'.$this->working, [self::IN_THE_BOOKS => self::BOTH, self::BY_THE_RULES => self::BOTH]],
            'legal.entities.tax-settlements.index' => [$entity.'/tax-settlements?'.$november, [self::BY_THE_RULES => self::BOTH]],
            // What a return says is shown whole or not at all.
            'legal.filings.show' => ['legal/filings/'.$this->filing, [self::BY_THE_RULES => self::BOTH, self::TAX_NUMBER => [...self::BOTH, ...self::NUMBERS]]],
            'legal.closing.tax' => ['legal/closing/periods/'.$this->period.'/tax', [self::IN_THE_BOOKS => self::BOOKS]],
            'legal.closing.tax-working-paper' => ['legal/closing/periods/'.$this->period.'/tax-working-paper', [self::IN_THE_BOOKS => self::BOOKS]],
            'legal.entities.show' => [$entity, [self::TAX_NUMBER => self::NUMBERS]],
            'legal.entities.registrations.index' => [$entity.'/registrations', [self::REGISTRATION => self::NUMBERS]],
            'legal.calendar' => ['legal/calendar?from=2026-12-21&to=2027-01-31&entity='.$this->entity->id, [self::WHICH_TAX => self::NUMBERS]],
            'legal.entities.tax-registrations' => [$entity.'/tax-registrations?'.$november, [self::REGISTRATION => self::NUMBERS]],
            'analytics.query' => ['analytics/query?metrics[]=tax_paid&'.$range, [self::IN_THE_BOOKS => self::BOOKS]],
            'reports.show' => ['reports/tax_summary?'.$range, [self::IN_THE_BOOKS => self::BOOKS]],
        ];
    }

    /**
     * Every address that is read, for this company, its close, its return and its working. Those that
     * name another kind of record are left out: there is none here.
     *
     * @return list<string>
     */
    private function everythingToRead(): array
    {
        $known = [
            '{entity}' => $this->entity->id, '{company}' => $this->company->id, '{period}' => $this->period, '{filing}' => $this->filing,
            '{working}' => $this->working, '{obligation}' => $this->duty->id,
        ];
        $november = ['range' => 'custom', 'start' => '2026-11-01', 'end' => '2026-11-30'];
        $all = [
            'company_id' => $this->company->id, 'jurisdiction_id' => $this->jurisdiction->id, 'from' => '2026-11-01', 'to' => '2026-11-30', 'until' => '2026-12-31',
            'kind' => 'vat_return', 'legal_entity_id' => $this->entity->id, 'entity' => $this->entity->id, ...$november,
        ];
        $addresses = [];

        foreach (Route::getRoutes() as $route) {
            $address = '/'.strtr($route->uri(), array_map(strval(...), $known));

            if (in_array('GET', $route->methods(), true) && str_starts_with($address, '/api/v1/') && ! str_contains($address, '{')) {
                $addresses[] = $address.'?'.http_build_query($all);
            }
        }

        foreach (ReportCatalogue::ids() as $report) {
            // The books say what each account stands at, those of tax among them. Without one they would not add up.
            if (! in_array($report, ['trial_balance', 'general_ledger', 'balance_sheet'], true)) {
                $addresses[] = '/api/v1/reports/'.$report.'?'.http_build_query($november);
            }
        }

        return $addresses;
    }

    /** @return list<string> the amounts of tax, the tax numbers and the name of the tax in an answer, an amount only where it is the whole of what is said */
    private static function taxIn(mixed $said): array
    {
        if (is_array($said)) {
            return array_values(array_unique(array_merge([], ...array_map(self::taxIn(...), array_values($said)))));
        }

        $said = is_scalar($said) ? (string) $said : '';

        return array_values(array_filter(
            [self::IN_THE_BOOKS, self::BY_THE_RULES, self::HELD_BACK, self::TAX_NUMBER, self::REGISTRATION, self::WHICH_TAX],
            static fn (string $mark): bool => $said === $mark || (in_array($mark, [self::TAX_NUMBER, self::REGISTRATION, self::WHICH_TAX], true) && str_contains($said, $mark)),
        ));
    }

    /**
     * @param  list<string>  $marks
     * @return list<string> those of them that this reader is shown there
     */
    private function shownTo(User $reader, string $address, array $marks): array
    {
        $said = (string) $this->callAs($reader, 'GET', '/api/v1/'.$address)->getContent();

        return array_values(array_filter($marks, static fn (string $mark): bool => str_contains($said, $mark)));
    }

    /**
     * @param  array<string, mixed>  $asked
     * @param  list<string>  $marks
     * @return list<string> those of them that the tool brings back for this reader
     */
    private function lookedUp(string $tool, array $asked, User $reader, array $marks): array
    {
        $said = (string) json_encode($this->broughtBack($tool, $asked, $reader), JSON_UNESCAPED_UNICODE);

        return array_values(array_filter($marks, static fn (string $mark): bool => str_contains($said, $mark)));
    }

    /**
     * @param  array<string, mixed>  $asked
     * @return array<string, mixed> what a tool of the assistant answers this reader, or nothing where it refuses
     */
    private function broughtBack(string $tool, array $asked, User $reader): array
    {
        $this->app->forgetScopedInstances();
        $this->actingAs($reader);
        $companies = app(CompanyContext::class)->resolve($reader, [(int) $this->company->id]);
        app(LegalEntityContext::class)->resolve($reader);

        try {
            return app(ToolRegistry::class)->invoke($tool, $asked, new ToolContext($reader, $companies, 'en'))->payload();
        } catch (ToolRefused) {
            return [];
        }
    }

    /** Somebody at this company who holds every permission there is but these. */
    private function without(string ...$permissions): User
    {
        sort($permissions);

        return $this->readers['without '.implode(' ', $permissions)] ??= $this->userWith(array_values(array_diff(P::all(), $permissions)), [(int) $this->company->id]);
    }

    /** @return list<string> each permission of tax that has to be held to get past the route */
    private static function ofTaxOn(RoutingRoute $route): array
    {
        $asked = array_map(
            static fn (string $entry): string => substr($entry, strlen('permission:')),
            array_filter($route->gatherMiddleware(), static fn (mixed $entry): bool => is_string($entry) && str_starts_with($entry, 'permission:')),
        );

        return array_values(array_filter($asked, static fn (string $any): bool => preg_match('/(^|\|)tax\./', $any) === 1));
    }

    private static function nameOf(RoutingRoute $route): string
    {
        return str_replace('api.v1.', '', (string) $route->getName());
    }
}
