<?php

declare(strict_types=1);

namespace App\Domain\Notifications;

/** Every center that can be turned off, asked as one. A center joins by tagging its own answer. */
final readonly class AnyOfTheCenters implements CentersThatAreOff
{
    public const TAG = 'centers.that_are_off';

    /** @param  iterable<CentersThatAreOff>  $centers */
    public function __construct(private iterable $centers) {}

    public function isOff(string $permission): bool
    {
        foreach ($this->centers as $center) {
            if ($center->isOff($permission)) {
                return true;
            }
        }

        return false;
    }
}
