<?php

declare(strict_types=1);

namespace App\Domain\Legal\Officer\Steps;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Documents\Contracts\ContractBeginnings;
use App\Domain\Legal\Documents\Contracts\ContractTexts;
use App\Domain\Legal\Officer\AutonomyCatalogue;
use App\Domain\Legal\Officer\OfficerTurn;
use App\Models\LegalContractText;
use App\Models\LegalOfficerItem;

/**
 * A first draft of each contract on the register that nobody has begun to write.
 *
 * Only from a template somebody approved, and only where exactly one fits: which words a business wants
 * in a contract is not guessed. What is not on record stays open in the draft, by name.
 */
final readonly class Contracts implements OfficerStep
{
    public function __construct(private ContractBeginnings $beginnings, private ContractTexts $texts) {}

    public function key(): string
    {
        return 'contracts';
    }

    public function operation(): string
    {
        return AutonomyCatalogue::DRAFT_TEXTS;
    }

    /** The papers of a company cannot be turned off. */
    public function part(): ?string
    {
        return null;
    }

    public function permissions(): array
    {
        return [Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_DOCUMENTS];
    }

    public function take(OfficerTurn $turn): void
    {
        $contracts = $this->beginnings->notBegun($turn->entity);
        $turn->saw('contract_without_a_draft', $contracts->count());

        if ($contracts->isEmpty()) {
            return;
        }

        // A draft names the other side. Whoever gave leave is asked for what they would need themselves.
        if (! $turn->by->hasPermission(Permissions::LEGAL_VIEW_SENSITIVE_PARTIES)) {
            $turn->couldNot('names_are_withheld_from_them', $contracts->count());

            return;
        }

        $templates = $this->beginnings->templates($turn->entity);

        foreach ($contracts as $contract) {
            $fitting = ContractBeginnings::fitting($templates, $contract->fieldValue('contract_type'));

            if ($fitting->count() !== 1) {
                $turn->couldNot($fitting->isEmpty() ? 'no_template_for_it' : 'more_than_one_template_for_it');

                continue;
            }

            $draft = null;
            $turn->make('contract_text', LegalOfficerItem::AS_A_DRAFT, function () use ($turn, $contract, $fitting, &$draft): ?int {
                [$draft, $problems] = $this->texts->begin($fitting->first(), $contract, [], $turn->by);

                foreach ($problems as $problem) {
                    $turn->couldNot($problem);
                }

                return $draft === null ? null : (int) $draft->id;
            });

            // The words stand without their paper, which anybody can ask for on the draft's page.
            if ($draft instanceof LegalContractText && $this->texts->paperOf($draft, $turn->by)[0] === null) {
                $turn->couldNot('its_paper_was_not_printed');
            }
        }
    }
}
