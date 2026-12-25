<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Knowledge;

/**
 * Something to be kept for later in one office: what, about what, where it comes from and until when.
 *
 * Who says it, for which piece of work and on whose behalf is taken from `ActingFor` and is not said here. The version
 * of a source that is known here is looked up when it is kept.
 */
final readonly class ToKeep
{
    /**
     * @param  string  $kind  one of `WorkforceKnowledge::KINDS`; besides `preference`, which only its person can say, and `handover`, which is kept as an observation
     * @param  array{kind: string, id: int|string, title: string|null, version?: string|null, on?: string|null}|null  $source  null where a person says it themselves
     * @param  list<string>  $restsOn  permissions its reader has to hold. Those of the source and of the work are added
     * @param  string|null  $until  the last day it holds
     * @param  string|null  $layer  `company`, `work` (a department) or `employee`; null for the employee who says it, else for the company
     * @param  string|null  $visibility  `office`, `department` or `close`; null for what its layer usually has
     * @param  string|null  $language  of the text, `ar` or `en`; null to see it from the letters
     * @param  string|null  $confidence  `high`, `medium` or `low`; null where nobody said
     * @param  list<string>  $knownAs  other names of what it is about, in either language
     * @param  int|null  $replaces  what it corrects
     */
    public function __construct(
        public string $kind,
        public string $about,
        public string $text,
        public ?array $source = null,
        public array $restsOn = [],
        public ?string $until = null,
        public ?string $layer = null,
        public ?int $departmentId = null,
        public ?int $deploymentId = null,
        public ?string $visibility = null,
        public ?string $language = null,
        public ?string $confidence = null,
        public ?string $appliesTo = null,
        public array $knownAs = [],
        public ?string $observedOn = null,
        public ?string $from = null,
        public ?int $decisionId = null,
        public ?int $replaces = null,
    ) {}
}
