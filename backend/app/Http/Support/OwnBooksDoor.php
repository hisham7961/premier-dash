<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\MissingPermission;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Legal\Books\AccountsClosed;
use App\Domain\Legal\Books\BooksInTurn;
use App\Domain\Legal\Tax\TaxDisclosure;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Domain\Reporting\Statements\FinancialStatements;
use App\Domain\Reporting\Statements\ProfitAndLoss;
use App\Domain\Reporting\Statements\Statement;
use App\Domain\Reporting\Statements\StatementLine;
use App\Models\LegalAccountingImport;
use App\Models\LegalEntity;
use App\Models\User;

/**
 * What of the books a company keeps here is open to one reader.
 *
 * Writing them opens nothing of what they come to. Whoever prepares an entry reads their own records;
 * whoever reviews or approves reads what waits for them; statements, months and booked entries take
 * `books.view_statements` at this company. Two things open without it as they do for a company on Odoo:
 * income with `finance.view`, and expenses and the profit with what the same report asks for.
 */
final class OwnBooksDoor
{
    public static function may(User $reader, string $permission, int $entityId): bool
    {
        return CompanyAuthority::holdsForEntity($reader, $permission, $entityId);
    }

    public static function demand(User $actor, string $permission, int $entityId): void
    {
        if (! self::may($actor, $permission, $entityId)) {
            throw MissingPermission::of($permission, $actor);
        }
    }

    /** Whether any page of these books opens to somebody at all: they work in them, or may read money. */
    public static function demandAny(User $reader, int $entityId): void
    {
        if ($reader->hasPermission(Permissions::FINANCE_VIEW)) {
            return;
        }

        foreach (Permissions::givenByEntity() as $permission) {
            if (self::may($reader, $permission, $entityId)) {
                return;
            }
        }

        throw MissingPermission::of(Permissions::BOOKS_VIEW_STATEMENTS, $reader);
    }

    /** @return array<string, bool> what one person may do in these books, by the key of the permission without its area */
    public static function rights(User $reader, int $entityId): array
    {
        $rights = [];

        foreach (Permissions::givenByEntity() as $permission) {
            $rights[substr($permission, 6)] = self::may($reader, $permission, $entityId);
        }

        return $rights;
    }

    /** What stands in place of the income of some days, or null where the reader may have it. */
    public static function whyNotTheIncome(User $reader, LegalEntity $entity, ?string $from = null, ?string $to = null): ?Metric
    {
        return self::may($reader, Permissions::BOOKS_VIEW_STATEMENTS, (int) $entity->id) || $reader->hasPermission(Permissions::FINANCE_VIEW)
            ? self::whyNotTheClosed($reader, $entity, $from, $to, ['income'])
            : TaxDisclosure::withheld(Permissions::BOOKS_VIEW_STATEMENTS, $reader);
    }

    /** What stands in place of the expenses and the net, or null where the reader may have them. */
    public static function whyNotTheExpenses(User $reader, LegalEntity $entity, ?string $from = null, ?string $to = null): ?Metric
    {
        if (! self::may($reader, Permissions::BOOKS_VIEW_STATEMENTS, (int) $entity->id)) {
            $lacks = ReportCatalogue::get(FinancialStatements::PROFIT_AND_LOSS)->whatIsMissing($reader);

            if ($lacks !== null) {
                return TaxDisclosure::withheld($lacks, $reader);
            }
        }

        return self::whyNotTheClosed($reader, $entity, $from, $to, ['income', 'expense']);
    }

    /** What stands in place of single entries and what each account holds, or null where the reader may have them. */
    public static function whyNotTheEntries(User $reader, LegalEntity $entity): ?Metric
    {
        return self::may($reader, Permissions::BOOKS_VIEW_STATEMENTS, (int) $entity->id) ? null : TaxDisclosure::withheld(Permissions::BOOKS_VIEW_STATEMENTS, $reader);
    }

    /** The same of one statement. The profit and loss opens with the expenses, and the others with the entries. */
    public static function whyNotTheStatement(string $statement, User $reader, LegalEntity $entity): ?Metric
    {
        if ($statement !== FinancialStatements::PROFIT_AND_LOSS || self::may($reader, Permissions::BOOKS_VIEW_STATEMENTS, (int) $entity->id)) {
            return self::whyNotTheEntries($reader, $entity);
        }

        $lacks = ReportCatalogue::get($statement)->whatIsMissing($reader);

        return $lacks === null ? null : TaxDisclosure::withheld($lacks, $reader);
    }

    /**
     * What stands in place of a figure that is partly made of accounts closed to this reader. The figure
     * less everything they may see would be what they may not.
     *
     * @param  list<string>|null  $types  only accounts of these kinds
     */
    public static function whyNotTheClosed(User $reader, LegalEntity $entity, ?string $from = null, ?string $to = null, ?array $types = null): ?Metric
    {
        return self::seesTheClosed($reader, (int) $entity->id) || ! AccountsClosed::areUsed($entity, $from, $to, $types)
            ? null
            : TaxDisclosure::withheld(Permissions::BOOKS_VIEW_SENSITIVE, $reader);
    }

    public static function seesTheClosed(User $reader, int $entityId): bool
    {
        return self::may($reader, Permissions::BOOKS_VIEW_SENSITIVE, $entityId);
    }

    /** Whether somebody may read one record in full: it is theirs, it waits for them, or they read these books. */
    public static function mayReadRecord(User $reader, LegalAccountingImport $record): bool
    {
        $entityId = (int) $record->legal_entity_id;
        $holds = static fn (string ...$any): bool => array_filter($any, static fn (string $one): bool => self::may($reader, $one, $entityId)) !== [];

        if ($record->isPreparedBy($reader) && $holds(Permissions::BOOKS_PREPARE, Permissions::BOOKS_RECORD)) {
            return true;
        }

        $opens = match (true) {
            in_array($record->state, LegalAccountingImport::IN_HAND, true) => $holds(Permissions::BOOKS_RECORD),
            in_array($record->state, LegalAccountingImport::WAITING, true) => $holds(Permissions::BOOKS_RECORD, Permissions::BOOKS_REVIEW, Permissions::BOOKS_APPROVE),
            default => $holds(Permissions::BOOKS_VIEW_STATEMENTS),
        };

        return $opens && (self::seesTheClosed($reader, $entityId) || ! AccountsClosed::areIn($entityId, (int) $record->id));
    }

    /**
     * What this person may do with one record now. Asked again when they do it.
     *
     * @return array{change: bool, hand_in: bool, put_away: bool, review: bool, send_back: bool, approve: bool, reverse: bool, withdraw: bool}
     */
    public static function mayDoWith(User $actor, LegalAccountingImport $record): array
    {
        $entityId = (int) $record->legal_entity_id;
        $may = static fn (string $permission): bool => self::may($actor, $permission, $entityId);
        $own = $record->isPreparedBy($actor);
        $reads = self::mayReadRecord($actor, $record);
        $works = in_array($record->state, LegalAccountingImport::IN_HAND, true) && $reads
            && (($own && $may(Permissions::BOOKS_PREPARE)) || $may(Permissions::BOOKS_RECORD));
        $waits = in_array($record->state, LegalAccountingImport::WAITING, true) && $reads;
        $counts = $record->state === LegalAccountingImport::ACCEPTED;

        return [
            'change' => $works && $record->kind === LegalAccountingImport::TYPED && $record->reverses_id === null,
            'hand_in' => $works && ($record->kind !== LegalAccountingImport::FILE || ((int) $record->rows_refused === 0 && (int) $record->rows_new > 0)),
            'put_away' => $works,
            'review' => $record->state === LegalAccountingImport::HANDED_IN && $reads && ! $own && $may(Permissions::BOOKS_REVIEW),
            'send_back' => $waits && ($own || $may(Permissions::BOOKS_REVIEW) || $may(Permissions::BOOKS_APPROVE)),
            'approve' => $record->state === LegalAccountingImport::REVIEWED && $reads && ! $own && $may(Permissions::BOOKS_APPROVE)
                && ((int) $record->reviewed_by !== (int) $actor->id || BooksInTurn::oneMayDoBoth($entityId)),
            'reverse' => $counts && $record->kind === LegalAccountingImport::TYPED && $record->reverses_id === null && $record->reversalAsked === null
                && $reads && $may(Permissions::BOOKS_RECORD),
            'withdraw' => $counts && $record->kind !== LegalAccountingImport::TYPED && ! $own && $may(Permissions::BOOKS_APPROVE),
        ];
    }

    /**
     * A statement without the accounts that are closed to this reader, and without every total they are part of.
     *
     * Whoever reads a profit and loss as they read one of a company on Odoo is shown what came of the cost
     * of sales, and the accounts behind it with the permission for those.
     */
    public static function drawnFor(User $reader, LegalEntity $entity, Statement $statement): Statement
    {
        if ($statement->kind === FinancialStatements::PROFIT_AND_LOSS && ! self::may($reader, Permissions::BOOKS_VIEW_STATEMENTS, (int) $entity->id)
            && ! $reader->hasPermission(Permissions::FINANCE_VIEW_COST_OF_SALES)) {
            $statement = ProfitAndLoss::withoutCostOfSalesInDetail($statement, $reader);
        }

        $closed = self::seesTheClosed($reader, (int) $entity->id) ? [] : AccountsClosed::of((int) $entity->id);
        $isClosed = static fn (StatementLine $line): bool => $line->level === StatementLine::ACCOUNT
            && array_filter($closed, static fn (string $one): bool => str_starts_with($line->key, 'account:'.substr($one, 5).'|')) !== [];
        $open = array_values(array_filter($statement->lines, static fn (StatementLine $line): bool => ! $isClosed($line)));

        if (count($open) === count($statement->lines)) {
            return $statement;
        }

        // The two results on a balance sheet stand among its accounts and are sums of others.
        $isASum = static fn (StatementLine $line): bool => $line->level === StatementLine::TOTAL || in_array($line->key, ['result_before', 'result_of_period'], true);

        return new Statement(
            $statement->kind, $statement->companyId, $statement->company, $statement->currency, $statement->from, $statement->to, $statement->columns,
            [
                ...array_map(static fn (StatementLine $line): StatementLine => $isASum($line)
                    ? new StatementLine($line->key, $line->level, $line->label, $line->labelAr, note: $line->note, noteAr: $line->noteAr)
                    : $line, $open),
                new StatementLine(
                    'closed', StatementLine::MEMO, (string) __('legal_books.statements.closed', [], 'en'), (string) __('legal_books.statements.closed', [], 'ar'),
                    note: (string) __('legal_books.statements.closed_note', [], 'en'), noteAr: (string) __('legal_books.statements.closed_note', [], 'ar'),
                ),
            ],
            $statement->withheldBecause,
        );
    }
}
