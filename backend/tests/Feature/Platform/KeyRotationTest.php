<?php

declare(strict_types=1);

namespace Tests\Feature\Platform;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\AuditTrail;
use App\Domain\Access\AuditTrailCheck;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Modules\Notices\ComplianceNotices;
use App\Domain\Legal\Modules\Notices\NoticeVocabulary;
use App\Domain\Legal\Modules\Records\RecordDecision;
use App\Domain\Legal\Modules\Records\RecordVocabulary;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Status\EvaluationReplay;
use App\Domain\Platform\EncryptedAtRest;
use App\Domain\Support\KeptFile;
use App\Jobs\ReevaluateLegalEntity;
use App\Models\AiAttachment;
use App\Models\Approval;
use App\Models\AppSetting;
use App\Models\AuditLog;
use App\Models\ComplianceNotice;
use App\Models\ComplianceRecord;
use App\Models\LegalMonitoringRun;
use App\Models\LegalObligationEvaluation;
use App\Models\OdooConnection;
use App\Models\PlatformIntegration;
use App\Models\Product;
use App\Models\ProductAdverseEvent;
use App\Models\ProductAdverseEventChange;
use App\Models\ReportExport;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsAnApprovedRule;
use Tests\Support\LegalRuleHarness;
use Tests\TestCase;

/**
 * What the platform keeps encrypted, and that the key it is encrypted with can be replaced.
 */
final class KeyRotationTest extends TestCase
{
    use BuildsAnApprovedRule;
    use LegalRuleHarness;
    use RefreshDatabase;

    private const PAPER = "%PDF-1.4\nAn invented agreement with an invented supplier.";

    private const RETURN = "Box,Amount\nInvented sales,1000.000\n";

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->travelTo('2026-12-20 09:00:00');
    }

    // ------------------------------------------------------------------ the list

    #[Test]
    public function whatever_is_encrypted_is_on_the_list_a_new_key_is_brought_to(): void
    {
        $listed = EncryptedAtRest::COLUMNS + EncryptedAtRest::KEPT_AS_WRITTEN;

        foreach ($listed as $table => $columns) {
            self::assertTrue(Schema::hasColumns($table, $columns), $table);
        }

        foreach ($this->models() as $model) {
            $sealed = array_keys(array_filter($model->getCasts(), static fn (mixed $cast): bool => is_string($cast) && str_starts_with($cast, 'encrypted')));

            self::assertSame([], array_diff($sealed, $listed[$model->getTable()] ?? []),
                $model::class.' encrypts something a new key would not be brought to. Name it in EncryptedAtRest.');
        }

        // Where it is done by hand, and what for.
        $byHand = [
            'app/Domain/Connect/Hooks/Door.php' => ['connect_deliveries'],
            // The word a person takes along to a provider's page, kept for ten minutes and no longer than that.
            'app/Domain/Connect/Way/Consent.php' => [],
            'app/Domain/Fabric/Intake/Reads.php' => ['fabric_ledger_entries', 'fabric_movements'],
            'app/Domain/Legal/Status/ObligationJudge.php' => ['legal_obligation_contributions', 'legal_obligation_evaluations'],
            'app/Domain/Platform/EncryptedAtRest.php' => [],
            // Kept nowhere: the note of an advice goes to whoever opens its form and comes back within a day.
            'app/Domain/Workforce/Quality/AdviceTaken.php' => [],
            'app/Domain/Support/SealedFile.php' => [EncryptedAtRest::MADE],
            'app/Models/AiAttachment.php' => [EncryptedAtRest::FILES],
            'app/Models/AppSetting.php' => [EncryptedAtRest::SETTINGS],
            'app/Models/OdooConnection.php' => ['odoo_connections'],
            'app/Models/PlatformIntegration.php' => ['platform_integrations'],
        ];
        self::assertSame([], array_diff(array_merge(...array_values($byHand)), array_keys($listed), [EncryptedAtRest::FILES, EncryptedAtRest::MADE, EncryptedAtRest::SETTINGS]));

        $found = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path(), \FilesystemIterator::SKIP_DOTS)) as $file) {
            if (preg_match('/(?:Crypt::|\$this->\w+->|\bapp\(\W*encrypter\W*\)->|\bopenssl_|\b)encrypt(?:String)?\(/', (string) file_get_contents((string) $file)) === 1) {
                $found[] = str_replace(base_path().'/', '', (string) $file);
            }
        }

        self::assertEqualsCanonicalizing(array_keys($byHand), $found, 'Something else is encrypted. Name where it is kept in EncryptedAtRest, and here.');
    }

    // ------------------------------------------------------------------ the change

    #[Test]
    public function everything_opens_under_a_new_key_and_the_old_one_can_then_be_taken_away(): void
    {
        $this->oneOfEach();
        $before = $this->asStored();
        $touched = DB::table('product_adverse_events')->value('updated_at');
        $old = $this->replaceTheKey();

        // The old key is only listed: nothing was done yet, and nobody notices.
        $this->assertEverythingOpens();
        $this->artisan('premier:reencrypt --check')->expectsOutputToContain('are still under an older key')->assertFailed();
        self::assertSame($before, $this->asStored(), 'looking changed something');

        $this->travel(1)->days();
        $this->artisan('premier:reencrypt')->expectsOutputToContain('Everything stored encrypted is under the key in use.')->assertSuccessful();
        $this->assertEverythingOpens();

        foreach ($this->asStored() as $what => $sealed) {
            self::assertNotSame($before[$what], $sealed, "{$what} is still what the old key made of it");
        }
        self::assertSame($touched, DB::table('product_adverse_events')->value('updated_at'), 'the record itself did not change');
        self::assertCount(2, Storage::disk('local')->allFiles(), 'something was left beside a file');

        // Without the old key.
        config(['app.previous_keys' => []]);
        $this->forgetTheKey();
        $this->assertEverythingOpens();
        $this->artisan('premier:reencrypt --check')->assertSuccessful();

        // What was done is on the trail in numbers, and neither key nor anything that was read is.
        $entry = AuditLog::query()->where('action', 'platform_encryption.renewed')->sole();
        self::assertEquals(['encrypted_again' => count($before), 'kept_as_written' => 1, 'opened_by_no_key' => 0, 'could_not_be_written' => 0], $entry->context);
        self::assertStringNotContainsString(substr($old, 7, 20), json_encode($entry->toArray()));
    }

    /** The database never lets one be changed, so it is said instead of being passed over. */
    #[Test]
    public function what_was_decided_stays_under_the_key_it_was_written_with_and_that_is_said(): void
    {
        $this->oneOfEach();
        $kept = LegalObligationEvaluation::query()->withoutLegalEntityScope()->sole();
        $sealed = $kept->getAttributes()['inputs_sealed'];
        self::assertNotNull($sealed);
        $this->replaceTheKey();

        $this->artisan('premier:reencrypt')->expectsOutputToContain('legal_obligation_evaluations: 1 stay under an older key')->assertSuccessful();
        self::assertSame($sealed, $kept->fresh()?->getAttributes()['inputs_sealed']);
        self::assertSame(EvaluationReplay::SAME, $this->replay($kept));

        config(['app.previous_keys' => []]);
        $this->forgetTheKey();
        self::assertNotSame(EvaluationReplay::SAME, $this->replay($kept));
        self::assertSame($kept->computed_status, $kept->fresh()?->computed_status);
    }

    /** Why a report was corrected can speak of a person, so it does not stay under a key somebody has seen. */
    #[Test]
    public function what_is_kept_as_it_was_written_takes_the_same_words_under_another_key_and_no_others(): void
    {
        $this->oneOfEach();
        $this->replaceTheKey();
        $this->artisan('premier:reencrypt')->assertSuccessful();
        self::assertSame('An invented reason', ProductAdverseEventChange::query()->withoutGlobalScopes()->sole()->reason);

        $asking = array_filter(iterator_to_array(new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path(), \FilesystemIterator::SKIP_DOTS)), false),
            static fn (\SplFileInfo $file): bool => str_contains((string) file_get_contents((string) $file), 'sealing_again'));
        self::assertSame(['EncryptedAtRest.php'], array_values(array_map(static fn (\SplFileInfo $file): string => $file->getFilename(), $asking)), 'only the work that seals again may say that it does');

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('a correction is kept as it was written');
        DB::table('product_adverse_event_changes')->update(['reason' => Crypt::encryptString('Other words')]);
    }

    #[Test]
    public function what_no_key_opens_is_left_as_it_is_and_is_not_passed_over(): void
    {
        $this->oneOfEach();
        $paper = AiAttachment::query()->withoutGlobalScopes()->sole();
        // Somebody put another sealed file in its place: it opens, and it is not the one recorded.
        Storage::disk('local')->put((string) $paper->path, AiAttachment::seal('another paper'));
        DB::table('compliance_records')->update(['personal_data' => 'nothing this application ever wrote']);
        $before = $this->asStored();
        $this->replaceTheKey();

        $this->artisan('premier:reencrypt')->expectsOutputToContain('2 could not be brought under the key in use')->assertFailed();

        $after = $this->asStored();
        self::assertSame($before['ai_attachments'], $after['ai_attachments']);
        self::assertSame($before['compliance_records.personal_data'], $after['compliance_records.personal_data']);
        self::assertNotSame($before['odoo_connections.api_key_encrypted'], $after['odoo_connections.api_key_encrypted'], 'the others are not made to wait for these');
        self::assertSame(2, AuditLog::query()->where('action', 'platform_encryption.renewed')->sole()->context['opened_by_no_key']);
    }

    /** Sealing older files was cut off, or a database from before it was put back: the row is behind the file. */
    #[Test]
    public function a_sealed_file_whose_row_does_not_say_so_is_brought_under_the_new_key_too(): void
    {
        $this->oneOfEach();
        DB::table('ai_attachments')->update(['encryption' => null]);
        DB::table('report_exports')->update(['encryption' => null]);
        Storage::disk('local')->put('legal-documents/1/named-by-nobody.pdf', AiAttachment::seal(self::PAPER));
        Storage::disk('local')->put('exports/named-by-nobody.csv', (string) Storage::disk('local')->get('exports/1-return.csv'));
        $this->replaceTheKey();

        $this->artisan('premier:reencrypt --check')->expectsOutputToContain('are still under an older key')->assertFailed();
        self::assertNull(DB::table('report_exports')->value('encryption'), 'looking wrote something down');
        $this->artisan('premier:reencrypt')->assertSuccessful();

        config(['app.previous_keys' => []]);
        $this->forgetTheKey();
        self::assertSame(['app_key', 'app_key'], [DB::table('ai_attachments')->value('encryption'), DB::table('report_exports')->value('encryption')]);
        self::assertSame(self::PAPER, AiAttachment::unsealed((string) Storage::disk('local')->get((string) DB::table('ai_attachments')->value('path'))));
        self::assertSame(self::PAPER, AiAttachment::unsealed((string) Storage::disk('local')->get('legal-documents/1/named-by-nobody.pdf')));

        foreach (['exports/1-return.csv', 'exports/named-by-nobody.csv'] as $path) {
            self::assertSame(self::RETURN, KeptFile::on('local', $path)?->contents());
        }

        $this->artisan('premier:reencrypt --check')->assertSuccessful();
    }

    /** One that is sealed under a key nobody has any more is counted, whatever its row says. A plain one is no matter for a key. */
    #[Test]
    public function a_file_no_key_opens_is_counted_although_its_row_says_nothing_of_a_seal(): void
    {
        $this->oneOfEach();
        DB::table('ai_attachments')->update(['encryption' => null]);
        Storage::disk('local')->put('exports/1-return.csv', self::RETURN);
        DB::table('report_exports')->update(['encryption' => null]);
        $this->replaceTheKey();
        config(['app.previous_keys' => []]);
        $this->forgetTheKey();

        $found = app(EncryptedAtRest::class)->run(false);
        self::assertSame(1, $found[EncryptedAtRest::FILES][EncryptedAtRest::UNREADABLE]);
        self::assertSame(0, array_sum($found[EncryptedAtRest::MADE]));
    }

    /** A digest of a name is keyed, so that the name cannot be guessed from it. The key is not what was agreed to. */
    #[Test]
    public function what_somebody_approved_is_still_what_they_approved(): void
    {
        $this->oneOfEach();
        $record = ComplianceRecord::query()->withoutGlobalScopes()->sole();
        $notice = ComplianceNotice::query()->withoutGlobalScopes()->sole();
        $agreed = static fn (array $payload): Approval => (new Approval)->forceFill(['status' => Approval::APPROVED, 'payload' => $payload]);
        $record->setRelation('approval', $agreed(RecordDecision::payloadFor($record)));
        $notice->setRelation('approval', $agreed(ComplianceNotices::payloadFor($notice)));

        $stands = static function () use ($record, $notice): array {
            return [RecordDecision::of($record)->state, ComplianceNotices::stateOf($notice)];
        };
        $before = $stands();
        self::assertSame([RecordVocabulary::DECISION_APPROVED, NoticeVocabulary::APPROVED], $before);

        $old = $this->replaceTheKey();
        self::assertSame($before, $stands());

        // Kept only to check marks with, which is where the runbook puts it in the end.
        config(['app.previous_keys' => [], 'premier.audit.previous_seal_keys' => [$old]]);
        $this->forgetTheKey();
        $record->personal_data = ['name' => 'Fixture Person'];
        $notice->forceFill(['recipient' => 'Fixture Person', 'body' => 'An invented answer.']);
        self::assertSame($before, $stands());

        // And another name, or another word, is still another.
        $record->personal_data = ['name' => 'Somebody Else'];
        $notice->body = 'An invented answer!';
        self::assertSame([RecordVocabulary::DECISION_NONE, NoticeVocabulary::DRAFT], $stands());
    }

    /** Without a key of its own the trail is marked with this one, and what was marked has to stay checkable. */
    #[Test]
    public function the_audit_trail_is_checked_across_the_change(): void
    {
        config(['premier.audit.seal_key' => null]);
        app(AuditLogger::class)->log('auth.login');
        app(AuditTrail::class)->seal();
        $old = $this->replaceTheKey();
        app(AuditLogger::class)->log('auth.logout');
        self::assertSame(AuditTrailCheck::WHOLE, app(AuditTrail::class)->check()->verdict());

        config(['app.previous_keys' => []]);
        self::assertSame(AuditTrailCheck::CANNOT_SAY, app(AuditTrail::class)->check()->verdict());

        config(['premier.audit.previous_seal_keys' => [$old]]);
        self::assertSame(AuditTrailCheck::WHOLE, app(AuditTrail::class)->check()->verdict());
    }

    /** The original of a contract is the only copy there is. */
    #[Test]
    public function a_file_that_cannot_be_written_again_is_still_the_file_it_was(): void
    {
        $this->oneOfEach();
        $files = static fn (array $stored): array => array_intersect_key($stored, ['ai_attachments' => 1, 'report_exports' => 1]);
        $before = $files($this->asStored());
        $this->replaceTheKey();

        $real = Storage::disk('local');
        Storage::set('local', new class($real->getDriver(), $real->getAdapter(), $real->getConfig()) extends FilesystemAdapter
        {
            public function put($path, $contents, $options = [])
            {
                // As a full disk leaves it.
                return parent::put($path, substr((string) $contents, 0, 40), $options);
            }

            public function writeStream($path, $resource, array $options = [])
            {
                return parent::put($path, (string) stream_get_contents($resource, 60), $options);
            }
        });

        $this->artisan('premier:reencrypt')->expectsOutputToContain('2 could not be brought under the key in use')->assertFailed();
        self::assertSame($before, $files($this->asStored()));
        self::assertCount(2, $real->allFiles(), 'what was half written is still there');
    }

    // ------------------------------------------------------------------ helpers

    /** One row for everything the list names, each with something in every column of it. */
    private function oneOfEach(): void
    {
        [$connection, $company] = $this->seedCompanies();
        $connection->setApiKey('an-invented-api-key');
        $connection->save();

        $integration = PlatformIntegration::query()->create(['provider' => 'sentry']);
        $integration->putSecret('an-invented-secret');
        $integration->save();

        AppSetting::set('invented.secret', 'an invented setting', secret: true);
        AppSetting::set('invented.plain', 'not a secret');

        User::factory()->create(['email' => 'second-factor@example.test'])
            ->forceFill(['two_factor_secret' => 'INVENTEDSECRET', 'two_factor_recovery_codes' => ['one', 'two']])->save();

        $this->approvedRule(
            $this->jurisdiction(), RuleOutcome::FILING_REQUIREMENT, ['form' => 'VAT-201', 'frequency' => 'quarter'],
            key: 'vat.return', expression: ['compare' => ['input' => 'staff', 'op' => '>=', 'value' => 1]], inputs: self::inputsFor(['compare' => ['input' => 'staff']]),
        );
        $entity = $this->entity();
        $this->fact(LegalFactKey::EMPLOYEE_COUNT, ['count' => 7]);
        app()->call([new ReevaluateLegalEntity($entity->id, LegalMonitoringRun::BY_FACT, 'once'), 'handle']);

        $record = (new ComplianceRecord)->forceFill([
            'legal_entity_id' => $entity->id, 'module_key' => 'privacy', 'kind' => 'data_request', 'label' => 'An invented request',
            'data' => [], 'personal_data' => ['name' => 'Fixture Person'], 'retain_until' => '2030-01-01',
        ]);
        $record->save();
        (new ComplianceNotice)->forceFill([
            'legal_entity_id' => $entity->id, 'compliance_record_id' => $record->id, 'purpose' => 'request_answer', 'language' => 'en',
            'recipient' => 'Fixture Person', 'body' => 'An invented answer.',
        ])->save();
        $product = Product::query()->withoutCompanyScope()->create([
            'odoo_connection_id' => $connection->id, 'odoo_id' => 9001, 'name' => 'Fixture cream', 'active' => true,
        ]);
        $report = (new ProductAdverseEvent)->forceFill([
            'legal_entity_id' => $entity->id, 'company_id' => $company->id, 'product_id' => $product->id, 'reference' => 'FIX-1',
            'reported_on' => '2026-12-19', 'source' => 'consumer', 'severity' => 'serious',
            ...array_fill_keys(ProductAdverseEvent::PERSONAL, 'An invented detail'),
        ]);
        $report->save();
        ProductAdverseEventChange::query()->create([
            'legal_entity_id' => $entity->id, 'product_adverse_event_id' => $report->id, 'reason' => 'An invented reason',
            'changes' => ['severity' => ['from' => 'not_serious', 'to' => 'serious']], 'recorded_at' => now(),
        ]);

        Storage::disk('local')->put('legal-documents/'.$entity->id.'/paper.pdf', AiAttachment::seal(self::PAPER));
        (new AiAttachment)->forceFill([
            'legal_entity_id' => $entity->id, 'user_id' => $this->curator()->id, 'company_ids' => [], 'original_name' => 'paper.pdf',
            'mime' => 'application/pdf', 'extension' => 'pdf', 'bytes' => strlen(self::PAPER), 'sha256' => hash('sha256', self::PAPER),
            'path' => 'legal-documents/'.$entity->id.'/paper.pdf', 'kind' => 'pdf', 'state' => AiAttachment::EXTRACTED,
            'encryption' => AiAttachment::SEALED_WITH_APP_KEY,
        ])->save();

        $made = (string) tempnam(sys_get_temp_dir(), 'made');
        file_put_contents($made, self::RETURN);
        ReportExport::query()->create([
            'user_id' => $this->curator()->id, 'report_key' => 'products', 'format' => 'csv', 'filters' => [], 'status' => ReportExport::COMPLETED,
            'download_token' => str_repeat('e', 64), 'file_path' => 'exports/1-return.csv', 'file_size' => strlen(self::RETURN),
            'content_sha256' => KeptFile::put('local', 'exports/1-return.csv', $made), 'encryption' => ReportExport::SEALED_WITH_APP_KEY,
        ]);
        unlink($made);
    }

    private function assertEverythingOpens(): void
    {
        self::assertSame('an-invented-api-key', OdooConnection::query()->sole()->plainApiKey());
        self::assertSame('an-invented-secret', PlatformIntegration::query()->where('provider', 'sentry')->sole()->secret());
        self::assertSame('an invented setting', AppSetting::query()->where('key', 'invented.secret')->sole()->decryptedValue());
        self::assertSame('not a secret', AppSetting::query()->where('key', 'invented.plain')->sole()->decryptedValue());

        $user = User::query()->where('email', 'second-factor@example.test')->sole();
        self::assertSame(['INVENTEDSECRET', ['one', 'two']], [$user->two_factor_secret, $user->two_factor_recovery_codes]);

        self::assertSame(['name' => 'Fixture Person'], ComplianceRecord::query()->withoutGlobalScopes()->sole()->personal_data);
        self::assertSame('An invented answer.', ComplianceNotice::query()->withoutGlobalScopes()->sole()->body);

        foreach (ProductAdverseEvent::PERSONAL as $column) {
            self::assertSame('An invented detail', ProductAdverseEvent::query()->withoutGlobalScopes()->sole()->{$column});
        }

        self::assertSame('An invented reason', ProductAdverseEventChange::query()->withoutGlobalScopes()->sole()->reason);

        self::assertSame([self::PAPER, null], AiAttachment::query()->withoutGlobalScopes()->sole()->originalBytes());
        self::assertSame(self::RETURN, ReportExport::query()->sole()->file()?->contents());
    }

    /**
     * Every sealed text there is, as it lies in the database and on the disk.
     *
     * @return array<string, string>
     */
    private function asStored(): array
    {
        $stored = [];

        foreach (EncryptedAtRest::COLUMNS as $table => $columns) {
            foreach ($columns as $column) {
                foreach (DB::table($table)->whereNotNull($column)->orderBy('id')->pluck($column, 'id') as $id => $sealed) {
                    $stored["{$table}.{$column}"] = $sealed;
                }
            }
        }

        $stored['app_settings'] = json_decode((string) DB::table('app_settings')->where('key', 'invented.secret')->value('value'), true)['v'];
        $stored['ai_attachments'] = (string) Storage::disk('local')->get((string) DB::table('ai_attachments')->value('path'));
        $stored['report_exports'] = (string) Storage::disk('local')->get((string) DB::table('report_exports')->value('file_path'));

        return $stored;
    }

    /** What an operator does to `.env.prod`: a new key, and the one it replaces on the list of old ones. */
    private function replaceTheKey(): string
    {
        $old = (string) config('app.key');
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32)), 'app.previous_keys' => [$old]]);
        $this->forgetTheKey();

        return $old;
    }

    private function forgetTheKey(): void
    {
        app()->forgetInstance('encrypter');
        Crypt::clearResolvedInstance('encrypter');
    }

    private function replay(LegalObligationEvaluation $kept): string
    {
        return app(LegalEntityContext::class)->runUnscoped(static fn (): string => (string) app(EvaluationReplay::class)->replay($kept->fresh())['verdict']);
    }

    /** @return list<Model> */
    private function models(): array
    {
        $models = [];

        foreach (glob(app_path('Models/*.php')) ?: [] as $file) {
            $class = 'App\\Models\\'.basename($file, '.php');

            if (is_subclass_of($class, Model::class) && ! (new \ReflectionClass($class))->isAbstract()) {
                $models[] = new $class;
            }
        }

        self::assertGreaterThan(100, count($models));

        return $models;
    }
}
