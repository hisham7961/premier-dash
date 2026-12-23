<?php

declare(strict_types=1);

namespace App\Domain\Ai\Attachments\Scanning;

/** A scanner that can say whether it is there, and what it knows today. */
interface AnswersForItself
{
    /**
     * @return array{engine: string, version: ?string}|null null where it does not answer
     */
    public function about(): ?array;
}
