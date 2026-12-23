<?php

declare(strict_types=1);

namespace App\Domain\Legal\Officer\Steps;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Capabilities\CapabilityRegister;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Filings\FilingAuthorities;
use App\Domain\Legal\Filings\FilingRegister;
use App\Domain\Legal\Officer\AutonomyCatalogue;
use App\Domain\Legal\Officer\OfficerTurn;
use App\Domain\Legal\Officer\OnBehalfOf;
use App\Models\LegalFiling;
use App\Models\LegalFormDefinition;
use App\Models\LegalObligation;
use App\Models\LegalOfficerItem;

/**
 * Open a draft of each filing that is coming up, on the form its rule names.
 *
 * Only on a form somebody approved here, of one authority, for one set of books. Where any of the three
 * would have to be guessed the draft is not opened, and the run says which it was.
 */
final class Filings implements OfficerStep
{
    /** How long before it is due a filing is worth opening. */
    public const DAYS_AHEAD = 60;

    public function __construct(private readonly FilingRegister $register, private readonly OnBehalfOf $behalf) {}

    public function key(): string
    {
        return 'filings';
    }

    public function operation(): string
    {
        return AutonomyCatalogue::PREPARE_FILINGS;
    }

    public function part(): ?string
    {
        return CapabilityRegister::FILINGS;
    }

    public function permissions(): array
    {
        return [Permissions::LEGAL_VIEW, Permissions::TAX_PREPARE_RETURNS];
    }

    public function take(OfficerTurn $turn): void
    {
        $duties = LegalObligation::query()
            ->with('determinedByVersion:id,outcome')
            ->where('legal_entity_id', '=', $turn->entity->id)
            ->where('applicability', '=', 'yes')
            ->whereIn('lifecycle_state', [LegalObligation::DRAFT, LegalObligation::ASSIGNED, LegalObligation::IN_PROGRESS])
            ->whereNotNull('period_start')
            ->whereNotNull('period_end')
            // Most of these were filed before the platform was asked. No return is drawn up for one
            // until somebody takes it up.
            ->exceptUntold()
            ->exceptToRegister()
            ->whereDate('due_on', '<=', $turn->today->addDays(self::DAYS_AHEAD))
            ->whereNotIn('id', LegalFiling::query()->where('legal_entity_id', '=', $turn->entity->id)->select('legal_obligation_id'))
            ->orderBy('due_on')
            ->orderBy('id')
            ->get();

        $turn->saw('duty_to_file', $duties->count());

        if ($duties->isEmpty()) {
            return;
        }

        $books = EntityBooks::verifiedCompanies($turn->entity);
        // Not on Odoo: its returns are of the books it keeps itself, which no company has to be opened for.
        $own = EntityBooks::named($turn->entity, null) !== null;

        if (! $own && count($books) !== 1) {
            $turn->couldNot($books === [] ? 'entity_has_no_books' : 'name_the_books', $duties->count());

            return;
        }

        $authorities = FilingAuthorities::read();

        foreach ($duties as $duty) {
            [$form, $why] = $this->formOf($duty, $authorities);

            if ($form === null) {
                $turn->couldNot($why);

                continue;
            }

            $opened = $own
                ? $this->open($turn, $duty, $form, null)
                : $this->behalf->company($turn->by, $books[0], fn (): bool => $this->open($turn, $duty, $form, $books[0]));

            if ($opened === null) {
                $turn->couldNot('company_out_of_their_reach');
            }
        }
    }

    /** @param  ?int  $book  the company, or null for the entity's own books */
    private function open(OfficerTurn $turn, LegalObligation $duty, LegalFormDefinition $form, ?int $book): bool
    {
        $turn->make('filing', LegalOfficerItem::AS_A_DRAFT, function () use ($turn, $duty, $form, $book): ?int {
            [$filing, $problems] = $this->register->open([
                'legal_obligation_id' => (int) $duty->id,
                'authority_id' => (int) $form->authority_id,
                'company_id' => $book,
                'form_definition_id' => (int) $form->id,
            ], $turn->by);

            foreach ($problems as $problem) {
                $turn->couldNot($problem);
            }

            return $filing === null ? null : (int) $filing->id;
        }, $book);

        return true;
    }

    /** @return array{0: ?LegalFormDefinition, 1: string} */
    private function formOf(LegalObligation $duty, FilingAuthorities $authorities): array
    {
        $named = $duty->determinedByVersion?->outcome['form'] ?? null;

        if (! is_string($named) || trim($named) === '') {
            return [null, 'its_rule_names_no_form'];
        }

        $ids = array_map(static fn ($authority): int => (int) $authority->id, $authorities->of((int) $duty->jurisdiction_id));
        $forms = LegalFormDefinition::query()
            // The form a rule names is the authority's own. One that was made up under its name is not it.
            ->real()
            ->whereIn('authority_id', $ids)
            ->where('code', '=', trim($named))
            ->orderByDesc('id')
            ->get()
            ->filter(static fn (LegalFormDefinition $form): bool => $form->isApproved() && $form->isFor($duty->period_end->toDateString()))
            ->unique('authority_id');

        return match ($forms->count()) {
            0 => [null, 'the_form_is_not_approved_here'],
            1 => [$forms->first(), ''],
            default => [null, 'more_than_one_authority_takes_it'],
        };
    }
}
