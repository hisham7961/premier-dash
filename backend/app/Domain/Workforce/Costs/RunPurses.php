<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Costs;

use App\Domain\Ai\Budget\BudgetKeeper;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\PurseOfARun;
use App\Domain\Workforce\Contracts\PursesOfRuns;
use App\Domain\Workforce\Contracts\SaysWhatIsLeft;
use App\Models\WorkforcePurse;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Opens purses. Whatever is asked of a model or read outside until it is closed is put to its account. */
final readonly class RunPurses implements PursesOfRuns, SaysWhatIsLeft
{
    public function __construct(private WorkLimits $limits, private AccountInView $accounts, private BudgetKeeper $keeper, private PagesAndPlaces $places, private InDollars $dollars) {}

    public function open(ActingFor $acting, Amounts $estimate): PurseOfARun
    {
        return $this->opened(null, $acting, $estimate);
    }

    public function ofRun(int $run, ActingFor $acting, Amounts $estimate): PurseOfARun
    {
        return $this->opened($run, $acting, $estimate);
    }

    public function hasRoomFor(ActingFor $acting, Amounts $estimate): bool
    {
        // The purse of work nobody began. It is asked by the same limits and never kept.
        $purse = new WorkforcePurse(['most' => $this->mostOf($acting), 'seconds' => 0, 'opened_at' => CarbonImmutable::now()]);

        return $this->purseOf($purse, $acting)->whatForbids($estimate) === null;
    }

    private function opened(?int $run, ActingFor $acting, Amounts $estimate): PurseOfARun
    {
        $held = $this->accounts->openFor($acting, $run);
        $purse = $held ?? DB::transaction(fn (): WorkforcePurse => $this->row($run, $acting));

        if ($held === null) {
            $this->accounts->opened($purse);
        }

        $opened = $this->purseOf($purse, $acting, isInside: $held !== null);
        // Asked at once, so that whoever opens it may ask why it is of no use before anything was begun.
        $opened->allows($estimate);

        return $opened;
    }

    private function purseOf(WorkforcePurse $purse, ActingFor $acting, bool $isInside = false): RunPurse
    {
        return new RunPurse($purse, $acting, $this->accounts, $this->keeper, $this->places, $this->dollars, $isInside);
    }

    /** @return array<string, int|string> the most one run may take, without what nobody limited */
    private function mostOf(ActingFor $acting): array
    {
        return array_filter(get_object_vars($this->limits->ofARun($acting)), static fn (mixed $one): bool => $one !== null);
    }

    private function row(?int $run, ActingFor $acting): WorkforcePurse
    {
        $now = CarbonImmutable::now();
        $account = $this->accounts->ofWork($acting);
        $says = ['most' => $this->mostOf($acting)];

        if ($run !== null) {
            DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ['workforce.purse.'.$acting->office->id.'.'.$run]);
            $before = WorkforcePurse::query()->whateverTheOffice()->where('office_id', $acting->office->id)->where('run_id', $run)->lockForUpdate()->first();

            if ($before !== null) {
                // It counts until it was last heard of. The time nobody worked on it is not its own.
                $before->update([...$says, 'seconds' => $before->secondsUntil($before->closed_at ?? $before->heard_at), 'opened_times' => $before->opened_times + 1, 'opened_at' => $now, 'heard_at' => $now, 'closed_at' => null]);

                return $before;
            }
        }

        return WorkforcePurse::query()->create([
            ...$says, 'office_id' => $acting->office->id, 'run_id' => $run, 'order_id' => $account->order, 'deployment_id' => $account->deployment, 'department_id' => $account->department,
            'project_id' => $account->project, 'projects' => $account->projects === [] ? null : $account->projects, 'role' => $account->role, 'user_id' => $acting->user->id, 'opened_at' => $now, 'heard_at' => $now,
        ])->refresh();
    }
}
