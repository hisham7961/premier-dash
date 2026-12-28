<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Guard\Ask;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Enterprise\Guard\HowItIsRead;
use App\Domain\Enterprise\Operations\Processes;
use App\Domain\Enterprise\Operations\Standing;
use App\Domain\Enterprise\Operations\WhatStandsOut;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Domain\Support\ReadOnce;
use App\Models\LegalEntity;

/** What the page of a process says somebody should look at, of one kind. Whoever may not read the records a process is made of does not hear of it. */
final class WorkStandsOut extends OverACompany
{
    protected const USUAL = ['least' => '3', 'at_most' => '3'];

    /** @param  list<Standing::*>  $kinds */
    public function __construct(string $key, string $right, private readonly array $kinds, private readonly WhatStandsOut $standsOut, private readonly Processes $processes, private readonly HowItIsRead $read)
    {
        parent::__construct($key, $right);
    }

    public function alsoNeeds(Insight $found): array
    {
        return array_values(array_filter(explode(',', (string) ($found->figures['needs'] ?? ''))));
    }

    protected function look(LegalEntity $company, DateRange $days, MetricContext $context): array|Unavailable
    {
        $open = $this->processes->of($company);

        if ($open === []) {
            return self::cannot('no_processes');
        }

        $read = $this->read->wellEnough($company, $open, $days);

        if ($read === []) {
            return self::cannot('not_read_in_time');
        }

        // The matters of a process whose sources were not read stand as they were last known.
        $this->leftUnknown(...array_filter($this->stands()->subjects, static fn (string $one): bool => ! isset($read[explode('|', $one)[2] ?? ''])));

        $all = ReadOnce::of("what stands out of company {$company->id} {$days->key()}", fn (): array => $this->standsOut->in($company, $days, null));
        $its = array_values(array_filter($all, fn (Standing $one): bool => isset($read[$one->process]) && in_array($one->kind, $this->kinds, true) && $one->cases >= (int) $this->at('least')));

        return array_map(fn (Standing $one): Insight => $this->found('work_'.$one->kind, ['process' => $this->processes->name($company, $one->process), 'said' => $one->said], $one->kind === Standing::LATE && $one->cases * 2 >= $one->of ? Insight::URGENT : Insight::NOTABLE,
            ['cases' => $one->cases, 'of' => $one->of, 'percent' => $one->of > 0 ? (string) intdiv($one->cases * 100, $one->of) : null, 'needs' => implode(',', $open[$one->process]->needs())], $one->cases,
            ['/enterprise/excellence', ['view' => 'excellence.process', 'process' => $one->process]], mb_substr($one->key, 0, 180), Insight::FLAT, [$one->besides]), array_slice($its, 0, (int) $this->at('at_most')));
    }
}
