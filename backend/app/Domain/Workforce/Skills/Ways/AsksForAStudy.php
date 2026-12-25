<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Skills\Ways;

use App\Domain\Strategy\Discovery\Aim;
use App\Domain\Strategy\Discovery\AimKind;
use App\Domain\Strategy\Discovery\ResearchRuns;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Workforce\Costs\Amounts;
use App\Domain\Workforce\Skills\Part;
use App\Domain\Workforce\Skills\Reading;
use App\Domain\Workforce\Skills\SkillCall;
use App\Domain\Workforce\Skills\Words;
use App\Jobs\Strategy\CarryOnResearch;

/**
 * Asks the research of the strategic center to look outside. It clears the words, keeps to its sources, its exclusions
 * and its budget, and goes on in turns of its own: what comes back here is that it began, and what it found is read
 * there. There is no other way outside.
 */
final readonly class AsksForAStudy extends ForOneCompany implements CostsSomething
{
    /** @param  list<string>|null  $kinds  what may be looked for, all of it where null */
    public function __construct(private ?array $kinds = null) {}

    public function named(): string
    {
        return parent::named().' '.implode(' ', $this->kinds ?? ['all']);
    }

    public function takes(): array
    {
        return [
            'kind' => Fields::oneOf($this->kinds ?? AimKind::ALL), 'words' => Fields::several(Fields::words(300), 5),
            'countries' => Fields::several(['type' => 'string', 'pattern' => '^[A-Z]{2}$'], 6), 'languages' => Fields::several(Fields::oneOf(['ar', 'en']), 2),
        ];
    }

    public function requires(): array
    {
        return ['kind'];
    }

    /** What a study takes by itself, in pages and searches. Its money is reserved by the budget of the strategic center, call by call. */
    public function atMost(): Amounts
    {
        return new Amounts(null, null, 0, Aim::USUAL['pages'], Aim::USUAL['searches']);
    }

    protected function leave(Knowledge $who, SkillCall $call, Reading $reading, Part $part): array
    {
        $said = $call->input;
        [$run, $problems] = app(ResearchRuns::class)->start($who, new Aim($said['kind'], [], $said['countries'] ?? [], $said['languages'] ?? ['ar', 'en'], array_map(trim(...), $said['words'] ?? [])), $call->for->user);

        if ($run === null) {
            return $problems;
        }

        if ($run->wasRecentlyCreated) {
            CarryOnResearch::dispatch((int) $part->company->id, (int) $run->id)->afterCommit();
            $reading->made('strategy_research_run', (int) $run->id);
        }

        $reading->source('strategy_research_run', (int) $run->id, null, $run->asked_on === null ? null : substr((string) $run->asked_on, 0, 10));
        $reading->finding('study.'.$run->state, Words::both($run->wasRecentlyCreated ? 'findings.study_began' : 'findings.study_was_asked_for'), 'informational', $part);

        return [];
    }
}
