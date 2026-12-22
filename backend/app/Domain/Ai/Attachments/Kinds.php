<?php

declare(strict_types=1);

namespace App\Domain\Ai\Attachments;

/** The readers that exist. One per family of formats, and no generic fallback. */
final class Kinds
{
    public const TEXT = 'text';

    public const DELIMITED = 'delimited';

    public const WORKBOOK = 'workbook';

    public const DOCUMENT = 'document';

    public const PDF = 'pdf';

    /** A picture of a page. Kept as an original; read only where text recognition is connected. */
    public const IMAGE = 'image';

    public const ALL = [self::TEXT, self::DELIMITED, self::WORKBOOK, self::DOCUMENT, self::PDF, self::IMAGE];
}
