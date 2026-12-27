<?php

declare(strict_types=1);

namespace App\Http\Support\Requests;

use App\Models\Approval;

/** What a label or a service stands for, or by what shared costs are divided, and from which day on. */
final class AboutWhoseACostIs implements SaysWhatIsAsked
{
    public function say(Approval $request, array $asked, Said $said): void
    {
        $said->from('about', 'enterprise_tech.rules.kinds', $asked['kind'] ?? null)->typed('label', isset($asked['tag']) ? $asked['tag'].' = '.($asked['value'] ?? '') : null)->typed('service', $asked['service'] ?? null)
            ->from('category', 'enterprise_tech.categories', $asked['category'] ?? null)->typed('project', $asked['project_name'] ?? null)->from('grows', 'enterprise_tech.rules.grows', $asked['grows'] ?? null)
            ->from('divided_by', 'enterprise_tech.rules.divided_by', $asked['divided_by'] ?? null)->typed('measured_by', $asked['measure'] ?? null)
            ->items('shares', array_map(static fn (string $one): array => ['en' => $one, 'ar' => $one], array_values((array) ($asked['shares_named'] ?? []))))
            ->day('from_day', $asked['from_day'] ?? null)->typed('why', $asked['why'] ?? null)->typed('version', $asked['version'] ?? null);
    }
}
