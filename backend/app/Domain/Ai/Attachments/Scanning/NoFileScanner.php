<?php

declare(strict_types=1);

namespace App\Domain\Ai\Attachments\Scanning;

/** No scanning service is connected, so every file is recorded as not scanned. */
final class NoFileScanner implements FileScanner
{
    /** Whether this is what the application asks, which is to say that nothing looks at a file. */
    public static function standsIn(): bool
    {
        return app(FileScanner::class) instanceof self;
    }

    public function scan(string $path): ScanVerdict
    {
        return ScanVerdict::notScanned();
    }
}
