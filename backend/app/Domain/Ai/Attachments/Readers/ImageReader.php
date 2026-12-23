<?php

declare(strict_types=1);

namespace App\Domain\Ai\Attachments\Readers;

use App\Domain\Ai\Attachments\Extraction;
use App\Domain\Ai\Attachments\Kinds;
use App\Domain\Ai\Attachments\Reader;
use App\Domain\Ai\Attachments\Recognition\PicturesOfPages;
use App\Models\AiAttachment;

/**
 * A photograph or a scan of a page.
 *
 * Reads nothing itself, because there are no words in a picture, only the look of them. Whether text
 * recognition is asked for them is decided in {@see PicturesOfPages}, for this file as for a PDF.
 */
final class ImageReader implements Reader
{
    public function kind(): string
    {
        return Kinds::IMAGE;
    }

    public function version(): string
    {
        return '1';
    }

    public function read(string $path, string $extension): Extraction
    {
        $size = @getimagesize($path);

        return Extraction::unread(AiAttachment::NO_TEXT_LAYER, 'no_text_recognition', [
            'format' => 'image',
            'width' => is_array($size) ? (int) $size[0] : null,
            'height' => is_array($size) ? (int) $size[1] : null,
        ], pages: 1);
    }
}
