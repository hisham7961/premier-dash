<?php

declare(strict_types=1);

namespace App\Domain\Connect\Adapters\Shapes;

use App\Domain\Connect\Contracts\ShapesARow;

/**
 * GitHub calls every pull request an issue too, and says in three places what became of one. To which repository a thing
 * belongs is told only by the addresses in it.
 */
final class GitHub implements ShapesARow
{
    public function shape(string $dataset, array $told): array
    {
        $isChange = is_array($told['pull_request'] ?? null);
        $told['@kind'] = $isChange ? 'change' : 'issue';
        $told['@state'] = match (true) {
            $isChange && ($told['pull_request']['merged_at'] ?? null) !== null => 'merged',
            ($told['state'] ?? null) === 'closed' && in_array($told['state_reason'] ?? null, ['not_planned', 'duplicate'], true) => $told['state_reason'],
            default => $told['state'] ?? null,
        };

        if (is_string($told['url'] ?? null) && preg_match('~/repos/[^/]+/([^/?]+)(?:/|$)~D', $told['url'], $name) === 1) {
            $told['@project'] = rawurldecode($name[1]);
        }

        return [$told];
    }
}
