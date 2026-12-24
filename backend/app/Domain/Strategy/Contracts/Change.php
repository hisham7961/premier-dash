<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Contracts;

/** Something changed that conclusions may rest on. */
final readonly class Change
{
    /** A new version of the profile was approved. */
    public const PROFILE = 'profile';

    /** The mirror of an Odoo account has read something new. */
    public const SYNC = 'sync';

    /** A public page says something else. */
    public const PUBLIC = 'public';

    /** Law, or what is on record about it. */
    public const LAW = 'law';

    /** A plan, or how far it has come. */
    public const PLAN = 'plan';

    public const BUDGET = 'budget';

    /** A piece of evidence was corrected or has aged. */
    public const EVIDENCE = 'evidence';

    /** Two parties of the book are one. `recordId` is the one that goes, and `about` names the one that stays as `party:<number>`. */
    public const PARTY = 'party';

    public const KINDS = [self::PROFILE, self::SYNC, self::PUBLIC, self::LAW, self::PLAN, self::BUDGET, self::EVIDENCE, self::PARTY];

    /**
     * @param  string|null  $recordType  the table of what changed, and `recordId` the row. A job may keep both
     * @param  list<string>  $about  what of it changed: sections of the profile, kinds of record, metrics
     */
    public function __construct(
        public string $kind,
        public \DateTimeImmutable $at,
        public ?string $recordType = null,
        public ?int $recordId = null,
        public array $about = [],
    ) {}
}
