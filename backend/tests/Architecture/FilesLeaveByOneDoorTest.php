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

    #[Test]
    public function the_framework_serves_no_disk_and_nothing_private_is_kept_on_a_public_one(): void
    {
        $serving = collect(Routes::getRoutes()->getRoutes())->filter(static fn (Route $route): bool => str_starts_with((string) $route->getName(), 'storage.') || str_starts_with($route->uri(), 'storage/'));
        self::assertSame([], $serving->map(static fn (Route $route): string => $route->uri())->values()->all(), 'a route hands out whatever is on a disk');

        foreach (['premier.exports.disk', 'filesystems.default'] as $setting) {
            $disk = (string) (config($setting) ?? 'local');
            self::assertNotSame('public', $disk, $setting);
            self::assertFalse((bool) config("filesystems.disks.{$disk}.serve", false), "the {$disk} disk is served");
            self::assertNotSame('public', config("filesystems.disks.{$disk}.visibility"), "the {$disk} disk is public");
        }
    }
}
