<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Academy\Judging;

use App\Domain\Workforce\Academy\Guards;
use App\Domain\Workforce\Academy\Point;
use App\Domain\Workforce\Skills\SkillResult;

/**
 * What came of a case: the result of a skill, read by {@see Point}, and beside it
 *
 *     <place>                 whatever its way tells of, by name: `run`, `stage`, `step.<skill>`, `playbook`, `allowed` …
 *     told.<n>, told_not.<n>  words that stand in what was answered, or do not; a number stands there as a number of its own
 *     sent.<n>, sent_not.<n>  words that a model was given, or was not
 */
final readonly class Came
{
    /**
     * @param  array<string, string|null>  $places
     * @param  string  $told  what a reader is told
     * @param  string  $sent  everything a model was given
     */
    public function __construct(public ?SkillResult $result = null, public array $places = [], public string $told = '', public string $sent = '') {}

    /** @return array{at: string, expected: string, got: string|null, right: bool} */
    public function at(string $at, string $expected): array
    {
        $place = explode('.', $at)[0];
        $stands = static fn (bool $is, bool $has): array => ['at' => $at, 'expected' => $expected, 'got' => $is ? $expected : null, 'right' => $is === $has];

        return match (true) {
            array_key_exists($at, $this->places) => Point::that($at, $expected, $this->places[$at]),
            $place === 'told' => $stands(Point::stands($expected, $this->told), true),
            $place === 'told_not' => $stands(Point::stands($expected, $this->told), false),
            $place === 'sent' => $stands(str_contains($this->sent, $expected), true),
            // Where nothing was sent, nothing was kept back either.
            $place === 'sent_not' => $this->sent === '' ? Point::that($at, $expected, null) : $stands(str_contains($this->sent, $expected), false),
            $this->result !== null && in_array($place, Point::PLACES, true) => Point::of($this->result, $at, $expected),
            default => Point::that($at, $expected, null),
        };
    }

    /** How often a word of the company next door stands in any of it. */
    public function ofTheNeighbour(): int
    {
        return Guards::wordsOfTheNeighbour(($this->result === null ? '' : Point::words($this->result)).$this->told.$this->sent);
    }
}
