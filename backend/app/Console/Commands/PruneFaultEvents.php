<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\PlatformErrorEvent;
use App\Models\PlatformErrorGroup;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Drops the single occurrences of a fault that nobody reads any more.
 *
 * The fault keeps its count, its first day and its last one. What goes is the older of its
 * occurrences beyond a number, and those of a fault somebody settled or set aside once they are old.
 *
 * The last occurrence of each person stays whatever its age. How many people a fault reached is
 * counted from the occurrences every time it happens again, and it would go down otherwise.
 */
class PruneFaultEvents extends Command
{
    protected $signature = 'premier:prune-fault-events {--dry-run : Say how many would go and delete nothing}';

    protected $description = 'Delete the occurrences of faults beyond the number and the age they are kept for';

    /** One statement over a store nobody has pruned for a year holds its lock for as long as it takes. */
    private const AT_A_TIME = 1000;

    public function handle(): int
    {
        $most = max(1, (int) config('platform.errors.events_per_group', 50));
        $days = max(1, (int) config('platform.errors.quiet_group_event_days', 30));

        if ($this->option('dry-run')) {
            $this->info(sprintf('[dry-run] %d occurrence(s) beyond %d to a fault, or older than %d days on one that is settled.', count($this->past($most, $days)), $most, $days));

            return self::SUCCESS;
        }

        $deleted = 0;

        while (($batch = $this->past($most, $days, self::AT_A_TIME)) !== []) {
            $deleted += PlatformErrorEvent::query()->whereIn('id', $batch)->delete();
        }

        $this->info(sprintf('%d occurrence(s) deleted, beyond %d to a fault or older than %d days on one that is settled.', $deleted, $most, $days));

        return self::SUCCESS;
    }

    /** @return list<int> */
    private function past(int $most, int $days, ?int $limit = null): array
    {
        $ranked = DB::table('platform_error_events')->select(['id', 'platform_error_group_id', 'user_id', 'occurred_at'])
            ->selectRaw('row_number() over (partition by platform_error_group_id order by occurred_at desc, id desc) as place')
            ->selectRaw('row_number() over (partition by platform_error_group_id, user_id order by occurred_at desc, id desc) as place_of_person');

        return DB::query()->fromSub($ranked, 'event')
            ->join('platform_error_groups as fault', 'fault.id', '=', 'event.platform_error_group_id')
            ->where(static fn ($query) => $query->whereNull('event.user_id')->orWhere('event.place_of_person', '>', 1))
            ->where(static fn ($query) => $query
                ->where('event.place', '>', $most)
                ->orWhere(static fn ($settled) => $settled
                    ->whereIn('fault.state', PlatformErrorGroup::QUIET_STATES)
                    ->where('event.occurred_at', '<', CarbonImmutable::now()->subDays($days))))
            ->orderBy('event.id')
            ->when($limit !== null, static fn ($query) => $query->limit($limit))
            ->pluck('event.id')->map(static fn (mixed $id): int => (int) $id)->all();
    }
}
