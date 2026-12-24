<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools\Definitions;

use App\Domain\Ai\Tools\Strategy\StrategyGround;
use App\Domain\Ai\Tools\Strategy\StrategyLines;
use App\Domain\Ai\Tools\Strategy\StrategyTool;
use App\Domain\Strategy\Center\InTurn;
use App\Domain\Strategy\Office\BriefKinds;
use App\Domain\Strategy\Office\BriefReader;
use App\Domain\Strategy\Office\OfficePages;
use App\Domain\Strategy\Office\OfficeTold;
use App\Domain\Strategy\Officer\Kinds;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Models\StrategyBrief;
use App\Models\User;

/** What the last brief of a company said to this reader, and what it could not know. */
final class StrategyBriefsTool extends StrategyTool
{
    private const EARLIER = 5;

    public function __construct(StrategyGround $ground, InTurn $inTurn, CompanyKnowledge $knowledge, private readonly BriefReader $briefs)
    {
        parent::__construct($ground, $inTurn, $knowledge);
    }

    public function key(): string
    {
        return 'strategy_briefs';
    }

    public function purpose(): string
    {
        return 'The last brief written for the company, daily, weekly, monthly, quarterly, annual or of a critical event, as this reader may read it, the gravest first, and the ones before it by name. '
            .'It tells the days it was written of and not today. Say what it could not know. With brief_id an earlier one.';
    }

    protected function takes(): array
    {
        return [
            'kind' => ['type' => 'string', 'enum' => BriefKinds::ALL, 'description' => 'Which kind. The latest of any kind with a rhythm if it is left out.'],
            'brief_id' => ['type' => 'integer', 'description' => 'One brief, by its number from an earlier answer.'],
        ];
    }

    protected function read(Knowledge $who, User $reader, StrategyLines $lines, array $arguments): void
    {
        $id = (int) ($arguments['brief_id'] ?? 0);
        $kind = self::choice($arguments, 'kind', BriefKinds::ALL);
        $found = self::seen($lines, static fn () => StrategyBrief::query()
            ->when($id > 0, static fn ($all) => $all->whereKey($id))
            ->when($id <= 0, static fn ($all) => $all->whereIn('kind', $kind === null ? BriefKinds::WITH_A_RHYTHM : [$kind])));
        $lines->count('briefs', (clone $found)->count());
        $all = $lines->first($found->orderByDesc('days_to')->orderByDesc('edition')->orderByDesc('id'), 1 + self::EARLIER);

        if ($all->isEmpty()) {
            return;
        }

        $read = $this->briefs->read($all->first(), $reader);
        $lines->holdBack($read->withheld);
        $this->name($all->first(), $lines, $read->inOneSentence());

        foreach ($read->facts() as $fact) {
            $lines->add($fact['said'], $fact['stale'] === null ? null : Said::of('strategy_office.file.stale.'.$fact['stale']), Kinds::SEEN, Said::of('strategy_office.severity.'.$fact['severity']), $fact['on']);
        }

        foreach ($read->gaps() as $gap) {
            $lines->say($gap);
        }

        foreach ($all->skip(1) as $one) {
            $this->name($one, $lines);
        }
    }

    private function name(StrategyBrief $brief, StrategyLines $lines, ?Said $cameTo = null): void
    {
        $lines->add(OfficeTold::titleOf($brief), $cameTo, Kinds::RECORDED, null, $brief->days_to->toDateString(), OfficePages::brief($brief), ['brief', (int) $brief->id]);
    }
}
