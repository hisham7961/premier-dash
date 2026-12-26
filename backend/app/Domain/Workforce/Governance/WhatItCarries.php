<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Governance;

use App\Domain\Ai\Privacy\Classification;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Domain\Workforce\Orders\OrderGraph;
use App\Models\WorkforceKnowledgeRead;
use App\Models\WorkforceOrder;
use App\Models\WorkforceSkillUse;
use Illuminate\Support\Facades\DB;

/**
 * The class of what an employee has in its hands when it writes, tells, hands on or keeps something: the highest of
 * what was read for its work, for the whole it is a part of and for what it waited for. Nobody says it of themselves,
 * it is seen from what was read. Null where nothing shows it, and a rule about a class then holds as well.
 */
final readonly class WhatItCarries
{
    /** Acts that take something to somebody else. An act that reads says by its skill what it reads. */
    public const ACTS = ['notify', 'send_message', 'open_meeting', 'open_task', 'hand_over', 'ask_colleague', 'ask_approval'];

    public function __construct(private SkillCatalogue $skills) {}

    public function of(ActingFor $acting): ?string
    {
        $order = $acting->isAnEmployee() ? $acting->order : null;

        if ($order === null) {
            return null;
        }

        $pieces = self::around($order);
        $read = WorkforceSkillUse::query()->withoutGlobalScopes()->where('office_id', $acting->office->id)->whereIn('order_id', $pieces)->distinct()->pluck('skill_key')->all();
        $classes = array_map(fn (string $key): ?string => $this->skills->get($key)?->definition()->data, $read);

        if ($read === [] || in_array(null, $classes, true)) {
            return null;
        }

        // The words of the work are the office's own. What it remembers, and what only some may read, may name customers and suppliers.
        $isMore = WorkforceOrder::query()->withoutGlobalScopes()->whereIn('id', $pieces)->whereJsonLength('needs', '>', 0)->exists()
            || WorkforceKnowledgeRead::query()->withoutGlobalScopes()->where('office_id', $acting->office->id)->whereIn('order_id', $pieces)->where('told', '>', 0)->exists();

        return Classification::highest([Classification::INTERNAL, ...$classes, ...($isMore ? [Classification::CONFIDENTIAL] : [])]);
    }

    /** @return list<int> the work, what it is a part of, and whatever any of them waited for */
    private static function around(WorkforceOrder $order): array
    {
        $from = array_map(static fn (WorkforceOrder $one): int => (int) $one->id, [$order, ...OrderGraph::above($order)]);

        return array_map(static fn (object $one): int => (int) $one->id, DB::select('
            with recursive around(id) as (
                select id from workforce_orders where id = any(?::bigint[]) and office_id = ?
                union
                select step.next from around join (
                    select order_id as id, needs_order_id as next, office_id from workforce_order_needs
                    union all
                    select parent_id, id, office_id from workforce_orders where parent_id is not null
                ) step on step.id = around.id and step.office_id = ?
            ) select id from around', ['{'.implode(',', $from).'}', $order->office_id, $order->office_id]));
    }
}
