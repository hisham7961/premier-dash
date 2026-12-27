<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\WhatIf\Grounds;

use App\Domain\Access\Permissions as P;
use App\Domain\Enterprise\Operations\Looks;
use App\Domain\Enterprise\Operations\Processes;
use App\Domain\Enterprise\WhatIf\Asked;
use App\Domain\Enterprise\WhatIf\GroundTold;
use App\Domain\Enterprise\WhatIf\Present;
use App\Domain\Enterprise\WhatIf\TellsAGround;
use App\Domain\Intelligence\WhatIf\Models\OperationsLoad;
use App\Domain\Intelligence\WhatIf\Models\Unit;
use App\Domain\Strategy\Said;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * One process of one company: how many cases came in a day, how many still wait, how much is done again. How long
 * somebody works on a case is not in any record: the time a case takes is mostly waiting. So a person says it.
 */
final readonly class OperationsGround implements TellsAGround
{
    public function __construct(private Processes $processes, private Looks $looks) {}

    public function model(): string
    {
        return OperationsLoad::KEY;
    }

    public function permissions(): array
    {
        return [P::ENTERPRISE_VIEW_OPERATIONS];
    }

    public function takesSeveral(): bool
    {
        return false;
    }

    public function tellsWhatCame(): bool
    {
        return true;
    }

    public function of(Asked $ask): GroundTold
    {
        $company = $ask->named()[$ask->companies[0]];
        $open = $this->processes->openTo($ask->reader, $company);
        $process = array_find(array_keys($open), static fn (int|string $one): bool => (string) $one === ($ask->of['process'] ?? null)) ?? array_key_first($open);
        $choices = [['key' => 'process', 'value' => $process === null ? null : (string) $process, 'options' => array_map(fn (int|string $one): array => ['value' => (string) $one, 'title' => $this->processes->name($company, (string) $one)], array_keys($open))]];

        if ($process === null) {
            return new GroundTold([], notes: [Said::of('enterprise_whatif.ground.no_process')], choices: $choices);
        }

        $mined = $this->looks->one($company, (string) $process, $ask->days)->mined;

        if ($mined === null) {
            return new GroundTold([], notes: [Said::of('enterprise_whatif.ground.process_is_read')], choices: $choices);
        }

        $needs = [P::ENTERPRISE_VIEW_OPERATIONS, ...$open[$process]->needs()];
        $came = $mined->cases('all') - $mined->cases('began_before');

        return new GroundTold([
            'arriving' => Present::told((string) BigDecimal::of($came)->dividedBy(max(1, $ask->days->days()), 2, RoundingMode::HalfUp), null, $ask->days, ...$needs), 'waiting' => Present::told((string) $mined->cases('open'), null, $ask->days, ...$needs),
            'again' => Present::of($mined->doneAgain(), Unit::PERCENT, $ask->days, ...$needs), 'days' => Present::told((string) min(366, $ask->days->days())),
        ], notes: [Said::of('enterprise_whatif.ground.operations')], choices: $choices);
    }
}
