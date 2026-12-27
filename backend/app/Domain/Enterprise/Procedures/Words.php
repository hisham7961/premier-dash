<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Procedures;

use App\Domain\Enterprise\Written\Papers;
use App\Models\EnterpriseProcedureVersion;
use App\Models\LegalDocumentExtraction;
use App\Models\User;

/** Everything a version says, in one text: what it is about, its words or those of its paper, its steps in their order. */
final class Words
{
    /** @param  array<int, array{text: string}>  $steps */
    public static function of(string $title, ?string $summary, ?string $text, array $steps): string
    {
        $lines = array_map(static fn (array $one, int $at): string => ($at + 1).'. '.$one['text'], array_values($steps), array_keys(array_values($steps)));

        return implode("\n\n", array_filter([$title, $summary, $text, $lines === [] ? null : implode("\n", $lines)]));
    }

    /** As a reader has it: a paper they may not open in the archive is not opened here either. */
    public static function shownTo(User $reader, EnterpriseProcedureVersion $one): string
    {
        return self::of($one->title, $one->summary, $one->text ?? self::ofThePaper($reader, $one), $one->steps);
    }

    public static function ofThePaper(User $reader, EnterpriseProcedureVersion $one): ?string
    {
        return $one->legal_document_id !== null && Papers::mayRead($one->legalDocument, $reader) ? self::reading($one)?->text : null;
    }

    /** A draft goes by the last reading of its paper. Once it was asked for it stays with the one that was there: a later one is a change, and a change is another version. */
    public static function reading(EnterpriseProcedureVersion $one): ?LegalDocumentExtraction
    {
        return match (true) {
            $one->legal_document_id === null || $one->forgotten_at !== null => null,
            $one->state === EnterpriseProcedureVersion::DRAFT => $one->legalDocument?->latestExtraction,
            default => $one->reading,
        };
    }

    /** Whether its paper was read again since and says something else. */
    public static function readOtherwiseSince(EnterpriseProcedureVersion $one): bool
    {
        $last = $one->legal_document_id === null || $one->forgotten_at !== null ? null : $one->legalDocument?->latestExtraction;

        return $last?->text_sha256 !== null && $last->text_sha256 !== self::reading($one)?->text_sha256;
    }
}
