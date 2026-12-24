<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Evidence;

/** Where a piece of evidence comes from, and what it has to name. */
final class EvidenceKind
{
    /** A figure of the company: `metric`, `figure` (as kept by `Metric`), `company_ids`, `engine`. */
    public const INTERNAL_FIGURE = 'internal_figure';

    /** Something read on a public page: `observation_id` of `research_observations`. */
    public const PUBLIC_OBSERVATION = 'public_observation';

    /** What a person of the company said: `text`, `by`. */
    public const STATEMENT = 'statement';

    /** A paper of the company: `attachment_id`, `page`. */
    public const DOCUMENT = 'document';

    /** Law as the compliance center holds it: `type`, `id`, `version`. */
    public const LEGAL_REFERENCE = 'legal_reference';

    /** Worked out: `method`, `inputs`. */
    public const ESTIMATE = 'estimate';

    /** What the source of each has to say, without which it is no evidence. */
    public const NAMES = [
        self::INTERNAL_FIGURE => ['metric', 'figure', 'company_ids', 'engine'],
        self::PUBLIC_OBSERVATION => ['observation_id'],
        self::STATEMENT => ['text', 'by'],
        self::DOCUMENT => ['attachment_id'],
        self::LEGAL_REFERENCE => ['type', 'id', 'version'],
        self::ESTIMATE => ['method', 'inputs'],
    ];

    public const ALL = [
        self::INTERNAL_FIGURE, self::PUBLIC_OBSERVATION, self::STATEMENT, self::DOCUMENT, self::LEGAL_REFERENCE, self::ESTIMATE,
    ];

    public const SUPPORTS = 'supports';

    public const CONTRADICTS = 'contradicts';

    public const CONTEXT = 'context';

    /** What a piece of evidence is to the record it is attached to. */
    public const ROLES = [self::SUPPORTS, self::CONTRADICTS, self::CONTEXT];
}
