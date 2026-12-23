<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Ai\Budget\BudgetKeeper;
use App\Domain\Legal\Monitoring\SourceHealth;
use App\Domain\Notifications\NotificationTypes;
use App\Jobs\ReadLegalDocument;
use App\Models\AiBudget;
use App\Models\Approval;
use App\Models\LegalObligation;
use App\Models\LegalOutwardAttempt;
use App\Models\LegalSource;
use App\Models\LegalSourceChange;
use App\Models\LegalWorkFailure;
use App\Models\OdooConnection;
use App\Models\SyncCheckpoint;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\Factory as Queues;
use Illuminate\Database\Eloquent\Builder;
use Throwable;

/**
 * Everything about the legal work that somebody has to hear of when it goes wrong, in one list.
 *
 * The eleven subjects the owner named. Each has one count anybody who keeps the platform running can
 * read, one number from which somebody is told, one kind of notice and one permission. The hourly look
 * writes a line for each into the log, and the page and the notice read the same count.
 *
 * It is here and not in the legal module because the subjects are spread over five modules, none of
 * which may read another.
 */
final class WorkWatch
{
    public const JOBS = 'jobs';

    public const SOURCES = 'sources';

    public const EVIDENCE = 'evidence';

    public const RULES = 'rules';

    public const APPROVALS = 'approvals';

    public const DEADLINES = 'deadlines';

    public const SYNC = 'sync';

    public const EXTRACTION = 'extraction';

    public const MODEL_USAGE = 'model_usage';

    public const CONNECTORS = 'connectors';

    public const FAILURES = 'failures';

    /** @var list<string> */
    public const SUBJECTS = [
        self::JOBS, self::SOURCES, self::EVIDENCE, self::RULES, self::APPROVALS, self::DEADLINES,
        self::SYNC, self::EXTRACTION, self::MODEL_USAGE, self::CONNECTORS, self::FAILURES,
    ];

    /** A queue this long is not being worked through. The nightly evaluation puts one job in for each entity. */
    public const WAITING_LIMIT = 500;

    /** A change in an official page that nobody has read by then is being missed. */
    public const UNREAD_CHANGE_DAYS = 7;

    /** Of a budget for the assistants, in percent, where the budget itself names no share to warn at. */
    public const BUDGET_SHARE = 80;

    /** The same number of misses in a row the alert about the accounts waits for. */
    public const MISSED_IN_A_ROW = 3;

    public const DEADLINE_DAYS = 7;

    public function __construct(private readonly Queues $queues, private readonly BudgetKeeper $budgets) {}

    /** @return list<WatchedSubject> */
    public function subjects(): array
    {
        return [
            new WatchedSubject(self::JOBS, NotificationTypes::LEGAL_WORK_HEALTH, self::WAITING_LIMIT, false, $this->waiting(...)),
            new WatchedSubject(self::SOURCES, NotificationTypes::LEGAL_SOURCE_UNREACHABLE, 1, false, self::unreadSources(...)),
            new WatchedSubject(self::EVIDENCE, NotificationTypes::LEGAL_OBLIGATION_OVERDUE, 1, true, self::lateWithNothingOnFile(...)),
            new WatchedSubject(self::RULES, NotificationTypes::LEGAL_REGULATION_CHANGED, 1, false, self::changesNobodyRead(...)),
            new WatchedSubject(self::APPROVALS, NotificationTypes::LEGAL_APPROVAL_PENDING, 1, true, static fn (): int => Approval::query()->pending()->count()),
            new WatchedSubject(self::DEADLINES, NotificationTypes::LEGAL_DEADLINE_APPROACHING, 1, true, self::dueSoon(...)),
            new WatchedSubject(self::SYNC, NotificationTypes::SYNC_FAILING, 1, false, self::datasetsThatStopped(...)),
            new WatchedSubject(self::EXTRACTION, NotificationTypes::LEGAL_WORK_HEALTH, 1, false, static fn (): int => self::gaveUp(true)),
            new WatchedSubject(self::MODEL_USAGE, NotificationTypes::LEGAL_WORK_HEALTH, $this->budgetLimit(), false, $this->budgetShare(...)),
            new WatchedSubject(self::CONNECTORS, NotificationTypes::LEGAL_OFFICER, 1, true, self::unanswered(...)),
            new WatchedSubject(self::FAILURES, NotificationTypes::LEGAL_WORK_HEALTH, 1, false, static fn (): int => self::gaveUp(false)),
        ];
    }

    /**
     * The ones that have no kind of notice of their own and are over their limit now.
     *
     * One notice a day for each, and for work that gave up one a day for each kind of work.
     *
     * @return list<array{key: string, about: string, count: int, limit: int, title: array{en: string, ar: string}, body: array{en: string, ar: string}}>
     */
    public function inTrouble(CarbonImmutable $now): array
    {
        $day = $now->toDateString();
        $told = [];

        foreach ($this->subjects() as $subject) {
            if ($subject->alert !== NotificationTypes::LEGAL_WORK_HEALTH) {
                continue;
            }

            $count = $subject->count();

            if (! $subject->isOver($count)) {
                continue;
            }

            $kinds = match ($subject->key) {
                self::FAILURES => self::recent(false)->orderBy('work')->get()
                    ->map(static fn (LegalWorkFailure $row): array => [$row->work.':'.$row->on_day->toDateString(), (int) $row->times, (string) $row->work])->all(),
                self::EXTRACTION => self::recent(true)->get()
                    ->map(static fn (LegalWorkFailure $row): array => [$row->work.':'.$row->on_day->toDateString(), (int) $row->times, (string) $row->work])->all(),
                default => [[$day, (int) $count, '']],
            };

            foreach ($kinds as [$which, $times, $work]) {
                $told[] = [
                    'key' => $subject->key.':'.$which,
                    'about' => $subject->key,
                    'count' => $times,
                    'limit' => $subject->limit,
                    'title' => $subject->said('trouble'),
                    'body' => [
                        'en' => $subject->said('trouble_body', ['count' => $times, 'limit' => $subject->limit, 'work' => self::called($work, 'en')])['en'],
                        'ar' => $subject->said('trouble_body', ['count' => $times, 'limit' => $subject->limit, 'work' => self::called($work, 'ar')])['ar'],
                    ],
                ];
            }
        }

        return $told;
    }

    /** What a kind of work is called. The page reads it too. */
    public static function called(string $work, string $locale): string
    {
        $key = 'officer.work.'.$work;
        $name = (string) __($key, [], $locale);

        return $name === $key ? (string) __('officer.work.something', [], $locale) : $name;
    }

    private function waiting(): ?int
    {
        try {
            $queue = $this->queues->connection();

            return $queue->size('legal') + $queue->size('reading');
        } catch (Throwable) {
            // Nobody could be asked. That is not an empty queue.
            return null;
        }
    }

    private static function unreadSources(): int
    {
        return LegalSource::query()
            ->where('review_state', LegalSource::ACCEPTED)
            ->get()
            ->filter(static fn (LegalSource $source): bool => SourceHealth::isStale($source))
            ->count();
    }

    private static function changesNobodyRead(): int
    {
        return LegalSourceChange::query()->open()->whereNull('read_at')->where('detected_at', '<', now()->subDays(self::UNREAD_CHANGE_DAYS))->count();
    }

    private static function lateWithNothingOnFile(): int
    {
        return self::owed()->pastDueAt(CarbonImmutable::now())->whereDoesntHave('evidence')->count();
    }

    /** Of the accounts that are being read. One that somebody switched off stands still on purpose. */
    private static function datasetsThatStopped(): int
    {
        return SyncCheckpoint::query()
            ->where('consecutive_failures', '>=', self::MISSED_IN_A_ROW)
            ->whereIn('odoo_connection_id', OdooConnection::query()->where('is_active', true)->select('id'))
            ->count();
    }

    private static function dueSoon(): int
    {
        return self::owed()->dueWithin(CarbonImmutable::now(), self::DEADLINE_DAYS)->count();
    }

    /** @return Builder<LegalObligation> */
    private static function owed(): Builder
    {
        return LegalObligation::query()
            ->where('applicability', '=', 'yes')
            ->whereNotIn('lifecycle_state', LegalObligation::FILED_STATES);
    }

    private static function unanswered(): int
    {
        return LegalOutwardAttempt::query()->where('state', '=', LegalOutwardAttempt::UNKNOWN)->count();
    }

    private static function gaveUp(bool $reading): int
    {
        return (int) self::recent($reading)->sum('times');
    }

    /** @return Builder<LegalWorkFailure> since yesterday */
    private static function recent(bool $reading): Builder
    {
        return LegalWorkFailure::query()
            ->where('work', $reading ? '=' : '!=', class_basename(ReadLegalDocument::class))
            ->where('last_at', '>=', now()->subDay());
    }

    /** The budget that is closest to its end, as a share of it. Null where nobody has set one. */
    private function budgetShare(): ?int
    {
        $budget = $this->tightest();

        return $budget === null ? null : (int) floor(100 * $this->budgets->standing($budget)['fraction']);
    }

    private function budgetLimit(): int
    {
        $at = $this->tightest()?->warn_at_fraction;

        return $at === null ? self::BUDGET_SHARE : max(1, (int) floor(100 * (float) $at));
    }

    private function tightest(): ?AiBudget
    {
        return AiBudget::query()
            ->where('scope', AiBudget::GLOBAL)
            ->where('is_enabled', true)
            ->get()
            ->sortByDesc(fn (AiBudget $budget): float => $this->budgets->standing($budget)['fraction'])
            ->first();
    }
}
