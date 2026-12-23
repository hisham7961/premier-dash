<?php

declare(strict_types=1);

namespace App\Domain\Legal\DataRooms;

use App\Domain\Legal\EntityBooks;
use App\Domain\Support\Pdf\PdfRefused;
use App\Domain\Support\Pdf\StampedPdf;
use App\Models\AiAttachment;
use App\Models\LegalDataRoomDocument;
use App\Models\LegalDocument;

/**
 * Whether a paper may go to somebody outside, asked when it is put in a room and again each time the
 * room serves it.
 *
 * Nothing leaves without the room's stamp on it, so what cannot carry one cannot go in. Nor can a
 * privileged paper: whoever is sent it has been given the privilege with it, so somebody lifts the
 * marker first and says why.
 */
final class PaperFitness
{
    /** What the stamp can be put on, by the extension the file arrived with. */
    public const PDF = ['pdf'];

    public const PICTURES = ['png', 'jpg', 'jpeg', 'gif', 'webp', 'bmp'];

    public const TEXTS = ['txt', 'md'];

    /** Most dots of a picture that is put on a page of its own. */
    public const MOST_DOTS = 64_000_000;

    /** @return list<string> why this paper cannot be put in a room, or nothing */
    public function problemsAdding(LegalDocument $paper): array
    {
        $problems = [...$this->problemsNow($paper), ...($paper->isADraft() ? ['paper_is_a_draft'] : [])];

        return $problems !== [] ? $problems : self::problemsWithTheFile($paper);
    }

    /**
     * Why it cannot be served at this moment, or nothing. What it says is read from the record alone:
     * the file is opened, and held to its hash, by whoever hands it over.
     *
     * @return list<string>
     */
    public function problemsNow(LegalDocument $paper): array
    {
        return array_keys(array_filter([
            'paper_privileged' => $paper->privileged_at !== null,
            'paper_retired' => $paper->state === LegalDocument::RETIRED,
            'paper_has_no_file' => $paper->bytesAreGone(),
            'paper_set_aside' => $paper->attachment?->isQuarantined() === true,
            'paper_awaits_a_scan' => $paper->attachment?->awaitsAScan() === true,
            // Kept for a company that is no longer this entity's, it is no longer the entity's to send.
            'paper_is_anothers' => $paper->attachment !== null
                && $paper->legalEntity !== null
                && ! $paper->attachment->stillReadableBy(EntityBooks::verifiedCompanies($paper->legalEntity)),
            'paper_takes_no_stamp' => $paper->attachment !== null
                && ! in_array($paper->attachment->extension, [...self::PDF, ...self::PICTURES, ...self::TEXTS], true),
        ]));
    }

    /**
     * The same for a paper standing in a room, which also has to be the file that was put there.
     *
     * A paper marked privileged since is absent for a guest, who is nobody here, and that is the answer.
     *
     * @return list<string>
     */
    public function problemsServing(LegalDataRoomDocument $kept): array
    {
        if ($kept->document === null) {
            return ['paper_privileged'];
        }

        $problems = $this->problemsNow($kept->document);

        return $problems === [] && ! hash_equals((string) $kept->sha256, (string) $kept->document->attachment?->sha256)
            ? ['paper_is_not_the_one_kept']
            : $problems;
    }

    /** @return list<string> */
    private static function problemsWithTheFile(LegalDocument $paper): array
    {
        [$bytes, $problem] = $paper->attachment?->toHandOver() ?? [null, 'integrity:no_original'];

        if ($bytes === null) {
            return [match ($problem) {
                'quarantined:file' => 'paper_set_aside',
                'waiting:scan' => 'paper_awaits_a_scan',
                default => 'paper_is_not_the_one_kept',
            }];
        }

        if (in_array($paper->attachment?->extension, self::PICTURES, true)) {
            return ($why = self::whyNotDrawn($bytes)) === null ? [] : ['paper_'.$why->why];
        }

        if (in_array($paper->attachment?->extension, self::TEXTS, true)) {
            return $paper->attachment?->state === AiAttachment::FAILED ? ['paper_damaged'] : [];
        }

        try {
            StampedPdf::tryOn($bytes);

            return [];
        } catch (PdfRefused $refused) {
            return ['paper_'.$refused->why];
        }
    }

    /**
     * Why a picture cannot be put on a page, or nothing. A small file can hold a picture that takes more
     * room to be drawn than the server has, and what it measures is read without drawing it.
     */
    public static function whyNotDrawn(string $picture): ?PdfRefused
    {
        $measured = getimagesizefromstring($picture);

        return match (true) {
            $measured === false => PdfRefused::damaged(),
            $measured[0] * $measured[1] > self::MOST_DOTS => PdfRefused::tooLarge(),
            default => null,
        };
    }
}
