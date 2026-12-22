<?php

declare(strict_types=1);

namespace App\Domain\Ai\Attachments\Scanning;

/**
 * Something that can say whether a file is malicious.
 *
 * Asked between the upload and the first reader, so nothing is parsed out of a file the scanner
 * refuses. The application ships {@see NoFileScanner}, because no scanning service is connected;
 * connecting one means binding an implementation of this in a provider and nothing else.
 */
interface FileScanner
{
    /** @param  string  $path  an absolute path to the plain bytes, readable by this process */
    public function scan(string $path): ScanVerdict;
}
