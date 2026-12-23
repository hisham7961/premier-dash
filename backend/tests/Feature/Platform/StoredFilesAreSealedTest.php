<?php

declare(strict_types=1);

namespace Tests\Feature\Platform;

use App\Domain\Platform\UnsealedFiles;
use App\Domain\Reporting\ReportRunner;
use App\Domain\Support\KeptFile;
use App\Domain\Support\TemporaryFolder;
use App\Models\AiAttachment;
use App\Models\AiConversation;
use App\Models\AuditLog;
use App\Models\ReportExport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

/**
 * What the platform stores cannot be read from the disk, and is still the file that was made.
 *
 * A return, a signed package and an audit pack lay there as they are, beside originals that were
 * encrypted.
 */
final class StoredFilesAreSealedTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'an-invented-customer';

    private const BEFORE = "Customer,Amount\nan-invented-customer,100.000\n";

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seedPermissions();
        [, $company] = $this->seedCompanies();
        $this->owner = $this->userWithEverything([$company->id]);
        $this->actingAs($this->owner);
    }

    #[Test]
    #[DataProvider('formats')]
    public function a_file_that_was_made_is_not_readable_on_the_disk_and_is_handed_over_whole(string $format): void
    {
        $made = $this->made($format);
        $stored = (string) Storage::disk('local')->get((string) $made->file_path);

        self::assertSame(ReportExport::SEALED_WITH_APP_KEY, $made->encryption);
        self::assertStringNotContainsString(self::SECRET, $stored);
        self::assertStringStartsNotWith($format === 'csv' ? "\u{FEFF}" : 'PK', $stored);

        $sent = $this->get('/api/v1/exports/download/'.$made->download_token)->assertOk();
        $content = $sent->streamedContent();

        // The digest and the size are of what the reader is given, and not of what lies there.
        self::assertSame($made->content_sha256, hash('sha256', $content));
        self::assertSame([(string) $made->file_size, strlen($content)], [$sent->headers->get('Content-Length'), (int) $made->file_size]);

        self::assertSame([$made->file_path], Storage::disk('local')->allFiles(), 'something of how it was made is left');
    }

    /** @return array<string, array{string}> */
    public static function formats(): array
    {
        return ['csv' => ['csv'], 'xlsx' => ['xlsx']];
    }

    /** Before it is sealed it lies in a folder that goes with the work, whatever becomes of the work. */
    #[Test]
    public function nothing_is_left_of_what_was_not_sealed_yet(): void
    {
        $at = null;
        $work = static function (string $folder) use (&$at): string {
            $at = $folder;
            mkdir($folder.'/parts');
            file_put_contents($folder.'/parts/page.html', self::SECRET);

            return substr(sprintf('%o', fileperms($folder)), -4);
        };

        self::assertSame('0700', TemporaryFolder::during($work));
        self::assertDirectoryDoesNotExist((string) $at);

        try {
            TemporaryFolder::during(static function (string $folder) use ($work): never {
                $work($folder);

                throw new RuntimeException('stopped');
            });
        } catch (RuntimeException) {
            self::assertDirectoryDoesNotExist((string) $at);
        }
    }

    /** A page that is printed and a paper that is read lie open for a moment, and only where a killed process leaves nothing for long. */
    #[Test]
    public function what_lies_unsealed_for_a_moment_lies_in_the_folder_that_is_cleared(): void
    {
        $elsewhere = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path(), \FilesystemIterator::SKIP_DOTS)) as $file) {
            if (preg_match('/\b(?:tempnam|tmpfile)\(/', (string) file_get_contents((string) $file)) === 1) {
                $elsewhere[] = basename((string) $file);
            }
        }

        // It writes a published schema there, which says nothing of anybody.
        self::assertSame(['ReportShape.php'], $elsewhere);
    }

    #[Test]
    public function a_sealed_file_that_is_not_the_one_that_was_made_is_refused(): void
    {
        $made = $this->made('csv', 40000);
        $whole = (string) Storage::disk('local')->get((string) $made->file_path);
        [$head, $part] = [40, (1 << 18) + 16];
        self::assertGreaterThan($head + 2 * $part, strlen($whole));

        $other = [
            'a letter of it was changed' => substr_replace($whole, $whole[$head + 5] === 'a' ? 'b' : 'a', $head + 5, 1),
            'its end is missing' => substr($whole, 0, $head + $part),
            'something was added' => $whole.'x',
            'two parts changed places' => substr($whole, 0, $head).substr($whole, $head + $part, $part).substr($whole, $head, $part).substr($whole, $head + 2 * $part),
            'a file nobody sealed' => self::BEFORE,
        ];

        foreach ($other as $what => $bytes) {
            Storage::disk('local')->put((string) $made->file_path, $bytes);
            $this->getJson('/api/v1/exports/download/'.$made->download_token)->assertConflict()->assertJsonPath('error', 'file_changed');
            self::assertNull($made->file()?->contents(), $what);
        }

        // Sealed here, and another file.
        $another = (string) tempnam(sys_get_temp_dir(), 'another');
        file_put_contents($another, 'another file');
        KeptFile::put('local', (string) $made->file_path, $another);
        unlink($another);
        $this->getJson('/api/v1/exports/download/'.$made->download_token)->assertConflict();
        self::assertSame(6, AuditLog::query()->where('action', 'export.integrity_failed')->count());
    }

    #[Test]
    public function what_was_stored_before_is_read_as_it_is_and_sealed_by_a_command_that_can_be_run_again(): void
    {
        $export = $this->fromBefore('exports/1-before.csv', self::BEFORE);
        $changed = $this->fromBefore('exports/2-changed.csv', self::BEFORE);
        Storage::disk('local')->put('exports/2-changed.csv', 'something else');
        $paper = $this->paperFromBefore();
        Storage::disk('local')->put('exports/99999-in-no-record.csv', self::BEFORE);

        $download = fn (): string => $this->get('/api/v1/exports/download/'.$export->download_token)->assertOk()->streamedContent();
        self::assertSame(self::BEFORE, $download());

        $this->artisan('premier:seal-files --check')->expectsOutputToContain('Not encrypted: 3 files on record, and 1 that no record names.')->assertFailed();
        self::assertSame(self::BEFORE, Storage::disk('local')->get('exports/1-before.csv'), 'looking changed something');

        // One is not the file on record. It is left for whoever looks into it, and the others do not wait for it.
        $this->artisan('premier:seal-files')->assertFailed();

        foreach (['exports/1-before.csv', 'exports/99999-in-no-record.csv', (string) $paper->path] as $path) {
            self::assertStringNotContainsString(self::SECRET, (string) Storage::disk('local')->get($path), $path);
        }
        self::assertSame('something else', Storage::disk('local')->get('exports/2-changed.csv'));
        self::assertSame(self::BEFORE, $download());
        self::assertSame(self::BEFORE, $export->file()?->contents(), 'a row that was read before its file was sealed');
        self::assertSame([[self::BEFORE, null], [self::BEFORE, null]], [$paper->originalBytes(), $paper->fresh()?->originalBytes()]);
        $this->getJson('/api/v1/exports/download/'.$changed->download_token)->assertConflict();

        $entry = AuditLog::query()->where('action', 'platform_files.sealed')->sole();
        self::assertEquals(['encrypted' => 2, 'encrypted_in_no_record' => 1, 'not_on_the_disk' => 0, 'not_the_file_on_record' => 1, 'could_not_be_written' => 0], $entry->context);

        // Once more, without the one that was changed: there is nothing left to do, and it says so.
        $changed->delete();
        Storage::disk('local')->delete('exports/2-changed.csv');
        $lying = array_map(static fn (string $path): ?string => Storage::disk('local')->get($path), Storage::disk('local')->allFiles());
        $this->artisan('premier:seal-files')->expectsOutputToContain('Every stored file is encrypted.')->assertSuccessful();
        self::assertSame($lying, array_map(static fn (string $path): ?string => Storage::disk('local')->get($path), Storage::disk('local')->allFiles()));
        self::assertSame(1, AuditLog::query()->where('action', 'platform_files.sealed')->count());
        self::assertSame(0, app(UnsealedFiles::class)->left());
    }

    /** It was cut off after the file and before its row. */
    #[Test]
    public function a_run_that_was_stopped_halfway_is_finished_by_the_next(): void
    {
        $export = $this->fromBefore('exports/1-before.csv', self::BEFORE);
        self::assertTrue($export->file()?->sealAgain());
        $lying = Storage::disk('local')->get('exports/1-before.csv');
        self::assertSame(self::BEFORE, $export->fresh()?->file()?->contents());

        $this->artisan('premier:seal-files')->assertSuccessful();
        self::assertSame([ReportExport::SEALED_WITH_APP_KEY, $lying], [$export->fresh()?->encryption, Storage::disk('local')->get('exports/1-before.csv')]);
    }

    #[Test]
    public function what_a_stopped_worker_left_goes_with_the_next_clearing_and_nothing_else_does(): void
    {
        $this->travelTo('2026-12-20 09:00:00');
        $ended = $this->fromBefore('exports/kept.csv', self::BEFORE);
        $running = $this->fromBefore('exports/none.csv', self::BEFORE);
        $running->forceFill(['status' => ReportExport::RUNNING, 'file_path' => null])->save();
        $disk = Storage::disk('local');
        $disk->delete('exports/none.csv');

        foreach ($files = ["exports/{$ended->id}-left.csv", "exports/{$ended->id}-left.zip.parts/1.csv", "exports/{$running->id}-at-work.csv", 'exports/99999-in-no-record.csv'] as $path) {
            $disk->put($path, self::BEFORE);
            touch($disk->path($path), now()->addMinute()->getTimestamp());
        }

        // Too young to say that nobody is at work on it.
        $this->artisan('premier:prune-exports')->assertSuccessful();
        self::assertTrue($disk->exists($files[0]));

        $this->travel(26)->hours();
        $this->artisan('premier:prune-exports')->expectsOutputToContain('and 2 that a stopped worker had left')->assertSuccessful();
        self::assertEqualsCanonicalizing(['exports/kept.csv', $files[2], $files[3]], $disk->allFiles());
    }

    private function made(string $format, int $rows = 3): ReportExport
    {
        $export = app(ReportRunner::class)->runView($this->owner, $format, ['view' => 'budget_variance', 'companies' => $this->owner->companies->modelKeys()], ['locale' => 'en'], static fn (): array => [
            'title' => 'Invented', 'columns' => ['customer'], 'types' => ['text'], 'headers' => ['Customer'], 'notes' => [],
            'rows' => (static function () use ($rows): \Generator {
                for ($i = 0; $i < $rows; $i++) {
                    yield [self::SECRET.' '.$i];
                }
            })(),
        ])->fresh();
        self::assertSame(ReportExport::COMPLETED, $export?->status, (string) $export?->error);

        return $export;
    }

    private function fromBefore(string $path, string $content): ReportExport
    {
        Storage::disk('local')->put($path, $content);

        return ReportExport::query()->create([
            'user_id' => $this->owner->id, 'report_key' => 'products', 'format' => 'csv', 'filters' => [], 'status' => ReportExport::COMPLETED,
            'download_token' => hash('sha256', $path), 'file_path' => $path, 'file_size' => strlen($content),
            'content_sha256' => hash('sha256', $content), 'held_for' => ReportExport::HELD_FOR_CLOSING, 'held_at' => now(),
        ]);
    }

    private function paperFromBefore(): AiAttachment
    {
        Storage::disk('local')->put('ai-attachments/before.csv', self::BEFORE);
        $paper = (new AiAttachment)->forceFill([
            'user_id' => $this->owner->id, 'ai_conversation_id' => AiConversation::query()->create(['user_id' => $this->owner->id, 'locale' => 'en', 'company_ids' => []])->id,
            'company_ids' => [], 'original_name' => 'before.csv', 'mime' => 'text/csv', 'extension' => 'csv',
            'bytes' => strlen(self::BEFORE), 'sha256' => hash('sha256', self::BEFORE), 'path' => 'ai-attachments/before.csv', 'kind' => 'csv',
            'state' => AiAttachment::EXTRACTED,
        ]);
        $paper->save();

        return $paper;
    }
}
