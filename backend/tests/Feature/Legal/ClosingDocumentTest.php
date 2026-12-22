<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Ai\Attachments\Scanning\FileScanner;
use App\Domain\Ai\Attachments\Scanning\ScanVerdict;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Closing\ClosingLifecycle;
use App\Domain\Legal\Closing\ClosingReadiness;
use App\Domain\Legal\Closing\ClosingScope;
use App\Models\AiAttachment;
use App\Models\Approval;
use App\Models\AuditLog;
use App\Models\ClosingDocument;
use App\Models\ClosingPeriod;
use App\Models\Company;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The files that support a close: who may put one there, who may open it, and what somebody who no
 * longer may is told.
 */
final class ClosingDocumentTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/v1/legal/closing/';

    private Company $company;

    private Company $other;

    private User $closer;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->seedPermissions();
        [, $this->company, $this->other] = $this->seedCompanies();
        $this->closer = $this->userWith(
            [Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_OBLIGATIONS, Permissions::FINANCE_VIEW],
            [(int) $this->company->id],
        );
    }

    #[Test]
    public function a_file_is_kept_with_the_step_it_supports_and_given_back_unchanged(): void
    {
        $period = $this->november();
        $bytes = "Bank confirmation letter\nBalance agreed";

        $row = $this->attach($period, 'confirmation.txt', $bytes, 'bank_and_cash_reconciled')->assertCreated()->json('data');

        self::assertSame('confirmation.txt', $row['name']);
        self::assertSame('bank_and_cash_reconciled', $row['item_key']);
        self::assertSame(hash('sha256', $bytes), $row['sha256']);
        self::assertSame($this->closer->name, $row['attached_by']);

        $listed = $this->actingAs($this->closer)->getJson(self::URL.'periods/'.$period.'/documents')->assertOk()->json('data');
        self::assertSame([$row['id']], array_column($listed, 'id'));

        $download = $this->actingAs($this->closer)->get(self::URL.'documents/'.$row['id'].'/download')->assertOk();
        self::assertSame($bytes, $download->streamedContent());

        self::assertSame(1, AuditLog::query()->where('action', 'legal.closing_document_attached')->where('company_id', $this->company->id)->count());
        self::assertSame(1, AuditLog::query()->where('action', 'legal.closing_document_downloaded')->where('company_id', $this->company->id)->count());
    }

    #[Test]
    public function a_kind_of_file_that_is_not_taken_is_refused_by_name(): void
    {
        $period = $this->november();

        $refusal = $this->attach($period, 'macro.exe', 'MZ')->assertStatus(422)->json();

        self::assertStringContainsString('.exe', (string) json_encode($refusal, JSON_UNESCAPED_SLASHES));
        self::assertSame(0, ClosingDocument::query()->withoutGlobalScopes()->count());
        self::assertSame(0, AiAttachment::query()->count());
    }

    #[Test]
    public function a_step_this_period_does_not_have_takes_no_file(): void
    {
        $this->attach($this->november(), 'a.txt', 'text', 'stock_count_recorded')
            ->assertStatus(422)->assertJsonPath('problems', ['unknown:item_key']);

        self::assertSame(0, AiAttachment::query()->count(), 'nothing is stored for a refused upload');
    }

    /**
     * Whoever attached a file and has since lost the company is told it is withheld. Not what it is
     * called, and not which of their grants went: telling the two apart is telling something.
     */
    #[Test]
    public function somebody_who_lost_access_is_told_only_that_it_is_withheld(): void
    {
        $period = $this->november();
        $id = $this->attach($period, 'Severance for A Person.txt', 'text')->assertCreated()->json('data.id');

        $this->closer->permissionOverrides()->detach(Permission::query()->where('key', Permissions::FINANCE_VIEW)->pluck('id')->all());
        $withoutTheGrant = $this->as($this->closer)->getJson(self::URL.'documents/'.$id)->assertForbidden()->json('data');

        $this->closer->companies()->sync([(int) $this->other->id]);
        $withoutTheCompany = $this->as($this->closer)->getJson(self::URL.'documents/'.$id)->assertForbidden();

        self::assertSame($withoutTheGrant, $withoutTheCompany->json('data'));
        self::assertTrue($withoutTheGrant['withheld']);
        self::assertSame(['id', 'reason', 'reason_ar', 'state', 'withheld'], collect($withoutTheGrant)->keys()->sort()->values()->all());
        self::assertStringNotContainsString('Severance', (string) $withoutTheCompany->getContent());

        $this->as($this->closer)->get(self::URL.'documents/'.$id.'/download')->assertForbidden();
        self::assertSame(0, AuditLog::query()->where('action', 'legal.closing_document_downloaded')->count());
    }

    /** Somebody who never had anything to do with it learns nothing at all. */
    #[Test]
    public function a_stranger_is_not_told_that_the_file_exists(): void
    {
        $period = $this->november();
        $id = $this->attach($period, 'a.txt', 'text')->assertCreated()->json('data.id');
        $stranger = $this->userWith(
            [Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_OBLIGATIONS, Permissions::FINANCE_VIEW],
            [(int) $this->other->id],
        );

        foreach (['documents/'.$id, 'documents/'.$id.'/download', 'periods/'.$period.'/documents', 'documents/999999'] as $path) {
            $this->as($stranger)->getJson(self::URL.$path)->assertNotFound();
        }

        $this->as($stranger)->deleteJson(self::URL.'documents/'.$id)->assertNotFound();
        $this->as($stranger)->post(self::URL.'periods/'.$period.'/documents', ['file' => UploadedFile::fake()->createWithContent('b.txt', 'x')], ['Accept' => 'application/json'])->assertNotFound();
    }

    /** The photograph of a receipt is the receipt, whether or not anything can read it. */
    #[Test]
    public function a_photograph_is_taken_and_the_form_is_told_so(): void
    {
        $period = $this->november();
        $photo = UploadedFile::fake()->image('receipt.jpg', 40, 40);
        $arrived = (string) file_get_contents($photo->getRealPath());

        $accepted = $this->actingAs($this->closer)->getJson(self::URL.'catalogue')->assertOk()->json('meta.accepted_extensions');
        self::assertContains('jpg', $accepted);
        self::assertNotContains('xlsm', $accepted);

        $id = $this->actingAs($this->closer)
            ->post(self::URL.'periods/'.$period.'/documents', ['file' => $photo], ['Accept' => 'application/json'])
            ->assertCreated()->json('data.id');

        self::assertSame($arrived, $this->actingAs($this->closer)->get(self::URL.'documents/'.$id.'/download')->assertOk()->streamedContent());
    }

    /** What lies on the disk is sealed, and a file that is no longer the one that arrived stays there. */
    #[Test]
    public function the_stored_copy_is_sealed_and_an_altered_one_is_not_handed_over(): void
    {
        $id = $this->attach($this->november(), 'confirmation.txt', 'Balance agreed')->assertCreated()->json('data.id');
        $path = (string) AiAttachment::query()->sole()->path;
        $stored = (string) Storage::disk('local')->get($path);

        self::assertStringNotContainsString('Balance agreed', $stored);

        Storage::disk('local')->put($path, substr_replace($stored, 'AAAA', 40, 4));

        $this->actingAs($this->closer)->getJson(self::URL.'documents/'.$id.'/download')
            ->assertStatus(409)->assertJsonPath('problems', ['integrity:seal_broken']);

        self::assertSame(1, AuditLog::query()->where('action', 'legal.closing_document_altered')->where('company_id', $this->company->id)->count());
        self::assertSame(0, AuditLog::query()->where('action', 'legal.closing_document_downloaded')->count());
    }

    /** A file that a scan objects to is listed, so that somebody asks for it again, and stays shut. */
    #[Test]
    public function a_file_that_a_scan_set_aside_is_listed_and_never_handed_over(): void
    {
        $this->app->bind(FileScanner::class, static fn (): FileScanner => new class implements FileScanner
        {
            public function scan(string $path): ScanVerdict
            {
                return ScanVerdict::quarantined('test-scanner', 'Example-Finding');
            }
        });
        $period = $this->november();

        $row = $this->attach($period, 'statement.txt', 'text')->assertCreated()->json('data');
        self::assertTrue($row['set_aside']);

        $refusal = $this->actingAs($this->closer)->getJson(self::URL.'documents/'.$row['id'].'/download')
            ->assertStatus(409)->assertJsonPath('problems', ['quarantined:file'])->json();
        self::assertNotSame('', $refusal['message_ar']);
        self::assertSame(0, AuditLog::query()->whereIn('action', ['legal.closing_document_downloaded', 'legal.closing_document_altered'])->count());
    }

    /** A colleague inside the company who may not read figures sees that there is a file. */
    #[Test]
    public function a_reader_without_the_figures_sees_that_something_is_there(): void
    {
        $period = $this->november();
        $this->attach($period, 'Severance.txt', 'text')->assertCreated();
        $reader = $this->userWith([Permissions::LEGAL_VIEW], [(int) $this->company->id]);

        $listed = $this->as($reader)->getJson(self::URL.'periods/'.$period.'/documents')->assertOk();

        self::assertTrue($listed->json('data.0.withheld'));
        self::assertStringNotContainsString('Severance', (string) $listed->getContent());
    }

    #[Test]
    public function a_signed_period_keeps_the_files_it_was_signed_with(): void
    {
        $period = $this->november();
        $id = $this->attach($period, 'a.txt', 'text')->assertCreated()->json('data.id');

        $this->actingAs($this->closer)->deleteJson(self::URL.'documents/'.$id)->assertOk();
        self::assertSame(0, AiAttachment::query()->count(), 'the bytes go with the row');

        $id = $this->attach($period, 'b.txt', 'text')->assertCreated()->json('data.id');
        $this->standInForAStandingApproval($period);

        $this->attach($period, 'c.txt', 'late')->assertStatus(422)->assertJsonPath('problems', ['period_is_approved']);
        $this->actingAs($this->closer)->deleteJson(self::URL.'documents/'.$id)->assertStatus(422)->assertJsonPath('problems', ['period_is_approved']);
        self::assertSame(1, ClosingDocument::query()->withoutGlobalScopes()->count());
    }

    // ── Fixtures ──────────────────────────────────────────────────────────────────────

    private function november(): int
    {
        return (int) $this->actingAs($this->closer)->postJson(self::URL.'periods', [
            'company_id' => $this->company->id, 'scope' => ClosingScope::MONTH, 'as_of' => '2026-11-15',
        ])->assertCreated()->json('data.id');
    }

    private function attach(int $period, string $name, string $bytes, ?string $item = null): TestResponse
    {
        return $this->actingAs($this->closer)->post(self::URL.'periods/'.$period.'/documents', array_filter([
            'file' => UploadedFile::fake()->createWithContent($name, $bytes),
            'item_key' => $item,
        ]), ['Accept' => 'application/json']);
    }

    /** The user as the next request finds them, with nothing remembered from the last one. */
    private function as(User $user): self
    {
        $this->app['auth']->forgetGuards();
        $fresh = User::query()->findOrFail($user->id);

        return $this->actingAs($fresh);
    }

    /** An approved period whose approval binds the state it is in, without the two signatures. */
    private function standInForAStandingApproval(int $id): void
    {
        $period = ClosingPeriod::query()->withoutGlobalScopes()->findOrFail($id);
        $this->contextFor($this->closer);
        $fingerprint = app(ClosingReadiness::class)->for($period)['source_fingerprint'];

        Approval::query()->create([
            'operation' => ApprovalOperation::CLOSING_APPROVE,
            'subject_type' => $period->approvalSubjectType(),
            'subject_id' => $id,
            'subject_version' => $fingerprint,
            'scope_kind' => Approval::SCOPE_COMPANY,
            'company_id' => $this->company->id,
            'payload' => ['fixture' => true],
            'payload_digest' => str_repeat('a', 64),
            'status' => Approval::APPROVED,
            'requested_by' => $this->closer->id,
            'requested_at' => now(),
            'decided_by' => $this->closer->id,
            'decided_at' => now(),
        ]);
        $period->forceFill(['status' => ClosingLifecycle::APPROVED])->save();
    }
}
