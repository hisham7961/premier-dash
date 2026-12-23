<?php

declare(strict_types=1);

namespace App\Domain\Ai\Attachments\Scanning;

/**
 * Something that can say whether a file is malicious.
 *
 * Asked between the upload and the first reader, so nothing is parsed out of a file the scanner
 * refuses. The application ships {@see NoFileScanner}: nothing looks, and every screen says so.
 * {@see ClamAvScanner} is bound in its place where an address is set for it. Another service is
 * connected by binding an implementation of this in a provider and nothing else.
 */
interface FileScanner
{
    /**
     * What it says of this file. One that has no answer says {@see ScanVerdict::waiting()} and throws
     * nothing: the file is then held, and asked about again.
     *
     * @param  string  $path  an absolute path to the plain bytes, readable by this process
     */
    public function scan(string $path): ScanVerdict;
}
