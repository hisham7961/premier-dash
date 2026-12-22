<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Notifications\NotificationTypes;
use App\Http\Controllers\Controller;
use App\Models\LegalWorkFailure;
use App\Providers\Legal\WatchedSubject;
use App\Providers\Legal\WorkWatch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * How the legal work is running, for whoever keeps the platform running: what is counted, from how many
 * somebody is told, who that is, and which work gave up lately.
 *
 * It reads the same counts the hourly look and the notices read. A count of legal entities' own records
 * is of those this reader was given, and it says so; a reader without the legal center gets none.
 */
final class LegalWorkHealthController extends Controller
{
    /** How far back work that gave up is listed. */
    private const DAYS = 14;

    public function __invoke(Request $request, WorkWatch $watch): JsonResponse
    {
        $readsTheCenter = $request->user()?->hasPermission(Permissions::LEGAL_VIEW) === true;
        $notices = NotificationTypes::catalogue();
        $rights = Permissions::catalogue();

        return response()->json([
            'data' => array_map(static function (WatchedSubject $subject) use ($readsTheCenter, $notices, $rights): array {
                $withheld = $subject->ofEntities && ! $readsTheCenter;
                $count = $withheld ? null : $subject->count();
                $notice = $notices[$subject->alert];
                $right = $rights[$subject->permission()] ?? null;

                return [
                    'key' => $subject->key,
                    'name' => $subject->said('name'),
                    'counts' => $subject->said('counts'),
                    'count' => $count,
                    'told_from' => $subject->limit,
                    'over' => $subject->isOver($count),
                    'of_your_entities' => $subject->ofEntities,
                    // Nothing to count it from, or nothing this reader may count. Neither is nought.
                    'none_because' => $count !== null ? null : ($withheld ? 'withheld' : 'cannot_be_counted'),
                    'notice' => ['key' => $subject->alert, 'en' => (string) $notice['name'], 'ar' => (string) $notice['name_ar']],
                    'told_to' => ['key' => $subject->permission(), 'en' => (string) ($right[1] ?? $subject->permission()), 'ar' => (string) ($right[2] ?? $subject->permission())],
                    'event' => $subject->event(),
                ];
            }, $watch->subjects()),
            'gave_up' => LegalWorkFailure::query()
                ->where('on_day', '>=', now()->subDays(self::DAYS)->toDateString())
                ->orderByDesc('last_at')
                ->limit(100)
                ->get()
                ->map(static fn (LegalWorkFailure $row): array => [
                    'work' => ['key' => (string) $row->work, 'en' => WorkWatch::called((string) $row->work, 'en'), 'ar' => WorkWatch::called((string) $row->work, 'ar')],
                    'on' => $row->on_day->toDateString(),
                    'times' => (int) $row->times,
                    'last_at' => $row->last_at?->toIso8601String(),
                ])->all(),
            'meta' => ['days' => self::DAYS],
        ]);
    }
}
