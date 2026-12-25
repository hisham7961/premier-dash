<?php

declare(strict_types=1);

namespace App\Domain\Workforce;

use App\Models\User;
use App\Models\WorkforceDeployment;

/** Who did something: a person, an employee in one office, or the platform by a schedule or a rule. */
final readonly class Actor
{
    public const PERSON = 'person';

    public const EMPLOYEE = 'employee';

    public const PLATFORM = 'platform';

    private function __construct(public string $kind, public ?int $id) {}

    public static function person(User $user): self
    {
        return new self(self::PERSON, (int) $user->id);
    }

    public static function employee(WorkforceDeployment $deployment): self
    {
        return new self(self::EMPLOYEE, (int) $deployment->id);
    }

    public static function platform(): self
    {
        return new self(self::PLATFORM, null);
    }

    public function isPerson(): bool
    {
        return $this->kind === self::PERSON;
    }
}
