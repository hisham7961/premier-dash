<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\ReportExport;
use ZipArchive;

/**
 * Opens a package the platform made. It is sealed on the disk, so a copy of what is in it is opened.
 */
trait OpensPackages
{
    /** @return array<string, string> the files of a package, by name */
    private function filesIn(?ReportExport $export): array
    {
        $copy = (string) tempnam(sys_get_temp_dir(), 'package');
        file_put_contents($copy, (string) $export?->file()?->contents());

        $zip = new ZipArchive;
        self::assertTrue($zip->open($copy));
        $files = [];

        for ($at = 0; $at < $zip->numFiles; $at++) {
            $files[(string) $zip->getNameIndex($at)] = (string) $zip->getFromIndex($at);
        }

        $zip->close();
        unlink($copy);

        return $files;
    }
}
