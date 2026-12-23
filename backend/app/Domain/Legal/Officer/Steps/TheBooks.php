<?php

declare(strict_types=1);

namespace App\Domain\Legal\Officer\Steps;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Books\ChecksOfOwnBooks;
use App\Domain\Legal\Capabilities\CapabilityRegister;
use App\Domain\Legal\Derived\OwnBooks;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Officer\AutonomyCatalogue;
use App\Domain\Legal\Officer\OfficerTurn;
use App\Domain\Legal\Officer\OnBehalfOf;
use App\Models\BooksAuditFinding;
use App\Models\BooksAuditSweep;

/**
 * What the audits found in the entity's books and nobody has explained, one company at a time.
 *
 * Companies are read one after another and never together: two of them may stand on two accounts whose
 * figures say nothing about each other. The books of a company that is not on Odoo are its own entries,
 * and the checks that can be made of those are made then and there.
 */
final class TheBooks implements OfficerStep
{
    /** How far back the entries of a company that is not on Odoo are looked through. */
    private const MONTHS_BACK = 12;

    public function __construct(private readonly OnBehalfOf $behalf, private readonly ChecksOfOwnBooks $own) {}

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

        if (EntityBooks::named($turn->entity, null) !== null) {
            $this->ownBooks($turn);

            return;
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

    /** A finding there is worked out when it is asked for, so it is counted and has no record to open. */
    private function ownBooks(OfficerTurn $turn): void
    {
        if (! OwnBooks::areKept($turn->entity)) {
            $turn->couldNot('own_books_never_read');

            return;
        }

        $made = $this->own->over($turn->entity, $turn->today->startOfMonth()->subMonths(self::MONTHS_BACK)->toDateString(), $turn->today->toDateString());

        $turn->saw('finding', count(array_filter($made['findings'], static fn (array $one): bool => $one['status'] !== 'clean')));

        if (($missing = count($made['read']->without ?? [])) > 0) {
            $turn->couldNot('months_without_entries', $missing);
        }
    }
}
