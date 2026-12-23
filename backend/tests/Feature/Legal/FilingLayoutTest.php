<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Filings\FilingChecks;
use App\Domain\Reporting\Definition\ReportPackages;
use App\Models\LegalDocument;
use App\Models\LegalFilingSubmission;
use App\Models\LegalFormDefinition;
use App\Models\LegalFormLayout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\PreparesFilings;
use Tests\TestCase;

/**
 * A form's file in the layout its authority asks for: described here, taken into use by somebody else,
 * and then written for a filing.
 *
 * The authority, its form, its layout and every figure are invented. One layout says so, and what is
 * made in that one goes nowhere and proves nothing.
 */
final class FilingLayoutTest extends TestCase
{
    use PreparesFilings;
    use RefreshDatabase;

    private const LAYOUTS = '/api/v1/legal/filing-layouts';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAFilingDesk();
    }

    #[Test]
    public function a_layout_is_taken_into_use_by_somebody_who_did_not_write_it_and_after_its_form(): void
    {
        $form = $this->describedForm();
        $id = $this->describedLayout($form);
        $url = self::LAYOUTS.'/'.$id;

        $reader = $this->userWith([Permissions::LEGAL_VIEW], [(int) $this->company->id]);
        $this->callAs($reader, 'GET', $url)->assertOk();
        $this->callAs($reader, 'PATCH', $url, ['title' => 'x'])->assertForbidden();

        self::assertSame(['form_not_approved'], $this->callAs($this->owner, 'POST', $url.'/approval')->assertUnprocessable()->json('problems'));
        $this->callAs($this->owner, 'POST', '/api/v1/legal/filing-forms/'.$form.'/approval')->assertCreated();
        $this->decideWaiting(LegalFormDefinition::class, $form);

        $this->callAs($this->owner, 'POST', $url.'/approval')->assertCreated();
        $waiting = $this->waitingOn(LegalFormLayout::class, $id);
        // Whoever is asked reads what the file would not hold.
        self::assertSame(['Tax on purchases', 'Net tax', 'Declared by'], array_column($waiting->payload['without_a_place'], 'en'));

        // Whoever wrote it is no second reader of it.
        $answer = $this->callAs($this->owner, 'POST', '/api/v1/legal/approvals/'.$waiting->id.'/approval', ['seen_digest' => $waiting->payload_digest, 'qualification' => 'Tax agent']);
        self::assertGreaterThanOrEqual(400, $answer->status());
        self::assertSame('draft', LegalFormLayout::query()->findOrFail($id)->status);

        $this->decideWaiting(LegalFormLayout::class, $id);
        self::assertSame('approved', LegalFormLayout::query()->findOrFail($id)->status);
        $this->callAs($this->owner, 'PATCH', $url, ['places' => []])->assertUnprocessable()->assertJsonPath('problems', ['approved_does_not_change']);
    }

    /** The bytes the authority would be handed, and beside them everything they do not hold. */
    #[Test]
    public function a_filing_is_written_the_way_the_authority_lays_it_out(): void
    {
        $stamp = ['key' => 'D1', 'label' => 'Stamp duty', 'label_ar' => 'رسم الطوابع', 'type' => 'money', 'source' => 'answer', 'from' => null, 'required' => false];
        $form = $this->adoptedForm($this->fields([$stamp]));
        $layout = $this->adoptedLayout($form, ['places' => [...self::places(), self::place('D1', 'field', 'D1', 30, 10, ['align' => 'right', 'filling' => '0', 'decimals' => 2, 'without' => 'blank'])]]);
        $id = $this->filledFiling($form);

        $document = $this->laidOut($id, $layout)->assertCreated()->json('data.documents.0');

        // 45.000 to pay on sales, with two decimals and no mark. Nobody typed a stamp duty, and no nought says that there is none.
        self::assertSame('RFIX-100200300  000000004500+          '."\r\n", $this->bytesOf($this->lastDocumentOf($id)));
        self::assertSame(['txt', 'Fixture file, version 1', null], [$document['format'], $document['layout'], $document['taxonomy']]);
        self::assertSame(
            ['B2' => 'The authority\'s layout has no place for it.', 'B3' => 'The authority\'s layout has no place for it.', 'C1' => 'The authority\'s layout has no place for it.'],
            array_column(array_filter($document['validation']['left_out'], static fn (array $one): bool => $one['key'] !== 'D1'), 'why', 'key'),
        );
        self::assertContains('D1', array_column($document['validation']['left_out'], 'key'));
        // The number a tax authority gave the entity is in it, and takes the permission it takes anywhere.
        self::assertContains(ReportPackages::TAX_NUMBERS, $this->lastDocumentOf($id)->made_from['carries']);

        // A layout is used for its own form, and for nothing until it is approved.
        $other = $this->adoptedForm(with: ['code' => 'FX-2']);
        self::assertSame(['layout_of_another_form'], $this->laidOut($id, $this->adoptedLayout($other))->assertUnprocessable()->json('problems'));
        self::assertSame(['layout_not_approved'], $this->laidOut($id, $this->describedLayout($form, ['version' => '2']))->assertUnprocessable()->json('problems'));
    }

    /** The form does not ask for the number. The file begins with it all the same. */
    #[Test]
    public function a_number_only_the_layout_asks_for_is_corrected_and_the_document_is_made_again(): void
    {
        $this->entity->forceFill(['registration_number' => '100200300'])->save();
        $form = $this->adoptedForm();
        $layout = $this->adoptedLayout($form, [
            'settings' => ['characters' => 'ascii', 'line_end' => 'crlf', 'records' => [['key' => 'return', 'name' => 'Return', 'type' => '']]],
            'places' => [self::place('number', 'fact', 'entity.registration_number', 1, 12), self::place('sales', 'field', 'B1', 13, 12, ['align' => 'right', 'decimals' => 3])],
        ]);
        $this->signedPeriod($this->owner, $this->company, 'month', '2026-11-30');
        $id = $this->filledFiling($form);
        $this->laidOut($id, $layout)->assertCreated();
        $moved = fn (): bool => $this->callAs($this->owner, 'GET', self::FILINGS.'/'.$id)->assertOk()->json('data.readiness.figures_moved');

        self::assertFalse($moved());
        $this->asked($id, 'review')->assertCreated();
        $this->decided($id, 'review')->assertOk();

        $this->entity->forceFill(['registration_number' => '900800700'])->save();
        self::assertTrue($moved());
        self::assertContains('held_by_document', $this->asked($id, 'approval')->assertUnprocessable()->json('problems'));

        $this->travel(1)->minutes();
        $this->laidOut($id, $layout)->assertCreated();
        self::assertFalse($moved());
        self::assertStringStartsWith('900800700', $this->bytesOf($this->lastDocumentOf($id)));

        // A document in a table names the entity, and is held to its name.
        $this->travel(1)->minutes();
        $this->made($id)->assertCreated();
        self::assertFalse($moved());
        $this->entity->forceFill(['name' => 'Another invented name'])->save();
        self::assertTrue($moved());
    }

    /** A document that departs from the schema on record is held back. One that departs nowhere is not called valid. */
    #[Test]
    public function an_xml_file_is_held_against_the_schema_somebody_put_on_record(): void
    {
        $form = $this->adoptedForm();
        $id = $this->filledFiling($form);

        foreach (['xs:decimal' => [FilingChecks::COMPLETE, 0], 'xs:date' => [FilingChecks::INVALID, 1]] as $kind => [$outcome, $findings]) {
            $layout = $this->describedLayout($form, ['code' => 'X-'.substr($kind, 3), 'kind' => 'xml', 'settings' => ['namespaces' => [['prefix' => '', 'address' => 'urn:invented:return']]], 'places' => [
                ['key' => 'root', 'name' => 'Return', 'source' => 'nothing'],
                ['key' => 'tax', 'name' => 'OutputTax', 'source' => 'field', 'from' => 'B1', 'inside' => 'root', 'decimals' => 3],
            ]]);
            $this->callAs($this->owner, 'POST', self::LAYOUTS.'/'.$layout.'/files', ['contents' => UploadedFile::fake()->createWithContent('return.xsd', self::schemaOf($kind))])->assertCreated();
            $this->adopt($layout);
            $this->travel(1)->minutes();

            $said = $this->laidOut($id, $layout)->assertCreated()->json('data.documents.0.validation');
            self::assertSame([$outcome, FilingChecks::HELD], [$said['outcome'], $said['schema']]);
            self::assertCount($findings, $said['findings']);
            self::assertStringNotContainsString('45.000', (string) json_encode($said['findings']), 'A finding repeated a figure.');
        }
    }

    /** The form is the authority's own. A layout somebody made up for it is not. */
    #[Test]
    public function a_file_in_an_invented_layout_is_not_sent_and_its_acceptance_proves_nothing(): void
    {
        $form = $this->adoptedForm();
        $layout = $this->adoptedLayout($form, ['test_only' => true]);
        $this->signedPeriod($this->owner, $this->company, 'month', '2026-11-30');
        $id = $this->filledFiling($form);

        self::assertTrue($this->laidOut($id, $layout)->assertCreated()->json('data.documents.0.validation.invented'));
        foreach (['review', 'approval'] as $stage) {
            $this->asked($id, $stage)->assertCreated();
            $this->decided($id, $stage)->assertOk();
        }

        self::assertContains('invented_is_not_sent', array_column($this->callAs($this->owner, 'GET', self::FILINGS.'/'.$id.'/submission')->assertOk()->json('data.missing'), 'code'));

        $this->handedIn($id)->assertCreated();
        $answer = LegalDocument::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity->id, 'classification' => 'government_correspondence', 'title' => 'Answer of the fixture authority', 'title_ar' => 'رد الجهة التجريبية',
        ]);
        $submission = LegalFilingSubmission::query()->withoutGlobalScopes()->where('legal_filing_id', $id)->sole();
        $this->callAs($this->owner, 'PUT', self::FILINGS.'/submissions/'.$submission->id.'/outcome', [
            'outcome' => 'accepted', 'outcome_on' => '2026-12-10', 'source' => 'authority_evidence', 'document_id' => $answer->id,
        ])->assertOk();

        self::assertNull(LegalFormLayout::query()->findOrFail($layout)->proven_on);
        self::assertNull(LegalFormDefinition::query()->findOrFail($form)->proven_on);
    }

    // ── Helpers ───────────────────────────────────────────────────────────────────────

    /** @param  array<string, mixed>  $with */
    private function describedLayout(int $form, array $with = []): int
    {
        return (int) $this->callAs($this->owner, 'POST', self::LAYOUTS, [
            'form_definition_id' => $form, 'code' => 'FX-FILE', 'version' => '1', 'kind' => 'fixed',
            'title' => 'Fixture file', 'title_ar' => 'ملف تجريبي', 'published_at' => 'Page 9 of the fixture gazette', 'effective_from' => '2026-01-01',
            'settings' => ['characters' => 'ascii', 'line_end' => 'crlf', 'records' => [['key' => 'return', 'name' => 'Return', 'type' => 'R']]],
            'places' => self::places(), ...$with,
        ])->assertCreated()->json('data.id');
    }

    /** @param  array<string, mixed>  $with */
    private function adoptedLayout(int $form, array $with = []): int
    {
        return $this->adopt($this->describedLayout($form, $with));
    }

    private function adopt(int $layout): int
    {
        $this->callAs($this->owner, 'POST', self::LAYOUTS.'/'.$layout.'/approval')->assertCreated();
        $this->decideWaiting(LegalFormLayout::class, $layout);

        return $layout;
    }

    private function laidOut(int $filing, int $layout): TestResponse
    {
        return $this->callAs($this->owner, 'POST', self::FILINGS.'/'.$filing.'/documents', ['layout_id' => $layout]);
    }

    /** @return list<array<string, mixed>> what kind of record it is, the tax number, and the tax on sales with its sign apart */
    private static function places(): array
    {
        return [
            self::place('type', 'record_type', null, 1, 1),
            self::place('number', 'field', 'A1', 2, 15),
            self::place('sales', 'field', 'B1', 17, 12, ['align' => 'right', 'filling' => '0', 'decimals' => 2, 'mark' => 'none', 'sign' => 'apart']),
            self::place('sign', 'sign', 'B1', 29, 1, ['plus' => '+', 'minus' => '-']),
        ];
    }

    /**
     * @param  array<string, mixed>  $with
     * @return array<string, mixed>
     */
    private static function place(string $key, string $source, ?string $from, int $position, int $width, array $with = []): array
    {
        return ['key' => $key, 'name' => $key, 'source' => $source, 'from' => $from, 'record' => 'return', 'position' => $position, 'width' => $width, ...$with];
    }

    /** A schema in which the tax on sales is of this kind. */
    private static function schemaOf(string $kind): string
    {
        return <<<XML
            <?xml version="1.0" encoding="UTF-8"?>
            <xs:schema xmlns:xs="http://www.w3.org/2001/XMLSchema" targetNamespace="urn:invented:return" elementFormDefault="qualified">
              <xs:element name="Return"><xs:complexType><xs:sequence><xs:element name="OutputTax" type="{$kind}"/></xs:sequence></xs:complexType></xs:element>
            </xs:schema>
            XML;
    }
}
