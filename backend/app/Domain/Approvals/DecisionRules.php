<?php

declare(strict_types=1);

namespace App\Domain\Approvals;

use Illuminate\Contracts\Container\Container;
use InvalidArgumentException;

/**
 * Which module speaks for which operation.
 *
 * Filled by the application's providers. This module names no other, so the closing workspace and
 * the filing register can each have their say without the gate knowing either of them exists.
 */
final class DecisionRules
{
    /** @var array<string, class-string<DecisionRule>> */
    private array $rules = [];

    public function __construct(private readonly Container $container) {}

    /** @param  class-string<DecisionRule>  $rule */
    public function register(string $operation, string $rule): void
    {
        if (! ApprovalOperation::exists($operation)) {
            throw new InvalidArgumentException("No operation is called '{$operation}'.");
        }

        $this->rules[$operation] = $rule;
    }

    public function for(string $operation): ?DecisionRule
    {
        $rule = $this->rules[$operation] ?? null;

        return $rule === null ? null : $this->container->make($rule);
    }

    /** The rule of an operation that is told only to some, or null. Any other is not built for the question. */
    public function toldOnlyToSome(string $operation): ?ToldOnlyToSome
    {
        $rule = $this->rules[$operation] ?? null;

        return $rule !== null && is_a($rule, ToldOnlyToSome::class, true) ? $this->container->make($rule) : null;
    }
}
