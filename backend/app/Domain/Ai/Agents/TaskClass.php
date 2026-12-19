<?php

declare(strict_types=1);

namespace App\Domain\Ai\Agents;

/**
 * What the classifier made of a question, and why — carried into the answer so the owner can
 * see it rather than having to trust it.
 *
 * `why` is a sentence, not a code. The execution history §15 asks for is only useful if the
 * owner can read why the Tax specialist answered a question they thought was about sales, and
 * "the question's vocabulary" tells them that in a way `signal: topic` does not.
 */
final class TaskClass
{
    public const SIMPLE = 'simple';

    public const STANDARD = 'standard';

    public const COMPLEX = 'complex';

    /** @var list<string> */
    public const COMPLEXITIES = [self::SIMPLE, self::STANDARD, self::COMPLEX];

    public function __construct(
        public readonly string $task,
        public readonly AgentProfile $agent,
        public readonly string $why,
        public readonly string $complexity,
        public readonly string $language,
        public readonly bool $hasAttachments,
        public readonly int $historyTurns,
    ) {}

    /**
     * What the reader is shown and what the history stores.
     *
     * The agent's own declaration goes out whole, because *"owner-visible configuration"* means
     * the limits it ran under, not just its name.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'task' => $this->task,
            'why' => $this->why,
            'complexity' => $this->complexity,
            'language' => $this->language,
            'has_attachments' => $this->hasAttachments,
            'history_turns' => $this->historyTurns,
            'agent' => $this->agent->toArray(),
        ];
    }
}
