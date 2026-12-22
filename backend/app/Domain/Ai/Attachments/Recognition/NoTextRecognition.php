<?php

declare(strict_types=1);

namespace App\Domain\Ai\Attachments\Recognition;

/** No text recognition engine is connected, so a picture of a page is kept and not read. */
final class NoTextRecognition implements TextRecognition
{
    public function available(): bool
    {
        return false;
    }

    public function engine(): string
    {
        return 'none';
    }

    public function version(): ?string
    {
        return null;
    }

    public function pages(string $path, string $extension): array
    {
        return [];
    }
}
