<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Filings\FilingChecks;
use App\Domain\Legal\Filings\NoTaxonomyValidator;
use App\Domain\Legal\Filings\TaxonomyReader;
use App\Domain\Legal\Filings\TaxonomyValidator;
use App\Models\Approval;
use App\Models\LegalFilingArtifact;
use App\Models\LegalFormDefinition;
use App\Models\LegalTaxonomy;
use App\Models\LegalTaxonomyMapping;
use App\Models\ReportExport;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\PreparesFilings;
use Tests\TestCase;

/**
 * The authority's forms and taxonomies, and the documents written in them.
 *
 * The taxonomy is a small invented one with the parts a real one has: a type derived from another, a
 * heading nothing is reported under, one concept on a day and the rest over a period, and a sum.
 */
final class FilingTaxonomyTest extends TestCase
{
    use PreparesFilings;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAFilingDesk();
    }

    // ── Forms ─────────────────────────────────────────────────────────────────────────

    #[Test]
    public function the_registry_says_which_forms_an_authority_has_and_from_when_each_is_used(): void
    {
        $this->adoptedForm();
        $this->adoptedForm(with: ['version' => '2025.1', 'effective_from' => '2025-01-01', 'effective_to' => '2025-12-31']);
        $draft = $this->describedForm(with: ['version' => '2027.1', 'effective_from' => '2027-01-01']);

        $forms = $this->callAs($this->owner, 'GET', '/api/v1/legal/filing-forms?authority_id='.$this->authority->id)->assertOk()->json('data');
        self::assertSame(
            [['2027.1', '2027-01-01', null, 'draft'], ['2026.1', '2026-01-01', null, 'approved'], ['2025.1', '2025-01-01', '2025-12-31', 'approved']],
            array_map(static fn (array $form): array => [$form['version'], $form['effective_from'], $form['effective_to'], $form['status']], $forms),
        );

        // One nobody has approved is not used, however well it is described.
        $this->opening(['form_definition_id' => $draft])->assertUnprocessable()->assertJsonPath('problems.0', 'form_not_approved');

        // The same code and version cannot be described twice.
        $this->callAs($this->owner, 'POST', '/api/v1/legal/filing-forms', [
            'authority_id' => $this->authority->id, 'code' => 'FX-1', 'version' => '2026.1', 'title' => 'Again', 'title_ar' => 'مرة أخرى',
            'published_at' => 'x', 'effective_from' => '2026-01-01',
        ])->assertUnprocessable()->assertJsonPath('problems', ['version_exists']);
    }

    /** Whoever maps a figure or describes a field chooses from what there is, by name. */
    #[Test]
    public function what_a_field_may_be_filled_from_is_listed_by_name(): void
    {
        $this->adoptedForm();
        $url = '/api/v1/legal/filing-forms/vocabulary';
        $listed = $this->callAs($this->owner, 'GET', $url)->assertOk()->json('data');

        self::assertContains('vat_return.net_tax', array_column($listed['figures'], 'key'));
        self::assertContains('entity.tax_identification_number', array_column($listed['facts'], 'key'));
        self::assertSame('Value added tax', array_column($listed['registrations'], 'name', 'key')['vat']);
        foreach ([...$listed['figures'], ...$listed['facts']] as $one) {
            self::assertNotSame('', $one['label']);
            self::assertMatchesRegularExpression('/\p{Arabic}/u', $one['label_ar']);
        }
        self::assertSame([], $listed['answers'], 'What a person answers was listed without saying whose forms.');

        // A later version that nobody has approved yet names it as it will be called.
        $renamed = array_map(static fn (array $field): array => $field['source'] === 'answer' ? [...$field, 'label' => 'Called something else'] : $field, $this->fields());
        $this->describedForm($renamed, ['version' => '2027.1', 'effective_from' => '2027-01-01']);
        $answers = $this->callAs($this->owner, 'GET', $url.'?authority_id='.$this->authority->id)->assertOk()->json('data.answers');
        self::assertSame(
            array_values(array_map(static fn (array $field): array => ['answer.'.$field['key'], 'Called something else'], array_filter($this->fields(), static fn (array $field): bool => $field['source'] === 'answer'))),
            array_map(static fn (array $one): array => [$one['key'], $one['label']], $answers),
        );
        self::assertNotSame([], $answers);
        self::assertSame([], $this->callAs($this->owner, 'GET', $url.'?authority_id='.$this->authorityIn($this->authority->jurisdiction, 'OTHER', 'Another Fixture Office')->id)->assertOk()->json('data.answers'));
    }

    /** A field that comes from nowhere shows as that in the file and in what was checked about it. */
    #[Test]
    public function an_unmapped_field_is_marked_in_the_document_and_holds_the_filing(): void
    {
        $stamp = ['key' => 'D1', 'label' => 'Stamp duty', 'label_ar' => 'رسم الطوابع', 'type' => 'money', 'source' => 'none', 'from' => null, 'required' => false];
        $id = $this->filledFiling($this->adoptedForm($this->fields([$stamp])));
        $this->made($id, locale: 'en')->assertCreated();
        $document = $this->lastDocumentOf($id);
        $rows = array_map(static fn (string $row): array => str_getcsv($row, escape: ''), explode("\n", $this->bytesOf($document)));
        $stampRow = array_values(array_filter($rows, static fn (array $row): bool => ($row[0] ?? null) === 'D1'))[0];

        self::assertSame(['D1', 'Stamp duty', 'Unmapped', '', 'Nothing here says where this field comes from.'], $stampRow);
        self::assertSame(FilingChecks::INCOMPLETE, $document->validation['outcome']);
        self::assertSame(['unmapped:D1'], array_column($document->validation['findings'], 'rule'));
        self::assertStringContainsString('رسم الطوابع: ', $document->validation['findings'][0]['message_ar']);
        // Not even an optional one passes unseen: nobody has said what it is.
        $this->asked($id, 'review')->assertUnprocessable()->assertJsonPath('problems', ['held_by_fields', 'held_by_validation']);
    }

    #[Test]
    public function a_form_is_approved_whole_and_does_not_change_afterwards(): void
    {
        $id = $this->describedForm([]);
        $url = '/api/v1/legal/filing-forms/'.$id;
        self::assertSame(['no_fields'], array_column($this->callAs($this->owner, 'GET', $url)->assertOk()->json('data.still_needs'), 'code'));
        $this->callAs($this->owner, 'POST', $url.'/approval')->assertUnprocessable()->assertJsonPath('problems', ['no_fields']);

        $slips = $this->fields([
            ['key' => 'B1', 'label' => 'Again', 'label_ar' => 'مكرر', 'type' => 'money', 'source' => 'figure', 'from' => 'vat_return.net_tax', 'required' => true],
            ['key' => 'E1', 'label' => 'Guess', 'label_ar' => '', 'type' => 'money', 'source' => 'figure', 'from' => 'vat_return.guess', 'required' => true],
        ]);
        $refused = $this->callAs($this->owner, 'PATCH', $url, ['fields' => $slips])->assertUnprocessable();
        self::assertSame(['field_named_twice:B1', 'field_not_named_in_both_languages:E1', 'field_figure_unknown:E1'], $refused->json('problems'));

        $this->callAs($this->owner, 'PATCH', $url, ['fields' => $this->fields()])->assertOk();
        $this->callAs($this->owner, 'POST', $url.'/approval')->assertCreated();
        // Not while somebody is deciding about it either.
        $this->callAs($this->owner, 'PATCH', $url, ['title' => 'Other'])->assertUnprocessable()->assertJsonPath('problems', ['waiting_for_a_decision']);
        $this->decideWaiting(LegalFormDefinition::class, $id);

        $form = $this->callAs($this->owner, 'GET', $url)->assertOk()->json('data');
        self::assertSame(['approved', []], [$form['status'], $form['still_needs']]);
        $this->callAs($this->owner, 'PATCH', $url, ['title' => 'Other'])->assertUnprocessable()->assertJsonPath('problems', ['approved_does_not_change']);
        $this->callAs($this->owner, 'DELETE', $url)->assertUnprocessable();

        // Withdrawn, it is used for nothing new.
        $this->callAs($this->owner, 'POST', $url.'/retirement')->assertOk()->assertJsonPath('data.status', 'retired');
        $this->opening(['form_definition_id' => $id])->assertUnprocessable()->assertJsonPath('problems.0', 'form_retired');
    }

    #[Test]
    public function describing_a_form_and_approving_one_are_two_permissions(): void
    {
        $curator = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_JURISDICTIONS], [(int) $this->company->id]);
        $id = $this->describedForm();
        $this->callAs($curator, 'POST', '/api/v1/legal/filing-forms/'.$id.'/approval')->assertCreated();
        $waiting = $this->waitingOn(LegalFormDefinition::class, $id);

        $this->callAs($curator, 'POST', '/api/v1/legal/approvals/'.$waiting->id.'/approval', [
            'seen_digest' => $waiting->payload_digest, 'qualification' => 'Curator',
        ])->assertForbidden();
        self::assertSame(Approval::PENDING, $waiting->refresh()->status);

        $reader = $this->userWith([Permissions::LEGAL_VIEW], [(int) $this->company->id]);
        $this->callAs($reader, 'PATCH', '/api/v1/legal/filing-forms/'.$id, ['title' => 'x'])->assertForbidden();
        $this->callAs($reader, 'GET', '/api/v1/legal/filing-forms/'.$id)->assertOk();
    }

    // ── Taxonomies ────────────────────────────────────────────────────────────────────

    /** Two versions side by side, and nobody uses one in place of the other. */
    #[Test]
    public function a_document_is_written_in_the_version_that_was_named_or_not_at_all(): void
    {
        $id = $this->filledFiling();
        $this->made($id, 'xbrl')->assertUnprocessable()->assertJsonPath('problems', ['taxonomy_not_named']);

        $approved = $this->adoptedTaxonomy();
        $draft = $this->describedTaxonomy(['version' => '2027', 'effective_from' => '2026-06-01']);
        $refused = $this->made($id, 'xbrl', $draft)->assertUnprocessable();
        self::assertSame(['taxonomy_not_approved'], $refused->json('problems'));
        self::assertNotEmpty($refused->json('details.0.ar'));
        // It was refused, and the approved one was not quietly put in its place.
        self::assertSame(0, LegalFilingArtifact::query()->withoutGlobalScopes()->count());

        $listed = $this->callAs($this->owner, 'GET', '/api/v1/legal/taxonomies?authority_id='.$this->authority->id)->assertOk()->json('data');
        self::assertSame([['2027', 'draft', 0], ['2026', 'approved', 4]], array_map(static fn (array $one): array => [$one['version'], $one['status'], $one['mapping_count']], $listed));

        $this->made($id, 'xbrl', $approved)->assertCreated();
        self::assertSame($approved, (int) $this->lastDocumentOf($id)->taxonomy_id);

        // Nor is one from another year.
        $old = $this->adoptedTaxonomy(['version' => '2025', 'effective_from' => '2025-01-01', 'effective_to' => '2025-12-31']);
        $this->made($id, 'xbrl', $old)->assertUnprocessable()->assertJsonPath('problems', ['taxonomy_not_for_this_period']);
    }

    /** A figure has a name in one version because somebody gave it one there. */
    #[Test]
    public function a_figure_without_a_name_in_this_version_is_listed_and_stops_the_document(): void
    {
        $this->adoptedTaxonomy();
        $next = $this->describedTaxonomy(['version' => '2026b', 'effective_from' => '2026-06-01']);
        self::assertSame(0, LegalTaxonomyMapping::query()->where('taxonomy_id', $next)->count());
        $this->callAs($this->owner, 'POST', '/api/v1/legal/taxonomies/'.$next.'/approval')
            ->assertUnprocessable()->assertJsonPath('problems', ['no_mappings']);

        $this->mapped($next, 'vat_return.net_tax', 'NetTax')->assertOk();
        $this->callAs($this->owner, 'POST', '/api/v1/legal/taxonomies/'.$next.'/approval')->assertCreated();
        $this->decideWaiting(LegalTaxonomy::class, $next);

        $id = $this->filledFiling();
        $refused = $this->made($id, 'xbrl', $next)->assertUnprocessable();
        self::assertSame(['figure_not_mapped:B1', 'figure_not_mapped:B2'], $refused->json('problems'));
        self::assertStringContainsString('Tax on sales', $refused->json('details.0.en'));
        self::assertStringContainsString('الضريبة على المشتريات', $refused->json('details.1.ar'));
        self::assertSame(0, ReportExport::query()->withoutGlobalScopes()->count());
    }

    #[Test]
    public function a_mapping_has_to_fit_what_the_taxonomy_declares(): void
    {
        $id = $this->describedTaxonomy();
        $concepts = $this->callAs($this->owner, 'GET', '/api/v1/legal/taxonomies/'.$id.'/concepts')->assertOk()->json();

        self::assertSame(5, $concepts['meta']['total']);
        $byName = array_column($concepts['data'], null, 'name');
        // Its type is derived from the one for money, and the heading is not offered at all.
        self::assertSame(['monetary', 'duration', 'currency'], [$byName['OutputTax']['holds'], $byName['OutputTax']['period_type'], $byName['OutputTax']['unit']]);
        self::assertSame('instant', $byName['TaxOwed']['period_type']);
        self::assertArrayNotHasKey('ReturnHeading', $byName);

        $this->mapped($id, 'vat_return.net_tax', 'ReturnHeading')->assertUnprocessable()
            ->assertJsonPath('problems', ['concept_is_a_heading:ReturnHeading', 'concept_of_another_kind:ReturnHeading']);
        $this->mapped($id, 'vat_return.net_tax', 'Nothing')->assertUnprocessable()->assertJsonPath('problems', ['concept_unknown:Nothing']);
        $this->mapped($id, 'vat_return.net_tax', 'TaxNumber', ['decimals' => null])->assertUnprocessable()->assertJsonPath('problems', ['concept_of_another_kind:TaxNumber']);
        $this->mapped($id, 'vat_return.net_tax', 'NetTax', ['decimals' => null])->assertUnprocessable()->assertJsonPath('problems', ['decimals_not_stated']);
        $this->mapped($id, 'made.up', 'NetTax')->assertUnprocessable()->assertJsonPath('problems.0', 'figure_unknown:made.up');

        $needs = fn (): array => array_column($this->callAs($this->owner, 'GET', '/api/v1/legal/taxonomies/'.$id)->assertOk()->json('data.still_needs'), 'code');
        self::assertSame(['no_mappings'], $needs(), 'It cannot be approved yet, and says why before anybody asks.');
        $mapping = $this->mapped($id, 'vat_return.net_tax', 'NetTax')->assertOk()->json('data.mappings.0');
        self::assertSame([], $needs());
        self::assertSame(['duration', 'currency', '3', 'http://identifiers.example.invalid'], [$mapping['period_type'], $mapping['unit'], $mapping['decimals'], $mapping['entity_scheme']]);
    }

    /** A file that could make this server open another file is not read at all. */
    #[Test]
    public function only_the_parts_of_a_taxonomy_are_taken_in(): void
    {
        $id = $this->describedTaxonomy();
        $send = fn (string $name, string $contents) => $this->callAs($this->owner, 'POST', '/api/v1/legal/taxonomies/'.$id.'/parts', [
            'contents' => UploadedFile::fake()->createWithContent($name, $contents),
        ])->assertUnprocessable()->json('problems');

        self::assertSame(['file_not_xml'], $send('entity.xsd', '<!DOCTYPE x [<!ENTITY e SYSTEM "file:///etc/passwd">]><x>&e;</x>'));
        self::assertSame(['file_not_xml'], $send('broken.xsd', '<xs:schema'));
        self::assertSame(['file_not_of_a_taxonomy'], $send('page.xsd', '<html><body>Hello</body></html>'));
    }

    // ── What is written ───────────────────────────────────────────────────────────────

    /** Every mapped figure is there once, in the right context and unit, and nothing else is. */
    #[Test]
    public function an_instance_reports_each_mapped_figure_once(): void
    {
        $id = $this->filledFiling();
        $this->made($id, 'xbrl', $this->adoptedTaxonomy())->assertCreated();
        $document = $this->lastDocumentOf($id);
        $path = $this->read($this->bytesOf($document));

        self::assertSame('instance', $document->kind);
        self::assertSame(self::ENTRY, $path->query('//link:schemaRef')->item(0)->getAttributeNS(TaxonomyReader::XLINK, 'href'));

        $facts = [];
        foreach ($path->query('/xbrli:xbrl/*[namespace-uri()="'.self::NAMESPACE.'"]') as $fact) {
            /** @var DOMElement $fact */
            $facts[$fact->localName] = [$fact->textContent, $fact->getAttribute('decimals'), $fact->getAttribute('unitRef') !== ''];
        }

        ksort($facts);
        self::assertSame([
            'InputTax' => ['6.000', '3', true], 'NetTax' => ['39.000', '3', true],
            'OutputTax' => ['45.000', '3', true], 'TaxNumber' => ['FIX-100200300', '', false],
        ], $facts);

        // One entity over one period, and one currency.
        self::assertSame(1, $path->query('//xbrli:context')->length);
        self::assertSame(['http://identifiers.example.invalid', 'FIX-100200300'], [
            $path->query('//xbrli:identifier')->item(0)->getAttribute('scheme'), $path->query('//xbrli:identifier')->item(0)->textContent,
        ]);
        self::assertSame(['2026-11-01', '2026-11-30'], [$path->query('//xbrli:startDate')->item(0)->textContent, $path->query('//xbrli:endDate')->item(0)->textContent]);
        self::assertSame(['iso4217:KWD'], array_map(static fn ($one): string => $one->textContent, iterator_to_array($path->query('//xbrli:measure'))));
    }

    /** The page a person reads and what a program is told are the same digits. */
    #[Test]
    public function the_readable_document_holds_the_same_figures_as_the_printed_one(): void
    {
        $id = $this->filledFiling();
        $taxonomy = $this->adoptedTaxonomy();
        $this->made($id, 'ixbrl', $taxonomy)->assertCreated();
        $path = $this->read($this->bytesOf($this->lastDocumentOf($id)));
        $path->registerNamespace('h', 'http://www.w3.org/1999/xhtml');

        $page = [];
        foreach ($path->query('//h:tbody/h:tr') as $row) {
            $page[] = array_map(static fn ($cell): string => trim($cell->textContent), iterator_to_array($path->query('h:td', $row)));
        }

        $this->travel(1)->minutes();
        $this->made($id, 'csv')->assertCreated();
        $printed = array_values(array_filter(
            array_map(static fn (string $row): array => str_getcsv($row, escape: ''), explode("\n", $this->bytesOf($this->lastDocumentOf($id)))),
            static fn (array $row): bool => preg_match('/^[A-D]\d$/', (string) $row[0]) === 1,
        ));
        self::assertSame($printed, $page);

        $tagged = array_map(static fn ($fact): string => $fact->textContent, iterator_to_array($path->query('//ix:nonFraction')));
        self::assertSame(['45.000', '6.000', '39.000'], $tagged);
        self::assertStringContainsString('draft', strtolower($path->query('//h:body/h:p')->item(0)->textContent));
    }

    /** What the taxonomy adds up is added up again, and a difference names the rule it broke. */
    #[Test]
    public function a_sum_that_does_not_add_up_makes_the_document_invalid(): void
    {
        $id = $this->filledFiling();
        // This version adds the two where the form takes one from the other: 45 and 6 are not 39.
        $this->made($id, 'xbrl', $this->adoptedTaxonomy(sums: self::sums('1')))->assertCreated();

        $said = $this->lastDocumentOf($id)->validation;
        self::assertSame([FilingChecks::INVALID, 'Premier', '1'], [$said['outcome'], $said['validator'], $said['validator_version']]);
        self::assertSame(['calculation:NetTax'], array_column($said['findings'], 'rule'));
        self::assertSame('NetTax is 39.000 for November 2026, and the parts the taxonomy adds up to it come to 51.', $said['findings'][0]['message']);

        $reasons = collect($this->filingSeenBy($this->owner, $id)['readiness']['checks'])->firstWhere('key', 'validation')['reasons'];
        self::assertSame(['invalid:calculation:NetTax'], array_column($reasons, 'code'));
        $this->asked($id, 'review')->assertUnprocessable()->assertJsonPath('problems', ['held_by_validation']);
    }

    /** Finding nothing wrong is not the same as somebody having checked it. */
    #[Test]
    public function without_a_maintained_validator_nothing_is_called_valid(): void
    {
        // As the platform is shipped, and then with one that is maintained in its place.
        $validator = new class implements TaxonomyValidator
        {
            public bool $installed = false;

            public function check(string $bytes, string $format, LegalTaxonomy $taxonomy): ?array
            {
                return $this->installed ? ['validator' => 'Fixture validator', 'version' => '7.2', 'findings' => []] : null;
            }
        };
        self::assertInstanceOf(NoTaxonomyValidator::class, app(TaxonomyValidator::class));
        $this->app->instance(TaxonomyValidator::class, $validator);

        $id = $this->filledFiling();
        $taxonomy = $this->adoptedTaxonomy();
        $answer = $this->made($id, 'xbrl', $taxonomy)->assertCreated()->json('data.documents.0');

        self::assertSame(['not_validated', 'Not validated', 'لم يُتحقَّق منه', []], [
            $answer['validation']['outcome'], $answer['validation']['outcome_label'], $answer['validation']['outcome_label_ar'], $answer['validation']['findings'],
        ]);
        $this->asked($id, 'review')->assertUnprocessable()->assertJsonPath('problems', ['held_by_validation']);

        $validator->installed = true;
        $this->travel(1)->minutes();
        $answer = $this->made($id, 'xbrl', $taxonomy)->assertCreated()->json('data.documents.0');
        self::assertSame(['valid', 'Fixture validator 7.2'], [$answer['validation']['outcome'], $answer['validation']['checked_by']]);
        $this->asked($id, 'review')->assertCreated();
    }

    // ── Helpers ───────────────────────────────────────────────────────────────────────

    private function read(string $bytes): DOMXPath
    {
        $document = new DOMDocument;
        self::assertTrue($document->loadXML($bytes));
        $path = new DOMXPath($document);
        $path->registerNamespace('xbrli', TaxonomyReader::XBRLI);
        $path->registerNamespace('link', TaxonomyReader::LINK);
        $path->registerNamespace('ix', 'http://www.xbrl.org/2013/inlineXBRL');

        return $path;
    }
}
