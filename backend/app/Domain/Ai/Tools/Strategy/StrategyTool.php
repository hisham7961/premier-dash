<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools\Strategy;

use App\Domain\Access\Permissions;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Ai\Tools\AiTool;
use App\Domain\Ai\Tools\OpensMore;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolRefused;
use App\Domain\Ai\Tools\ToolResult;
use App\Domain\Strategy\Center\InTurn;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Profile\Knowledge;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Builder;

/**
 * A reading of the strategic center of one company, for the assistant. It reads what the pages read, as the
 * reader who asks, and writes nothing: a draft is an offer they follow themselves.
 */
abstract class StrategyTool implements AiTool, OpensMore
{
    public function __construct(protected readonly StrategyGround $ground, protected readonly InTurn $inTurn, protected readonly CompanyKnowledge $knowledge) {}

    /** @param array<string, mixed> $arguments */
    abstract protected function read(Knowledge $who, User $reader, StrategyLines $lines, array $arguments): void;

    public function permission(): string
    {
        return Permissions::STRATEGY_USE_AI;
    }

    public function ceiling(): string
    {
        return Classification::CONFIDENTIAL;
    }

    public function opens(array $arguments): array
    {
        return StrategyGround::mayRestOn();
    }

    public function schema(): array
    {
        return ['type' => 'object', 'properties' => $this->takes(), 'required' => [], 'additionalProperties' => false];
    }

    public function run(array $arguments, ToolContext $context): ToolResult
    {
        $company = $this->ground->one($context->user);
        $lines = new StrategyLines($company, $context->isArabic() ? 'ar' : 'en');
        $this->inTurn->in($company, $context->user, fn () => $this->read($this->knowledge->of($company), $context->user, $lines, $arguments));

        return $lines->result(str_replace('strategy_', '', $this->key()), now()->toIso8601String());
    }

    /** @return array<string, array<string, mixed>> */
    protected function takes(): array
    {
        return [];
    }

    /**
     * The records the reader may see of a list. That there are others is said, and not how many.
     *
     * @param  Closure(): Builder  $query
     */
    protected static function seen(StrategyLines $lines, Closure $query): Builder
    {
        $mine = $query();
        $lines->holdBack($query()->whateverItNeeds()->count() !== $mine->count());

        return $mine;
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @param  list<string>  $of
     */
    protected static function choice(array $arguments, string $key, array $of): ?string
    {
        $said = $arguments[$key] ?? null;

        return $said === null || $said === '' || in_array($said, $of, true) ? ($said ?: null)
            : throw ToolRefused::badArguments("{$key} has to be one of ".implode(', ', $of).'.');
    }
}
