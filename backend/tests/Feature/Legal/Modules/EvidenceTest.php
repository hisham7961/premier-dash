<?php

declare(strict_types=1);

namespace Tests\Feature\Legal\Modules;

use App\Models\ComplianceEvidence;
use App\Models\LegalDocument;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\WorksWithComplianceModules;
use Tests\TestCase;

/** Every paper somebody relied on is in one list, whatever it was relied on for. */
final class EvidenceTest extends TestCase
{
    use RefreshDatabase;
    use WorksWithComplianceModules;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-06-15 09:00:00');
        $this->manager();
    }

    #[Test]
    public function every_paper_relied_on_is_listed_with_what_it_was_relied_on_for(): void
    {
        $papers = [];
        $paper = function (string $title) use (&$papers): int {
            $papers[$title] = hash('sha256', $title);

            return (int) $this->documentOnFile($title)->id;
        };

        $entry = $this->record('permit', 'Shop permit', ['permit_type' => 'import_permit'], ['legal_document_id' => $paper('The permit itself')]);
        $this->send("compliance-records/{$entry}/evidence", ['legal_document_id' => $paper('Receipt of the fee')])->assertCreated();

        $duty = (int) $this->send('compliance-requirements', [
            'module_key' => 'privacy', 'source_class' => 'guidance', 'title' => 'Tell customers', 'issuer' => 'Fixture body',
        ])->assertCreated()->json('data.id');
        $this->send("compliance-requirements/{$duty}/evidence", ['legal_document_id' => $paper('Draft of the notice')])->assertCreated();
        $this->send("compliance-requirements/{$duty}/assessments", [
            'outcome' => 'met', 'assessed_on' => '2026-06-14', 'note' => 'It is on the page', 'document_ids' => [$paper('The notice as published')],
        ])->assertCreated();

        $control = (int) $this->send('internal-controls', ['control_key' => 'IC-1', 'title' => 'Two people release a payment'])->assertCreated()->json('data.id');
        $failure = (int) $this->send("internal-controls/{$control}/tests", [
            'period_start' => '2026-04-01', 'period_end' => '2026-05-31', 'result' => 'ineffective', 'severity' => 'high', 'document_ids' => [$paper('Payment log')],
        ])->assertCreated()->json('data.exceptions.0.id');
        $second = $this->person('second', ['legal.view', 'legal.manage_obligations', 'legal.manage_documents']);
        $this->send("internal-controls/exceptions/{$failure}/closure", ['remediation_document_id' => $paper('New bank mandate')], $second)->assertOk();

        $this->given($paper('Portal receipt'));

        self::assertSame([
            ['Draft of the notice', 'Tell customers', 'A requirement', 'Privacy and data protection'],
            ['New bank mandate', 'Two people release a payment', 'A failure put right', 'Internal controls'],
            ['Payment log', 'Two people release a payment', 'A test of a control', 'Internal controls'],
            ['Portal receipt', 'Lost laptop', 'A notice given', 'Privacy and data protection'],
            ['Receipt of the fee', 'Shop permit', 'An entry', 'Licences and permits'],
            ['The notice as published', 'Tell customers', 'An assessment', 'Privacy and data protection'],
            ['The permit itself', 'Shop permit', 'An entry', 'Licences and permits'],
        ], array_map(static fn (array $line): array => array_slice($line, 0, 4), $this->listed()));

        // The fingerprint each file had when it was relied on, and who relied on it.
        self::assertEquals($papers, array_column($this->listed(), 4, 0));
        $by = array_column($this->listed(), 5, 0);
        self::assertSame([$second->name, $this->manager()->name], [$by['New bank mandate'], $by['Payment log']]);
    }

    #[Test]
    public function the_paper_an_entry_is_read_from_counts_as_its_document_and_is_said_once(): void
    {
        $first = (int) $this->documentOnFile('First lease')->id;
        $entry = $this->record('permit', 'Shop permit', ['permit_type' => 'import_permit'], ['legal_document_id' => $first]);
        $this->record('permit', 'Bare permit', ['permit_type' => 'import_permit']);

        self::assertSame(['Bare permit'], $this->entries('without'));
        self::assertSame(['Shop permit'], $this->entries('with'));

        $page = $this->get($this->url('compliance-records/'.$entry))->assertOk();
        self::assertSame(['First lease', []], [$page->json('data.document.title'), $page->json('data.evidence')]);

        // Naming another paper does not take back that the first was relied on.
        $second = (int) $this->documentOnFile('Second lease')->id;
        $page = $this->patchJson($this->url('compliance-records/'.$entry), ['legal_document_id' => $second])->assertOk();
        self::assertSame(['Second lease', ['First lease']], [$page->json('data.document.title'), array_column(array_column($page->json('data.evidence'), 'document'), 'title')]);

        $own = ComplianceEvidence::query()->where('legal_document_id', $second)->value('id');
        $this->deleteJson($this->url("compliance-records/{$entry}/evidence/{$own}"))->assertNotFound();
        $this->deleteJson($this->url("compliance-records/{$entry}/evidence/".$page->json('data.evidence.0.id')))->assertOk()->assertJsonPath('data.evidence', []);
    }

    #[Test]
    public function a_new_version_of_an_entry_rests_on_the_paper_it_carries_over(): void
    {
        $paper = $this->documentOnFile('Privacy policy, signed');
        $policy = $this->record('published_policy', 'Privacy policy', [
            'policy_type' => 'privacy', 'locale' => 'en', 'version_label' => '1', 'location' => 'https://shop.example.test/privacy', 'approved_by' => 'Fixture Officer', 'starts_on' => '2026-01-01',
        ], ['legal_document_id' => $paper->id]);
        // The register has a newer file by now. This entry was read from the old one, and says so.
        $paper->forceFill(['state' => LegalDocument::SUPERSEDED, 'superseded_by_id' => $this->documentOnFile('Privacy policy, signed again')->id])->save();

        $next = (int) $this->send("compliance-records/{$policy}/versions", ['fields' => ['version_label' => '2', 'starts_on' => '2026-06-01']])->assertCreated()->json('data.id');

        self::assertSame([$policy, $next], ComplianceEvidence::query()->where('legal_document_id', $paper->id)->orderBy('id')->pluck('compliance_record_id')->all());
    }

    /** Whoever replaces a paper has to know what still stands on it, and learns no name that is not theirs. */
    #[Test]
    public function the_page_of_a_paper_names_what_rests_on_it_and_only_counts_what_a_reader_may_not_open(): void
    {
        $paper = $this->documentOnFile('Trade licence');
        $entry = $this->record('permit', 'Shop permit', ['permit_type' => 'import_permit'], ['legal_document_id' => $paper->id]);
        $asked = (int) $this->send('compliance-requirements', [
            'module_key' => 'banking_kyc', 'source_class' => 'guidance', 'title' => 'Tell the bank who owns it', 'issuer' => 'Fixture body',
        ])->assertCreated()->json('data.id');
        $this->send("compliance-requirements/{$asked}/evidence", ['legal_document_id' => $paper->id])->assertCreated();

        $rests = fn (User $reader, int $id): array => $this->actingAs($reader)->getJson($this->url('documents/'.$id))->assertOk()->json('data.relied_on_for');

        $all = $rests($this->manager(), $paper->id);
        self::assertEqualsCanonicalizing(['Shop permit', 'Tell the bank who owns it'], array_column($all['entries'], 'title'));
        self::assertSame(0, $all['withheld']);

        $fewer = $rests($this->reader(), $paper->id);
        self::assertSame(['Shop permit'], array_column($fewer['entries'], 'title'));
        self::assertStringContainsString("/records/{$entry}", (string) $fewer['entries'][0]['page']);
        self::assertSame(1, $fewer['withheld']);
        self::assertStringNotContainsString('bank', (string) json_encode($fewer));

        // What rests on the version before is on the page of the new one, which nothing was judged on yet.
        $next = $this->documentOnFile('Trade licence, renewed');
        $next->forceFill(['version' => 2, 'supersedes_id' => $paper->id])->save();
        $paper->forceFill(['state' => LegalDocument::SUPERSEDED, 'superseded_by_id' => $next->id])->save();
        self::assertSame([[$paper->id, 1]], array_map(static fn (array $one): array => [$one['document_id'], $one['version']], $rests($this->reader(), $next->id)['entries']));
        self::assertSame(['entries' => [], 'withheld' => 0], $rests($this->reader(), $this->documentOnFile('Another paper')->id));
    }

    #[Test]
    public function a_page_opens_however_many_papers_are_behind_it(): void
    {
        $two = [(int) $this->documentOnFile('One')->id, (int) $this->documentOnFile('Two')->id];

        $duty = (int) $this->send('compliance-requirements', [
            'module_key' => 'privacy', 'source_class' => 'guidance', 'title' => 'Tell customers', 'issuer' => 'Fixture body',
        ])->assertCreated()->json('data.id');
        $flow = (int) $this->send('compliance-workflows', [
            'title' => 'Quarter end', 'module_key' => 'internal_controls', 'steps' => [['title' => 'Reconcile', 'evidence_wanted' => 'The ledger']],
        ])->assertCreated()->json('data.id');
        $step = (int) $this->send("compliance-workflows/{$flow}/runs", [])->assertCreated()->json('data.steps.0.id');

        foreach ($two as $paper) {
            $duties = $this->send("compliance-requirements/{$duty}/evidence", ['legal_document_id' => $paper])->assertCreated();
            $steps = $this->send("compliance-workflows/run-steps/{$step}/evidence", ['legal_document_id' => $paper])->assertCreated();
        }

        $judged = $this->send("compliance-requirements/{$duty}/assessments", [
            'outcome' => 'met', 'assessed_on' => '2026-06-14', 'note' => 'Both are on the page', 'document_ids' => $two,
        ])->assertCreated();

        self::assertCount(2, $duties->json('data.evidence'));
        self::assertCount(2, $steps->json('data.steps.0.evidence'));
        self::assertCount(2, $judged->json('data.assessments.0.evidence'));
    }

    // ── Helpers ─────────────────────────────────────────────────────────────────────────────

    private function send(string $path, array $payload, ?User $by = null): TestResponse
    {
        return $this->actingAs($by ?? $this->manager())->postJson($this->url($path), $payload);
    }

    /** A notice somebody else approved and a person gave, with the paper that shows it. */
    private function given(int $proof): void
    {
        $breach = $this->record('breach', 'Lost laptop', ['detected_at' => '2026-06-10T08:00:00+00:00', 'aware_at' => '2026-06-12T06:00:00+00:00']);
        $notice = (int) $this->send("compliance-records/{$breach}/notices", [
            'purpose' => 'authority_notice', 'language' => 'en', 'recipient' => 'Fixture Data Office', 'body' => 'A laptop was lost.',
        ])->assertCreated()->json('data.id');
        $this->approve($this->send("compliance-notices/{$notice}/approval-request", [])->assertCreated()->json('data.approval.id'));
        $this->travel(1)->hours();
        $this->send("compliance-notices/{$notice}/handover", [
            'given_at' => now()->toIso8601String(), 'given_by_name' => 'A Lawyer', 'given_how' => 'official_portal', 'proof_document_id' => $proof,
        ])->assertOk();
    }

    /** @return list<list<string>> the evidence report, by the name of the paper */
    private function listed(): array
    {
        $columns = ['document', 'supports', 'supports_a', 'module', 'sha256', 'linked_by'];
        $answer = $this->actingAs($this->manager())->getJson($this->url('compliance-reports/evidence').'?'.http_build_query(['columns' => $columns]))->assertOk();
        $order = array_flip(array_column($answer->json('data.columns'), 'key'));

        return collect($answer->json('data.rows'))
            ->map(static fn (array $row): array => array_map(static fn (string $key): string => is_array($row[$order[$key]]) ? $row[$order[$key]]['en'] : (string) $row[$order[$key]], $columns))
            ->sortBy(0)->values()->all();
    }

    /** @return list<string> the entries a report lists with documents, or without any */
    private function entries(string $documents): array
    {
        return array_column(array_column($this->actingAs($this->manager())->getJson($this->url('compliance-reports/registers').'?'.http_build_query([
            'columns' => ['label'], 'documents' => $documents,
        ]))->assertOk()->json('data.rows'), 0), 'en');
    }
}
