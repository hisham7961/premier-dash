<?php

declare(strict_types=1);

namespace App\Providers\Enterprise;

use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Approvals\DecisionRules;
use App\Domain\Enterprise\Center\Areas;
use App\Domain\Enterprise\Contracts\SaysWhatWasPromised;
use App\Domain\Enterprise\Contracts\WhatWasAgreed;
use App\Domain\Enterprise\Contracts\WhatWasPromisedUs;
use App\Domain\Enterprise\Terms\Agreed;
use App\Domain\Enterprise\Terms\Drafts;
use App\Domain\Enterprise\Terms\InMoney;
use App\Domain\Enterprise\Terms\TermDates;
use App\Domain\Enterprise\Terms\Views\SellingAgreements;
use App\Domain\Enterprise\Terms\Views\SupplyAgreements;
use App\Domain\Legal\Calendar\DatedRecords;
use App\Domain\Legal\Calendar\LegalCalendar;
use Illuminate\Support\ServiceProvider;

/** What contracts promise in numbers, against what happens. */
final class TermsProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(WhatWasAgreed::class, Agreed::class);
        $this->app->bind(WhatWasPromisedUs::class, InMoney::class);
        $this->app->tag([Agreed::class], SaysWhatWasPromised::TAG);
        $this->app->tag([SupplyAgreements::class, SellingAgreements::class], Areas::VIEWS);
        $this->app->tag([TermDates::class], DatedRecords::TAG);
        $this->app->when(LegalCalendar::class)->needs('$others')->giveTagged(DatedRecords::TAG);
        $this->app->afterResolving(DecisionRules::class, static function (DecisionRules $rules): void {
            $rules->register(ApprovalOperation::ENTERPRISE_TERM_VERIFY, Drafts::class);
        });
    }
}
