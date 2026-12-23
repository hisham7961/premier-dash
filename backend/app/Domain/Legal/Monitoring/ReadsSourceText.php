<?php

declare(strict_types=1);

namespace App\Domain\Legal\Monitoring;

use App\Models\AiAttachment;

/**
 * Turning a published document into words this platform can keep and compare.
 *
 * The readers and the screening against text that addresses an assistant already exist beside the one
 * uploader, in `Domain\Ai\Attachments`. This module says what it needs and the provider binds them,
 * so there is one set of readers and one screen.
 */
interface ReadsSourceText
{
    /** Words from the bytes a site served, or why there are none. */
    public function read(string $bytes, ?string $contentType): SourceReading;

    /** What came of a file the one uploader has read and screened already. */
    public function ofFile(AiAttachment $file): SourceReading;

    /** Words a person typed, made safe to keep. */
    public function screen(string $words): SourceReading;
}
