<?php

declare(strict_types=1);

namespace App\Domain\Legal\Simulation;

use App\Domain\Legal\Derived\PartOfTrade;
use App\Domain\Legal\Rules\RuleVerdict;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;

/**
 * One approved rule, asked about one supposed situation.
 *
 * The verdict is the rule's own expression evaluated: yes, no, or unknown with what was missing.
 * Everything a scenario publishes about a duty, a rate or a registration starts as one of these, so
 * nothing on the screen can say a rule applies without the rule having been asked.
 */
final readonly class RuleReading
{
    /**
     * @param  array<string, string>  $basis  input => supposed, answered or recorded
     * @param  array<string, string>  $gaps  input => why nothing answered it
     * @param  array<string, mixed>  $declared  the inputs as they were put to the evaluator
     */
    public function __construct(
        public int $jurisdictionId,
        public LegalRule $rule,
        public LegalRuleVersion $version,
        public RuleVerdict $verdict,
        public array $basis,
        public array $gaps,
        public array $declared,
    ) {}

    /** @return array<string, mixed> */
    public function outcome(): array
    {
        return is_array($this->version->outcome) ? $this->version->outcome : [];
    }

    public function kind(): string
    {
        return (string) $this->rule->kind;
    }

    public function key(): string
    {
        return (string) $this->rule->key;
    }

    public function topic(): string
    {
        return self::topicOf($this->version);
    }

    /** The subject of the pack a version was approved in. */
    public static function topicOf(LegalRuleVersion $version): string
    {
        return (string) ($version->packVersion?->pack?->topic ?? '');
    }

    /**
     * What the author said when this rule asked for one of the business's own figures.
     *
     * @param  array<string, mixed>  $answers  by the name a rule declares
     * @return array{value: string, unit: string}|null
     */
    public function answeredFigure(string $figure, array $answers): ?array
    {
        foreach (is_array($this->version->inputs) ? $this->version->inputs : [] as $name => $spec) {
            if (($this->basis[$name] ?? null) === SupposedEvidence::ANSWERED && ($spec['derived_key'] ?? null) === $figure && PartOfTrade::read($spec) === null) {
                return ['value' => (string) $answers[$name], 'unit' => (string) ($spec['unit'] ?? '')];
            }
        }

        return null;
    }

    /** Whether one of the key's own segments is this word: `tax.permanent_establishment.services`. */
    public function isAbout(string ...$segments): bool
    {
        return array_intersect(explode('.', $this->key()), $segments) !== [];
    }

    /** The answer a rule gives, as the word clients switch on. */
    public function answer(): string
    {
        return $this->verdict->answer;
    }
}
