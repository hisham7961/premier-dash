<?php

declare(strict_types=1);

namespace App\Domain\Legal\Discovery;

use App\Domain\Legal\Monitoring\Watch\PaidResearch;
use App\Domain\Research\Limits\Errand;
use App\Domain\Research\Limits\ResearchAllowances;
use App\Domain\Research\Limits\ResearchModule;
use App\Domain\Research\Limits\RunAllowance;
use App\Models\LegalEntity;
use App\Models\User;

/** Whose account a piece of research into the law goes on. */
final readonly class LawAllowances
{
    public function __construct(private ResearchAllowances $companies) {}

    /** Free and official only, within the day of the installation. */
    public function ofNobody(): LawAllowance
    {
        $limits = LawLimits::now();

        return new LawAllowance($limits, $limits->limits['pages_a_walk']);
    }

    /** What somebody asked for who answers for what it costs. */
    public function of(User $payer): LawAllowance
    {
        $limits = LawLimits::now();

        return new LawAllowance($limits, $limits->limits['pages_a_walk'], $payer);
    }

    /** Only to ask whether a search could be made here at all, whoever asked for it. Nothing is taken from it. */
    public function toAskOnly(): LawAllowance
    {
        return new LawAllowance(LawLimits::now(), 0, new User);
    }

    /**
     * The account of one company, under its budget for research into the law.
     *
     * @param  string  $run  what this one piece of work is called in the ledger
     */
    public function ofCompany(LegalEntity $company, string $run, ?User $askedBy, bool $mayPay): RunAllowance
    {
        $payer = $mayPay ? User::query()->find(PaidResearch::switchedOnBy()) : null;

        return $this->companies->open(Errand::for($company, ResearchModule::LAW, $run, null, $askedBy, $payer));
    }
}
