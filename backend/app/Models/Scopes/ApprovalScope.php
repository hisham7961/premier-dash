<?php

declare(strict_types=1);

namespace App\Models\Scopes;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Approvals\OnItsOwnPage;
use App\Domain\Support\ReadOnce;
use App\Domain\Workforce\Offices\WorkforceSwitch;
use App\Models\Approval;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\DB;

/**
 * An approval is visible to a reader who holds what it is about.
 *
 * Five branches, because an approval has five kinds of subject and they are not interchangeable:
 *
 * - `global` — public legal knowledge. A country pack, an accepted source version, a published
 *   rule. §29 permits sharing these "without company facts", and the route that lists them is
 *   gated by `legal.approve_rules`, so the permission is the control and the scope adds nothing.
 * - `company` — bound to one `companies` row, and visible to a reader who holds that company.
 * - `legal_entity` — bound to one `legal_entities` row, and visible to a reader whose legal
 *   entity scope holds it.
 * - `office` — bound to the office a group of companies has in the workforce center, and visible to
 *   whoever may enter that office.
 * - `consolidation` — bound to one group of companies, and visible to a reader who holds every
 *   company in it and may see it consolidated. The companies of a group are kept in several Odoo
 *   accounts, which no selection reaches over, so this one asks what the reader was given.
 *
 * ## Why this is not the nullable-column trap
 *
 * `company_id` and `legal_entity_id` are both nullable here, which is exactly what
 * `LegalSchemaScopeTest` exists to forbid as a *sole* predicate: a null scope column is a row that
 * belongs to nobody and is therefore shown to everybody. The difference is `scope_kind` and the
 * CHECK constraints behind it. The kind says which column carries the scope, the database
 * guarantees that column is present whenever the kind names it, and this scope branches on the
 * kind rather than coalescing a null. A row cannot be company-scoped and have no company.
 *
 * ## It fails closed per branch
 *
 * An empty company set adds no company branch at all, so no company-scoped approval matches —
 * rather than matching all of them, which is what `whereIn('company_id', [])` would do if the
 * branch were built unconditionally. The same for legal entities. A reader with neither sees only
 * the global rows, and those are what their permission already allows.
 *
 * ## Selected, not granted
 *
 * The company branch uses `CompanyContext::ids()` — the reader's *selection* — and not
 * `grantedIds()`, which is everything they could reach. That is the same choice
 * {@see CompanyScope} makes, and it has to be: an approvals list that ignored the company selector
 * would answer a question nobody asked, and §3's "cancel or segregate stale requests after scope
 * switches" only means something if the scope switch changes the answer. A reader who wants every
 * company's pending approvals asks for `?companies=all`, which is what that parameter is for.
 *
 * ## What no list shows
 *
 * A request that belongs to a page of its own is left out first, for a reader without a scope as well:
 * {@see OnItsOwnPage}. It is global by its kind, and would otherwise be everybody's.
 */
final class ApprovalScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $companies = app(CompanyContext::class);
        $table = $model->getTable();
        $elsewhere = app(OnItsOwnPage::class)->hidden();

        if ($elsewhere !== []) {
            $builder->whereNotIn($table.'.operation', $elsewhere);
        }

        if ($companies->isUnscoped()) {
            return;
        }

        // What the strategy center asks is about a company as one, and is there for whoever its pages are open to.
        if (($open = CompanyAuthority::whereStrategyIsRead($reader = $companies->user())) !== null) {
            $builder->where(static fn (Builder $either): Builder => $either
                ->whereNotIn($table.'.operation', ApprovalOperation::OF_STRATEGY)
                ->orWhereIn($table.'.legal_entity_id', $open));
        }

        // The same of what an office of the workforce asks for. One of a group is held to its office below. Where the center
        // is off nobody decides on any of it, it waits as its tasks do, and no list asks who might have.
        $isOff = $reader !== null && ! app(WorkforceSwitch::class)->isOn();

        if (($open = $isOff ? [] : CompanyAuthority::whereTheWorkforceIsRead($reader)) !== null) {
            $builder->where(static fn (Builder $either): Builder => $either
                ->whereNotIn($table.'.operation', ApprovalOperation::OF_THE_WORKFORCE)
                ->when(! $isOff, static fn (Builder $of): Builder => $of->orWhereNotNull($table.'.workforce_office_id'))
                ->orWhereIn($table.'.legal_entity_id', $open));
        }

        $companyIds = $companies->ids();
        $entityIds = app(LegalEntityContext::class)->ids();

        $held = $companies->user()?->hasPermission(Permissions::FINANCE_VIEW_CONSOLIDATION) === true ? $companies->heldIds() : [];

        $offices = $reader === null || $isOff ? [] : self::officesOf($reader);

        $builder->where(function (Builder $outer) use ($table, $companyIds, $entityIds, $held, $offices): void {
            $outer->where($table.'.scope_kind', '=', Approval::SCOPE_GLOBAL);

            if ($companyIds !== []) {
                $outer->orWhere(function (Builder $inner) use ($table, $companyIds): void {
                    $inner->where($table.'.scope_kind', '=', Approval::SCOPE_COMPANY)
                        ->whereIn($table.'.company_id', $companyIds);
                });
            }

            if ($entityIds !== []) {
                $outer->orWhere(function (Builder $inner) use ($table, $entityIds): void {
                    $inner->where($table.'.scope_kind', '=', Approval::SCOPE_LEGAL_ENTITY)
                        ->whereIn($table.'.legal_entity_id', $entityIds);
                });
            }

            if ($offices !== []) {
                $outer->orWhere(static fn (Builder $inner): Builder => $inner->where($table.'.scope_kind', '=', Approval::SCOPE_OFFICE)->whereIn($table.'.workforce_office_id', $offices));
            }

            if ($held !== []) {
                $outer->orWhere(function (Builder $inner) use ($table, $held): void {
                    $inner->where($table.'.scope_kind', '=', Approval::SCOPE_CONSOLIDATION)
                        ->whereIn($table.'.consolidation_group_id', ConsolidationScope::whole('consolidation_group_companies', 'consolidation_group_id', $held));
                });
            }
        });
    }

    /** @return list<int> the offices of groups this person may enter, asked once for a page */
    private static function officesOf(User $reader): array
    {
        return ReadOnce::of('offices of groups open to '.$reader->id, static fn (): array => $reader->hasPermission(Permissions::WORKFORCE_VIEW_GROUP)
            ? DB::table('workforce_offices')->where('kind', 'group')->orderBy('id')->pluck('id')->map(intval(...))
                ->filter(static fn (int $office): bool => CompanyAuthority::holdsForAnOffice($reader, Permissions::WORKFORCE_VIEW, $office))->values()->all()
            : []);
    }
}
