<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Operations\Cases;

use App\Domain\Intelligence\Process\Template;
use App\Models\LegalEntity;
use Illuminate\Support\Facades\DB;

/**
 * A request that needs somebody else's word, from the asking to the answer. What was asked and by whom is not told here.
 */
final class Approval extends FromRecords
{
    public function key(): string
    {
        return 'approval';
    }

    public function template(): Template
    {
        return new Template($this->key(), ['asked', 'approved', 'refused', 'used', 'withdrawn'], ['asked'], [['approved'], ['refused']], ['withdrawn'], optional: ['approved', 'refused', 'used']);
    }

    public function needs(): array
    {
        return [];
    }

    public function datasets(): array
    {
        return [];
    }

    public function mark(LegalEntity $company): string
    {
        $id = (int) $company->id;

        return (string) DB::scalar("select concat(count(*), ':', extract(epoch from max(t.updated_at))) from approvals t where (t.legal_entity_id = {$id} or t.company_id in (".self::books($id).'))');
    }

    protected function began(): string
    {
        return 'f.requested_at';
    }

    protected function olderOnes(int $company, string $from): array
    {
        return ['moved' => "f.decided_at >= {$from} or f.consumed_at >= {$from}", 'open' => "f.status = 'pending'"];
    }

    protected function tells(int $company): array
    {
        return ['asked' => true, 'approved' => true, 'refused' => true, 'used' => true];
    }

    protected function its(int $company): string
    {
        return "select f.id from approvals f where (f.legal_entity_id = {$company} or f.company_id in (".self::books($company).'))';
    }

    protected function lines(int $company, string $its): string
    {
        $steps = self::values([
            'asked' => ['o.requested_at'], 'approved' => ["case when o.status = 'approved' then o.decided_at end"], 'refused' => ["case when o.status = 'rejected' then o.decided_at end"],
            'withdrawn' => ["case when o.status in ('withdrawn', 'superseded') then o.decided_at end"], 'used' => ['o.consumed_at'],
        ]);

        return "select o.id::text as c, step.*, null::text[] as traits from ({$its}) its join approvals o on o.id = its.id cross join lateral {$steps}";
    }
}
