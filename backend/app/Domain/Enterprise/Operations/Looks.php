<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Operations;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Analytics\KpiCacheVersion;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Enterprise\Operations\Cases\MakesCases;
use App\Domain\Enterprise\Views\Kept\WhatMoved;
use App\Domain\Intelligence\Process\Mined;
use App\Domain\Intelligence\Process\Mining;
use App\Domain\Intelligence\Process\Template;
use App\Jobs\Enterprise\LookAtAProcess;
use App\Models\EnterpriseProcessLook;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * What the cases of a process came to, read once and kept until something under it moves. A short log is read while
 * somebody waits; a long one goes to the background, and until it is through the last answer is shown with its hour.
 *
 * Whose records a process is made of is asked by whoever shows it: this class knows companies and no reader.
 */
final class Looks
{
    use ForOneRequest;

    /** So many days before a span are read as well, to find where cases began. What is older is found where it is open or moved since, and what is not found is told. */
    public const BACK = 90;

    /** So many records are read while somebody waits, for all processes of one page together. */
    public const AT_ONCE = 4_000;

    /** Shape of what is kept beside that of the engine. */
    private const SHAPE = 2;

    /** A long log is not read again more often than this, in minutes. */
    private const REST = 30;

    private int $left = self::AT_ONCE;

    /** @var array<string, LookedAt> */
    private array $told = [];

    /** @var array<string, array<string, EnterpriseProcessLook>> what is kept of a company over one span, by process */
    private array $kept = [];

    /** @var array<int, string> how far the books behind a company are */
    private array $books = [];

    /** @var array<int, true> of whom the old ones were taken away already */
    private array $cleared = [];

    public function __construct(private readonly Processes $processes, private readonly WhenPeopleWork $work, private readonly WhatMoved $moved) {}

    /** @return array<string, LookedAt> of these processes of a company, by their key */
    public function of(LegalEntity $company, DateRange $days, ?array $which = null): array
    {
        $found = [];

        foreach (array_keys($this->processes->of($company)) as $process) {
            if ($which === null || in_array($process, $which, true)) {
                $found[$process] = $this->one($company, $process, $days);
            }
        }

        return $found;
    }

    public function one(LegalEntity $company, string $process, DateRange $days): LookedAt
    {
        if ($this->isAnotherRequest()) {
            [$this->told, $this->kept, $this->books, $this->cleared, $this->left] = [[], [], [], [], self::AT_ONCE];
        }

        return $this->told[$company->id.'|'.$process.'|'.$days->key()] ??= $this->look($company, $process, $days);
    }

    /** What the background does: it reads whatever there is, and once at a time. */
    public function workOff(int $companyId, string $process, string $from, string $to): void
    {
        $this->books = [];
        $company = LegalEntity::query()->findOrFail($companyId);
        $cases = $this->processes->get($company, $process);

        if ($cases !== null) {
            $days = DateRange::of($from, $to);
            [$template, $mark] = $this->standing($company, $process, $cases, $days);
            $this->keep($company, $process, $days, $mark, $this->read($company, $cases, $template, $days));
        }
    }

    public static function broke(int $company, string $process, string $from, string $to): void
    {
        DB::table('enterprise_process_looks')->where('legal_entity_id', $company)->where(['process' => $process, 'from_day' => $from, 'to_day' => $to])->where('state', EnterpriseProcessLook::WAITING)->update(['state' => EnterpriseProcessLook::FAILED]);
    }

    private function look(LegalEntity $company, string $process, DateRange $days): LookedAt
    {
        $cases = $this->processes->get($company, $process);
        $cases ?? throw new \LogicException("There is no process '{$process}' here.");
        [$template, $mark] = $this->standing($company, $process, $cases, $days);
        $kept = $this->kept($company, $days)[$process] ?? null;
        $said = fn (string $state, ?array $told, ?CarbonImmutable $at): LookedAt => new LookedAt($company, $process, $cases, $state, $told === null ? null : new Mined($told), $at, $told === null ? $template : $this->withUnseen($template, $told['unseen']), $this->processes->agreed($company, $process));

        if ($kept?->told !== null && $kept->told_mark === $mark) {
            return $said(LookedAt::READY, $kept->told, $kept->told_at);
        }

        [$from, $until] = self::span($days);
        $many = $this->left <= 0 ? 1 : $cases->atMost($company, $from, $until, $this->left);

        if ($many <= $this->left) {
            $this->left -= $many;
            $told = $this->read($company, $cases, $template, $days);
            $this->keep($company, $process, $days, $mark, $told);

            return $said(LookedAt::READY, $told->told, CarbonImmutable::now());
        }

        // Asked for once in a while and not at every look: somewhere in a busy company something always moved.
        $isDue = $kept === null || $kept->asked_at->lt(now()->subMinutes(self::REST));

        if ($isDue) {
            $this->ask($company, $process, $days, $mark, $kept);
            LookAtAProcess::dispatch((int) $company->id, $process, $days->startDate(), $days->endDate());
        }

        return match (true) {
            // An answer of another shape or another agreement says something else than is asked.
            $kept?->told !== null && self::isOfTheSame($kept->told_mark, $mark) => $said(LookedAt::OLD, $kept->told, $kept->told_at),
            $kept?->state === EnterpriseProcessLook::FAILED && ! $isDue => $said(LookedAt::FAILED, null, null),
            default => $said(LookedAt::WAITING, null, null),
        };
    }

    /**
     * How it is meant to go, and one word for everything the answer rests on: first what was agreed, then the facts.
     *
     * @return array{Template, string}
     */
    private function standing(LegalEntity $company, string $process, MakesCases $cases, DateRange $days): array
    {
        $agreed = $this->processes->agreed($company, $process);
        $template = Definition::over($cases->template(), $agreed?->definition);
        [$from, $until] = self::span($days);
        $off = $this->work->off($company, $from, CarbonImmutable::parse($days->endDate())->addDay()->toDateString());
        $id = (int) $company->id;

        return [$template, self::digest([self::SHAPE, Mined::SHAPE, $agreed?->id, $template->steps, $off])
            .self::digest([$this->moved->of([$id], $cases->datasets()), $this->books[$id] ??= KpiCacheVersion::ofCompanies(CompanyAuthority::companiesBehind($id)), $cases->mark($company), $this->edge($days, $off->zone)])];
    }

    private function read(LegalEntity $company, MakesCases $cases, Template $template, DateRange $days): Mined
    {
        [$from, $until] = self::span($days);
        $off = $this->work->off($company, $from, CarbonImmutable::parse($days->endDate())->addDay()->toDateString());
        $ahead = $cases->ahead($company, $template, $from, $until);
        $unseen = array_values(array_diff($template->steps, $ahead->seen, $template->exits, $template->fails));
        $begins = CarbonImmutable::parse($days->startDate(), $off->zone)->getTimestamp();
        // By its source: another log that began earlier says nothing of what this one could have seen.
        $since = array_map(static fn (string $day): int => CarbonImmutable::parse($day, $off->zone)->getTimestamp(), $ahead->since);

        $told = Mining::of($cases->steps($company, $from, $until, $off->zone, $ahead), $this->withUnseen($template, $unseen)->with(tellsEnd: $ahead->tellsEnd), $off, $begins, max($begins, $this->edge($days, $off->zone)), static fn (string $case): ?int => $since[(int) strstr($case, ':', true)] ?? null);

        return new Mined([...$told->told, 'zones' => $ahead->zones, 'besides' => $ahead->besides, 'days_off_known' => $off->isKnown]);
    }

    private function withUnseen(Template $template, array $unseen): Template
    {
        return $template->with(unseen: array_values(array_intersect($unseen, $template->steps)));
    }

    /** The end of the span, or this hour where it is not over: an open case is as old as it is now. */
    private function edge(DateRange $days, string $zone): int
    {
        return min(CarbonImmutable::parse($days->endDate(), $zone)->addDay()->getTimestamp(), CarbonImmutable::now()->addHour()->startOfHour()->getTimestamp());
    }

    private function ask(LegalEntity $company, string $process, DateRange $days, string $mark, ?EnterpriseProcessLook $kept): void
    {
        EnterpriseProcessLook::query()->upsert([
            'legal_entity_id' => $company->id, 'process' => $process, 'from_day' => $days->startDate(), 'to_day' => $days->endDate(), 'state' => EnterpriseProcessLook::WAITING, 'mark' => $mark, 'asked_at' => now('UTC'),
        ], ['legal_entity_id', 'process', 'from_day', 'to_day'], ['state', 'mark', 'asked_at']);
    }

    private function keep(LegalEntity $company, string $process, DateRange $days, string $mark, Mined $told): void
    {
        $now = now('UTC');
        EnterpriseProcessLook::query()->upsert([
            'legal_entity_id' => $company->id, 'process' => $process, 'from_day' => $days->startDate(), 'to_day' => $days->endDate(), 'state' => EnterpriseProcessLook::READY, 'mark' => $mark, 'told_mark' => $mark,
            'steps' => $told->told['events']['taken'], 'told' => json_encode($told->told, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), 'asked_at' => $now, 'told_at' => $now,
        ], ['legal_entity_id', 'process', 'from_day', 'to_day'], ['state', 'mark', 'told_mark', 'steps', 'told', 'asked_at', 'told_at']);

        if (isset($this->cleared[(int) $company->id])) {
            return;
        }

        $this->cleared[(int) $company->id] = true;
        // Spans nobody asked for in a month are worked out again when somebody does.
        DB::table('enterprise_process_looks')->where('legal_entity_id', $company->id)->where('asked_at', '<', $now->subDays(30))->delete();
    }

    /** @return array<string, EnterpriseProcessLook> by process: all of a page are asked for together */
    private function kept(LegalEntity $company, DateRange $days): array
    {
        return $this->kept[$company->id.'|'.$days->key()] ??= EnterpriseProcessLook::query()->where('legal_entity_id', $company->id)->whereDate('from_day', $days->startDate())->whereDate('to_day', $days->endDate())->get()->keyBy('process')->all();
    }

    /** @return array{string, string} the first day read, and the day up to which it is read: one more than asked, because the last evening of a company in the west is the next day in the database. What came later is left out by its moment */
    private static function span(DateRange $days): array
    {
        return [CarbonImmutable::parse($days->startDate())->subDays(self::BACK)->toDateString(), CarbonImmutable::parse($days->endDate())->addDays(2)->toDateString()];
    }

    private static function isOfTheSame(string $one, string $other): bool
    {
        return substr($one, 0, 32) === substr($other, 0, 32);
    }

    private static function digest(array $of): string
    {
        return substr(hash('sha256', serialize($of)), 0, 32);
    }
}
