<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Office;

/** Somebody who belongs to an office and needs a desk in it: an employee at work or paused, or a colleague. */
final readonly class Occupant
{
    /** Leads a department, or answers for it. */
    public const LEADS = 'leads';

    /** An executive of the direction. */
    public const DIRECTION = 'direction';

    /** An executive or officer of another department. */
    public const OFFICER = 'officer';

    public const AUDITOR = 'auditor';

    /** Of several offices, or of no department here. */
    public const SHARED = 'shared';

    public const MEMBER = 'member';

    /** @var list<string> */
    public const AS = [self::MEMBER, self::LEADS, self::DIRECTION, self::OFFICER, self::AUDITOR, self::SHARED];

    /**
     * @param  string  $key  `d12` for a deployment, `u7` for a colleague: as they are named in the picture
     * @param  string|null  $before  the desk they had when they were last here
     */
    public function __construct(public string $key, public ?int $department, public string $as = self::MEMBER, public ?string $before = null) {}

    /** Where they sit: the shared room, or that of their department. */
    public function home(): string
    {
        return $this->as === self::SHARED || $this->department === null ? 'shared' : 'department:'.$this->department;
    }
}
