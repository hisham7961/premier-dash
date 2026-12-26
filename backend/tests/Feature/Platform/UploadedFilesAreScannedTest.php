<?php

declare(strict_types=1);

namespace Tests\Feature\Platform;

use App\Domain\Access\Permissions;
use App\Domain\Ai\Attachments\Scanning\AnswersForItself;
use App\Domain\Ai\Attachments\Scanning\ClamAvScanner;
use App\Domain\Ai\Attachments\Scanning\FileScanner;
use App\Domain\Ai\Attachments\Scanning\ScanVerdict;
use App\Domain\Legal\Workspace\ContractReading;
use App\Http\Controllers\Api\V1\AiChatController;
use App\Http\Controllers\Api\V1\Enterprise\Files\FileController;
use App\Http\Controllers\Api\V1\Legal\AdviserPortalController;
use App\Http\Controllers\Api\V1\Legal\ClosingDocumentController;
use App\Http\Controllers\Api\V1\Legal\LegalDocumentController;
use App\Http\Controllers\Api\V1\Legal\SourceTextController;
use App\Http\Controllers\Api\V1\Strategy\Know\EvidenceImportController;
use App\Http\Controllers\Api\V1\Strategy\Know\PaperController;
use App\Http\Controllers\Api\V1\Strategy\Presence\ChannelController;
use App\Http\Controllers\Api\V1\Workforce\Academy\MaterialsController;
use App\Models\AiAttachment;
use App\Models\AuditLog;
use App\Models\LegalDocument;
use App\Models\LegalDocumentExtraction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use ReflectionMethod;
use Tests\Support\KeepsLegalDocuments;
use Tests\Support\RecoversAccounts;
use Tests\TestCase;

/**
 * With a malware scanner connected, a file it has not looked at opens for nobody, one it found something
 * in never opens again, and a person decides what becomes of that one.
 *
 * Most of this asks a scanner whose answer the test chooses. What ClamAV says is read from a small daemon
 * that speaks its protocol, because silence taken for "clean" would be the worst fault this could have.
 */
final class UploadedFilesAreScannedTest extends TestCase
{
    use KeepsLegalDocuments;
    use RecoversAccounts;
    use RefreshDatabase;

    private const MARK = 'INVENTED-MARK-THIS-SCANNER-OBJECTS-TO';

    /** Ways in through `Attachments`, which scans the file and holds it, or hands it on scanned. Every other one is scanned on its route. */
    private const KEPT_BY = [
        AiChatController::class.'@attach',
        FileController::class.'@store',
        AdviserPortalController::class.'@upload',
        ClosingDocumentController::class.'@store',
        LegalDocumentController::class.'@store',
        SourceTextController::class.'@store',
        EvidenceImportController::class.'@store',
        PaperController::class.'@store',
        ChannelController::class.'@bring',
        MaterialsController::class.'@store',
    ];

    /** @var resource|null */
    private $daemon = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->keepLegalDocuments();
    }

    protected function tearDown(): void
    {
        if ($this->daemon !== null) {
            proc_terminate($this->daemon);
            proc_close($this->daemon);
        }

        parent::tearDown();
    }

    #[Test]
    public function a_file_that_was_not_scanned_is_held_and_is_read_once_it_was(): void
    {
        $scanner = $this->connect(answers: false);
        $filed = $this->file($this->licencePaper(), 'licence.pdf');

        self::assertSame('waiting', $filed['scan_state']);
        self::assertFalse($filed['may_download']);
        self::assertNull(AiAttachment::query()->sole()->text);
        $this->taken($filed['id'])->assertStatus(409)->assertJsonPath('problems', ['waiting:scan']);

        // A round it says nothing in changes nothing.
        $this->artisan('premier:scan-files')->assertSuccessful();
        self::assertSame(AiAttachment::WAITING, AiAttachment::query()->sole()->state);
        self::assertSame(0, LegalDocumentExtraction::query()->count());

        $scanner->answers = true;
        $this->artisan('premier:scan-files')->assertSuccessful();

        $this->shown($filed['id'])->assertJsonPath('data.scan_state', 'clean')->assertJsonPath('data.extraction_state', 'extracted');
        $this->taken($filed['id'])->assertOk();
    }

    #[Test]
    public function a_file_from_before_the_scanner_is_held_until_it_was_scanned_too(): void
    {
        $filed = $this->file($this->licencePaper(), 'licence.pdf');
        $this->taken($filed['id'])->assertOk();

        $scanner = $this->connect(answers: false);
        $this->taken($filed['id'])->assertStatus(409)->assertJsonPath('problems', ['waiting:scan']);
        // Its words were read before, and stay in the register.
        $this->shown($filed['id'])->assertJsonPath('data.scan_state', 'waiting')->assertJsonPath('data.extraction_state', 'extracted');

        $scanner->answers = true;
        $this->artisan('premier:scan-files')->assertSuccessful();
        $this->taken($filed['id'])->assertOk();
    }

    /** The words of a paper are the paper. They leave as little as its file while that is held. */
    #[Test]
    public function the_words_of_a_held_paper_go_into_no_copy_and_to_no_assistant(): void
    {
        $filed = $this->file($this->licencePaper(), 'licence.pdf');
        $its = $this->documentsUrl().'/'.$filed['id'];
        $words = fn (): array => $this->actingAs($this->clerk())->getJson($its.'/words')->assertOk()->json();
        $first = strtok(trim((string) $words()['data']['words']), "\n");
        self::assertNotFalse($first);
        $document = LegalDocument::query()->withoutLegalEntityScope()->findOrFail($filed['id']);
        $told = function () use ($document): ?string {
            $document->refresh()->load(['attachment', 'latestExtraction']);

            return app(ContractReading::class)->refusal($document->forceFill(['classification' => 'contract']));
        };
        self::assertNull($told());

        $scanner = $this->connect(answers: false);
        $copy = fn (): TestResponse => $this->actingAs($this->clerk())->postJson($its.'/redacted-copies', ['passages' => [['text' => $first, 'kind' => 'other']], 'reason' => 'For the bank']);
        self::assertNull($words()['data']['words']);
        $copy()->assertUnprocessable()->assertJsonPath('problems', ['paper_awaits_a_scan']);
        self::assertSame(ContractReading::AWAITS_A_SCAN, $told());
        $this->shown($filed['id'])->assertJsonPath('data.may_be_redacted', false);

        $scanner->answers = true;
        AiAttachment::query()->withoutGlobalScopes()->update(['scan_state' => 'quarantined', 'scan_engine' => 'test-scanner', 'scanned_at' => now(), 'text' => null, 'state' => 'quarantined']);
        self::assertNull($words()['data']['words']);
        $copy()->assertUnprocessable()->assertJsonPath('problems', ['paper_set_aside']);
        self::assertSame(ContractReading::SET_ASIDE, $told());
    }

    #[Test]
    public function a_finding_is_decided_with_the_permission_the_password_and_a_reason(): void
    {
        $this->connect();
        $filed = $this->file(self::MARK, 'Cedarline order.txt');
        $stored = AiAttachment::query()->sole();
        $address = '/admin/files/'.$stored->id.'/decision';
        $destroy = ['decision' => 'destroyed', 'reason' => 'The supplier was asked for another copy'];

        [, $administrator] = $this->somebody([Permissions::ADMIN_VIEW]);
        [, $decides] = $this->somebody([Permissions::ADMIN_VIEW, Permissions::ADMIN_DECIDE_FILES]);

        $this->taken($filed['id'])->assertStatus(409)->assertJsonPath('problems', ['quarantined:file']);
        $this->by($administrator, 'GET', '/admin/files')->assertForbidden();
        $this->by($this->confirmed($administrator), 'POST', $address, $destroy)->assertForbidden();
        $this->by($decides, 'POST', $address, $destroy)->assertForbidden()->assertJsonPath('error', 'reauth_required');

        // Whoever decides may reach none of the businesses. They learn that there is one, and not its name.
        $list = $this->by($decides, 'GET', '/admin/files')->assertOk()
            ->assertJsonPath('data.0.id', $stored->id)->assertJsonPath('data.0.name', null)->assertJsonPath('data.0.name_withheld', true);
        self::assertStringNotContainsString('Cedarline', (string) $list->getContent());

        $as = fn (array $sent): TestResponse => $this->by($this->confirmed($decides), 'POST', $address, $sent);
        $as(['decision' => 'released'] + $destroy)->assertStatus(422);
        $as(['reason' => ''] + $destroy)->assertStatus(422);
        self::assertTrue(Storage::disk('local')->exists((string) $stored->path));

        $as(['decision' => 'kept'] + $destroy)->assertOk()->assertJsonPath('data.standing.key', 'kept');
        $this->taken($filed['id'])->assertStatus(409);

        $as($destroy)->assertOk()->assertJsonPath('data.standing.key', 'destroyed');
        self::assertFalse(Storage::disk('local')->exists((string) $stored->path));
        $as($destroy)->assertStatus(422)->assertJsonPath('problems', ['already_gone']);

        // The trail is read by more people than the file is.
        $trail = AuditLog::query()->where('action', 'like', 'files.%')->orderBy('id')->get();
        self::assertSame(['files.set_aside', 'files.set_aside_kept', 'files.set_aside_destroyed'], $trail->pluck('action')->all());
        self::assertStringNotContainsString('Cedarline', $trail->toJson());
        self::assertStringNotContainsString('supplier', $trail->toJson());
    }

    #[Test]
    public function a_file_of_a_document_under_a_legal_hold_is_not_destroyed(): void
    {
        $this->connect();
        $filed = $this->file(self::MARK, 'order.txt');
        $this->actingAs($this->clerk())->postJson($this->documentsUrl().'/'.$filed['id'].'/hold', ['legal_hold' => true, 'reason' => 'A synthetic dispute'])->assertOk();
        [, $decides] = $this->somebody([Permissions::ADMIN_VIEW, Permissions::ADMIN_DECIDE_FILES]);
        $stored = AiAttachment::query()->sole();

        $this->by($this->confirmed($decides), 'POST', '/admin/files/'.$stored->id.'/decision', ['decision' => 'destroyed', 'reason' => 'Nobody needs it'])
            ->assertStatus(422)->assertJsonPath('problems', ['under_a_hold']);
        self::assertTrue(Storage::disk('local')->exists((string) $stored->path));
    }

    /** A set of books, a list or a spoken question is read once and not kept, so there is nothing to hold. */
    #[Test]
    public function a_file_that_is_not_kept_is_scanned_before_anything_reads_it(): void
    {
        Route::post('/at-the-door', static fn (): array => ['read' => true])->middleware('scanned');
        $scanner = $this->connect();
        $send = fn (string $bytes): TestResponse => $this->postJson('/at-the-door', ['file' => $this->paper($bytes, 'books.csv')]);

        $send('account,amount')->assertOk()->assertJsonPath('read', true);
        $send(self::MARK)->assertStatus(422)->assertJsonMissingPath('read');
        self::assertSame(1, AuditLog::query()->where('action', 'files.refused_at_the_door')->count());

        $scanner->answers = false;
        $send('account,amount')->assertStatus(422)->assertJsonMissingPath('read');
    }

    #[Test]
    public function every_way_a_file_comes_in_is_scanned(): void
    {
        $open = [];
        $seen = 0;

        foreach (Route::getRoutes() as $route) {
            [$class, $method] = array_pad(explode('@', $route->getActionName()), 2, '__invoke');

            if (! str_starts_with($class, 'App\\') || ! method_exists($class, $method) || ! self::takesAFile(new ReflectionClass($class), $method)) {
                continue;
            }

            $seen++;

            if (! in_array('scanned', $route->gatherMiddleware(), true)) {
                $open[] = $class.'@'.$method;
            }
        }

        sort($open);
        self::assertGreaterThan(count(self::KEPT_BY), $seen, 'the ways in are no longer found');
        self::assertSame(self::KEPT_BY, array_values(array_unique($open)), 'a route that reads a file once needs `scanned`; one that keeps it goes through `Attachments` and is named here');
    }

    #[Test]
    public function what_clamav_says_is_taken_as_it_says_it_and_silence_as_no_answer(): void
    {
        $scanner = new ClamAvScanner($this->listening(), 5);
        $scan = function (string $bytes) use ($scanner): ScanVerdict {
            $path = (string) tempnam(sys_get_temp_dir(), 'scan');
            file_put_contents($path, $bytes);

            try {
                return $scanner->scan($path);
            } finally {
                @unlink($path);
            }
        };

        $clean = $scan(str_repeat('An invented page. ', 9000));
        self::assertSame([ScanVerdict::CLEAN, 'ClamAV', '1.4.7/27500/Tue Dec 22 09:14:02 2026'], [$clean->state, $clean->engine, $clean->version]);

        $found = $scan('Before '.self::MARK.' and after');
        self::assertTrue($found->isQuarantined());
        self::assertSame('Invented.Mark-1', $found->finding);

        // Past its size, an error of its own, and a line that is cut: none of them says anything of the file.
        foreach (['TOO-LARGE', 'BROKEN', 'HANGS-UP'] as $says) {
            self::assertTrue($scan($says)->isWaiting(), $says);
        }

        self::assertTrue((new ClamAvScanner('127.0.0.1:1', 1))->scan(__FILE__)->isWaiting());
        self::assertNull((new ClamAvScanner('127.0.0.1:1', 1))->about());
    }

    private function shown(int $document): TestResponse
    {
        return $this->actingAs($this->clerk())->getJson($this->documentsUrl().'/'.$document)->assertOk();
    }

    private function taken(int $document): TestResponse
    {
        return $this->actingAs($this->clerk())->getJson($this->documentsUrl().'/'.$document.'/download');
    }

    /** A scanner that objects to {@see MARK}, and says nothing at all while `answers` is false. */
    private function connect(bool $answers = true): FileScanner
    {
        $scanner = new class($answers, self::MARK) implements AnswersForItself, FileScanner
        {
            public function __construct(public bool $answers, private readonly string $mark) {}

            public function about(): ?array
            {
                return $this->answers ? ['engine' => 'test-scanner', 'version' => '9.9'] : null;
            }

            public function scan(string $path): ScanVerdict
            {
                return match (true) {
                    ! $this->answers => ScanVerdict::waiting(),
                    str_contains((string) file_get_contents($path), $this->mark) => ScanVerdict::quarantined('test-scanner', 'Invented.Mark', '9.9'),
                    default => ScanVerdict::clean('test-scanner', '9.9'),
                };
            }
        };
        $this->app->instance(FileScanner::class, $scanner);

        return $scanner;
    }

    /** Whether the method takes a file out of the request, itself or by way of another one of its class. */
    private static function takesAFile(ReflectionClass $class, string $method, array $asked = []): bool
    {
        $held = new ReflectionMethod($class->getName(), $method);

        if ($held->getFileName() !== $class->getFileName() || in_array($method, $asked, true)) {
            return false;
        }

        $source = implode('', array_slice((array) file((string) $held->getFileName()), $held->getStartLine() - 1, $held->getEndLine() - $held->getStartLine() + 1));

        // By asking the request for it, or by a rule that lets a field be one.
        if (str_contains($source, "\$request->file('") || preg_match("/,\s*'file'\s*[,\]]|\[\s*'file'\s*,/", $source) === 1) {
            return true;
        }

        preg_match_all('/(?:\$this->|self::)(\w+)\(/', $source, $calls);

        foreach (array_unique($calls[1]) as $called) {
            if ($class->hasMethod($called) && self::takesAFile($class, $called, [...$asked, $method])) {
                return true;
            }
        }

        return false;
    }

    /** Starts a process that answers as `clamd` does, and says where it listens. */
    private function listening(): string
    {
        $answers = <<<'PHP'
            $server = stream_socket_server('tcp://127.0.0.1:0');
            fwrite(STDOUT, stream_socket_get_name($server, false)."\n");
            $take = static function ($line, int $many): string {
                for ($bytes = ''; strlen($bytes) < $many; $bytes .= $more) {
                    $more = fread($line, $many - strlen($bytes));
                    if ($more === false || $more === '') { return $bytes; }
                }

                return $bytes;
            };

            while ($line = @stream_socket_accept($server, 30)) {
                $command = stream_get_line($line, 64, "\0");
                if ($command === 'zVERSION') { fwrite($line, "ClamAV 1.4.7/27500/Tue Dec 22 09:14:02 2026\0"); }
                if ($command === 'zINSTREAM') {
                    for ($bytes = ''; ($many = unpack('N', $take($line, 4))[1]) > 0; $bytes .= $take($line, $many));
                    fwrite($line, match (true) {
                        str_contains($bytes, $argv[1]) => "stream: Invented.Mark-1 FOUND\0",
                        $bytes === 'TOO-LARGE' => "INSTREAM size limit exceeded. ERROR\0",
                        $bytes === 'BROKEN' => "stream: Can't allocate memory ERROR\0",
                        $bytes === 'HANGS-UP' => '',
                        default => "stream: OK\0",
                    });
                }
                fclose($line);
            }
            PHP;

        $this->daemon = proc_open([PHP_BINARY, '-r', $answers, '--', self::MARK], [1 => ['pipe', 'w']], $pipes) ?: self::fail('no process could be started');

        return trim((string) fgets($pipes[1]));
    }
}
