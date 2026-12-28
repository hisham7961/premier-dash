<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Strategy\Center\InsideOneCompany;
use App\Domain\Strategy\Guard\Questions;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;

/** One question of a guardian, asked by itself. */
trait AsksLikeAGuardian
{
    /** What one question says now, without a guardian. @param  array<string, string>  $limits */
    private function ask(string $key, array $limits = [], ?LegalEntity $company = null, int $days = 28): mixed
    {
        $company ??= $this->ours;
        $today = CarbonImmutable::now('Asia/Kuwait');

        return app(InsideOneCompany::class)->run($company, static fn (): mixed => app(Questions::class)->detector($key)->tuned($limits)->detect(
            MetricContext::from(app(CompanyContext::class), DateRange::of($today->subDays($days)->toDateString(), $today->subDay()->toDateString()), 'KWD'), null,
        ));
    }
}
