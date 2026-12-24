<?php

declare(strict_types=1);

namespace App\Models\Concerns;

/**
 * For a question somebody answered that can be asked again.
 *
 * Once it is, nobody has decided about it, and who decided last stands in its history with the reason and the day.
 * What such an answer took to be read goes with it, since the record may take something else by now.
 *
 * @property list<array{state: string, by: int, at: string|null, because: string|null, needs: list<string>}> $former_answers
 */
trait KeepsFormerAnswers
{
    /** What is kept of one question. Older answers are on the trail. */
    private const MOST_FORMER_ANSWERS = 20;

    public function initializeKeepsFormerAnswers(): void
    {
        $this->mergeCasts(['former_answers' => 'array']);
        $this->attributes['former_answers'] ??= '[]';
    }

    /**
     * What the record says of its decider once the question is open again, or answered by somebody else.
     *
     * @param  string  $as  the state its last answer gave it
     * @return array<string, mixed>
     */
    public function askedAgain(string $as): array
    {
        $because = array_key_exists('decided_because', $this->attributes) ? 'decided_because' : 'because';

        return ['decided_by' => null, 'decided_at' => null, $because => null, 'former_answers' => $this->decided_by === null ? $this->former_answers : array_slice([...$this->former_answers, [
            'state' => $as, 'by' => (int) $this->decided_by, 'at' => $this->decided_at?->toIso8601String(), 'because' => $this->getAttribute($because), 'needs' => $this->needs,
        ]], -self::MOST_FORMER_ANSWERS)];
    }
}
