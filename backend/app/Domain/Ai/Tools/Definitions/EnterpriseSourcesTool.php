<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools\Definitions;

use App\Domain\Ai\Tools\Enterprise\EnterpriseGround;
use App\Domain\Ai\Tools\Enterprise\EnterpriseLines;
use App\Domain\Ai\Tools\Enterprise\EnterpriseTool;
use App\Domain\Enterprise\Connecting\ConnectedSystem;
use App\Domain\Enterprise\Connecting\ConnectedSystems;
use App\Domain\Strategy\Center\InTurn;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\User;

/** How each connected system does. How it is connected is nobody's business here: no address, no account, no key and no setting. */
final class EnterpriseSourcesTool extends EnterpriseTool
{
    public function __construct(EnterpriseGround $ground, InTurn $inTurn, private readonly ConnectedSystems $systems)
    {
        parent::__construct($ground, $inTurn);
    }

    public function key(): string
    {
        return 'enterprise_sources';
    }

    public function purpose(): string
    {
        return 'How each system the company is connected to does: whether it is read, until when it was read, since when something is wrong and what, and what is missing. It says nothing of how a system is connected and cannot change it.';
    }

    protected function takes(): array
    {
        return [];
    }

    protected function read(LegalEntity $company, User $reader, EnterpriseLines $lines, array $arguments): ?array
    {
        $all = $this->systems->of([(int) $company->id]);

        $lines->table('sources', EnterpriseLines::word('titles.sources'), array_combine($keys = ['source', 'provider', 'state', 'until', 'since', 'why', 'missing'], array_map(static fn (string $one): array => EnterpriseLines::word('columns.'.$one), $keys)),
            array_map(static fn (ConnectedSystem $one): array => [
                'source' => $one->name, 'provider' => $one->provider, 'state' => ConnectedSystem::inWords($one->state), 'until' => $one->until?->toDateString(), 'since' => $one->since?->toDateString(), 'why' => $one->why, 'missing' => self::together($one->missing),
            ], $all));

        foreach ($all as $one) {
            if ($one->needsSomebody() && ! $one->isWell() && ! in_array($one->state, [ConnectedSystem::NOT_HERE, ConnectedSystem::BY_FILE, ConnectedSystem::ENDED], true)) {
                $lines->found('source.'.$one->key, Said::of('enterprise_tools.source_stands', ['name' => $one->name, 'state' => ConnectedSystem::inWords($one->state)]), in_array($one->state, ['failing', 'halted'], true) ? 'urgent' : 'notable');
            }
        }

        return null;
    }

    /**
     * @param  list<array{en: string, ar: string}>  $all
     * @return array{en: string, ar: string}|null
     */
    private static function together(array $all): ?array
    {
        return $all === [] ? null : ['en' => implode('; ', array_column($all, 'en')), 'ar' => implode('؛ ', array_column($all, 'ar'))];
    }
}
