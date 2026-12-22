<?php

declare(strict_types=1);

namespace App\Domain\Legal\Officer\Steps;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Capabilities\CapabilityRegister;
use App\Domain\Legal\Officer\AutonomyCatalogue;
use App\Domain\Legal\Officer\OfficerTurn;
use App\Domain\Legal\Officer\OnBehalfOf;
use App\Models\BooksAuditFinding;
use App\Models\BooksAuditSweep;

/**
 * What the audits found in the entity's books and nobody has explained, one company at a time.
 *
 * Companies are read one after another and never together: two of them may stand on two accounts whose
 * figures say nothing about each other.
 */
final class TheBooks implements OfficerStep
{
    public function __construct(private readonly OnBehalfOf $behalf) {}

    public function key(): string
    {
        return 'books';
    }

    public function operation(): string
    {
        return AutonomyCatalogue::READ_THE_BOOKS;
    }

    public function part(): ?string
    {
        return CapabilityRegister::AUDIT;
    }

    public function permissions(): array
    {
        return [Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW];
    }

    public function take(OfficerTurn $turn): void
    {
        foreach ((array) $turn->run->left_out as $left) {
            $turn->couldNot((string) $left['why']);
        }

        if ($turn->companies === [] && (array) $turn->run->left_out === []) {
            $turn->couldNot('entity_has_no_books');
        }

        foreach ($turn->companies as $company) {
            $read = $this->behalf->company($turn->by, $company, static function () use ($turn, $company): bool {
                if (! BooksAuditSweep::query()->where('company_id', '=', $company)->whereNotNull('finished_at')->exists()) {
                    $turn->couldNot('books_never_checked');
                }

                $turn->read('finding', BooksAuditFinding::query()
                    ->stillOpen()
                    ->where('company_id', '=', $company)
                    ->orderBy('id')
                    ->pluck('id'), $company);

                return true;
            });

            if ($read !== true) {
                $turn->couldNot('company_out_of_their_reach');
            }
        }
    }
}
