<?php

declare(strict_types=1);

namespace App\Domain\Legal\Monitoring;

use App\Models\LegalSourceText;

/** What answers where nothing was bound: no words, rather than words nobody screened. */
final class NoSourceReader implements ReadsSourceText
{
    public function read(string $bytes, ?string $contentType): SourceReading
    {
        return SourceReading::unread(LegalSourceText::UNSUPPORTED);
    }

    public function screen(string $words): SourceReading
    {
        return SourceReading::unread(LegalSourceText::UNSUPPORTED);
    }
}
