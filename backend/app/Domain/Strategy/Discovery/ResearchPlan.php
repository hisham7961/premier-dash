<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Discovery;

use App\Domain\Strategy\Profile\Gap;
use App\Domain\Strategy\Profile\Readiness;
use App\Domain\Strategy\Said;

/** What would be asked and read for an aim, before anything has left the company. */
final readonly class ResearchPlan implements \JsonSerializable
{
    /**
     * @param  list<Question>  $questions
     * @param  list<string>  $seeds  addresses, as they are asked for
     * @param  list<array{text: string, why: string}>  $stopped  what a person typed and may not leave
     * @param  list<string>  $problems  why it cannot begin
     * @param  list<string>  $beyond  addresses for which the number of sites it may read leaves no room
     */
    public function __construct(
        public Aim $aim,
        public Readiness $readiness,
        public array $questions,
        public array $seeds,
        public array $stopped = [],
        public array $problems = [],
        public array $beyond = [],
    ) {}

    public function mayBegin(): bool
    {
        return $this->problems === [];
    }

    /** Broad, because the profile says too little to tell this company from another. */
    public function isExploratory(): bool
    {
        return $this->readiness->state !== Readiness::READY;
    }

    /** @return list<Said> what would make it less broad */
    public function wouldHelp(): array
    {
        return array_map(static fn (Gap $one): Said => $one->said(), $this->readiness->gaps);
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'aim' => $this->aim->toKept(),
            'is_exploratory' => $this->isExploratory(),
            'would_help' => $this->wouldHelp(),
            'questions' => array_map(static fn (Question $one): array => [
                'words' => $one->words(), 'origin' => array_map(static fn (AskedWord $part): array => $part->toKept(), $one->parts),
                'kind' => $one->kind, 'language' => $one->language, 'country' => $one->country,
            ], $this->questions),
            'seeds' => $this->seeds, 'beyond' => $this->beyond,
            'stopped' => array_map(static fn (array $one): array => [...$one, 'said' => Said::of('strategy_look.problems.'.$one['why'])], $this->stopped),
            'problems' => array_map(static fn (string $one): array => ['code' => $one, 'said' => Said::of('strategy_look.problems.'.$one)], $this->problems),
        ];
    }
}
