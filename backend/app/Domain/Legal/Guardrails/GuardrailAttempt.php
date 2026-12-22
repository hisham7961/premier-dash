<?php

declare(strict_types=1);

namespace App\Domain\Legal\Guardrails;

use App\Domain\Approvals\ApprovalDigest;
use App\Models\User;

/**
 * Somebody trying to do one of the things a guardrail may cover.
 *
 * `request` is everything that makes this request this one and not another. Only its digest is ever
 * kept: a release has to be given for exactly what was asked, and a filter or a note is nobody
 * else's to read. `summary` is the part a person deciding may see, cut to the operation's own list.
 */
final readonly class GuardrailAttempt
{
    public const PERSON = 'person';

    public const SCHEDULE = 'schedule';

    public const ASSISTANT = 'assistant';

    /** @var list<string> */
    public const MADE_BY = [self::PERSON, self::SCHEDULE, self::ASSISTANT];

    /** @var array<string, string|int|bool|null> */
    public array $summary;

    /**
     * @param  list<int>  $companyIds
     * @param  list<int>  $legalEntityIds
     * @param  array<array-key, mixed>  $request
     * @param  array<string, mixed>  $summary
     */
    public function __construct(
        public string $operation,
        public ?User $actor,
        public array $companyIds,
        public array $legalEntityIds,
        public string $subjectKey,
        public array $request = [],
        array $summary = [],
        public string $madeBy = self::PERSON,
    ) {
        $this->summary = GuardedOperation::summarise($operation, $summary);
    }

    public function digest(): string
    {
        $companies = $this->companyIds;
        $entities = $this->legalEntityIds;
        sort($companies);
        sort($entities);

        return ApprovalDigest::of([
            'operation' => $this->operation,
            'actor' => $this->actor === null ? null : (int) $this->actor->id,
            'companies' => $companies,
            'legal_entities' => $entities,
            'subject' => $this->subjectKey,
            'request' => self::plain($this->request),
        ]);
    }

    /**
     * The same values with nothing a digest cannot hold: a number with a fraction becomes its text,
     * and anything that is not data becomes its kind.
     *
     * @param  array<array-key, mixed>  $value
     * @return array<array-key, mixed>
     */
    private static function plain(array $value): array
    {
        return array_map(static fn (mixed $item): mixed => match (true) {
            is_array($item) => self::plain($item),
            is_float($item) => rtrim(rtrim(sprintf('%.10F', $item), '0'), '.'),
            is_object($item), is_resource($item) => get_debug_type($item),
            default => $item,
        }, $value);
    }
}
