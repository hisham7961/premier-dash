<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Tower\Raised;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Enterprise\Contracts\RaisesAlerts;
use App\Domain\Enterprise\Tower\Heard;
use App\Domain\Enterprise\Tower\PutOffHere;
use App\Domain\Enterprise\Tower\Signal;
use App\Domain\Notifications\NoticeAccess;
use App\Domain\Notifications\NoticeEscalation;
use App\Domain\Notifications\NotificationTypes as T;
use App\Domain\Strategy\Contracts\Severity;
use App\Domain\Strategy\Said;
use App\Models\Notification;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The alerts this reader was sent and has not read: of the books, the budgets, the law, the guardians, the employees. A
 * notice mostly tells of something another engine keeps, and then it stands in that line as one who told of it. What is
 * no alarm, a summary, a request or good news, is not here.
 */
final readonly class OfTheNotices implements RaisesAlerts
{
    public const KIND = 'notices.notice';

    /** Older than this and not read: nobody is told of it again here. It stays among the notices. */
    private const DAYS = 30;

    private const AT_MOST = 300;

    /** Told again each day for as long as it is so. One that did not come yesterday or today tells of what is over, or of what nobody looked at: it stays among the notices. */
    private const DAILY = [T::LOW_STOCK, T::EXPIRING_STOCK, T::SYNC_FAILING];

    /** They wait for an answer, are a summary or tell what somebody did. The page has a place for each of them. */
    private const NO_ALARM = [
        T::DAILY_SUMMARY, T::EXECUTIVE_BRIEF, T::SCHEDULED_REPORT, T::STRATEGY_BRIEF, T::STRATEGY_BRIEF_CRITICAL, T::STRATEGY_REMINDER, T::LEGAL_APPROVAL_PENDING, T::DECISION_WAITING, T::LEGAL_WORK_GIVEN,
        T::LEGAL_ADVISER_REQUEST, T::LEGAL_OFFICER, T::WORKFORCE_GIVEN, T::WORKFORCE_WAITS, T::WORKFORCE_DAY, T::WORKFORCE_MESSAGE, T::WORKFORCE_MEETING, T::ACCOUNT_RECOVERY,
    ];

    /** The line of the law that counts what such a notice tells of. */
    private const OF_THE_LAW = [
        T::LEGAL_OBLIGATION_OVERDUE => 'duties_late', T::LEGAL_RENEWAL_DUE => 'licences_due', T::PRODUCT_PAPER_EXPIRING => 'product_papers_due', T::LEGAL_REGULATION_CHANGED => 'changes', T::LEGAL_SOURCE_UNREACHABLE => 'pages_unread',
    ];

    private const AREAS = [
        T::OVERDUE_INVOICE => 'finance', T::BUDGET_OVERSPENT => 'finance', T::AUDIT_FINDINGS => 'finance', T::LOW_STOCK => 'operations', T::EXPIRING_STOCK => 'operations', T::TARGET_AT_RISK => 'strategy',
        T::STRATEGY_INCIDENT => 'strategy', T::STRATEGY_WATCH_CHANGE => 'strategy', T::RIVAL_CHANGE => 'strategy', T::SYNC_FAILING => 'technology', T::ODOO_KEY_EXPIRING => 'technology', T::ODOO_KEY_EXPIRED => 'technology',
        T::SECURITY_EVENT => 'technology', T::MALWARE_SCAN => 'technology', T::ENTERPRISE_SOURCE => 'technology', T::WORKFORCE_TROUBLE => 'operations',
    ];

    /** @return list<string> what opens a notice to whoever it was sent to: each kind has a right of its own */
    public static function openedBy(): array
    {
        return array_values(array_unique(array_filter(array_map(T::permissionFor(...), array_diff(T::keys(), self::NO_ALARM)))));
    }

    public function from(): string
    {
        return Signal::NOTICES;
    }

    public function heard(User $reader, array $companies): Heard
    {
        [$books, $of] = [CompanyAuthority::companiesBehindEach($companies), []];

        foreach ($books as $company => $behind) {
            foreach ($behind as $one) {
                $of[(int) $one] ??= (int) $company;
            }
        }

        $rows = NoticeAccess::readableBy($reader, array_keys($of))->where('user_id', $reader->id)->whereNull('read_at')->whereNull('acknowledged_at')->whereIn('severity', ['warning', 'danger'])
            ->whereNotIn('type', self::NO_ALARM)->where('created_at', '>=', now()->subDays(self::DAYS)->utc())->orderByDesc('id')->limit(self::AT_MOST + 1)->get();
        [$off, $signals, $nobodys, $seen] = [PutOffHere::of($reader, $companies), [], 0, []];
        $before = self::before($rows->take(self::AT_MOST), $off, $reader);
        // They are sent by the clock of the business, whichever company they are about.
        $still = CarbonImmutable::now(BusinessTime::zone())->subDay()->toDateString();

        foreach ($rows->take(self::AT_MOST) as $one) {
            $company = $one->legal_entity_id !== null ? (int) $one->legal_entity_id : ($of[(int) $one->company_id] ?? null);
            $matter = self::matterOf($one);

            if ($company === null) {
                $one->company_id === null && $nobodys++;

                continue;
            }

            // The same matter each morning is one matter: the newest of it says how it stands.
            if (! in_array($company, $companies, true) || isset($seen[$company.$matter])) {
                continue;
            }

            $seen[$company.$matter] = true;

            if (! in_array($one->type, self::DAILY, true) || self::dayOf($one) >= $still) {
                $signals[] = self::signal($one, $matter, $company, $off, $before[$one->id] ?? []);
            }
        }

        return new Heard($signals, $nobodys === 0 ? [] : [Said::of('enterprise_tower.gaps.notices_of_nobody', ['n' => $nobodys])], $rows->count() > self::AT_MOST ? 1 : 0);
    }

    /**
     * The notices that told of the same daily matter before, read or not, without a day between them: what was said of one of
     * them was said of the matter, and it is so since the first.
     *
     * @param  Collection<int, Notification>  $rows  the newest first
     * @return array<int, list<object{id: int, day: string}>> by the notice that tells of it now, the newest first
     */
    private static function before(Collection $rows, PutOffHere $off, User $reader): array
    {
        $daily = $rows->filter(static fn (Notification $one): bool => in_array($one->type, self::DAILY, true));

        if ($daily->isEmpty()) {
            return [];
        }

        // A mark may be older than what is looked at here, and holds for as long as it says.
        $all = Notification::query()->where('user_id', $reader->id)->whereIn('type', $daily->pluck('type')->unique()->all())
            ->where(static fn ($its) => $its->where('created_at', '>=', now()->subDays(self::DAYS)->utc())->orWhereIn('id', $off->recordsOf(self::KIND)))
            ->orderByDesc('id')->get(['id', 'type', 'matter', 'dedupe_key', 'company_id', 'legal_entity_id', 'created_at'])->groupBy(self::sameAs(...));
        $before = [];

        foreach ($daily->unique(self::sameAs(...)) as $one) {
            $before[$one->id] = $all->get(self::sameAs($one), collect())->filter(static fn (Notification $its): bool => $its->id < $one->id)->map(static fn (Notification $its): object => (object) ['id' => (int) $its->id, 'day' => self::dayOf($its)])->values()->all();
        }

        return $before;
    }

    private static function sameAs(Notification $one): string
    {
        return $one->legal_entity_id.'|'.$one->company_id.'|'.self::matterOf($one);
    }

    /** The day it speaks of, on the clock of the business, which stands in its key. */
    private static function dayOf(Notification $one): string
    {
        return preg_match('/:(\d{4}-\d{2}-\d{2})$/', (string) $one->dedupe_key, $is) === 1 ? $is[1] : $one->created_at->setTimezone(BusinessTime::zone())->toDateString();
    }

    /** @param  list<object{id: int, day: string}>  $before */
    private static function signal(Notification $one, string $matter, int $company, PutOffHere $off, array $before): Signal
    {
        $severity = $one->severity === 'danger' ? Severity::HIGH : Severity::MEDIUM;
        $until = array_find(array_map(static fn (int $id): ?string => $off->until($company, self::KIND, $id, $severity), [(int) $one->id, ...array_column($before, 'id')]), static fn (?string $day): bool => $day !== null);
        $since = in_array($one->type, self::DAILY, true) ? self::dayOf($one) : $one->created_at->toDateString();

        foreach ($before as $its) {
            if ($its->day < CarbonImmutable::parse($since)->subDay()->toDateString()) {
                break;
            }

            $since = min($since, $its->day);
        }

        $words = static fn (?string $en, ?string $ar): Said => Said::of('enterprise_tower.as_told', ['what' => ['en' => (string) $en, 'ar' => (string) ($ar ?? $en)]]);
        $isLaw = str_starts_with($one->type, 'legal_') || $one->type === T::PRODUCT_PAPER_EXPIRING;

        return new Signal(
            Signal::NOTICES, self::KIND, (int) $one->id, $company, $severity, $until === null ? Signal::OPEN : Signal::PUT_OFF, $since,
            static fn (): array => ['title' => $words($one->title, $one->title_ar), 'says' => $one->body === null ? null : $words($one->body, $one->body_ar)], $one->deep_link ?? '/notifications', [self::causeOf($one, $matter, $company)],
            [$isLaw ? 'law' : self::AREAS[$one->type] ?? 'operations'], asOf: $one->created_at->toIso8601String(), isLaw: $isLaw, until: $until, earlier: array_column($before, 'id'),
        );
    }

    /** What the notice is about, without the day it was sent on. */
    private static function matterOf(Notification $one): string
    {
        return $one->matter ?? $one->type.':'.preg_replace('/:\d{4}-\d{2}-\d{2}(?:'.NoticeEscalation::SUFFIX.')?$/', '', (string) $one->dedupe_key);
    }

    /** As the engine behind it names the same thing, where there is one. */
    private static function causeOf(Notification $one, string $matter, int $company): string
    {
        $data = $one->data ?? [];

        return match (true) {
            $one->type === T::STRATEGY_INCIDENT && preg_match('/^strategy_incident:(\d+):/', (string) $one->dedupe_key, $is) === 1 => OfTheGuardians::KIND.':'.$is[1],
            isset(self::OF_THE_LAW[$one->type]) => OfTheLaw::KIND.self::OF_THE_LAW[$one->type].':'.$company,
            $one->type === T::ENTERPRISE_SOURCE && isset($data['account_id']) => 'account:'.$data['account_id'],
            in_array($one->type, [T::SYNC_FAILING, T::ODOO_KEY_EXPIRED, T::ODOO_KEY_EXPIRING], true) && isset($data['odoo_connection_id']) => 'odoo_account:'.$data['odoo_connection_id'],
            default => 'notice:'.$matter,
        };
    }
}
