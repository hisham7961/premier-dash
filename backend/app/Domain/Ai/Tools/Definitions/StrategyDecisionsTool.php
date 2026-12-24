<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools\Definitions;

use App\Domain\Ai\Tools\Strategy\StrategyLines;
use App\Domain\Ai\Tools\Strategy\StrategyTool;
use App\Domain\Strategy\Board\BoardPages;
use App\Domain\Strategy\Board\BoardTold;
use App\Domain\Strategy\Officer\Kinds;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Models\StrategyBoardSession;
use App\Models\StrategyBoardVoice;
use App\Models\StrategyDecision;
use App\Models\StrategyDecisionVersion;
use App\Models\StrategyOutcome;
use App\Models\User;

/** What was brought before the board of one company, how it was decided, who spoke against it and what came of it. */
final class StrategyDecisionsTool extends StrategyTool
{
    private const DECISIONS = 12;

    public function key(): string
    {
        return 'strategy_decisions';
    }

    public function purpose(): string
    {
        return 'The strategic decisions of the company: open, waiting for approval, approved, being carried out, refused and measured. With decision_id one of them with its options, each voice of the board, and the outcome. '
            .'Tell the voices that differ beside the one that leads. A voice is a calculation and no person. Approved is not carried out.';
    }

    protected function takes(): array
    {
        return [
            'decision_id' => ['type' => 'integer', 'description' => 'One decision in full, by its number from an earlier answer.'],
            'state' => ['type' => 'string', 'enum' => StrategyDecision::STATES, 'description' => 'Only those in one state. All that are not over if it is left out.'],
        ];
    }

    protected function read(Knowledge $who, User $reader, StrategyLines $lines, array $arguments): void
    {
        $id = (int) ($arguments['decision_id'] ?? 0);
        $state = self::choice($arguments, 'state', StrategyDecision::STATES);
        $found = self::seen($lines, static fn () => StrategyDecision::query()
            ->when($id > 0, static fn ($all) => $all->whereKey($id))
            ->when($id <= 0 && $state !== null, static fn ($all) => $all->where('state', $state))
            ->when($id <= 0 && $state === null, static fn ($all) => $all->whereNotIn('state', StrategyDecision::OVER)));
        $lines->count('decisions', (clone $found)->count());

        foreach ($lines->first($found->orderByRaw('decide_by asc nulls last')->orderByDesc('id'), self::DECISIONS) as $one) {
            $title = BoardTold::titleOf($one);
            $version = self::seen($lines, static fn () => StrategyDecisionVersion::query()->where('decision_id', $one->id))->orderByDesc('version')->first();
            $options = array_column($version?->options ?? [], 'name', 'key');
            $chosen = $options[$version?->chosen ?? ''] ?? null;
            $lines->add($title, $chosen ?? $one->why, match ($one->state) {
                StrategyDecision::APPROVED, StrategyDecision::IN_PROGRESS => Kinds::APPROVED,
                // One that was closed before anybody began was dropped.
                StrategyDecision::CLOSED => $one->began_on === null ? null : Kinds::CARRIED_OUT,
                StrategyDecision::OUTCOME_MEASURED => Kinds::MEASURED,
                default => Kinds::DRAFT,
            }, Said::of('strategy_board.states.'.$one->state), $one->decide_by?->toDateString(), BoardPages::decision($one), ['decision', (int) $one->id]);

            if ($id > 0) {
                foreach ($options as $key => $name) {
                    $lines->add($name, Said::of('strategy_cso.tools.'.($key === $version?->chosen ? 'option_chosen' : 'option')), $key === $version?->chosen ? Kinds::RECORDED : Kinds::DRAFT);
                }
            }

            $this->whatTheBoardSaid($one, $options, $lines, isInFull: $id > 0);

            foreach (self::seen($lines, static fn () => StrategyOutcome::query()->where('decision_id', $one->id))->orderByDesc('id')->limit(1)->get() as $outcome) {
                $lines->add($title, Said::of('strategy_board.outcomes.'.$outcome->outcome), Kinds::MEASURED, null, $outcome->created_at?->toDateString(), BoardPages::ACCOUNTABILITY, ['decision', (int) $one->id]);
            }
        }
    }

    /** @param  array<string, string>  $options */
    private function whatTheBoardSaid(StrategyDecision $decision, array $options, StrategyLines $lines, bool $isInFull): void
    {
        $session = StrategyBoardSession::query()->where('decision_id', $decision->id)->where('state', StrategyBoardSession::HEARD)->orderByDesc('id')->first();

        if ($session === null) {
            return;
        }

        $voices = self::seen($lines, static fn () => StrategyBoardVoice::query()->where('session_id', $session->id))->orderBy('id')->get();
        $chosen = $voices->pluck('option_key')->filter()->unique();
        $differ = $chosen->count() > 1 || $voices->contains(static fn (StrategyBoardVoice $one): bool => array_intersect($one->against, $chosen->all()) !== []);
        $link = BoardPages::session($session);

        if ($differ) {
            $lines->add(BoardTold::titleOf($decision), Said::of('strategy_cso.tools.voices_differ'), Kinds::SUGGESTION, null, $session->finished_at?->toDateString(), $link, ['board_session', (int) $session->id]);
        }

        foreach ($isInFull ? $voices : [] as $one) {
            $against = array_values(array_filter(array_map(static fn (string $key): ?string => $options[$key] ?? null, $one->against)));
            $lines->add(Said::of('strategy_board.voices.'.$one->voice.'.name'), match (true) {
                $against !== [] => Said::of('strategy_cso.tools.voice_against', ['options' => implode(' / ', $against)]),
                $one->option_key !== null => Said::of('strategy_cso.tools.voice_for', ['option' => $options[$one->option_key] ?? $one->option_key]),
                default => Said::of('strategy_cso.tools.voice_open'),
            }, Kinds::SUGGESTION, null, null, $link);

            foreach (array_slice(Said::allFromKept([...($one->reasons ?? []), ...($one->challenges ?? [])]), 0, 2) as $why) {
                $lines->add(Said::of('strategy_board.voices.'.$one->voice.'.name'), $why, Kinds::SUGGESTION);
            }
        }
    }
}
