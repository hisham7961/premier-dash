<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools\Enterprise;

use App\Domain\Access\MissingPermission;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Ai\Tools\AiTool;
use App\Domain\Ai\Tools\OpensMore;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolRefused;
use App\Domain\Ai\Tools\ToolResult;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Enterprise\Views\Asked\CannotBeAsked;
use App\Domain\Enterprise\Views\Asked\NoSuchChoice;
use App\Domain\Strategy\Center\InTurn;
use App\Models\LegalEntity;
use App\Models\User;
use InvalidArgumentException;

/**
 * A reading of the connectivity center of one company, by the rights of whoever asks and of whom it is asked through.
 *
 * It reads what the pages read and has nothing else to do: it takes no address, no account and no key, asks no provider,
 * and nothing it could be told by what it reads changes that. There is no tool here that connects, plays again, approves
 * or sends.
 */
abstract class EnterpriseTool implements AiTool, OpensMore
{
    public function __construct(protected readonly EnterpriseGround $ground, protected readonly InTurn $inTurn) {}

    /**
     * What it reads, with the company in view alone.
     *
     * @param  array<string, mixed>  $arguments
     * @return array{start: string, end: string}|null the days it is about
     */
    abstract protected function read(LegalEntity $company, User $reader, EnterpriseLines $lines, array $arguments): ?array;

    /** @return array<string, array<string, mixed>> */
    abstract protected function takes(): array;

    /** @return list<string> what has to be held beside the right to see the center */
    protected function needs(): array
    {
        return [];
    }

    public function permission(): string
    {
        return Permissions::ENTERPRISE_VIEW;
    }

    public function ceiling(): string
    {
        return Classification::CONFIDENTIAL;
    }

    /** @return list<string> */
    public function opens(array $arguments): array
    {
        return EnterpriseGround::mayRestOn();
    }

    public function schema(): array
    {
        return ['type' => 'object', 'properties' => $this->takes(), 'required' => $this->requires(), 'additionalProperties' => false];
    }

    /** @return list<string> */
    protected function requires(): array
    {
        return [];
    }

    public function run(array $arguments, ToolContext $context): ToolResult
    {
        $company = $this->ground->one($context->user);
        $lines = new EnterpriseLines($company);

        $days = $this->inTurn->in($company, $context->user, function () use ($company, $context, $lines, $arguments): ?array {
            foreach ($this->needs() as $right) {
                $context->user->hasPermission($right) || throw ToolRefused::notPermitted($right, $context->user);
            }

            try {
                return $this->read($company, $context->user, $lines, $arguments);
            } catch (MissingPermission $missing) {
                throw ToolRefused::notPermitted($missing->permission, $context->user);
            } catch (NoSuchChoice) {
                // Whether there is one that belongs to somebody else is not said.
                throw ToolRefused::badArguments('there is no such thing here.');
            } catch (CannotBeAsked $wrong) {
                throw ToolRefused::badArguments(implode(', ', array_keys($wrong->errors())).' cannot be asked here like this.');
            }
        });

        return $lines->result(str_replace('enterprise_', '', $this->key()), $days);
    }

    /** @return array<string, array<string, mixed>> */
    protected static function days(): array
    {
        return [
            'range' => ['type' => 'string', 'enum' => [...DateRange::presets(), 'custom'], 'description' => 'The days it is about.'],
            'start' => ['type' => 'string', 'description' => 'First day, YYYY-MM-DD, with range custom.'],
            'end' => ['type' => 'string', 'description' => 'Last day, YYYY-MM-DD, with range custom.'],
        ];
    }

    /** @param  array<string, mixed>  $arguments */
    protected static function range(array $arguments, string $usual = 'last_30_days'): DateRange
    {
        try {
            return isset($arguments['start'], $arguments['end']) ? DateRange::of((string) $arguments['start'], (string) $arguments['end']) : DateRange::preset((string) ($arguments['range'] ?? $usual));
        } catch (InvalidArgumentException) {
            throw ToolRefused::badArguments('range has to be one of '.implode(', ', DateRange::presets()).', or start and end two days in order.');
        }
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @param  list<string>  $of
     */
    protected static function choice(array $arguments, string $key, array $of): ?string
    {
        $said = $arguments[$key] ?? null;

        return $said === null || $said === '' || in_array($said, $of, true) ? ($said ?: null) : throw ToolRefused::badArguments("{$key} has to be one of ".implode(', ', $of).'.');
    }

    /** @param  array<string, mixed>  $arguments */
    protected static function search(array $arguments): ?string
    {
        $said = $arguments['search'] ?? null;

        return is_string($said) && trim($said) !== '' ? mb_substr(trim($said), 0, 100) : null;
    }
}
