<?php

declare(strict_types=1);

namespace Tests\Feature\Legal\Modules;

use App\Domain\Access\Engagement;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Documents\DocumentDisclosure;
use App\Models\AiAttachment;
use App\Models\LegalDocument;
use App\Models\ReportExport;
use App\Models\User;
use App\Providers\Legal\EvidencePackages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EngagesAnAdviser;
use Tests\Support\OpensAWorkpaper;
use Tests\Support\WorksWithComplianceModules;
use Tests\TestCase;

/** What the registers of one legal person rest on, as one file for whoever comes to check them. */
final class EvidencePackageTest extends TestCase
{
    use EngagesAnAdviser, OpensAWorkpaper, RefreshDatabase, WorksWithComplianceModules;

    private const FINGERPRINT = 'fixture evidence';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->travelTo('2026-06-15 09:00:00');
        $this->seedCompanies();
        $this->entity();
        $this->manager();
    }

    /** Sees everything the registers hold, and may take it away. */
    private function checker(): User
    {
        return $this->person('checker', [
            Permissions::LEGAL_VIEW, Permissions::REPORTS_EXPORT, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE,
        ]);
    }

    /** A requirement that was not met and then was, on a paper somebody opened. */
    private function theFile(bool $opened = true): int
    {
        $paper = $this->paper('Fixture policy', self::FINGERPRINT);

        $requirement = (int) $this->actingAs($this->manager())->postJson($this->url('compliance-requirements'), [
            'module_key' => 'insurance', 'source_class' => 'contract', 'counterparty' => 'Fixture Landlord', 'agreement_document_id' => $paper, 'title' => 'Insure the shop',
        ])->assertCreated()->json('data.id');
        $judge = fn (array $as) => $this->postJson($this->url("compliance-requirements/{$requirement}/assessments"), $as)->assertCreated();
        $judge(['outcome' => 'not_met', 'assessed_on' => '2026-06-01', 'note' => 'No policy was found']);
        $judge(['outcome' => 'met', 'assessed_on' => '2026-06-10', 'note' => 'The policy covers the shop', 'document_ids' => [$paper]]);

        if ($opened) {
            $this->opened($paper);
        }

        return $paper;
    }

    private function paper(string $title, string $content): int
    {
        return (int) $this->documentOnFile($title, file: $this->stored($content))->id;
    }

    private function opened(int $paper): void
    {
        $this->actingAs($this->manager())->get($this->url("documents/{$paper}/download"))->assertOk()->streamedContent();
    }

    private function stored(string $content): int
    {
        $path = 'legal-documents/'.hash('sha256', $content).'.pdf';
        Storage::disk('local')->put($path, $content);

        return (int) AiAttachment::query()->create([
            'legal_entity_id' => $this->entity()->id, 'user_id' => $this->manager()->id, 'company_ids' => [], 'original_name' => 'fixture.pdf',
            'mime' => 'application/pdf', 'extension' => 'pdf', 'bytes' => strlen($content), 'sha256' => hash('sha256', $content),
            'path' => $path, 'kind' => 'pdf', 'state' => AiAttachment::EXTRACTED, 'created_at' => now(),
        ])->id;
    }

    /** @return array<string, string> the files of the package, by name */
    private function package(string $language = 'en'): array
    {
        $made = $this->actingAs($this->checker())->postJson($this->url('compliance-reports/evidence-package'), [], ['X-Locale' => $language])->assertCreated();
        self::assertSame(['zip', 'completed'], [$made->json('data.format'), $made->json('data.status')]);
        $this->get($made->json('data.download_url'))->assertOk();

        return $this->filesOf((int) $made->json('data.id'));
    }

    #[Test]
    public function it_holds_what_the_page_shows_and_the_history_behind_it(): void
    {
        $this->theFile();
        // Nothing rests on this one, so who read it is not part of the evidence.
        $this->opened($this->paper('Unrelated fixture', 'unrelated'));
        $this->record('permit', 'Fixture permit', ['permit_type' => 'import_permit', 'ends_on' => '2026-07-20']);
        $this->postJson($this->url('internal-controls'), ['control_key' => 'IC-1', 'title' => 'Fixture control'])->assertCreated();
        $files = $this->package();

        $index = json_decode($files['manifest.json'], true);
        self::assertSame(['01-requirements.csv', '02-registers.csv', '03-controls.csv', '04-evidence.csv', '05-judgements.csv', '06-tests.csv', '07-openings.csv'], array_column($index['files'], 'name'));
        self::assertFalse($index['originals_included']);

        foreach ($index['files'] as $file) {
            self::assertSame(hash('sha256', $files[$file['name']]), $file['sha256'], $file['name']);

            foreach (EvidencePackages::statement() as $said) {
                self::assertStringContainsString($said, $files[$file['name']], $file['name'].' does not say what it is');
            }
        }

        // The same lines and headings as the page.
        $page = $this->actingAs($this->checker())->getJson($this->url('compliance-reports/requirements'))->assertOk();
        $row = self::rowsOf($files, '01-requirements.csv')[0];
        self::assertSame(array_column($page->json('data.columns'), 'label'), array_keys($row));
        self::assertSame(['Insure the shop', 'Met', '2026-06-10'], [$row['Requirement'], $row['Status'], $row['Assessed on']]);
        self::assertSame('Fixture permit', self::rowsOf($files, '02-registers.csv')[0]['Entry']);
        self::assertSame('Never tested', self::rowsOf($files, '03-controls.csv')[0]['Result']);

        // What a page does not hold: the judgement that no longer stands, and who opened the original.
        self::assertSame([
            ['2026-06-01', 'Insurance cover', 'Not met', 'No policy was found', '0', 'No'],
            ['2026-06-10', 'Insurance cover', 'Met', 'The policy covers the shop', '1', 'Yes'],
        ], array_map(static fn (array $one): array => [
            $one['Assessed on'], $one['Area'], $one['Result'], $one['What was found'], $one['Documents'], $one['Still stands'],
        ], self::rowsOf($files, '05-judgements.csv')));

        $opened = self::rowsOf($files, '07-openings.csv');
        self::assertCount(1, $opened);
        self::assertSame(hash('sha256', self::FINGERPRINT), $opened[0]['Fingerprint of the file handed over']);
        self::assertSame($opened[0]['Fingerprint of the file handed over'], self::rowsOf($files, '04-evidence.csv')[0]['Fingerprint of the file']);
        self::assertSame(['Fixture policy', DB::table('audit_logs')->where('action', 'legal.document.downloaded')->value('actor_label')], [$opened[0]['Document'], $opened[0]['By']]);
        self::assertStringNotContainsString(self::FINGERPRINT, implode('', $files), 'an original is in the package');
    }

    #[Test]
    public function a_test_that_failed_is_told_with_what_it_looked_at_and_what_became_of_it(): void
    {
        $send = fn (string $path, array $data, ?User $by = null) => $this->actingAs($by ?? $this->manager())->postJson($this->url($path), $data);
        $control = (int) $send('internal-controls', ['control_key' => 'IC-1', 'title' => 'Two people release a payment'])->assertCreated()->json('data.id');
        $failure = (int) $send("internal-controls/{$control}/tests", [
            'period_start' => '2026-04-01', 'period_end' => '2026-05-31', 'result' => 'ineffective', 'severity' => 'high',
            'document_ids' => [$this->paper('Payment log', 'log')], 'examined' => ['Bank letters', 'The mandate'],
        ])->assertCreated()->json('data.exceptions.0.id');
        $this->patchJson($this->url("internal-controls/exceptions/{$failure}"), ['remediation_plan' => 'Change the mandate', 'target_date' => '2026-06-30'])->assertOk();
        $second = $this->person('second', [Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_OBLIGATIONS, Permissions::LEGAL_MANAGE_DOCUMENTS]);
        $send("internal-controls/exceptions/{$failure}/closure", ['remediation_document_id' => $this->paper('New mandate', 'mandate')], $second)->assertOk();
        $files = $this->package();

        self::assertSame([[
            'Tested on' => '2026-06-15', 'Control' => 'Two people release a payment', 'Period from' => '2026-04-01', 'Period to' => '2026-05-31',
            'Result' => 'It did not work', 'By' => $this->manager()->name, 'What was looked at' => 'Bank letters; The mandate', 'Documents' => '1', 'Failure found' => 'High',
            'How it is to be put right' => 'Change the mandate', 'To be put right by' => '2026-06-30', 'Put right on' => '2026-06-15', 'Confirmed by' => $second->name,
        ]], self::rowsOf($files, '06-tests.csv'));
        self::assertSame(
            [['Payment log', 'A test of a control'], ['New mandate', 'A failure put right']],
            array_map(static fn (array $one): array => [$one['Document'], $one['Relied on for']], self::rowsOf($files, '04-evidence.csv')),
        );
    }

    #[Test]
    public function a_file_put_in_the_place_of_the_one_relied_on_shows_in_the_fingerprints(): void
    {
        $paper = $this->theFile();
        LegalDocument::query()->whereKey($paper)->update(['ai_attachment_id' => $this->stored('another file')]);
        $this->opened($paper);
        $files = $this->package();

        self::assertSame(hash('sha256', self::FINGERPRINT), self::rowsOf($files, '04-evidence.csv')[0]['Fingerprint of the file']);
        self::assertSame(
            [hash('sha256', self::FINGERPRINT), hash('sha256', 'another file')],
            array_column(self::rowsOf($files, '07-openings.csv'), 'Fingerprint of the file handed over'),
        );
    }

    /** That something is relied on and was opened belongs in the file. What it is does not, and a fingerprint would give it away. */
    #[Test]
    public function a_paper_of_a_company_they_do_not_hold_is_in_it_by_its_version_alone(): void
    {
        LegalDocument::query()->findOrFail($this->theFile())->attachment()->update(['company_ids' => json_encode([999999])]);
        $files = $this->package();
        [$relied, $opened] = [self::rowsOf($files, '04-evidence.csv')[0], self::rowsOf($files, '07-openings.csv')[0]];

        self::assertSame([DocumentDisclosure::MASK, '1', ''], [$relied['Document'], $relied['Version'], $relied['Fingerprint of the file']]);
        self::assertSame([DocumentDisclosure::MASK, '1', ''], [$opened['Document'], $opened['Version'], $opened['Fingerprint of the file handed over']]);

        foreach (['Fixture policy', hash('sha256', self::FINGERPRINT)] as $told) {
            self::assertStringNotContainsString($told, implode('', $files));
        }
    }

    #[Test]
    public function in_arabic_every_heading_is_arabic_and_an_empty_file_says_why(): void
    {
        $files = $this->package('ar');

        foreach (['01-requirements.csv' => 'المتطلب', '05-judgements.csv' => 'ما تبيَّن', '07-openings.csv' => 'بصمة الملف'] as $name => $heading) {
            self::assertStringContainsString($heading, $files[$name], $name);
        }

        foreach ([
            '01-requirements.csv' => 'لم يُدرج أي متطلب.', '02-registers.csv' => 'لم يُسجَّل أي قيد.', '03-controls.csv' => 'لم يُنشأ أي ضابط.',
            '04-evidence.csv' => 'لا يستند شيء مما هو مسجَّل هنا إلى مستند.', '05-judgements.csv' => 'لم يُقيِّم أحد أي متطلب بعد.',
            '06-tests.csv' => 'لم يُختبر أي ضابط بعد.',
            '07-openings.csv' => 'لا يستند شيء مما هو مسجَّل هنا إلى مستند.',
        ] as $name => $why) {
            self::assertStringContainsString($why, $files[$name], $name);
        }

        // Relied on and never opened is not the same as nothing to open.
        $this->theFile(opened: false);
        self::assertStringContainsString('لم يفتح أحد مستنداً أصلياً بعد.', $this->package('ar')['07-openings.csv']);
    }

    #[Test]
    public function it_is_whole_or_not_at_all_and_about_one_entity_only(): void
    {
        $neighbour = $this->entityIn($this->country(), 'Neighbour Fixture LLC');
        $this->grant($this->manager(), $neighbour);
        $this->record('permit', 'Permit next door', ['permit_type' => 'import_permit'], entity: $neighbour);
        $this->theFile();

        // Somebody who may not see a name could only be given a part, and is given nothing.
        $lesser = $this->person('lesser', [Permissions::LEGAL_VIEW, Permissions::REPORTS_EXPORT]);
        $this->actingAs($lesser)->postJson($this->url('compliance-reports/evidence-package'))->assertForbidden();
        self::assertFalse($this->getJson($this->url('compliance-reports'))->json('meta.may_package'));
        self::assertSame(0, ReportExport::query()->count());

        $this->actingAs($this->checker())->postJson($this->url('compliance-reports/evidence-package', $neighbour))->assertNotFound();
        self::assertTrue($this->getJson($this->url('compliance-reports'))->json('meta.may_package'));
        self::assertStringNotContainsString('Permit next door', implode('', $this->package()));

        // Whoever loses a grant it took loses the file.
        $made = ReportExport::query()->sole();
        $made->forceFill(['user_id' => $lesser->id])->save();
        $this->actingAs($lesser)->getJson('/api/v1/exports/download/'.$made->download_token)->assertForbidden();
    }

    #[Test]
    public function an_adviser_who_reads_all_of_it_is_offered_no_package(): void
    {
        $adviser = $this->adviserFromOutside();
        $everything = array_fill_keys(array_column(Engagement::CATEGORIES, 'column'), true);
        $this->engage($adviser, $this->entity, $everything + ['areas' => Engagement::AREAS, 'may_take_copies' => true]);
        $adviser = $adviser->fresh();
        self::assertNull(EvidencePackages::whatIsMissing($adviser), 'they hold every permission it asks for');

        self::assertFalse($this->actingAs($adviser)->getJson($this->url('compliance-reports'))->assertOk()->json('meta.may_package'));
        $this->actingAs($adviser)->postJson($this->url('compliance-reports/evidence-package'))->assertForbidden()->assertJsonPath('error', 'outside_engagement');
        self::assertSame(0, ReportExport::query()->count());
    }
}
