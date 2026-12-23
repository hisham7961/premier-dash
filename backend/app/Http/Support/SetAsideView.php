<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Attachments\Scanning\ScannerStanding;
use App\Domain\Ai\Attachments\Scanning\SetAside;
use App\Domain\Legal\Closing\ClosingDocuments;
use App\Domain\Legal\Documents\DocumentDisclosure;
use App\Models\AiAttachment;
use App\Models\ClosingDocument;
use App\Models\User;

/**
 * A file the malware scan found something in, and the scanner itself, as whoever runs the platform
 * sees them.
 *
 * That person may reach none of the businesses. What the file is called says whom it is about, so the
 * name is given only to somebody who could have read it where it lay. Everybody else decides from what it
 * is, what was found in it, where it came in and who brought it, which is enough to decide.
 */
final readonly class SetAsideView
{
    public const WORDS = 'files_set_aside';

    public function __construct(
        private SetAside $aside,
        private ScannerStanding $standing,
        private CompanyContext $companies,
        private LegalEntityContext $entities,
        private ClosingDocuments $closings,
    ) {}

    /** @return array<string, mixed> */
    public function row(AiAttachment $file, User $reader): array
    {
        $place = self::placeOf($file);
        $named = $this->mayName($file, $reader);
        $why = static fn (array $problems): array => array_map(
            static fn (array $said): array => ['key' => $said['code'], 'text' => $said['en'], 'text_ar' => $said['ar']],
            Refusal::sentences($problems, self::WORDS),
        );
        $destroying = $this->aside->against($file, AiAttachment::DESTROYED);

        return [
            'id' => (int) $file->id,
            'name' => $named ? $file->original_name : null,
            'name_withheld' => ! $named,
            'extension' => $file->extension,
            'bytes' => (int) $file->bytes,
            'sha256' => $file->sha256,
            'place' => ['key' => $place, ...Words::name(self::WORDS.'.place.'.$place)],
            'brought_by' => $file->uploader?->name,
            'brought_at' => $file->created_at?->toIso8601String(),
            'finding' => $file->scan_finding,
            'engine' => $file->scan_engine,
            'engine_version' => $file->scan_engine_version,
            'found_at' => $file->scanned_at?->toIso8601String(),
            'standing' => self::standingOf($file),
            'decided_by' => $file->decider?->name,
            'decided_at' => $file->set_aside_decided_at?->toIso8601String(),
            'reason' => $file->set_aside_reason,
            'may' => [
                'keep' => $this->aside->against($file, AiAttachment::KEPT) === [],
                'destroy' => $destroying === [],
            ],
            // Of the two only destroying can be refused for a reason the page does not show already.
            'why_not_destroyed' => $file->path === null ? [] : $why($destroying),
        ];
    }

    /** @return array<string, mixed> whether the scanner is there, in words, and what waits for it */
    public function scanner(): array
    {
        $now = $this->standing->now();
        $state = match (true) {
            ! $now['connected'] => 'off',
            $now['answers'] === null => 'connected',
            $now['answers'] => 'answering',
            default => 'silent',
        };

        return [
            'state' => ['key' => $state, ...Words::name(self::WORDS.'.scanner.'.$state), ...Words::text(self::WORDS.'.scanner_means.'.$state)],
            ...array_diff_key($now, ['connected' => true, 'answers' => true, 'definitions_are_old' => true]),
            'warning' => $now['definitions_are_old'] ? Words::text(self::WORDS.'.definitions_are_old') : null,
        ];
    }

    private static function placeOf(AiAttachment $file): string
    {
        return match (true) {
            $file->ai_conversation_id !== null => 'conversation',
            $file->legal_entity_id !== null => 'legal_document',
            $file->closing_period_id !== null => 'closing',
            $file->legal_source_id !== null => 'source',
            default => 'taken_away',
        };
    }

    /** @return array{key: string, name: string, name_ar: string} */
    private static function standingOf(AiAttachment $file): array
    {
        $key = match (true) {
            $file->set_aside_decision !== null => (string) $file->set_aside_decision,
            // Its time ran out before anybody decided.
            $file->path === null => AiAttachment::DESTROYED,
            default => 'undecided',
        };

        return ['key' => $key, ...Words::name(self::WORDS.'.standing.'.$key)];
    }

    /** Whether this reader could have read the name where the file lay, and in no other case. */
    private function mayName(AiAttachment $file, User $reader): bool
    {
        if ((int) $file->user_id === (int) $reader->id) {
            return true;
        }

        if ($file->legal_source_id !== null) {
            return $reader->hasPermission(Permissions::LEGAL_VIEW);
        }

        if ($file->legal_entity_id !== null) {
            $paper = $file->legalDocument;

            return $paper !== null
                && $reader->hasPermission(Permissions::LEGAL_VIEW)
                && $this->entities->isGranted((int) $file->legal_entity_id)
                && $file->stillReadableBy($this->companies->grantedIds())
                && ($paper->privileged_at === null || $reader->hasPermission(Permissions::LEGAL_VIEW_PRIVILEGED))
                && DocumentDisclosure::visibleTo($reader)->showsWordsOf($paper);
        }

        if ($file->closing_period_id !== null) {
            $paper = ClosingDocument::query()->where('ai_attachment_id', $file->id)->first();

            return $paper !== null && $this->closings->mayOpen($paper, $reader);
        }

        // Somebody's own conversation, or a place that is gone.
        return false;
    }
}
