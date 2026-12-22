<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Legal\Filings\FilingApproval;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Tax\RateBasis;
use App\Domain\Legal\Tax\TaxType;
use App\Models\Approval;
use App\Models\Jurisdiction;
use App\Models\LegalAuthority;
use App\Models\LegalEntity;
use App\Models\LegalFiling;
use App\Models\LegalFilingArtifact;
use App\Models\LegalFormDefinition;
use App\Models\LegalObligation;
use App\Models\LegalTaxonomy;
use App\Models\ReportExport;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

/**
 * One entity with November's books, two approved rates, an authority and a duty to file with it.
 *
 * The place, the authority, its form, its taxonomy and every rate are made up. Whatever a person
 * would do is done through the wire, so a filing in one of these tests got where it is the way a
 * real one does.
 */
trait PreparesFilings
{
    use ClosesBooks;
    use KeepsBooks;
    use RunsATaxLedger;
    use SupersedesAnApprovedRule;

    private const FILINGS = '/api/v1/legal/filings';

    /** Nobody can own this address, so nothing in a test can point at a real one. */
    private const NAMESPACE = 'http://taxonomy.example.invalid/2026';

    private const ENTRY = 'http://taxonomy.example.invalid/2026/return.xsd';

    private User $owner;

    private LegalAuthority $authority;

    private LegalObligation $duty;

    private function seedAFilingDesk(): void
    {
        Storage::fake((string) config('premier.exports.disk'));
        // Printing a page takes a browser. That has a test of its own.
        config(['premier.exports.chromium_binary' => '/nonexistent']);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00:00', 'Asia/Kuwait'));

        $this->seedPermissions();
        [, $this->company] = $this->seedCompanies();
        $this->owner = $this->userWithEverything([(int) $this->company->id]);
        $this->contextFor($this->owner);

        $this->jurisdiction = $this->placeCalled('ZZ', 'country', 'Fixtureland', 'بلاد التجربة');
        $this->entity = $this->anEntityOwning($this->company);
        $this->entity->forceFill(['tax_identification_number' => 'FIX-100200300'])->save();
        $this->authority = $this->authorityIn($this->jurisdiction);
        $this->duty = $this->dutyIn($this->jurisdiction);

        $this->openBook($this->company);
        $this->booksRead($this->company, '2026-12-09 22:00:00');
        // Sold 1,000 and took 100 back; bought 300. Tax at five in every hundred throughout.
        $this->document($this->company, '2026-11-05', '1000.000', '50.000');
        $this->document($this->company, '2026-11-20', '100.000', '5.000', 'out_refund');
        $this->document($this->company, '2026-11-12', '300.000', '15.000', 'in_invoice');

        // 45 on the sales, and two fifths of the 15 comes back: 39 to pay.
        $this->rate('vat.standard', ['rate' => '5', 'unit' => 'percent', 'tax' => TaxType::VAT], publish: false);
        $this->rate('vat.recovery', ['rate' => '40', 'unit' => 'percent', 'tax' => TaxType::VAT, 'basis' => RateBasis::INPUT_TAX], publish: true);
    }

    /** @param  array<string, string>  $outcome */
    private function rate(string $key, array $outcome, bool $publish): void
    {
        $this->approvedRule($this->jurisdiction, RuleOutcome::RATE, $outcome, key: $key, packCode: 'FIX.vat', publish: $publish);
    }

    private function placeCalled(string $code, string $level, string $name, string $nameAr, ?Jurisdiction $under = null): Jurisdiction
    {
        return Jurisdiction::query()->create([
            'code' => $code, 'level' => $level, 'country_code' => 'ZZ', 'parent_id' => $under?->id,
            'name' => $name, 'name_ar' => $nameAr, 'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]);
    }

    private function authorityIn(Jurisdiction $place, string $code = 'FTA', string $name = 'Fixture Tax Authority'): LegalAuthority
    {
        return LegalAuthority::query()->create([
            'jurisdiction_id' => $place->id, 'code' => $code, 'kind' => 'tax', 'name' => $name, 'name_ar' => 'هيئة الضرائب التجريبية',
        ]);
    }

    private function dutyIn(Jurisdiction $place, ?LegalEntity $of = null, string $from = '2026-11-01', string $to = '2026-11-30', string $applies = 'yes'): LegalObligation
    {
        static $sequence = 0;

        return LegalObligation::query()->withoutGlobalScopes()->create([
            'legal_entity_id' => ($of ?? $this->entity)->id, 'jurisdiction_id' => $place->id,
            'obligation_key' => 'fixture.return.'.++$sequence, 'topic' => 'value_added_tax',
            'recurrence' => 'periodic', 'period_key' => substr($from, 0, 7), 'period_start' => $from, 'period_end' => $to,
            'origin' => LegalObligation::MANUAL, 'manual_provenance' => 'Written for this test.',
            'applicability' => $applies, 'compliance_status' => LegalObligation::UNKNOWN,
            'lifecycle_state' => LegalObligation::DRAFT, 'determined_at' => now(),
        ]);
    }

    // ── The authority's form ──────────────────────────────────────────────────────────

    /**
     * @param  list<array<string, mixed>>  $more
     * @return list<array<string, mixed>>
     */
    private function fields(array $more = []): array
    {
        $field = static fn (string $key, string $label, string $labelAr, string $type, string $source, ?string $from): array => [
            'key' => $key, 'label' => $label, 'label_ar' => $labelAr, 'type' => $type, 'source' => $source, 'from' => $from, 'required' => true,
        ];

        return [
            $field('A1', 'Tax number', 'الرقم الضريبي', 'text', 'fact', 'entity.tax_identification_number'),
            $field('B1', 'Tax on sales', 'الضريبة على المبيعات', 'money', 'figure', 'vat_return.output_tax'),
            $field('B2', 'Tax on purchases', 'الضريبة على المشتريات', 'money', 'figure', 'vat_return.input_tax'),
            $field('B3', 'Net tax', 'صافي الضريبة', 'money', 'figure', 'vat_return.net_tax'),
            $field('C1', 'Declared by', 'المُقِرّ', 'text', 'answer', null),
            ...$more,
        ];
    }

    /**
     * @param  list<array<string, mixed>>|null  $fields
     * @param  array<string, mixed>  $with
     */
    private function describedForm(?array $fields = null, array $with = []): int
    {
        return (int) $this->callAs($this->owner, 'POST', '/api/v1/legal/filing-forms', [
            'authority_id' => $this->authority->id, 'code' => 'FX-1', 'version' => '2026.1',
            'title' => 'Fixture return', 'title_ar' => 'إقرار تجريبي', 'published_at' => 'Page 3 of the fixture gazette',
            'effective_from' => '2026-01-01', 'fields' => $fields ?? $this->fields(), ...$with,
        ])->assertCreated()->json('data.id');
    }

    /**
     * @param  list<array<string, mixed>>|null  $fields
     * @param  array<string, mixed>  $with
     */
    private function adoptedForm(?array $fields = null, array $with = []): int
    {
        $id = $this->describedForm($fields, $with);
        $this->callAs($this->owner, 'POST', '/api/v1/legal/filing-forms/'.$id.'/approval')->assertCreated();
        $this->decideWaiting(LegalFormDefinition::class, $id);

        return $id;
    }

    /** On the page where everything else that waits is decided. */
    private function decideWaiting(string $kind, int $id): TestResponse
    {
        $waiting = $this->waitingOn($kind, $id);

        return $this->callAs($this->owner, 'POST', '/api/v1/legal/approvals/'.$waiting->id.'/approval', [
            'seen_digest' => $waiting->payload_digest, 'qualification' => 'Tax agent',
        ])->assertOk();
    }

    private function waitingOn(string $kind, int $id): Approval
    {
        return Approval::query()->withoutGlobalScopes()
            ->where('subject_type', $kind)->where('subject_id', $id)->where('status', Approval::PENDING)->sole();
    }

    // ── The authority's taxonomy ──────────────────────────────────────────────────────

    /** @param  array<string, mixed>  $with */
    private function describedTaxonomy(array $with = [], ?string $schema = null, ?string $sums = null): int
    {
        $id = (int) $this->callAs($this->owner, 'POST', '/api/v1/legal/taxonomies', [
            'authority_id' => $this->authority->id, 'code' => 'FX-TAX', 'version' => '2026',
            'title' => 'Fixture taxonomy', 'title_ar' => 'تصنيف تجريبي', 'published_at' => 'The fixture gazette',
            'entry_point' => self::ENTRY, 'effective_from' => '2026-01-01', ...$with,
        ])->assertCreated()->json('data.id');

        foreach (['return.xsd' => $schema ?? self::schema(), 'return-cal.xml' => $sums ?? self::sums()] as $name => $contents) {
            $this->callAs($this->owner, 'POST', '/api/v1/legal/taxonomies/'.$id.'/parts', [
                'contents' => UploadedFile::fake()->createWithContent($name, $contents),
            ])->assertCreated();
        }

        return $id;
    }

    /** @param  array<string, mixed>  $with */
    private function mapped(int $taxonomy, string $figure, string $concept, array $with = []): TestResponse
    {
        return $this->callAs($this->owner, 'PUT', '/api/v1/legal/taxonomies/'.$taxonomy.'/mappings', [
            'figure' => $figure, 'concept_namespace' => self::NAMESPACE, 'concept_name' => $concept, 'decimals' => '3',
            'entity_scheme' => 'http://identifiers.example.invalid', 'entity_identifier' => 'tax_identification_number', ...$with,
        ]);
    }

    /** With every amount on the form mapped, and approved. @param  array<string, mixed>  $with */
    private function adoptedTaxonomy(array $with = [], ?string $sums = null): int
    {
        $id = $this->describedTaxonomy($with, sums: $sums);

        foreach (['output_tax' => 'OutputTax', 'input_tax' => 'InputTax', 'net_tax' => 'NetTax'] as $figure => $concept) {
            $this->mapped($id, 'vat_return.'.$figure, $concept)->assertOk();
        }

        $this->mapped($id, 'entity.tax_identification_number', 'TaxNumber', ['decimals' => null])->assertOk();
        $this->callAs($this->owner, 'POST', '/api/v1/legal/taxonomies/'.$id.'/approval')->assertCreated();
        $this->decideWaiting(LegalTaxonomy::class, $id);

        return $id;
    }

    private static function schema(): string
    {
        $concept = static fn (string $name, string $type, string $period, string $more = ''): string => sprintf(
            '<xs:element name="%1$s" id="fx_%1$s" type="%2$s" substitutionGroup="xbrli:item" xbrli:periodType="%3$s" nillable="true"%4$s/>',
            $name, $type, $period, $more,
        );

        return '<?xml version="1.0" encoding="UTF-8"?>'
            .'<xs:schema xmlns:xs="http://www.w3.org/2001/XMLSchema" xmlns:xbrli="http://www.xbrl.org/2003/instance" xmlns:fx="'.self::NAMESPACE.'" targetNamespace="'.self::NAMESPACE.'" elementFormDefault="qualified">'
            // One type derived from another, as every real taxonomy has them.
            .'<xs:complexType name="taxAmount"><xs:simpleContent><xs:restriction base="xbrli:monetaryItemType"/></xs:simpleContent></xs:complexType>'
            .$concept('ReturnHeading', 'xbrli:stringItemType', 'duration', ' abstract="true"')
            .$concept('OutputTax', 'fx:taxAmount', 'duration')
            .$concept('InputTax', 'xbrli:monetaryItemType', 'duration')
            .$concept('NetTax', 'xbrli:monetaryItemType', 'duration')
            .$concept('TaxOwed', 'xbrli:monetaryItemType', 'instant')
            .$concept('TaxNumber', 'xbrli:stringItemType', 'duration')
            .'</xs:schema>';
    }

    /** What the net is made of: output less input, unless a test says otherwise. */
    private static function sums(string $input = '-1'): string
    {
        $place = static fn (string $name): string => '<link:loc xlink:type="locator" xlink:href="return.xsd#fx_'.$name.'" xlink:label="'.$name.'"/>';
        $arc = static fn (string $part, string $weight): string => '<link:calculationArc xlink:type="arc" xlink:arcrole="http://www.xbrl.org/2003/arcrole/summation-item" xlink:from="NetTax" xlink:to="'.$part.'" order="1" weight="'.$weight.'"/>';

        return '<?xml version="1.0" encoding="UTF-8"?>'
            .'<link:linkbase xmlns:link="http://www.xbrl.org/2003/linkbase" xmlns:xlink="http://www.w3.org/1999/xlink">'
            .'<link:calculationLink xlink:type="extended" xlink:role="http://www.xbrl.org/2003/role/link">'
            .$place('NetTax').$place('OutputTax').$place('InputTax').$arc('OutputTax', '1').$arc('InputTax', $input)
            .'</link:calculationLink></link:linkbase>';
    }

    // ── A filing ──────────────────────────────────────────────────────────────────────

    /** @param  array<string, mixed>  $with */
    private function opening(array $with = [], ?User $by = null): TestResponse
    {
        return $this->callAs($by ?? $this->owner, 'POST', self::FILINGS, [
            'legal_obligation_id' => $this->duty->id, 'authority_id' => $this->authority->id, ...$with,
        ]);
    }

    /** On the fixture form, with the one field a person fills in filled in. */
    private function filledFiling(?int $form = null): int
    {
        $id = (int) $this->opening(['form_definition_id' => $form ?? $this->adoptedForm()])->assertCreated()->json('data.id');
        $this->callAs($this->owner, 'PUT', self::FILINGS.'/'.$id.'/answers', ['answers' => ['C1' => 'Fixture Accountant']])->assertOk();

        return $id;
    }

    private function made(int $filing, string $format = 'csv', ?int $taxonomy = null, string $locale = 'en'): TestResponse
    {
        return $this->callAs($this->owner, 'POST', self::FILINGS.'/'.$filing.'/documents?locale='.$locale, array_filter([
            'format' => $format, 'taxonomy_id' => $taxonomy,
        ]));
    }

    private function asked(int $filing, string $stage): TestResponse
    {
        return $this->callAs($this->owner, 'POST', self::FILINGS.'/'.$filing.'/'.$stage);
    }

    /** @param  array<string, mixed>  $with */
    private function decided(int $filing, string $stage, array $with = [], ?User $by = null): TestResponse
    {
        return $this->callAs($by ?? $this->owner, 'POST', self::FILINGS.'/'.$filing.'/'.$stage.'/decision', [
            'decision' => 'approve', 'qualification' => 'Tax agent',
            'seen_digest' => FilingApproval::waiting(LegalFiling::query()->withoutGlobalScopes()->findOrFail($filing))?->payload_digest ?? str_repeat('0', 64),
            ...$with,
        ]);
    }

    private function reviewedFiling(?int $form = null): int
    {
        $id = $this->filledFiling($form);
        $this->made($id)->assertCreated();
        $this->asked($id, 'review')->assertCreated();
        $this->decided($id, 'review')->assertOk();

        return $id;
    }

    /** November closed and signed, and the filing reviewed and approved on its document. */
    private function approvedFiling(?int $form = null): int
    {
        $this->signedPeriod($this->owner, $this->company, 'month', '2026-11-30');
        $id = $this->reviewedFiling($form);
        $this->asked($id, 'approval')->assertCreated();
        $this->decided($id, 'approval')->assertOk();

        return $id;
    }

    /** @param  array<string, mixed>  $with */
    private function handedIn(int $filing, array $with = []): TestResponse
    {
        return $this->callAs($this->owner, 'POST', self::FILINGS.'/'.$filing.'/submissions', [
            'submitted_at' => '2026-12-10T08:30:00+03:00', 'submission_reference' => 'FX-REF-77', ...$with,
        ]);
    }

    /** @return array<string, mixed> */
    private function filingSeenBy(User $reader, int $filing): array
    {
        return $this->callAs($reader, 'GET', self::FILINGS.'/'.$filing)->assertOk()->json('data');
    }

    private function statusOf(int $filing): string
    {
        return (string) LegalFiling::query()->withoutGlobalScopes()->findOrFail($filing)->status;
    }

    private function lastDocumentOf(int $filing): LegalFilingArtifact
    {
        return LegalFilingArtifact::query()->withoutGlobalScopes()->where('legal_filing_id', $filing)->latest('id')->firstOrFail();
    }

    private function exportOf(LegalFilingArtifact $document): ReportExport
    {
        return ReportExport::query()->withoutGlobalScopes()->findOrFail($document->report_export_id);
    }

    private function bytesOf(LegalFilingArtifact $document): string
    {
        return (string) Storage::disk((string) config('premier.exports.disk'))->get((string) $this->exportOf($document)->file_path);
    }
}
