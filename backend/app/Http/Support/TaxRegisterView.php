<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Legal\Capabilities\CapabilityDecisions;
use App\Domain\Legal\Capabilities\CapabilityRegister;
use App\Domain\Legal\Tax\TaxLedgerRest;
use App\Models\LegalEntity;
use App\Models\LegalEntityModuleDecision;
use App\Models\LegalModuleDecision;

/**
 * Whether a tax register of an entity is turned on, for the pages that show what is on it.
 *
 * A register that is off is still read, so each page of it says that it is off, since when and why, and
 * that nothing on it was concluded from that.
 */
final readonly class TaxRegisterView
{
    /** The registers that keep tax records, in the order they are named. */
    public const ALL = [CapabilityRegister::TAX_LEDGER, CapabilityRegister::TAX_REGISTRATIONS, CapabilityRegister::FILINGS];

    public function __construct(private TaxLedgerRest $rest, private CapabilityDecisions $decisions) {}

    /** @return array<string, mixed> */
    public function state(LegalEntity $entity, string $register = CapabilityRegister::TAX_LEDGER, ?string $asOf = null): array
    {
        $rest = $this->rest->of($entity, $register, $asOf);

        return [
            ...self::called($register),
            'on' => $rest === null,
            'since' => $rest['since'] ?? null,
            'by' => $rest['by'] ?? null,
            'reason' => $rest['reason'] ?? null,
            'decided_for' => $rest === null ? null : self::levelOf($rest['decided_for']),
            'stops_estimates' => $rest['stops_estimates'] ?? false,
            'note' => $rest === null ? null : Words::text('legal_modules.resting.'.($rest['stops_estimates'] ? 'without_estimates' : 'as_before')),
        ];
    }

    /**
     * Every time it was turned off or on for this entity, whichever decision that was, the latest first.
     *
     * @return list<array<string, mixed>>
     */
    public function history(LegalEntity $entity, string $register): array
    {
        return array_map(static function (array $one): array {
            /** @var LegalModuleDecision|LegalEntityModuleDecision $decision */
            $decision = $one['decision'];

            return [
                'act' => Words::name('legal_modules.act.'.match ($decision->is_on) {
                    true => 'turned_on',
                    false => 'turned_off',
                    null => 'left_to_the_rest',
                }),
                'on' => $decision->is_on,
                'decided_for' => [
                    ...self::levelOf($one['level']),
                    'place' => $decision instanceof LegalModuleDecision && $decision->jurisdiction !== null
                        ? ['name' => $decision->jurisdiction->name, 'name_ar' => $decision->jurisdiction->name_ar] : null,
                ],
                'by' => $decision->decider?->name,
                'at' => $decision->decided_at?->toIso8601String(),
                'reason' => $decision->reason,
                'stops_estimates' => $decision->stops_estimates,
            ];
        }, $this->decisions->historyFor($register, (int) $entity->id));
    }

    /** @return array{key: string, name: string, name_ar: string} */
    private static function called(string $register): array
    {
        return ['key' => $register, ...Words::name('legal_modules.name.'.$register)];
    }

    /** @return array{key: string, name: string, name_ar: string} */
    private static function levelOf(string $level): array
    {
        return ['key' => $level, ...Words::name('legal_modules.decided_for.'.$level)];
    }
}
