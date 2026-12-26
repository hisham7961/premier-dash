<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Legal\LegalFactKey;
use App\Models\AuditLog;
use App\Models\LegalEntityCompany;
use App\Models\LegalSourceVersion;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductComplianceProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\KeepsProductFiles;
use Tests\TestCase;

/**
 * A product's file in a market, opened and read through the API.
 */
final class ProductFileApiTest extends TestCase
{
    use KeepsProductFiles;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // A day on which the invented papers are in force.
        $this->travelTo('2026-12-22 09:00:00');
        $this->startWithOneProduct();
    }

    #[Test]
    public function a_market_nobody_has_opened_a_file_for_reads_not_recorded_and_never_allowed(): void
    {
        $this->registeredFile($this->here);
        $this->mirrored($this->company, 502);

        // A file in the second market for another product, so that the market has a column.
        $this->openFile($this->there, 'importer', $this->mirrored($this->company, 503));

        $answer = $this->ask($this->reader, 'GET', 'products')->assertOk();

        $rows = collect($answer->json('data'))->keyBy('reference');
        $here = array_search((int) $this->here->id, array_column($answer->json('meta.markets'), 'id'), true);
        $there = array_search((int) $this->there->id, array_column($answer->json('meta.markets'), 'id'), true);

        self::assertSame('registered', $rows['SYN-501']['markets'][$here]['state']);

        // The same product next door. Registered here says nothing there, and nor does a gap.
        self::assertSame('not_recorded', $rows['SYN-501']['markets'][$there]['state']);
        self::assertSame([], $rows['SYN-501']['markets'][$there]['files']);

        // A file nobody researched is another answer again.
        self::assertSame('not_researched', $rows['SYN-503']['markets'][$there]['state']);

        foreach ($rows['SYN-502']['markets'] as $square) {
            self::assertSame('not_recorded', $square['state']);
        }
    }

    #[Test]
    public function the_product_list_is_paged_and_searched_on_the_server(): void
    {
        foreach (range(601, 630) as $odooId) {
            $this->mirrored($this->company, $odooId, ['name' => 'Bulk item '.$odooId]);
        }

        $page = $this->ask($this->reader, 'GET', 'products?per_page=10&page=2')->assertOk();

        self::assertCount(10, $page->json('data'));
        self::assertSame(31, $page->json('meta.total'));

        $found = $this->ask($this->reader, 'GET', 'products?search=SYN-501')->assertOk();
        self::assertSame(['SYN-501'], array_column($found->json('data'), 'reference'));

        // A percent sign is a character somebody typed, not "anything at all".
        self::assertSame(0, $this->ask($this->reader, 'GET', 'products?search=%25')->json('meta.total'));

        $this->openFile();
        self::assertSame(1, $this->ask($this->reader, 'GET', 'products?on_file=1')->json('meta.total'));
        self::assertSame(0, $this->ask($this->reader, 'GET', "products?on_file=1&jurisdiction_id={$this->there->id}")->json('meta.total'));
    }

    #[Test]
    public function the_list_asks_the_same_number_of_questions_however_long_it_is(): void
    {
        $this->registeredFile();
        $this->openFile($this->there, 'importer', $this->mirrored($this->company, 700));

        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->ask($this->reader, 'GET', 'products?per_page=100')->assertOk();

            return count(DB::getQueryLog());
        };

        // Once for nothing: the reader's own role is read on their first request and kept.
        $count();
        $one = $count();

        foreach (range(701, 720) as $odooId) {
            $this->registeredFile(paper: ['number' => 'SYN-REG-'.$odooId]);
            $this->openFile($this->there, 'importer', $this->mirrored($this->company, $odooId));
        }

        self::assertSame($one, $count(), 'the matrix asks the database once per row or per square');
    }

    #[Test]
    public function a_file_for_a_product_the_reader_cannot_reach_is_not_returned(): void
    {
        $file = $this->registeredFile();
        $stranger = $this->userWith(['legal.view', 'legal.manage_documents'], [(int) $this->otherCompany->id]);

        // Its own product, in a company the stranger does not hold.
        $theirs = $this->mirrored($this->company, 801, ['company_id' => $this->company->id]);

        $this->ask($stranger, 'GET', "product-files/{$file}")->assertNotFound();
        $this->ask($stranger, 'GET', "products/{$theirs->id}")->assertNotFound();
        $this->ask($stranger, 'PATCH', "product-files/{$file}", ['notes' => 'mine now'])->assertNotFound();

        // The shared product is visible, because the catalogue is shared. What is known about it is not.
        $shared = $this->ask($stranger, 'GET', "products/{$this->product->id}")->assertOk();
        self::assertSame([], $shared->json('data.files'));
        self::assertSame(0, $this->ask($stranger, 'GET', 'product-summary')->json('data.files'));
    }

    #[Test]
    public function a_file_another_company_of_the_entity_keeps_is_said_to_be_there_and_is_not_opened_twice(): void
    {
        $this->openFile();
        LegalEntityCompany::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity->id, 'company_id' => $this->otherCompany->id, 'odoo_connection_id' => $this->otherCompany->odoo_connection_id,
            'link_state' => LegalEntityCompany::VERIFIED, 'verified_by' => $this->userWith([], [], true)->id, 'verified_at' => now(),
        ]);

        $refused = $this->ask(
            $this->userWith(['legal.view', 'legal.manage_documents'], [(int) $this->otherCompany->id]),
            'POST',
            "products/{$this->product->id}/files",
            ['legal_entity_id' => $this->entity->id, 'company_id' => $this->otherCompany->id, 'jurisdiction_id' => $this->here->id, 'role' => 'importer'],
        )->assertUnprocessable();

        self::assertSame(['another_company_keeps_this_file'], $refused->json('problems'));
        self::assertStringNotContainsString($this->company->name, (string) $refused->getContent(), 'which of the companies it is stays unsaid');
        self::assertSame(1, ProductComplianceProfile::query()->withoutGlobalScopes()->count());
    }

    #[Test]
    public function a_file_is_opened_only_for_a_verified_company_and_a_product_in_its_own_books(): void
    {
        [, $alpha, , , $beta] = $this->seedTwoConnections();
        $entity = $this->entityFor($alpha, 'Alpha Trading', $this->here);
        $clerk = $this->userWith(['legal.view', 'legal.manage_documents', 'reports.view_combined'], [(int) $alpha->id, (int) $beta->id]);
        $inBeta = $this->mirrored($beta, 1);
        $inAlpha = $this->mirrored($alpha, 1);

        $open = fn (Product $product, int $companyId) => $this->ask($clerk, 'POST', $this->acrossCompanies("products/{$product->id}/files"), [
            'legal_entity_id' => $entity->id, 'company_id' => $companyId,
            'jurisdiction_id' => $this->here->id, 'role' => 'importer',
        ]);

        // The same Odoo number in another account is another product.
        self::assertSame(['the_product_is_not_in_this_company_s_books'], $open($inBeta, (int) $alpha->id)->assertUnprocessable()->json('problems'));
        self::assertSame(
            ['the_company_is_not_linked_to_this_entity_by_a_verified_link'],
            $open($inBeta, (int) $beta->id)->assertUnprocessable()->json('problems'),
        );

        LegalEntityCompany::query()->withoutLegalEntityScope()
            ->where('legal_entity_id', $entity->id)->update(['link_state' => 'proposed', 'verified_at' => null, 'verified_by' => null]);

        // Without a verified link the entity is out of reach altogether.
        $open($inAlpha, (int) $alpha->id)->assertNotFound();
        self::assertSame(0, ProductComplianceProfile::query()->withoutGlobalScopes()->count());
    }

    #[Test]
    public function opening_a_file_twice_opens_it_once(): void
    {
        $file = $this->openFile();

        $again = $this->ask($this->clerk, 'POST', "products/{$this->product->id}/files", [
            'legal_entity_id' => $this->entity->id, 'company_id' => $this->company->id,
            'jurisdiction_id' => $this->here->id, 'role' => 'importer',
        ])->assertCreated();

        self::assertSame($file, $again->json('data.id'));
        self::assertTrue($again->json('meta.already_open'));

        // A distributor's file is another file.
        self::assertNotSame($file, $this->openFile($this->here, 'distributor'));
    }

    #[Test]
    public function a_reader_without_the_right_to_write_is_refused_every_write(): void
    {
        $file = $this->openFile();

        foreach ([
            ['POST', "products/{$this->product->id}/files"], ['PATCH', "product-files/{$file}"],
            ['POST', "product-files/{$file}/documents"], ['POST', "product-files/{$file}/labels"],
            ['POST', "products/{$this->product->id}/formulations"], ['POST', 'product-recalls'],
            ['POST', 'product-adverse-events'],
        ] as [$method, $path]) {
            $this->ask($this->reader, $method, $path)->assertForbidden();
        }
    }

    #[Test]
    public function the_books_are_not_written_and_no_copy_of_the_product_is_kept(): void
    {
        $before = Product::query()->withoutCompanyScope()->findOrFail($this->product->id)->getAttributes();
        $file = $this->registeredFile();

        $this->ask($this->clerk, 'POST', "products/{$this->product->id}/formulations", [
            'legal_entity_id' => $this->entity->id, 'company_id' => $this->company->id,
            'ingredients' => [['name' => 'Water', 'percentage' => '80']],
        ])->assertCreated();

        self::assertSame($before, Product::query()->withoutCompanyScope()->findOrFail($this->product->id)->getAttributes());

        // Renamed in Odoo, it is renamed here, because nothing here ever held its name.
        $this->product->update(['name' => 'Renamed cream']);
        self::assertSame('Renamed cream', $this->ask($this->reader, 'GET', "product-files/{$file}")->json('data.product.name'));
    }

    // ------------------------------------------------------------------ research and classification

    #[Test]
    public function a_classification_cannot_be_saved_without_the_accepted_text_it_was_read_in(): void
    {
        $file = $this->openFile();
        $accepted = $this->acceptedSourceText();
        $unread = $accepted->replicate()->fill([
            'version_label' => 'unread', 'status' => LegalSourceVersion::PENDING_REVIEW,
            'content_digest' => hash('sha256', 'unread'), 'normalised_digest' => hash('sha256', 'unread'),
            'reviewed_by' => null, 'reviewed_at' => null,
        ]);
        $unread->save();

        $classify = fn (?int $id) => $this->ask($this->clerk, 'PATCH', "product-files/{$file}", [
            'classification_scheme' => 'fixture_cosmetics', 'classification_code' => 'F-2', 'classification_source_version_id' => $id,
        ]);

        // The form offers the accepted one, found by its name, and not the one nobody has read.
        self::assertSame([(int) $accepted->id], $this->ask($this->clerk, 'GET', 'choices/accepted-texts?search=fixture')->assertOk()->json('data.*.id'));
        self::assertSame([], $this->ask($this->clerk, 'GET', 'choices/accepted-texts?search=nothing%20like%20it')->json('data'));

        $needs = ['a_classification_needs_the_accepted_text_it_was_read_in'];

        self::assertSame($needs, $classify(null)->assertUnprocessable()->json('problems'));
        self::assertSame($needs, $classify((int) $unread->id)->assertUnprocessable()->json('problems'));
        self::assertNull($this->ask($this->reader, 'GET', "product-files/{$file}")->json('data.classification'));

        $saved = $classify((int) $accepted->id)->assertOk();
        self::assertSame('F-2', $saved->json('data.classification.code'));
        self::assertSame('Fixture authority publication', $saved->json('data.classification.source'));

        // How the books group it is shown on the product and never in place of the class above.
        $elsewhere = $this->connection->replicate();
        $elsewhere->forceFill(['name' => 'Another account', 'base_url' => 'https://other.odoo.example', 'is_active' => false])->save();

        foreach ([$elsewhere->id => 'Another account\'s group', $this->connection->id => 'Synthetic care'] as $connection => $name) {
            ProductCategory::query()->create([
                'odoo_connection_id' => $connection, 'odoo_id' => 77, 'name' => $name, 'complete_name' => 'All / '.$name,
            ]);
        }

        $this->product->forceFill(['category_odoo_id' => 77])->save();

        self::assertSame(
            'All / Synthetic care',
            $this->ask($this->reader, 'GET', "products/{$this->product->id}")->json('data.category'),
        );
        self::assertArrayNotHasKey('category', $saved->json('data'));
    }

    #[Test]
    public function a_finding_that_nothing_is_required_says_where_it_was_read(): void
    {
        $file = $this->openFile();

        $refused = $this->ask($this->clerk, 'PATCH', "product-files/{$file}", ['research_state' => 'no_registration_required'])
            ->assertUnprocessable();

        self::assertSame(['a_finding_that_nothing_is_required_needs_a_note'], $refused->json('problems'));
        self::assertNotSame('', $refused->json('details.0.en'));
        self::assertNotSame($refused->json('details.0.en'), $refused->json('details.0.ar'));

        $this->ask($this->clerk, 'PATCH', "product-files/{$file}", [
            'research_state' => 'no_registration_required', 'notes' => 'Fixture schedule, item 4.',
        ])->assertOk()->assertJsonPath('data.status.status', 'no_registration_required');
    }

    // ------------------------------------------------------------------ who is named

    #[Test]
    public function who_holds_a_registration_is_masked_without_the_permission_and_never_reaches_the_audit_trail(): void
    {
        $file = $this->registeredFile(paper: ['holder_name' => 'Synthetic Holder Co']);

        $masked = $this->ask($this->reader, 'GET', "product-files/{$file}")->assertOk();

        self::assertSame(LegalFactKey::MASK, $masked->json('data.status.holder_name'));
        self::assertSame(LegalFactKey::MASK, $masked->json('data.documents.0.holder_name'));
        self::assertTrue($masked->json('data.parties_withheld'));
        self::assertStringNotContainsString('Synthetic Holder', (string) $masked->getContent());

        self::assertSame('Synthetic Holder Co', $this->ask($this->clerk, 'GET', "product-files/{$file}")->json('data.documents.0.holder_name'));

        $trail = AuditLog::query()->get()->toJson();
        self::assertStringContainsString('legal.product_document_recorded', $trail);
        self::assertStringNotContainsString('Synthetic Holder', $trail);
    }

    #[Test]
    public function a_mask_sent_back_by_a_form_is_not_saved_over_the_name(): void
    {
        $file = $this->registeredFile(paper: ['holder_name' => 'Synthetic Holder Co']);
        $paper = $this->ask($this->clerk, 'GET', "product-files/{$file}")->json('data.documents.0.id');

        $this->ask($this->clerk, 'PATCH', "product-files/{$file}/documents/{$paper}", ['holder_name' => LegalFactKey::MASK])
            ->assertUnprocessable();
    }

    #[Test]
    public function a_paper_from_another_file_is_not_found_in_this_one(): void
    {
        $here = $this->registeredFile($this->here);
        $there = $this->openFile($this->there);
        $paper = $this->ask($this->clerk, 'GET', "product-files/{$here}")->json('data.documents.0.id');

        $this->ask($this->clerk, 'PATCH', "product-files/{$there}/documents/{$paper}", ['notes' => 'moved'])->assertNotFound();
    }

    #[Test]
    public function what_runs_out_is_listed_soonest_first_with_the_days_left(): void
    {
        $this->travelTo('2026-12-22 09:00:00');

        $file = $this->registeredFile(paper: ['expires_on' => '2027-02-20']);
        $this->ask($this->clerk, 'POST', "product-files/{$file}/safety-documents", [
            'kind' => 'safety_assessment', 'title' => 'Fixture assessment', 'reviewed_by' => 'A fixture assessor',
            'reviewed_on' => '2026-01-01', 'review_due_on' => '2027-01-01',
        ])->assertCreated();

        $expiry = $this->ask($this->reader, 'GET', "product-files/{$file}")->json('data.expiry');

        self::assertSame(['2027-01-01', '2027-02-20'], array_column($expiry, 'on'));
        self::assertSame([10, 60], array_column($expiry, 'days'));

        $summary = $this->ask($this->reader, 'GET', 'product-summary')->assertOk();
        self::assertSame(2, $summary->json('data.expiring_total'));
        self::assertSame(1, $summary->json('data.statuses.registered'));
        self::assertSame(1, $summary->json('data.products_on_file'));
    }

    #[Test]
    public function a_new_paper_is_recorded_in_full_or_refused_with_every_reason(): void
    {
        $file = $this->openFile();

        $refused = $this->ask($this->clerk, 'POST', "product-files/{$file}/documents", [
            'kind' => 'conformity_certificate', 'status' => 'approved',
        ])->assertUnprocessable();

        self::assertEqualsCanonicalizing([
            'an_approval_needs_its_number_its_authority_and_its_date', 'a_conformity_certificate_names_its_standard',
        ], $refused->json('problems'));
        self::assertCount(2, $refused->json('details'));
    }
}
