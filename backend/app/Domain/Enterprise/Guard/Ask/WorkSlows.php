<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Guard\Ask;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Enterprise\Guard\HowItIsRead;
use App\Domain\Enterprise\Operations\Looks;
use App\Domain\Enterprise\Operations\Processes;
use App\Domain\Enterprise\Operations\WhatStandsOut;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Models\LegalEntity;

/** A process takes longer than in as many days before: the usual case, not the slowest one. */
final class WorkSlows extends OverACompany
{
    protected const USUAL = ['percent' => '30', 'urgent' => '100', 'at_most' => '3'];

    protected const SCALES = ['percent'];

    public function __construct(string $key, string $right, private readonly Looks $looks, private readonly Processes $processes, private readonly HowItIsRead $read)
    {
        parent::__construct($key, $right);
    }

    public function alsoNeeds(Insight $found): array
    {
        return array_values(array_filter(explode(',', (string) ($found->figures['needs'] ?? ''))));
    }

    protected function look(LegalEntity $company, DateRange $days, MetricContext $context): array|Unavailable
    {
        $there = $this->processes->of($company);
        $open = $this->read->wellEnough($company, $there, $days);

        if ($there !== [] && $open === []) {
            return self::cannot('not_read_in_time');
        }

        $before = $open === [] ? [] : $this->looks->of($company, $days->previous(), array_keys($open));
        $found = [];
        $judged = 0;
        $this->leftUnknown(...array_filter($this->stands()->subjects, static fn (string $one): bool => ! isset($open[mb_substr($one, mb_strlen('process:'))])));

        foreach ($open === [] ? [] : $this->looks->of($company, $days, array_keys($open)) as $process => $look) {
            $was = $before[$process]->mined ?? null;

            $subject = 'process:'.mb_substr($process, 0, 150);

            if ($look->mined === null || $was === null || min($look->mined->cases(), $was->cases()) < WhatStandsOut::LEAST) {
                $this->leftUnknown($subject);

                continue;
            }

            [$is, $then] = [self::number($look->mined->usual()), self::number($was->usual())];
            $by = $is === null || $then === null ? null : self::percent($then, $is);

            if ($by === null) {
                $this->leftUnknown($subject);

                continue;
            }

            $judged++;

            if ($by->isGreaterThanOrEqualTo($this->at('percent'))) {
                $found[] = $this->found('slows', ['process' => $this->processes->name($company, $process), 'is' => self::short($is), 'was' => self::short($then), 'percent' => self::short($by), 'n' => $look->mined->cases()], $this->isGrave($by),
                    ['change_percent' => (string) $by, 'hours' => self::short($is), 'hours_before' => self::short($then), 'cases' => $look->mined->cases(), 'needs' => implode(',', $open[$process]->needs())], $by, ['/enterprise/excellence', ['view' => 'excellence.process', 'process' => $process]], $subject, Insight::UP);
            }
        }

        return $judged === 0 ? self::cannot($open === [] ? 'no_processes' : 'few_cases', ['n' => WhatStandsOut::LEAST]) : array_slice($found, 0, (int) $this->at('at_most'));
    }
}
