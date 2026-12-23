<?php

declare(strict_types=1);

namespace App\Domain\Ai\Attachments\Scanning;

use App\Domain\Access\AuditLogger;
use App\Models\AiAttachment;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The files a malware scan found something in, and what a person decides about each.
 *
 * Such a file opens for nobody. It is kept shut or it is destroyed, by somebody who gives a reason, and
 * there is no third way: one that was found in error is sent again once the scanner knows better, and
 * is then a file like any other.
 *
 * The trail says that it happened, where and what was found. It never says what the file is called: a
 * name says whom it is about, and the trail is read by more people than the file is.
 */
final readonly class SetAside
{
    public const LEAST_WORDS = 5;

    public const MOST_WORDS = 1000;

    public function __construct(private AuditLogger $audit) {}

    /** Said once, when it is found. Whoever runs the platform is told from the trail. */
    public function tell(AiAttachment $file, ?User $by = null): void
    {
        $this->audit->log('files.set_aside', $file, [], self::about($file), $by, self::companyOf($file));
    }

    /** One that would have been read once and not kept. It was refused, and nothing of it is here. */
    public function turnedAway(ScanVerdict $verdict, string $sha256, int $bytes, ?User $by): void
    {
        $this->audit->log('files.refused_at_the_door', null, [], [
            'engine' => $verdict->engine,
            'finding' => $verdict->finding,
            'sha256' => $sha256,
            'bytes' => $bytes,
        ], $by);
    }

    /** All of them. The ones that wait for a decision come first, and then the latest. */
    public function all(): Builder
    {
        return AiAttachment::query()
            ->where('scan_state', ScanVerdict::QUARANTINED)
            ->orderByRaw('case when set_aside_decision is null and path is not null then 0 else 1 end');
    }

    /** @return list<string> what stands against this decision, or nothing */
    public function against(AiAttachment $file, string $decision): array
    {
        return array_keys(array_filter([
            'not_set_aside' => ! $file->isQuarantined(),
            'already_gone' => $file->path === null,
            'already_kept' => $decision === AiAttachment::KEPT && $file->set_aside_decision === AiAttachment::KEPT,
            'under_a_hold' => $decision === AiAttachment::DESTROYED && $file->path !== null && $file->legalDocument()->where('legal_hold', true)->exists(),
        ]));
    }

    /**
     * Keep it shut, or destroy it. Kept can still become destroyed, and destroyed is the end of it.
     *
     * @return list<string> why it was not done, or nothing
     */
    public function decide(AiAttachment $file, string $decision, string $reason, User $by): array
    {
        return DB::transaction(function () use ($file, $decision, $reason, $by): array {
            $held = AiAttachment::query()->lockForUpdate()->findOrFail($file->id);
            $problems = $this->against($held, $decision);

            if ($problems !== []) {
                return $problems;
            }

            if ($decision === AiAttachment::DESTROYED) {
                $held->discard();
            }

            $held->forceFill([
                'set_aside_decision' => $decision,
                'set_aside_reason' => trim($reason),
                'set_aside_decided_by' => $by->id,
                'set_aside_decided_at' => now(),
            ])->save();

            // Why is on the file, for whoever may decide about it.
            $this->audit->log(
                $decision === AiAttachment::DESTROYED ? 'files.set_aside_destroyed' : 'files.set_aside_kept',
                $held, [], self::about($held), $by, self::companyOf($held),
            );

            return [];
        });
    }

    /** @return array<string, mixed> */
    private static function about(AiAttachment $file): array
    {
        return [
            'engine' => $file->scan_engine,
            'finding' => $file->scan_finding,
            'sha256' => $file->sha256,
            'bytes' => (int) $file->bytes,
        ];
    }

    /** The company whose trail this belongs to, where the file belongs to exactly one. */
    private static function companyOf(AiAttachment $file): ?int
    {
        $companies = $file->companyIds();

        return count($companies) === 1 ? $companies[0] : null;
    }
}
