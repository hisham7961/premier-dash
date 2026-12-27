<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Procedures;

use App\Domain\Enterprise\Written\Papers;
use App\Models\EnterpriseProcedureVersion;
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
        return $one->legal_document_id !== null && Papers::mayRead($one->legalDocument, $reader) ? $one->legalDocument->latestExtraction?->text : null;
    }
}
