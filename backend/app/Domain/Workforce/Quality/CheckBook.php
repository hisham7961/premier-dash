<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Quality;

use App\Models\WorkforceCheck;
use App\Models\WorkforceDeliverable;
use App\Models\WorkforceOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** The only writer of checks. Each going through a gate is one group, whole or not at all. */
final class CheckBook
{
    /** @param  list<array{0: string, 1: Severity, 2: Found}>  $found */
    public function keep(string $moment, WorkforceOrder $order, ?WorkforceDeliverable $made, array $found, int $rule): string
    {
        $gate = (string) Str::uuid7();

        DB::transaction(static function () use ($gate, $moment, $order, $made, $found, $rule): void {
            foreach ($found as [$key, $severity, $one]) {
                WorkforceCheck::query()->create([
                    'office_id' => $order->office_id, 'order_id' => $order->id, 'deliverable_id' => $made?->id, 'gate' => $gate, 'moment' => $moment, 'key' => $key, 'state' => $one->state, 'severity' => $severity->value,
                    'why' => $one->why, 'saw' => $one->saw, 'plan_version' => $made->plan_version ?? $order->plan_version, 'deployment_id' => $made === null ? $order->deployment_id : $made->deployment_id,
                    'version_id' => $made === null ? $order->version_id : $made->version_id, 'digest' => $made?->digest, 'list_version' => CheckList::VERSION, 'rule_number' => $rule,
                ]);
            }
        });

        return $gate;
    }
}
