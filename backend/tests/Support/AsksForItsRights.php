<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\User;

/** Somebody who remembers which of their rights were looked at. */
final class AsksForItsRights extends User
{
    /** @var array<string, true> those they hold */
    public array $asked = [];

    protected $table = 'users';

    public function hasPermission(string $key): bool
    {
        $holds = parent::hasPermission($key);
        $holds && $this->asked[$key] = true;

        return $holds;
    }

    public function getForeignKey(): string
    {
        return 'user_id';
    }

    public function getMorphClass(): string
    {
        return (new User)->getMorphClass();
    }
}
