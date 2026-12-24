<?php

declare(strict_types=1);

namespace App\Providers\Strategy;

use App\Domain\Ai\Agents\AgentRegistry;
use App\Domain\Ai\Agents\ExecutiveRoles;
use App\Domain\Strategy\Board\Voices;
use App\Domain\Strategy\Ports\SeatsOfTheBoard;

/** The chairs of the board are held by the roles and assistants there are. No second set of them is made. */
final class SeatsFromTheOffice implements SeatsOfTheBoard
{
    private const ROLES = [
        Voices::FINANCE => ExecutiveRoles::CFO,
        Voices::BUSINESS => ExecutiveRoles::BUSINESS_ANALYST,
        Voices::RISK => ExecutiveRoles::RISK_ANALYST,
        Voices::AUDIT => ExecutiveRoles::INTERNAL_AUDITOR,
    ];

    private const ASSISTANTS = [
        Voices::STRATEGY => AgentRegistry::DECISIONS,
        Voices::LAW => AgentRegistry::LEGAL,
        Voices::MARKET => AgentRegistry::SALES,
        Voices::OPERATIONS => AgentRegistry::INVENTORY,
    ];

    public function seats(): array
    {
        $roles = ExecutiveRoles::all();
        $seats = [];

        foreach (array_keys(Voices::ANSWERS_FOR) as $voice) {
            $role = self::ROLES[$voice] ?? null;
            $its = $role === null ? null : (array) ($roles[$role] ?? array_find($roles, static fn (array $one): bool => ($one['key'] ?? null) === $role));
            $assistant = AgentRegistry::get($its['primary'] ?? self::ASSISTANTS[$voice]);
            $seats[$voice] = [
                'role' => $role, 'assistant' => $assistant->key,
                'name' => $its === null ? ['en' => $assistant->label, 'ar' => $assistant->labelAr] : ['en' => $its['label'], 'ar' => $its['label_ar']],
            ];
        }

        return $seats;
    }
}
