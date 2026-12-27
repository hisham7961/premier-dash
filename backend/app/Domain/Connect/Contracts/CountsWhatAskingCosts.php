<?php

declare(strict_types=1);

namespace App\Domain\Connect\Contracts;

use App\Models\ConnectAccount;

/**
 * Says besides why a question that costs is not asked, and counts each one before it is asked. The answer is a code with
 * its sentence in `enterprise_runs.why`, or null.
 */
interface CountsWhatAskingCosts extends SaysWhetherItMayCost
{
    /** @param  array{en: string, ar: string, each?: array{amount: string, currency: string}}  $costs  what the manifest says of it */
    public function whyNot(ConnectAccount $account, array $costs): ?string;

    /** @param  array{en: string, ar: string, each?: array{amount: string, currency: string}}  $costs */
    public function count(ConnectAccount $account, array $costs): ?string;
}
