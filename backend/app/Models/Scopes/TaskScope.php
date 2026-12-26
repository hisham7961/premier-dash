<?php

declare(strict_types=1);

namespace App\Models\Scopes;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Enterprise\Center\OpenCompanies;
use App\Domain\Legal\Work\TaskSubjects;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Models\LegalCorrespondence;
use App\Models\Task;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * A task is visible to a reader who holds what it is about.
 *
 * The same three branches as {@see ApprovalScope}, for the same reasons, and that is deliberate: the
 * two halves of §7's workflow primitive answer the same question about who may see a row, so they
 * answer it the same way rather than each inventing a rule.
 *
 * - `global` — work on public legal knowledge: researching a decree, reviewing a rule. §29 permits
 *   sharing public legal knowledge "without company facts", and the routes that reach these are
 *   gated by the Country Builder's own permissions.
 * - `company` — bound to one `companies` row, visible to a reader who may open that company.
 * - `legal_entity` — bound to one `legal_entities` row, visible to a reader whose legal entity scope
 *   holds it. Every task M3b creates is one of these, because an obligation is. Some of it names one of
 *   the entity's companies besides, such as a turn of work set for that company: that is visible only to
 *   a reader who may open the company too, because an entity is reached by holding any of its companies.
 *   And what there is to do about a letter says what the letter says, so it is for whoever still reaches
 *   the letter ({@see LegalCorrespondence::stillReachedBy()}). That is asked of the letter each time: its
 *   company is corrected after work on it was opened, and its paper may have come under several.
 *
 * ## Why the nullable scope columns are safe here
 *
 * `scope_kind` and the CHECK constraints behind it. The kind says which column carries the scope, the
 * database guarantees that column is present whenever the kind names it, and this branches on the
 * kind rather than coalescing a null — so a row cannot be company-scoped and belong to no company.
 * `LegalSchemaScopeTest` forbids a nullable column as a *sole* predicate, which this is not.
 *
 * ## A pass that runs as nobody
 *
 * Inside `CompanyContext::runOver()` nobody is signed in, so nobody was granted a company, and the
 * companies are the ones the pass was given. Without that the reminders of a day read no work of a
 * company at all, and whoever holds it was never reminded of its day. It reads the letters of the entity
 * whatever they came under, and so the work on them. Whoever it then tells is asked whether they reach it.
 *
 * ## It fails closed per branch
 *
 * An empty company set adds no company branch, so no company-scoped task matches. A reader with
 * neither set sees only the global rows.
 *
 * `ApprovalScope`'s docblock says of the same shape that an unconditional `whereIn('company_id', [])`
 * would instead match everything. That is not what this query builder does — it renders an empty
 * `whereIn` as `0 = 1`, so the branch would match nothing either way, and a negative check that
 * removed the condition from this file left all of `TaskBoardTest` passing. The condition earns its
 * place for two smaller reasons rather than that one: it keeps a dead `or (... and 0 = 1)` out of
 * every query against this table, and it states the intent in code instead of resting on how one
 * builder chooses to compile an empty set. What actually holds the closed default is `scope_kind`
 * and the CHECK behind it: a row cannot be company-scoped and name no company, so there is no row
 * a null could let through.
 */
final class TaskScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $companies = app(CompanyContext::class);

        if ($companies->isUnscoped()) {
            return;
        }

        $table = $model->getTable();
        // Every company the reader may open, and not the one they are looking at: work somebody has
        // to do does not go away when they turn to another company, and the board is one board.
        $companyIds = $companies->answersOnNobodysBehalf() ? $companies->ids() : $companies->grantedIds();
        $entityIds = app(LegalEntityContext::class)->ids();
        $asksOfLetters = ! $companies->answersOnNobodysBehalf();
        // Work of a group is of its office, and is there for whoever the office is open to.
        $theirs = OfficesInReach::whereWorkIsRead($companies->user());
        $offices = $asksOfLetters && $theirs !== null ? $theirs : app(OfficeContext::class)->ids();

        // Work of the strategy center is about a company as one, and is there for whoever its pages are open to. The same
        // of what the connectivity center asks for, and nobody has it while that is off.
        foreach (['strategy' => CompanyAuthority::whereStrategyIsRead(...), 'enterprise' => OpenCompanies::whereItIsRead(...)] as $center => $whereItIsRead) {
            $itsKinds = app(TaskSubjects::class)->aboutTheWhole($center);

            if ($itsKinds !== [] && ($open = $whereItIsRead($companies->user())) !== null) {
                $builder->where(static fn (Builder $either): Builder => $either
                    ->whereNotIn($table.'.kind', $itsKinds)
                    ->orWhereIn($table.'.legal_entity_id', $open));
            }
        }

        // Work of an office is there for whoever that office is open to, whichever company it is filed under.
        if ($theirs !== null && ($ofAnOffice = app(TaskSubjects::class)->ofAnOffice()) !== []) {
            $builder->where(static fn (Builder $either): Builder => $either
                ->whereNotIn($table.'.kind', $ofAnOffice)
                ->orWhereIn($table.'.workforce_office_id', $theirs));
        }

        $builder->where(function (Builder $outer) use ($table, $companyIds, $entityIds, $asksOfLetters, $offices): void {
            $outer->where($table.'.scope_kind', '=', Task::SCOPE_GLOBAL);

            if ($offices !== []) {
                $outer->orWhere(static fn (Builder $inner): Builder => $inner->where($table.'.scope_kind', '=', Task::SCOPE_OFFICE)
                    ->whereIn($table.'.workforce_office_id', $offices));
            }

            if ($companyIds !== []) {
                $outer->orWhere(function (Builder $inner) use ($table, $companyIds): void {
                    $inner->where($table.'.scope_kind', '=', Task::SCOPE_COMPANY)
                        ->whereIn($table.'.company_id', $companyIds);
                });
            }

            if ($entityIds !== []) {
                $outer->orWhere(function (Builder $inner) use ($table, $companyIds, $entityIds, $asksOfLetters): void {
                    $inner->where($table.'.scope_kind', '=', Task::SCOPE_LEGAL_ENTITY)
                        ->whereIn($table.'.legal_entity_id', $entityIds)
                        ->where(static fn (Builder $either): Builder => $either
                            ->whereNull($table.'.company_id')->orWhereIn($table.'.company_id', $companyIds))
                        ->when($asksOfLetters, static fn (Builder $theirs): Builder => $theirs->where(static fn (Builder $either): Builder => $either
                            ->whereNull($table.'.subject_type')
                            ->orWhere($table.'.subject_type', '!=', (new LegalCorrespondence)->getMorphClass())
                            ->orWhereIn($table.'.subject_id', LegalCorrespondence::query()->stillReachedWith($companyIds)->select('legal_correspondence.id'))));
                });
            }
        });
    }
}
