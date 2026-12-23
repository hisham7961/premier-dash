<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Ai\Attachments\Attachments;
use App\Models\AiAttachment;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Read a kept file that nothing has read yet.
 *
 * One the malware scan held and has cleared since, and one with pages that are pictures, which take
 * longer than somebody waits in front of a screen. A paper of a legal person has a history of readings
 * and is read by {@see ReadLegalDocument}; every other file says on its own row what is in it, and that
 * is written here.
 */
final class ReadAttachment implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    /** @var list<int> */
    public array $backoff = [60];

    /** Above what recognising the longest scan may take, and below what the queue's workers are given. */
    public int $timeout = 900;

    public function __construct(public readonly int $attachmentId)
    {
        $this->onQueue('reading');
    }

    /** By the job for where it lies. Does nothing for a file that was read already, or has no paper yet. */
    public static function soon(AiAttachment $file, ?User $by = null): void
    {
        if ($file->failure !== AiAttachment::READING_QUEUED) {
            return;
        }

        if ($file->legal_entity_id === null) {
            self::dispatch((int) $file->id)->afterCommit();

            return;
        }

        $paper = $file->legalDocument()->value('id');

        if ($paper !== null) {
            ReadLegalDocument::dispatch((int) $file->legal_entity_id, (int) $paper, $by?->id)->afterCommit();
        }
    }

    public function uniqueId(): string
    {
        return 'attachment-reading:'.$this->attachmentId;
    }

    public function uniqueFor(): int
    {
        return $this->timeout;
    }

    public function handle(Attachments $files): void
    {
        $file = AiAttachment::query()->find($this->attachmentId);

        if ($file === null || $file->failure !== AiAttachment::READING_QUEUED) {
            return;
        }

        $again = $files->readAgain($file);

        DB::transaction(function () use ($again): void {
            $file = AiAttachment::query()->lockForUpdate()->find($this->attachmentId);

            // Taken away, set aside or held in the meantime. What it says of itself then stands.
            if ($file === null || $file->failure !== AiAttachment::READING_QUEUED || $file->awaitsAScan()) {
                return;
            }

            $file->forceFill($again === null ? self::notRead() : [
                ...$again['extraction']->columns($again['flags']),
                'text' => $again['text'],
            ])->save();
        });
    }

    /** Somebody is told that it is being read. It is not, so it says that it could not be. */
    public function failed(?Throwable $e): void
    {
        self::gaveUp($this->attachmentId);
    }

    public static function gaveUp(int $attachmentId): void
    {
        AiAttachment::query()->whereKey($attachmentId)->where('failure', AiAttachment::READING_QUEUED)->update(self::notRead());
    }

    /** @return array{state: string, failure: string} */
    private static function notRead(): array
    {
        return ['state' => AiAttachment::FAILED, 'failure' => AiAttachment::READING_CUT_OFF];
    }
}
