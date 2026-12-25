<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Office;

use DateTimeImmutable;

/**
 * Where somebody in the office stands, read out of the records: a state, the posture it is drawn in, and what it
 * comes from. Not known is a state of its own and is never drawn as being at work.
 */
final readonly class Stands
{
    /** @var list<string> */
    public const STATES = ['working', 'meeting', 'reviewing', 'waiting_answer', 'waiting_approval', 'queued', 'available', 'paused', 'stopping', 'blocked', 'failed', 'done', 'off', 'unknown'];

    public function __construct(
        public string $state,
        public string $posture,
        public ?string $why = null,
        public ?DateTimeImmutable $since = null,
        public ?int $order = null,
        public ?string $step = null,
        public ?int $stepsDone = null,
        public ?int $stepsKnown = null,
        public ?DateTimeImmutable $lastHeard = null,
    ) {}

    public static function unknown(string $why): self
    {
        return new self('unknown', 'away', $why);
    }
}
