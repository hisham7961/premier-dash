<?php

declare(strict_types=1);

namespace App\Domain\Ai\Attachments;

use App\Domain\Research\DocumentWords;
use App\Domain\Research\ReadsDocuments;
use App\Domain\Research\Why;
use App\Domain\Support\TemporaryFolder;
use App\Models\AiAttachment;
use RuntimeException;

/** Reads a paper of a public site with the reader every file of the product goes through. */
final readonly class PublicPaper implements ReadsDocuments
{
    public function __construct(private Attachments $attachments) {}

    public function read(string $bytes): DocumentWords
    {
        $read = TemporaryFolder::during(function (string $folder) use ($bytes): Extraction {
            if (file_put_contents($folder.'/source', $bytes) === false) {
                throw new RuntimeException('The document could not be written where its reader can open it.');
            }

            return $this->attachments->extract($folder.'/source', Kinds::PDF, 'pdf');
        });

        return match (true) {
            $read->usable() && trim((string) $read->text) !== '' => DocumentWords::of(trim((string) $read->text), $read->truncated),
            in_array($read->state, [AiAttachment::NO_TEXT_LAYER, AiAttachment::EMPTY], true) => DocumentWords::none(Why::PICTURES_OF_TEXT),
            default => DocumentWords::none(Why::PAPER_NOT_READ),
        };
    }
}
