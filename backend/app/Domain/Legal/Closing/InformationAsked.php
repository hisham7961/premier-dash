<?php

declare(strict_types=1);

namespace App\Domain\Legal\Closing;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Work\WorkAbout;
use App\Domain\Legal\Work\WorkHolder;
use App\Models\ClosingBlocker;
use App\Models\ClosingPeriod;
use App\Models\Scopes\TaskScope;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Whom a closing can ask for what it is waiting for, who has it now, and who may answer.
 *
 * Asked of a colleague, it is work on their list, and the work is the one place that says who has it.
 * A bank or a supplier is named on the entry instead, and somebody here writes down what they sent.
 */
final class InformationAsked
{
    /**
     * The work each of these entries is, by the entry's number. An entry asked of nobody here has none.
     *
     * Read past what the reader may open. They hold the entry already, and the pass that watches a
     * closing reads as nobody.
     *
     * @param  list<int>  $entries
     * @return Collection<int, Task>
     */
    public static function workOf(array $entries): Collection
    {
        return $entries === [] ? collect() : Task::query()
            ->withoutGlobalScope(TaskScope::class)
            ->where('subject_type', (new ClosingBlocker)->getMorphClass())
            ->whereIn('subject_id', $entries)
            ->where('kind', Task::CLOSING_INFORMATION)
            ->with('assignee:id,name')
            ->orderBy('id')
            ->get()
            ->keyBy('subject_id')
            ->toBase();
    }

    /** What this entry still is on somebody's list, and null where nobody here has it. */
    public static function waitingFor(ClosingBlocker $entry): ?Task
    {
        $work = self::workOf([(int) $entry->id])->first();

        return $work instanceof Task && $work->isLive() ? $work : null;
    }

    /**
     * Everybody it can be asked of: whoever can open these books, and has no other part in the period.
     *
     * @return list<array{id: int, name: string, sign_in: ?string}>
     */
    public static function people(ClosingPeriod $period): array
    {
        return WorkHolder::listed(WorkHolder::people(self::entityOf($period), self::companyOf($period), Task::CLOSING_INFORMATION)
            ->filter(static fn (User $person): bool => ClosingDuties::whyNotAsk($period, $person) === null)
            ->values());
    }

    /**
     * What keeps it from being asked of this person. The board asks the same again when it is written.
     *
     * @return list<string>
     */
    public static function whyNotOf(ClosingPeriod $period, ?User $person): array
    {
        return $person === null ? [WorkHolder::NO_ACCOUNT] : (
            WorkHolder::problems($person, self::entityOf($period), self::companyOf($period), Task::CLOSING_INFORMATION)
                ?: array_values(array_filter([ClosingDuties::whyNotAsk($period, $person)]))
        );
    }

    /**
     * Whether this person may settle it at all. Whoever was asked answers, whatever else they may do
     * here: nobody is given work they cannot finish. Taking the question back is for whoever prepares
     * the period. Who has another part in the period is asked apart, as for every work on it.
     */
    public static function maySettle(ClosingPeriod $period, ?Task $work, User $person, string $status): bool
    {
        return self::prepares($period, $person) || ($status === ClosingBlocker::ANSWERED && self::has($work, $person));
    }

    /**
     * The register as one reader sees it: what each entry is on somebody's list, and what they may do.
     *
     * @param  list<array<string, mixed>>  $entries  as the readiness lists them
     * @param  bool  $signed  the period is approved, and nothing in it changes
     * @return list<array<string, mixed>>
     */
    public static function shownTo(User $reader, ClosingPeriod $period, array $entries, bool $signed): array
    {
        $open = array_column(array_filter($entries, static fn (array $row): bool => $row['status'] === ClosingBlocker::OPEN), 'id');
        $work = self::workOf($open);
        $shown = $open === [] ? [] : WorkAbout::openOn(ClosingBlocker::query()->whereKey($open)->get(['id']), $reader);
        // The same for every entry of one period, so it is asked once.
        $prepares = $open !== [] && self::prepares($period, $reader);
        $elsewhere = $open === [] ? null : ClosingDuties::whyNotPrepare($period, $reader);

        return array_map(static function (array $row) use ($reader, $signed, $open, $work, $shown, $prepares, $elsewhere): array {
            $waits = ! $signed && in_array($row['id'], $open, true);
            $theirs = self::has($work->get($row['id']), $reader);

            return [
                ...$row,
                'work' => $shown[$row['id']] ?? null,
                'may_answer' => $waits && $elsewhere === null && ($prepares || $theirs),
                'may_withdraw' => $waits && $elsewhere === null && $prepares,
                // Said to whoever has it. Everybody else has nothing to answer.
                'why_not' => $waits && $theirs && $elsewhere !== null ? ClosingProblems::explain([$elsewhere])[0] : null,
            ];
        }, $entries);
    }

    private static function has(?Task $work, User $person): bool
    {
        return $work !== null && $work->isLive() && (int) $work->assigned_to === (int) $person->id;
    }

    private static function prepares(ClosingPeriod $period, User $person): bool
    {
        return CompanyAuthority::holdsAt($person, Permissions::LEGAL_PREPARE_CLOSING, $period->book());
    }

    /** The entity the books are of, where that is settled. */
    private static function entityOf(ClosingPeriod $period): ?int
    {
        return $period->book()->entityId ?? EntityBooks::ownerOf((int) $period->company_id);
    }

    private static function companyOf(ClosingPeriod $period): ?int
    {
        return $period->book()->companyId;
    }
}
