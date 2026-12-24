<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Board;

use App\Domain\Strategy\Said;
use App\Models\StrategyBoardResult;
use App\Models\StrategyBoardVoice;
use JsonSerializable;

/** A finished meeting as one reader may see it: all that a model is given when it is asked to put it into words. */
final readonly class BoardPaper implements JsonSerializable
{
    /** @param  list<StrategyBoardVoice>  $voices */
    public function __construct(public int $sessionId, public int $companyId, public string $question, public Packet $packet, public array $voices, public ?StrategyBoardResult $result) {}

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'question' => $this->question, 'facts' => array_values($this->packet->facts),
            'voices' => array_map(static fn (StrategyBoardVoice $one): array => [
                'voice' => $one->voice, 'position' => $one->position, 'option' => $one->option_key, 'reasons' => Said::allFromKept($one->reasons), 'challenges' => Said::allFromKept($one->challenges),
            ], $this->voices),
            'recommendation' => $this->result === null ? null : ['option' => $this->result->recommended, 'why' => Said::allFromKept($this->result->why), 'options' => array_map(
                static fn (array $one): array => array_intersect_key($one, array_flip(['name', 'score', 'coverage'])), $this->result->matrix,
            )],
        ];
    }
}
