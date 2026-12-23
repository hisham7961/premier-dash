<?php

declare(strict_types=1);

namespace App\Domain\Legal;

use App\Domain\Access\AuditLogger;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * What a correction of a record changes: each particular from what to what.
 *
 * A sentence somebody wrote is named and not repeated, wherever this goes. An amount goes to the
 * record's own history, which asks who is reading, and on the audit trail it is only named.
 */
final class Corrections
{
    /**
     * Put the particulars given on the record, which is not saved, and say what that changes.
     *
     * @param  array<string, mixed>  $given
     * @param  list<string>  $sentences
     * @return array<string, array{from: mixed, to: mixed}|null> null for a sentence
     */
    public static function put(Model $record, array $given, array $sentences): array
    {
        $before = self::read($record, array_keys($given));
        $changes = [];

        foreach (self::read($record->forceFill($given), array_keys($given)) as $field => $now) {
            if ($before[$field] !== $now) {
                $changes[$field] = in_array($field, $sentences, true) ? null : ['from' => $before[$field], 'to' => $now];
            }
        }

        return $changes;
    }

    /**
     * One entry for the whole correction. What cannot be said there is named beside it.
     *
     * @param  array<string, array{from: mixed, to: mixed}|null>  $changes
     * @param  list<string>  $guarded  fields whose content asks for more than reading the trail does
     * @param  array<string, mixed>  $context
     */
    public static function say(AuditLogger $audit, string $action, Model $record, array $changes, array $guarded, array $context, mixed $by): void
    {
        $said = array_diff_key(array_filter($changes, is_array(...)), array_flip($guarded));

        $audit->log($action, $record, $said, [
            'legal_entity_id' => (int) $record->getAttribute('legal_entity_id'),
            'fields' => array_values(array_diff(array_keys($changes), array_keys($said))),
            ...$context,
        ], $by);
    }

    /**
     * @param  list<string>  $fields
     * @return array<string, mixed>
     */
    private static function read(Model $record, array $fields): array
    {
        $read = [];

        foreach ($fields as $field) {
            $value = $record->getAttribute($field);

            if ($value instanceof DateTimeInterface) {
                $value = $value->format('Y-m-d');
            } elseif (is_array($value)) {
                sort($value);
                $value = $value === [] ? null : $value;
            } elseif ($value !== null && str_ends_with($field, '_id')) {
                $value = (int) $value;
            } elseif (is_string($value)) {
                $value = trim($value) === '' ? null : trim($value);
            }

            $read[$field] = $value;
        }

        return $read;
    }
}
