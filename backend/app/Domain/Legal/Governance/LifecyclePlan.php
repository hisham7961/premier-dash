<?php

declare(strict_types=1);

namespace App\Domain\Legal\Governance;

use App\Models\LegalLifecycleCase;

/**
 * The steps of forming a company and of closing one, and what shows that each was done.
 *
 * A usual order and not any country's. Nothing here says what a law asks for: whoever opens the
 * work puts the steps in the order their registrar works in, and leaves out what does not apply.
 */
final class LifecyclePlan
{
    /** A paper of the company's: what a bank, a registrar or a tax office handed over. */
    public const PAPER = 'paper';

    /** A decision on record here. */
    public const DECISION = 'decision';

    /** A decision that an authority has registered, with the paper that says so. */
    public const REGISTERED_DECISION = 'registered_decision';

    /** A tax registration in force. */
    public const REGISTRATION = 'registration';

    /** The registration this step is about, ended by its authority. */
    public const ENDED_REGISTRATION = 'ended_registration';

    /** A bank account that the bank has opened. */
    public const OPEN_ACCOUNT = 'open_account';

    public const DEREGISTRATION = 'deregistration';

    /** @var array<string, array<string, array{0: string, 1: list<string>}>> step => what shows it, and the decisions that can */
    private const STEPS = [
        LegalLifecycleCase::INCORPORATION => [
            'name_reservation' => [self::PAPER, []],
            'constitutional_documents' => [self::PAPER, []],
            'capital_deposit' => [self::PAPER, []],
            'commercial_registration' => [self::REGISTERED_DECISION, [GovernanceActKind::INCORPORATION]],
            'licence' => [self::PAPER, []],
            'tax_registration' => [self::REGISTRATION, []],
            'bank_opening' => [self::OPEN_ACCOUNT, []],
        ],
        LegalLifecycleCase::DISSOLUTION => [
            'resolution_to_liquidate' => [self::DECISION, [GovernanceActKind::LIQUIDATION_COMMENCEMENT]],
            'liquidator_appointment' => [self::DECISION, [
                GovernanceActKind::LIQUIDATION_COMMENCEMENT, GovernanceActKind::OFFICER_CHANGE, GovernanceActKind::RESOLUTION_OTHER,
            ]],
            'creditor_clearance' => [self::PAPER, []],
            'tax_clearance' => [self::PAPER, []],
            self::DEREGISTRATION => [self::ENDED_REGISTRATION, []],
            'final_deregistration' => [self::REGISTERED_DECISION, [GovernanceActKind::LIFECYCLE_TRANSITION, GovernanceActKind::DISSOLUTION]],
        ],
    ];

    /** The steps a case cannot do without, since they are what it is for. */
    private const NEVER_LEFT_OUT = [
        LegalLifecycleCase::INCORPORATION => ['commercial_registration'],
        LegalLifecycleCase::DISSOLUTION => [self::DEREGISTRATION, 'final_deregistration'],
    ];

    /** @return list<string> */
    public static function stepsOf(string $kind): array
    {
        return array_keys(self::STEPS[$kind] ?? []);
    }

    public static function proofOf(string $kind, string $step): string
    {
        return self::STEPS[$kind][$step][0] ?? self::PAPER;
    }

    /** @return list<string> */
    public static function decisionsFor(string $kind, string $step): array
    {
        return self::STEPS[$kind][$step][1] ?? [];
    }

    /** Whether the step can be passed over with a reason. */
    public static function mayBeLeftOut(string $kind, string $step): bool
    {
        // One registration can be left standing, with the reason said. That is what an exception is.
        return $step === self::DEREGISTRATION || ! in_array($step, self::NEVER_LEFT_OUT[$kind] ?? [], true);
    }

    /**
     * What is wrong with an order somebody asked for.
     *
     * @param  array<mixed>  $steps
     * @return list<string>
     */
    public static function problemsWith(string $kind, array $steps): array
    {
        $known = self::stepsOf($kind);
        $missing = array_diff(self::NEVER_LEFT_OUT[$kind] ?? [], $steps);

        return array_values(array_filter([
            array_diff(array_map(static fn (mixed $step): string => is_string($step) ? $step : '', $steps), $known) === [] ? null : 'unknown:steps',
            count($steps) === count(array_unique($steps, SORT_REGULAR)) ? null : 'twice:steps',
            $missing === [] ? null : 'a_step_is_missing:steps',
        ]));
    }
}
