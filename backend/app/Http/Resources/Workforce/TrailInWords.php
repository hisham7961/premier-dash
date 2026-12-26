<?php

declare(strict_types=1);

namespace App\Http\Resources\Workforce;

use App\Models\AuditLog;
use App\Models\StrategyBrand;

/**
 * What an entry of the trail of an office says beside its name, as far as there are words for it: which permissions and
 * acts, which rule, what was put to rest, and from what state to what. A key without words is left out, and not told raw.
 */
final class TrailInWords
{
    private const GROUPS = ['act' => 'acts', 'scope' => 'scopes', 'kind' => 'kinds'];

    /** The words the page has for a state, by the record it is the state of. Of any other record none is told. */
    private const STATES_OF = ['WorkforceOffice' => 'office', 'WorkforceDeployment' => 'deployment', 'WorkforceOrder' => 'order', 'WorkforceProject' => 'project'];

    /** @return list<array<string, mixed>> `{what, names}` or `{what, from, to}` */
    public static function of(AuditLog $one): array
    {
        $changes = (array) $one->changes;
        $said = [];

        if (is_array($changes['permissions'] ?? null) && array_is_list($changes['permissions']) && $changes['permissions'] !== []) {
            $said[] = ['what' => 'permissions', 'names' => GovAnswer::permissions(array_filter($changes['permissions'], is_string(...)))];
        }

        if (is_array($changes['acts'] ?? null) && array_is_list($changes['acts']) && $changes['acts'] !== []) {
            $said[] = ['what' => 'acts', 'names' => GovAnswer::each('acts', array_filter($changes['acts'], is_string(...)))];
        }

        if (is_array($changes['fields'] ?? null) && array_is_list($changes['fields']) && $changes['fields'] !== []) {
            $said[] = ['what' => 'fields', 'names' => GovAnswer::each('fields', array_filter($changes['fields'], is_string(...)))];
        }

        // Its reader may not open every brand: one that is not found is told without its name.
        if (is_int($changes['brand'] ?? null) && ($brand = StrategyBrand::query()->find($changes['brand'])) !== null) {
            $said[] = ['what' => 'brand', 'names' => [['id' => (int) $brand->id, 'name' => $brand->name, 'name_ar' => $brand->name_ar]]];
        }

        if (is_string($changes['activity'] ?? null)) {
            $said[] = ['what' => 'activity', 'names' => [GovAnswer::activity($changes['activity'])]];
        }

        foreach (self::GROUPS as $key => $group) {
            is_string($changes[$key] ?? null) && trans()->has('workforce_gov.'.$group.'.'.$changes[$key], 'en') && $said[] = ['what' => $key, 'names' => [GovAnswer::said($group, $changes[$key])]];
        }

        if (is_array($changes['rule'] ?? null)) {
            $rule = static fn (mixed $key): ?array => is_string($key) ? GovAnswer::said('rules', $key) : null;
            $said[] = ['what' => 'rule', 'from' => $rule($changes['rule']['from'] ?? null), 'to' => $rule($changes['rule']['to'] ?? null)];
        }

        [$of, $state] = [self::STATES_OF[$one->subject_type === null ? '' : class_basename($one->subject_type)] ?? null, $changes['stage'] ?? $changes['state'] ?? null];
        [$from, $to] = is_array($state) ? [$state['from'] ?? $state['before'] ?? null, $state['to'] ?? $state['after'] ?? null] : [null, null];

        if ($of !== null && is_string($to)) {
            // The words of a state are the page's own, by what it is the state of.
            $said[] = ['what' => 'state', 'of' => $of, 'from' => is_string($from) ? $from : null, 'to' => $to];
        }

        return $said;
    }
}
