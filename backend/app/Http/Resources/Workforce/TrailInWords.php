<?php

declare(strict_types=1);

namespace App\Http\Resources\Workforce;

use App\Models\AuditLog;
use App\Models\WorkforceOffice;

/**
 * What an entry of the trail of an office says beside its name, as far as there are words for it: which permissions and
 * acts, which rule, what was put to rest, and from what state to what. A key without words is left out, and not told raw.
 */
final class TrailInWords
{
    private const GROUPS = ['act' => 'acts', 'scope' => 'scopes', 'kind' => 'kinds'];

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

        foreach (self::GROUPS as $key => $group) {
            is_string($changes[$key] ?? null) && trans()->has('workforce_gov.'.$group.'.'.$changes[$key], 'en') && $said[] = ['what' => $key, 'names' => [GovAnswer::said($group, $changes[$key])]];
        }

        if (is_array($changes['rule'] ?? null)) {
            $rule = static fn (mixed $key): ?array => is_string($key) ? GovAnswer::said('rules', $key) : null;
            $said[] = ['what' => 'rule', 'from' => $rule($changes['rule']['from'] ?? null), 'to' => $rule($changes['rule']['to'] ?? null)];
        }

        if (is_array($changes['state'] ?? null) && is_string($changes['state']['to'] ?? null)) {
            // The words of a state are the page's own, by what it is the state of.
            $said[] = ['what' => 'state', 'of' => $one->subject_type === (new WorkforceOffice)->getMorphClass() ? 'office' : 'deployment', 'from' => $changes['state']['from'] ?? null, 'to' => $changes['state']['to']];
        }

        return $said;
    }
}
