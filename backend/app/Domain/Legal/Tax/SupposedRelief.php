<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Legal\Rules\RuleEvaluator;

/**
 * One approved relief taken three ways, so that what it is worth is the difference between two
 * answers of the engine that works the tax out.
 *
 * It is handed to that engine and to nothing that is shown as the tax. The tax itself is worked out
 * with nothing supposed, and there a relief nobody can settle leaves the figure open.
 */
final readonly class SupposedRelief
{
    private const ABSENT = 'absent';

    private const PROVED = 'proved';

    private const POSSIBLE = 'possible';

    private function __construct(public string $key, private string $taken) {}

    /** As though it had never been approved. */
    public static function absent(string $key): self
    {
        return new self($key, self::ABSENT);
    }

    /** Only where the record shows that it holds. */
    public static function whereProved(string $key): self
    {
        return new self($key, self::PROVED);
    }

    /** Also where the record leaves it open, as though it had been shown. */
    public static function whereverItMay(string $key): self
    {
        return new self($key, self::POSSIBLE);
    }

    /** What a rule's answer counts as while this is supposed. */
    public function read(string $key, string $answer): string
    {
        return match (true) {
            $key !== $this->key => $answer,
            $this->taken === self::ABSENT => RuleEvaluator::NO,
            $answer !== RuleEvaluator::UNKNOWN => $answer,
            default => $this->taken === self::PROVED ? RuleEvaluator::NO : RuleEvaluator::YES,
        };
    }
}
