<?php

declare(strict_types=1);

namespace App\Http\Support\Requests;

use App\Models\Approval;

/** Which project, and every item with the step at which it counts as done: whoever approves it reads what progress will mean. */
final class AboutAPlanOfAProject implements SaysWhatIsAsked
{
    public function say(Approval $request, array $asked, Said $said): void
    {
        $steps = static fn (string $locale): array => (array) __('enterprise_tech.steps', locale: $locale);
        $items = array_map(static fn (array $one): array => array_combine(['en', 'ar'], array_map(static fn (string $locale): string => $one['code'].' '.$one['title'].' ('.($steps($locale)[$one['needs']] ?? $one['needs']).', '.$one['weight'].')', ['en', 'ar'])), array_values(array_filter((array) ($asked['items'] ?? []), is_array(...))));
        $said->typed('project', $asked['project_name'] ?? null)->typed('name', $asked['name'] ?? null)->typed('version', $asked['version'] ?? null)->items('plan_items', $items)->typed('why', $asked['why'] ?? null);
    }
}
