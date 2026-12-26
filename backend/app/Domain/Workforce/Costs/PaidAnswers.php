<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Costs;

use App\Domain\Ai\Budget\KeepsPaidAnswers;
use App\Domain\Ai\Budget\NamesTheAccount;
use App\Domain\Ai\Budget\PaidAnswer;
use App\Domain\Ai\Gateway\AiAnswer;
use App\Models\WorkforcePaidAnswer;
use App\Models\WorkforceRun;

/** The answers of a run whose step is not written down yet. They go with the end of the step. */
final readonly class PaidAnswers implements KeepsPaidAnswers
{
    public function __construct(private NamesTheAccount $accounts) {}

    /** Given out again only while whoever is at work may still be answered by the model that gave it. */
    public function before(string $digest): ?PaidAnswer
    {
        $account = $this->accounts->now();
        $kept = $account?->run === null ? null : WorkforcePaidAnswer::query()->whateverTheOffice()->where('office_id', $account->office)->where('run_id', $account->run)->where('digest', $digest)->first();

        return $kept === null || ! in_array($kept->model, $this->accounts->models() ?? [$kept->model], true) ? null : new PaidAnswer($kept->model, new AiAnswer(...$kept->answer));
    }

    /** A run that has ended needs it no more. It is held meanwhile, so that it does not end in between. */
    public function keep(string $digest, PaidAnswer $paid): void
    {
        $account = $this->accounts->now();

        if ($account?->run !== null && WorkforceRun::query()->whateverTheOffice()->where('office_id', $account->office)->whereKey($account->run)->where('state', '<>', WorkforceRun::ENDED)->sharedLock()->exists()) {
            WorkforcePaidAnswer::query()->whateverTheOffice()->updateOrCreate(
                ['office_id' => $account->office, 'run_id' => $account->run, 'digest' => $digest], ['model' => $paid->model, 'answer' => get_object_vars($paid->answer), 'paid_at' => now()],
            );
        }
    }

    public static function forget(WorkforceRun $run): void
    {
        WorkforcePaidAnswer::query()->whateverTheOffice()->where('office_id', $run->office_id)->where('run_id', $run->id)->delete();
    }
}
