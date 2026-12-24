<?php

declare(strict_types=1);

namespace App\Domain\Legal\Books;

use App\Domain\Approvals\DecisionRule;
use App\Domain\Approvals\HearsWhenDropped;
use App\Domain\Approvals\HoldsItsRecord;
use App\Domain\Approvals\KeepsStepsApart;
use App\Domain\Approvals\NamesWhoPrepared;
use App\Models\Approval;
use App\Models\LegalEntity;
use App\Models\User;

/** What the books kept here add to a decision about one of their records, on whichever page it is taken. */
final class OwnBooksDecision implements DecisionRule, HearsWhenDropped, HoldsItsRecord, KeepsStepsApart, NamesWhoPrepared
{
    public function __construct(private readonly BooksInTurn $books) {}

    public function entrusts(Approval $request, User $by): bool
    {
        return false;
    }

    public function preparers(Approval $request): array
    {
        return BooksInTurn::behind($request)?->workers() ?? [];
    }

    public function tookAnother(Approval $request, User $by): ?string
    {
        return in_array((int) $by->id, $this->whoTookAnother($request), true) ? 'you_reviewed_it' : null;
    }

    public function whoTookAnother(Approval $request): array
    {
        $reviewer = BooksInTurn::behind($request)?->reviewed_by;

        return $reviewer === null || BooksInTurn::oneMayDoBoth((int) $request->legal_entity_id) ? [] : [(int) $reviewer];
    }

    public function objections(Approval $request, User $by, string $decision): array
    {
        $import = BooksInTurn::behind($request);

        return match (true) {
            $import === null => ['unknown:record'],
            $decision !== Approval::APPROVED => [],
            default => BooksInTurn::objections($import, $request, $by),
        };
    }

    /**
     * The books of the company, as every other step in them does: whether a line is new, or its day still open,
     * is asked of all the records together.
     */
    public function hold(Approval $request): void
    {
        LegalEntity::query()->withoutGlobalScopes()->whereKey($request->legal_entity_id)->lockForUpdate()->first(['id']);
    }

    public function changedSince(Approval $request, User $by, string $act): array
    {
        return $this->objections($request, $by, $act);
    }

    public function decided(Approval $decided, User $by): void
    {
        $import = BooksInTurn::behind($decided);

        if ($import !== null) {
            $this->books->decided($import, $decided, $by);
        }
    }

    public function dropped(Approval $request, ?User $by): void
    {
        $import = BooksInTurn::behind($request);

        if ($import !== null) {
            BooksInTurn::dropped($import, $request, $by);
        }
    }
}
