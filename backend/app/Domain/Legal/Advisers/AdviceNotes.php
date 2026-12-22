<?php

declare(strict_types=1);

namespace App\Domain\Legal\Advisers;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permissions;
use App\Models\LegalAdviceNote;
use App\Models\User;
use App\Models\UserLegalEntityAccess;

/**
 * Notes under an engagement, from either side of it.
 *
 * One marked privileged is not there for a reader without that key, and nothing says that it is
 * not: the page carries the same sentence about such notes whether there are any or none.
 */
final class AdviceNotes
{
    public const WRITTEN = 'advisor.note_written';

    public const MARK_CHANGED = 'advisor.note_privilege_changed';

    public function __construct(private readonly AuditLogger $audit) {}

    /** @return array{0: LegalAdviceNote|null, 1: list<string>} */
    public function write(User $by, UserLegalEntityAccess $engagement, string $body, bool $privileged, ?AdviceSubject $about): array
    {
        $problems = array_keys(array_filter([
            'note_says_nothing' => trim($body) === '',
            // They could not read it back themselves.
            'privileged_is_not_open' => $privileged && ! $by->hasPermission(Permissions::LEGAL_VIEW_PRIVILEGED),
            'area_not_opened:'.($about?->area() ?? '') => $about !== null && $by->isFromOutside() && ! in_array($about->area(), $engagement->areas ?? [], true),
        ]));

        if ($problems !== []) {
            return [null, $problems];
        }

        $note = LegalAdviceNote::query()->create([
            'legal_entity_id' => $engagement->legal_entity_id,
            'engagement_id' => $engagement->id,
            'written_by' => $by->id,
            'body' => trim($body),
            'subject_kind' => $about?->kind,
            'subject_id' => $about?->record->getKey(),
            'privileged_at' => $privileged ? now() : null,
            'privileged_by' => $privileged ? $by->id : null,
        ]);

        // That one was written, and never that it was privileged: the trail is read by people who
        // may not know there is such a note.
        $this->audit->log(self::WRITTEN, $note, [], self::said($note), $by);

        return [$note, []];
    }

    /** @return list<string> */
    public function mark(User $by, LegalAdviceNote $note, bool $privileged): array
    {
        $problems = array_keys(array_filter([
            'privileged_is_not_open' => ! $by->hasPermission(Permissions::LEGAL_VIEW_PRIVILEGED),
            // Whoever wrote it decides what it is, and the business decides about its own.
            'not_your_note' => $by->isFromOutside() && (int) $note->written_by !== (int) $by->id,
            'mark_is_that_already' => ($note->privileged_at !== null) === $privileged,
        ]));

        if ($problems === []) {
            $note->update(['privileged_at' => $privileged ? now() : null, 'privileged_by' => $privileged ? $by->id : null]);
            $this->audit->log(self::MARK_CHANGED, $note, [], self::said($note), $by);
        }

        return $problems;
    }

    /** @return array<string, mixed> */
    private static function said(LegalAdviceNote $note): array
    {
        return ['legal_entity_id' => (int) $note->legal_entity_id, 'engagement_id' => (int) $note->engagement_id];
    }
}
