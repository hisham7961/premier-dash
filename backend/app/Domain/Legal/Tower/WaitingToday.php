<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tower;

use App\Domain\Legal\Work\Inbox;

/**
 * What waits for this reader today, read from their own inbox: what is past its day or falls due
 * within the week, and how many decisions only they can give.
 */
final readonly class WaitingToday
{
    /** The rest is in the inbox, which the list ends with. */
    public const LISTED = 6;

    public function __construct(private Inbox $inbox) {}

    /** @return array{items: list<array<string, mixed>>, counts: array<string, int>, waiting: int, link: string} */
    public function of(TowerScope $scope): array
    {
        if ($scope->reader === null) {
            return ['items' => [], 'counts' => [], 'waiting' => 0, 'link' => '/legal/inbox'];
        }

        $read = $this->inbox->of($scope->reader, ['jurisdiction' => $scope->placeId]);
        // What has no day of its own waits too, where somebody is held up by it.
        $soon = array_values(array_filter($read['items'], static fn (array $item): bool => in_array($item['due']['code'], [Inbox::OVERDUE, Inbox::THIS_WEEK], true)
            || ($item['due']['code'] === Inbox::NO_DATE && $item['kind']['code'] !== Inbox::TASK)));

        return [
            'items' => array_slice($soon, 0, self::LISTED),
            'counts' => $read['counts'],
            'waiting' => count($soon),
            'link' => '/legal/inbox',
        ];
    }
}
