<?php

declare(strict_types=1);

namespace App\Domain\Ai\Attachments\Recognition;

use RuntimeException;

/** Text recognition did not get through a file. The reason is the one its page gives. */
final class RecognitionFailed extends RuntimeException
{
    /** No page was finished, because the file is damaged or because time or memory ran out. */
    public const NOT_THROUGH = 'recognition_failed';

    /** A kind of picture the engine cannot open. */
    public const KIND_NOT_READ = 'picture_kind_not_read';

    public const TOO_LARGE = 'picture_too_large';

    public function __construct(public readonly string $reason = self::NOT_THROUGH)
    {
        parent::__construct($reason);
    }
}
