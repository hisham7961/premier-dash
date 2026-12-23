<?php

declare(strict_types=1);

namespace Tests\Architecture;

use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Routes;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A stored file is handed over by a controller that asked who wants it, and in no other way.
 *
 * An address that opens a file by itself goes on opening it after the access has ended, and for
 * whoever it was forwarded to.
 */
final class FilesLeaveByOneDoorTest extends TestCase
{
    /**
     * The code that sends a file, and to whom. The test beside each opens that door.
     *
     * @var array<string, string>
     */
    private const SENDERS = [
        'Http/Controllers/Api/V1/Admin/ReconciliationController.php' => 'Whoever may read the comparison with Odoo, as a table made at that moment. Nothing is stored.',
        'Http/Controllers/Concerns/SendsExportedFiles.php' => 'Whoever had it made, while they may still read what is in it. `ExportTest`',
        'Http/Support/RoomDelivery.php' => 'The holder of a link into a room, a copy with their name on every page. `DataRoomCopiesTest`',
        'Http/Support/StoredFile.php' => 'A signed-in reader whom the record let through, after the copy was compared with its hash. `LegalDocumentApiTest`',
    ];

    /** The one that may open in the page: a copy with a stamp, made a moment ago by this application. */
    private const OPENS_IN_THE_PAGE = ['Http/Support/RoomDelivery.php'];

    #[Test]
    public function no_address_opens_a_stored_file_by_itself(): void
    {
        $found = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path(), \FilesystemIterator::SKIP_DOTS)) as $file) {
            foreach (token_get_all((string) file_get_contents((string) $file)) as $token) {
                // Outside comments, which may say why it is not done.
                if (is_array($token) && $token[0] === T_STRING && in_array($token[1], ['temporaryUrl', 'temporaryUploadUrl', 'setVisibility', 'storePublicly', 'storePubliclyAs'], true)) {
                    $found[] = "{$token[1]} in ".str_replace(app_path().'/', '', (string) $file);
                }
            }
        }

        self::assertSame([], $found, 'Hand the file over in a controller that asks who is reading.');
    }

    /** Each of them asked who is reading, and hands the file over to be saved and not opened in the page. */
    #[Test]
    public function a_file_is_sent_by_these_and_by_nothing_else(): void
    {
        $senders = [];
        $inThePage = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path(), \FilesystemIterator::SKIP_DOTS)) as $file) {
            $path = str_replace(app_path().'/', '', (string) $file);
            $code = php_strip_whitespace((string) $file);

            if (preg_match('/->(?:streamDownload|download)\(|response\(\)\s*->file\(|new\s+(?:BinaryFileResponse|StreamedResponse)\(|\b(?:readfile|fpassthru)\(/', $code) !== 1) {
                continue;
            }

            $senders[] = $path;

            if (preg_match('/[\'"]inline\b/', $code) === 1) {
                $inThePage[] = $path;
            }
        }

        sort($senders);
        self::assertSame(array_keys(self::SENDERS), $senders, 'A file leaves by another way. Send it through one of these, or say here who has been let through by then.');
        self::assertSame(self::OPENS_IN_THE_PAGE, $inThePage, 'A file somebody else wrote would be opened by the browser and not by this application.');
    }

    #[Test]
    public function the_framework_serves_no_disk_and_nothing_private_is_kept_on_a_public_one(): void
    {
        $serving = collect(Routes::getRoutes()->getRoutes())->filter(static fn (Route $route): bool => str_starts_with((string) $route->getName(), 'storage.') || str_starts_with($route->uri(), 'storage/'));
        self::assertSame([], $serving->map(static fn (Route $route): string => $route->uri())->values()->all(), 'a route hands out whatever is on a disk');

        foreach (['premier.exports.disk', 'premier.ai.attachments.disk', 'filesystems.default'] as $setting) {
            $disk = (string) (config($setting) ?? 'local');
            self::assertNotSame('public', $disk, $setting);
            self::assertFalse((bool) config("filesystems.disks.{$disk}.serve", false), "the {$disk} disk is served");
            self::assertNotSame('public', config("filesystems.disks.{$disk}.visibility"), "the {$disk} disk is public");
        }
    }
}
