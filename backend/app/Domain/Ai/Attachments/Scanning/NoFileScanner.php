<?php

declare(strict_types=1);

namespace App\Domain\Ai\Attachments\Scanning;

/** No scanning service is connected, so every file is recorded as not scanned. */
final class NoFileScanner implements FileScanner
{
    public function scan(string $path): ScanVerdict
    {
        return ScanVerdict::notScanned();
    }
}
