<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Ports;

use App\Domain\Access\AuditLogger;
use App\Models\User;

/**
 * Stands before whoever puts things into words, for every text of a model the center shows. One that says one of the
 * things in {@see NotToBeSaid}, or tells a number that does not stand in the record, is dropped as a whole, and what it
 * was about stands without words, as it does without a provider.
 */
final readonly class FairWords implements PutsIntoWords
{
    public function __construct(private PutsIntoWords $writer, private AuditLogger $audit) {}

    /** @throws WordsNotKept */
    public function about(object $finished, User $reader, string $language): ?Words
    {
        [$record] = RecordInSentences::of($finished);

        // Nothing a text could be held against.
        if ($record === null) {
            return null;
        }

        $words = $this->writer->about($finished, $reader, $language);

        if ($words === null || NotToBeSaid::in($words->text) !== []) {
            return null;
        }

        $strange = NumbersInWords::strange($words->text, [$record->inWords($language), $record->names]);

        if ($strange !== []) {
            // How many, and not which: the trail does not repeat what the model said.
            $this->audit->log('strategy.words.refused', null, [], ['legal_entity_id' => $record->companyId, 'kind' => $record->kind, 'language' => $language, 'model' => $words->model, 'numbers' => count($strange)], actor: $reader);

            throw new WordsNotKept(WordsNotKept::NUMBERS);
        }

        return $words;
    }
}
