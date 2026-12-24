<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Legal\Books\TypedEntries;
use App\Models\LegalAccountingEntry;
use App\Models\LegalAccountingImport;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\User;

/**
 * One record of the books a company keeps here, as every page of them shows it: what it says, where it
 * stands on its way to being counted, and what this reader may do with it.
 */
final class BookRecordShown
{
    public const WITH = [
        'entries', 'preparedBy', 'reviewedBy', 'sentBackBy', 'acceptedBy', 'closedBy', 'approval',
        'evidenceDocument.'.LegalDocument::FILED_UNDER, 'reverses', 'reversal', 'reversalAsked',
    ];

    /** @return array<string, mixed> an entry somebody typed */
    public static function entry(LegalAccountingImport $entry, EntityRecords $records, User $reader): array
    {
        $debit = $entry->lineOn('debit');

        return [
            ...self::step($entry, $reader),
            'date' => $debit?->entry_date->toDateString(),
            'amount' => $debit?->debit,
            'currency' => $debit?->currency,
            'debit' => self::account($debit),
            'credit' => self::account($entry->lineOn('credit')),
            'description' => $debit?->description,
            'reference' => $debit?->reference,
            'source_note' => $entry->source_note,
            'document' => $records->paper($entry->evidenceDocument),
            'booked_by' => $entry->acceptedBy?->name,
            'booked_at' => $entry->accepted_at?->toIso8601String(),
            'reverses' => self::other($entry->reverses),
            'reversal_reason' => $entry->reversal_reason,
            'reversed_by' => self::other($entry->reversal),
        ];
    }

    /** @return array<string, mixed> somebody's word that nothing was booked in some months */
    public static function word(LegalAccountingImport $word, EntityRecords $records, User $reader): array
    {
        return [
            ...self::step($word, $reader),
            'from' => $word->covers_from?->toDateString(),
            'to' => $word->covers_to?->toDateString(),
            'source_note' => $word->source_note,
            'document' => $records->paper($word->evidenceDocument),
            'said_by' => ($word->preparedBy ?? $word->acceptedBy)?->name,
            'said_at' => ($word->handed_in_at ?? $word->accepted_at)?->toIso8601String(),
        ];
    }

    /**
     * Where any record stands and who had it in hand. The digest is what whoever approves sends back, so
     * that their yes is to what they were shown.
     *
     * @return array<string, mixed>
     */
    public static function step(LegalAccountingImport $record, User $reader): array
    {
        $may = OwnBooksDoor::mayDoWith($reader, $record);

        return [
            'id' => (int) $record->id,
            'kind' => $record->kind,
            'state' => $record->state,
            'state_name' => Words::name('legal_books.states.'.$record->state),
            'prepared_by' => $record->preparedBy?->name,
            'handed_in_at' => $record->handed_in_at?->toIso8601String(),
            'reviewed_by' => $record->reviewedBy?->name,
            'reviewed_at' => $record->reviewed_at?->toIso8601String(),
            'approved_by' => $record->before_the_rule ? null : $record->acceptedBy?->name,
            'approved_at' => $record->before_the_rule ? null : $record->accepted_at?->toIso8601String(),
            'before_the_rule' => $record->before_the_rule === true && $record->state === LegalAccountingImport::ACCEPTED,
            'sent_back' => $record->state !== LegalAccountingImport::SENT_BACK ? null : [
                'by' => $record->sentBackBy?->name, 'at' => $record->sent_back_at?->toIso8601String(), 'reason' => $record->sent_back_reason,
            ],
            'digest' => $may['approve'] ? $record->approval?->payload_digest : null,
            // What only somebody who sees all of the books can notice, said to whoever has to answer for it.
            'is_there_already' => ($may['review'] || $may['approve']) && ($entity = LegalEntity::query()->find($record->legal_entity_id)) !== null
                && TypedEntries::isAnother($entity, $record),
            'may' => $may,
        ];
    }

    /** @return array<string, mixed>|null */
    private static function account(?LegalAccountingEntry $line): ?array
    {
        return $line === null ? null : [
            'code' => $line->account_code, 'name' => $line->account_name,
            'type' => ['key' => $line->account_type, ...Words::name('legal_books.types.'.$line->account_type)],
        ];
    }

    /** @return array{id: int, date: ?string}|null */
    private static function other(?LegalAccountingImport $entry): ?array
    {
        return $entry === null ? null : ['id' => (int) $entry->id, 'date' => $entry->covers_from?->toDateString()];
    }
}
