<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Operations\Cases;

use App\Domain\Access\Permissions as P;
use App\Domain\Intelligence\Process\Template;

/**
 * A change or an issue from its opening to its end, by what a repository says of it. No code is read, and who did it is not
 * asked.
 */
final class SoftwareDelivery extends FromRecords
{
    public function key(): string
    {
        return 'software_delivery';
    }

    public function template(): Template
    {
        return new Template($this->key(), ['opened', 'merged', 'closed', 'dropped'], ['opened'], [['merged'], ['closed']], ['dropped'], optional: ['merged', 'closed']);
    }

    public function needs(): array
    {
        return [P::ENTERPRISE_VIEW_TECHNOLOGY];
    }

    public function datasets(): array
    {
        return ['work_items'];
    }

    protected function began(): string
    {
        return 'f.on_day';
    }

    protected function olderOnes(int $company, string $from): array
    {
        return ['moved' => "f.closed_at >= {$from} or f.merged_at >= {$from}", 'open' => "f.closed_at is null and f.merged_at is null and f.state not in ('merged', 'closed', 'cancelled')"];
    }

    protected function tells(int $company): array
    {
        return ['opened' => true, 'merged' => true, 'closed' => true];
    }

    protected function its(int $company): string
    {
        return "select f.id from fabric_work_items f where f.legal_entity_id = {$company} and f.gone_at is null and f.kind in ('change', 'issue')";
    }

    protected function lines(int $company, string $its): string
    {
        // A change that was closed and not merged came to nothing; an issue that was closed is done.
        $steps = self::values([
            'opened' => ['o.made_at'], 'merged' => ['o.merged_at'], 'closed' => ["case when o.kind = 'issue' then o.closed_at end"],
            'dropped' => ["case when o.kind = 'change' and o.merged_at is null then o.closed_at end"],
        ]);

        return "select o.connect_source_id || ':' || o.key as c, step.*, ".self::traits(['kind' => 'o.kind', 'project' => 'o.project_key'])." as traits from ({$its}) its join fabric_work_items o on o.id = its.id cross join lateral {$steps}";
    }
}
