<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Ai\Attachments\Readers\Text;
use App\Domain\Legal\DataRooms\PaperFitness;
use App\Domain\Reporting\ReportWriter;
use App\Domain\Support\Figures;
use App\Domain\Support\Pdf\PdfRefused;
use App\Models\AiAttachment;

/**
 * A stored paper as the pages of a PDF, which is what a stamp can be put on.
 *
 * A PDF is one already. A picture is put on a page and a plain text is printed as it is written:
 * nothing in either is run, followed or fetched.
 */
final class PaperPages
{
    /** @throws PdfRefused */
    public static function of(AiAttachment $file, string $bytes): string
    {
        return match (true) {
            in_array($file->extension, PaperFitness::PDF, true) => $bytes,
            in_array($file->extension, PaperFitness::PICTURES, true) => ReportWriter::printed(self::picture((string) $file->mime, $bytes)),
            default => ReportWriter::printed(self::text($bytes)),
        };
    }

    /** @throws PdfRefused */
    private static function picture(string $mime, string $bytes): string
    {
        if (($why = PaperFitness::whyNotDrawn($bytes)) !== null) {
            throw $why;
        }

        [$wide, $high] = (array) getimagesizefromstring($bytes);
        $page = $wide > $high ? 'A4 landscape' : 'A4';
        $source = 'data:'.e($mime).';base64,'.base64_encode($bytes);

        return <<<HTML
            <!DOCTYPE html><html><head><meta charset="utf-8"><style>
            @page{size:{$page};margin:10mm}
            html,body{margin:0;height:100%}
            img{display:block;max-width:100%;max-height:100vh;margin:auto}
            </style></head><body><img src="{$source}" alt=""></body></html>
            HTML;
    }

    private static function text(string $bytes): string
    {
        // Bytes that are not words would go out as an empty page with a stamp on it.
        $written = ReportWriter::fenced(Figures::inSentence(Text::clean($bytes) ?? throw PdfRefused::damaged()));
        $letters = view('paper.letters')->render();

        return <<<HTML
            <!DOCTYPE html><html><head><meta charset="utf-8"><style>
            @page{size:A4;margin:18mm 16mm 22mm}
            {$letters}
            body{font-size:10.5pt;line-height:1.65}
            pre{margin:0;font:inherit;white-space:pre-wrap;overflow-wrap:anywhere;unicode-bidi:plaintext;text-align:start}
            </style></head><body><pre dir="auto">{$written}</pre></body></html>
            HTML;
    }
}
