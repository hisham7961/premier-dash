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

    protected function its(int $company, string $from, string $until): string
    {
        return "select f.id from legal_closing_periods f where (f.legal_entity_id = {$company} or f.company_id in (".self::books($company).")) and f.scope = 'month' and f.period_end >= {$from} - 1 and f.period_end < {$until} - 1";
    }

    protected function lines(int $company, string $from, string $until): string
    {
        $steps = self::values(['month_over' => [null, '(o.period_end + 1)'], 'begun' => ['o.opened_at'], 'in_review' => ['o.reviewer_assigned_at'], 'opened_again' => ['o.reopened_at']]);
        $its = "({$this->its($company, $from, $until)}) its join legal_closing_periods o on o.id = its.id";

        return "select o.id::text as c, step.*, null::text[] as traits from {$its} cross join lateral {$steps}
            union all select o.id::text, 'approved', v.approved_at, null::date, null::numeric, null::text, null::text[] from {$its} join legal_closing_versions v on v.closing_period_id = o.id and v.approved_at is not null";
    }
}
