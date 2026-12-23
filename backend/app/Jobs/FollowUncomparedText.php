<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Legal\Monitoring\UncomparedTexts;
use App\Jobs\Contracts\LegalWork;
use App\Models\LegalSourceVersion;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * One text a rule in force rests on: somebody has the work of comparing it with the original, or the
 * work is over because nothing in force rests on it any more.
 */
final class FollowUncomparedText implements LegalWork, ShouldBeUnique, ShouldQueue
{
    use Queueable;

    /** The work is opened once however often it is asked for. */
    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120];

    public int $timeout = 60;

    public function __construct(public readonly int $textId)
    {
        $this->onQueue('legal');
    }

    public function uniqueId(): string
    {
        return 'uncompared-text:'.$this->textId;
    }

    public function uniqueFor(): int
    {
        return 900;
    }

    public function handle(UncomparedTexts $uncompared): void
    {
        $text = LegalSourceVersion::query()->with(['source.reader', 'source.readerNamer'])->find($this->textId);

        if ($text instanceof LegalSourceVersion) {
            $uncompared->follow($text);
        }
    }

    /** The text is still listed on the page of sources, which reads the rules and not the work. */
    public function failed(?Throwable $e): void
    {
        Log::warning('legal.uncompared_text_not_followed', [
            'legal_source_version_id' => $this->textId, 'because' => $e === null ? null : $e::class,
        ]);
    }
}
