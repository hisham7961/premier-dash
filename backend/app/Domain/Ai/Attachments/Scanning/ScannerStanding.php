<?php

declare(strict_types=1);

namespace App\Domain\Ai\Attachments\Scanning;

use App\Domain\Access\AuditLogger;
use App\Models\AiAttachment;
use App\Models\AuditLog;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Whether the scanner is there, what it knows, and how many files wait for it.
 *
 * That it stopped answering is said once on the trail, and once more when it answers again. The later
 * of the two is how things stand.
 */
final readonly class ScannerStanding
{
    public const SILENT = 'files.scanner_silent';

    public const ANSWERS = 'files.scanner_answers';

    /** ClamAV itself warns of definitions older than this. */
    private const DEFINITIONS_LAST_DAYS = 7;

    private const MISSED = 'premier:file-scanner:missed-since';

    public function __construct(private FileScanner $scanner, private AuditLogger $audit) {}

    /** After it was asked. One answer missed is a restart, and the second in a row is somebody's business. */
    public function heard(bool $answered): void
    {
        if ($answered) {
            Cache::forget(self::MISSED);

            if ($this->silentSince() !== null) {
                $this->audit->log(self::ANSWERS);
            }

            return;
        }

        if (! Cache::add(self::MISSED, now()->toIso8601String(), now()->addHour()) && $this->silentSince() === null) {
            $this->audit->log(self::SILENT, null, [], ['since' => Cache::get(self::MISSED)]);
        }
    }

    /**
     * @return array{connected: bool, answers: ?bool, engine: ?string, version: ?string, definitions_on: ?string,
     *     definitions_are_old: bool, silent_since: ?string, waiting: int, waiting_since: ?string}
     */
    public function now(): array
    {
        if ($this->scanner instanceof NoFileScanner) {
            return [
                'connected' => false, 'answers' => null, 'engine' => null, 'version' => null, 'definitions_on' => null,
                'definitions_are_old' => false, 'silent_since' => null, 'waiting' => 0, 'waiting_since' => null,
            ];
        }

        // One that cannot be asked about itself is not said to be silent. Nobody knows.
        $asked = $this->scanner instanceof AnswersForItself;
        $about = $asked ? $this->scanner->about() : null;
        $on = self::definitionsOn($about['version'] ?? null);
        $waiting = AiAttachment::query()->where('scan_state', ScanVerdict::NOT_SCANNED)->whereNotNull('path');

        return [
            'connected' => true,
            'answers' => $asked ? $about !== null : null,
            'engine' => $about['engine'] ?? null,
            'version' => $about['version'] ?? null,
            'definitions_on' => $on?->toDateString(),
            'definitions_are_old' => $on !== null && $on->lt(now()->subDays(self::DEFINITIONS_LAST_DAYS)),
            'silent_since' => $asked && $about === null ? $this->silentSince() : null,
            'waiting' => (clone $waiting)->count(),
            'waiting_since' => self::said((clone $waiting)->min('created_at')),
        ];
    }

    private function silentSince(): ?string
    {
        $last = AuditLog::query()->whereIn('action', [self::SILENT, self::ANSWERS])->orderByDesc('id')->first();

        return $last?->action === self::SILENT ? $last->created_at?->toIso8601String() : null;
    }

    /** `1.4.7/27500/Tue Dec 22 09:14:02 2026`: the last part is the day of the newest definitions. */
    private static function definitionsOn(?string $version): ?CarbonImmutable
    {
        $day = explode('/', (string) $version, 3)[2] ?? null;

        try {
            return $day === null ? null : CarbonImmutable::parse($day, 'UTC');
        } catch (Throwable) {
            return null;
        }
    }

    private static function said(?string $at): ?string
    {
        return $at === null ? null : CarbonImmutable::parse($at, config('app.timezone'))->toIso8601String();
    }
}
