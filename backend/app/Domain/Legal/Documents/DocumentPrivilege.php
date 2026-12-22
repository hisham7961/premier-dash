<?php

declare(strict_types=1);

namespace App\Domain\Legal\Documents;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Models\LegalCase;
use App\Models\LegalDocument;
use App\Models\Notification;
use App\Models\Scopes\PrivilegeScope;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use WeakMap;

/**
 * Marking a document privileged, lifting it, and the record of everybody who opened one.
 *
 * It covers every version of the document, since the version before says nearly the same thing, and
 * a version recorded later inherits it.
 */
final class DocumentPrivilege
{
    public const MARKED = 'legal.document.privilege_marked';

    public const LIFTED = 'legal.document.privilege_lifted';

    public const READ = 'legal.document.privileged_read';

    /**
     * What has been noted already, by request: a page that loads a document three times is one
     * reading, and the next page is another.
     *
     * @var WeakMap<Request, array<string, true>>
     */
    private WeakMap $noted;

    public function __construct(private readonly AuditLogger $audit)
    {
        $this->noted = new WeakMap;
    }

    /**
     * @return array{0: LegalDocument|null, 1: list<string>}
     */
    public function mark(LegalDocument $document, string $reason, ?int $caseId, User $by): array
    {
        $problems = [];

        if (trim($reason) === '') {
            $problems[] = 'missing:reason';
        }

        if ($caseId !== null && ! LegalCase::query()->whereKey($caseId)->where('legal_entity_id', $document->legal_entity_id)->exists()) {
            $problems[] = 'case_not_found';
        }

        if ($document->privileged_at !== null) {
            $problems[] = 'already_privileged';
        }

        return $problems !== [] ? [null, $problems] : [$this->write($document, [
            'privileged_at' => CarbonImmutable::now(),
            'privileged_by' => $by->id,
            'privilege_reason' => trim($reason),
            'privileged_for_case_id' => $caseId,
        ], self::MARKED, $by), []];
    }

    /**
     * @return array{0: LegalDocument|null, 1: list<string>}
     */
    public function lift(LegalDocument $document, string $reason, User $by): array
    {
        $problems = [];

        if (trim($reason) === '') {
            $problems[] = 'missing:reason';
        }

        if ($document->privileged_at === null) {
            $problems[] = 'not_privileged';
        }

        return $problems !== [] ? [null, $problems] : [$this->write($document, [
            'privileged_at' => null, 'privileged_by' => null, 'privilege_reason' => null, 'privileged_for_case_id' => null,
        ], self::LIFTED, $by, ['reason' => trim($reason), 'was_privileged_because' => $document->privilege_reason]), []];
    }

    /**
     * Somebody opened one. Written before the document is handed over, and if it cannot be written
     * the document is not handed over.
     */
    public function read(LegalDocument $document): void
    {
        // A row loaded for some of its columns shows nobody the document.
        if (($document->getAttributes()['privileged_at'] ?? null) === null) {
            return;
        }

        $context = app(LegalEntityContext::class);
        $reader = $context->user();

        // Nobody is reading when a job or a command is: a hold check and a purge see the whole
        // table by design, and neither shows it to a person.
        if ($reader === null || $context->isUnscoped()) {
            return;
        }

        $request = request();
        $noted = $this->noted[$request] ?? [];
        $once = $reader->id.':'.$document->id;

        if (isset($noted[$once])) {
            return;
        }

        $this->noted[$request] = [...$noted, $once => true];
        $this->audit->log(self::READ, $document, [], ['legal_entity_id' => (int) $document->legal_entity_id], $reader);
    }

    /** What a new version of a document inherits from the one it replaces, and a redacted copy from its source. */
    public static function inherited(int $sourceId): array
    {
        $before = LegalDocument::query()->withoutGlobalScope(PrivilegeScope::class)->whereKey($sourceId)->toBase()
            ->first(['privileged_at', 'privileged_by', 'privilege_reason', 'privileged_for_case_id']);

        return $before === null || $before->privileged_at === null ? [] : (array) $before;
    }

    /**
     * @param  array<string, mixed>  $columns
     * @param  array<string, mixed>  $said  the words of the act. Why a paper is privileged stays on the paper for as
     *                                      long as it is, and goes onto the record of the act that lifts it.
     */
    private function write(LegalDocument $document, array $columns, string $act, User $by, array $said = []): LegalDocument
    {
        return DB::transaction(function () use ($document, $columns, $act, $said, $by): LegalDocument {
            $versions = $this->versionsOf($document);
            LegalDocument::query()->whereKey($versions)->update($columns);

            // Its lines on a letter are read by people who are no longer told that the paper exists.
            if ($act === self::MARKED) {
                DocumentReadings::takeLinesBack($versions);
            }

            // So are the notices already given of the day it ends, which can name it.
            Notification::query()->where('data->kind', 'document')->whereIn('data->record_id', array_map(strval(...), $versions))
                ->update(['also_requires' => json_encode($act === self::MARKED ? [Permissions::LEGAL_VIEW_PRIVILEGED] : [], JSON_THROW_ON_ERROR)]);

            $this->audit->log($act, $document, [], [
                'legal_entity_id' => (int) $document->legal_entity_id,
                'versions' => $versions,
                ...$said,
            ], $by);

            return $document->refresh();
        });
    }

    /** @return list<int> the document and every version before and after it */
    private function versionsOf(LegalDocument $document): array
    {
        $found = [(int) $document->id];

        do {
            $before = count($found);
            $found = LegalDocument::query()
                ->where('legal_entity_id', $document->legal_entity_id)
                ->where(static fn ($query) => $query
                    ->whereKey($found)
                    ->orWhereIn('supersedes_id', $found)
                    ->orWhereIn('superseded_by_id', $found))
                ->lockForUpdate()
                ->pluck('id')->map(intval(...))->sort()->values()->all();
        } while (count($found) !== $before);

        return $found;
    }
}
