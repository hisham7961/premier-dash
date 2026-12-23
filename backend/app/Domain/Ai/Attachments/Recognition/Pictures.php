<?php

declare(strict_types=1);

namespace App\Domain\Ai\Attachments\Recognition;

/** What is done about the pages of a file that are pictures, while the file is read. */
enum Pictures
{
    /** Left for the background where the engine takes its time. For a file somebody is uploading. */
    case Later;

    /** Looked at now, however long it takes. For work nobody waits for. */
    case Now;

    /** Not looked at. A published law is read as it is written or not at all: one wrong digit is a wrong rule. */
    case Never;
}
