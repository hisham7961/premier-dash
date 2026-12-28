<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Operations\Cases;

use App\Domain\Access\Permissions as P;
use App\Domain\Intelligence\Process\Template;
use App\Models\LegalEntity;
use Illuminate\Support\Facades\DB;

/**
 * The books of a month from its last day to their approval, as the workspace of closings kept it. A month that was opened
 * again was not right the first time.
 */
final class CloseOfMonth extends FromRecords
{
    public function key(): string
    {
        return 'close_of_month';
    }

    public function template(): Template
    {
        return new Template($this->key(), ['month_over', 'begun', 'in_review', 'approved', 'opened_again'], ['month_over'], [['approved']], optional: ['begun', 'in_review'], fails: ['opened_again']);
    }

    public function needs(): array
    {
        return [P::LEGAL_VIEW];
    }

    public function datasets(): array
    {
        return [];
    }

    public function mark(LegalEntity $company): string
    {
        $id = (int) $company->id;

        return (string) DB::scalar("select concat(count(*), ':', extract(epoch from max(t.updated_at))) from legal_closing_periods t where (t.legal_entity_id = {$id} or t.company_id in (".self::books($id).'))');
    }

    protected function showsAgain(): bool
    {
        return true;
    }

    protected function began(): string
    {
        return '(f.period_end + 1)';
    }

    protected function olderOnes(int $company, string $from): array
    {
        return ['moved' => "f.reopened_at >= {$from} or exists (select 1 from legal_closing_versions v where v.closing_period_id = f.id and v.approved_at >= {$from})", 'open' => "f.status <> 'approved'"];
    }

    protected function tells(int $company): array
    {
        return ['month_over' => true, 'begun' => true, 'in_review' => true, 'approved' => true];
    }

    protected function its(int $company): string
    {
        return "select f.id from legal_closing_periods f where (f.legal_entity_id = {$company} or f.company_id in (".self::books($company).")) and f.scope = 'month'";
    }

    protected function lines(int $company, string $its): string
    {
        $steps = self::values(['month_over' => [null, '(o.period_end + 1)'], 'begun' => ['o.opened_at'], 'in_review' => ['o.reviewer_assigned_at'], 'opened_again' => ['o.reopened_at']]);
        $its = "({$its}) its join legal_closing_periods o on o.id = its.id";

        return "select o.id::text as c, step.*, null::text[] as traits from {$its} cross join lateral {$steps} where step.a <> 'opened_again' or step.at is not null
            union all select o.id::text, 'approved', v.approved_at, null::date, null::numeric, null::text, null::text[] from {$its} join legal_closing_versions v on v.closing_period_id = o.id and v.approved_at is not null";
    }
}
