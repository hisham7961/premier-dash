<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Costs;

use App\Domain\Ai\Budget\KeepsPaidAnswers;
use App\Domain\Ai\Budget\NamesTheAccount;
use App\Domain\Ai\Gateway\AiAnswer;
use App\Models\WorkforcePaidAnswer;
use App\Models\WorkforceRun;

/** The answers of a run whose step is not written down yet. They go with the end of the step. */
final readonly class PaidAnswers implements KeepsPaidAnswers
{
    public function __construct(private NamesTheAccount $accounts) {}

    public function before(string $digest): ?AiAnswer
    {
        $account = $this->accounts->now();
        $kept = $account?->run === null ? null : WorkforcePaidAnswer::query()->whateverTheOffice()->where('office_id', $account->office)->where('run_id', $account->run)->where('digest', $digest)->first();

        return $kept === null ? null : new AiAnswer(...$kept->answer);
    }

    public function keep(string $digest, AiAnswer $answer): void
    {
        $account = $this->accounts->now();

        if ($account?->run !== null) {
            WorkforcePaidAnswer::query()->whateverTheOffice()->updateOrCreate(['office_id' => $account->office, 'run_id' => $account->run, 'digest' => $digest], ['answer' => get_object_vars($answer), 'paid_at' => now()]);
        }
    }

    public static function forget(WorkforceRun $run): void
    {
        WorkforcePaidAnswer::query()->whateverTheOffice()->where('office_id', $run->office_id)->where('run_id', $run->id)->delete();
    }
}
