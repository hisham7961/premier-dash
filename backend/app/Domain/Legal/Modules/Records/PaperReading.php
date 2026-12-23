<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Records;

use App\Domain\Legal\Documents\Reading\Clause;
use App\Domain\Legal\Documents\Reading\Passage;
use App\Domain\Legal\Modules\WrittenAmount;
use App\Models\ComplianceRecordReading;

/**
 * One thing read in the paper of an entry, put beside what the entry says about it.
 */
final readonly class PaperReading
{
    /** The entry does not say this, and nobody has said what they make of it. */
    public const WAITS = 'waits';

    /** The entry says the same. */
    public const SAME = 'same';

    /** Somebody read it and left the entry as it is. */
    public const LEFT = 'left';

    /** It was taken over, and somebody has changed the entry since. */
    public const CHANGED = 'changed';

    /** A clause that has an entry of its own under this one, or a duty in the register of duties. */
    public const RECORDED = 'recorded';

    /** @var list<string> */
    public const STATES = [self::WAITS, self::SAME, self::LEFT, self::CHANGED, self::RECORDED];

    /**
     * Whose end the last day for notice was counted from: the day the sentence itself names, the end the
     * entry gives, the one its paper gives, or none yet.
     *
     * @var list<string>
     */
    public const COUNTED_FROM = ['sentence', 'entry', 'paper', 'unknown'];

    /**
     * @param  string  $about  a field of the entry, or the register under it that takes a clause
     * @param  mixed  $value  as the field takes it; null where a date cannot be counted yet, and for a clause
     * @param  mixed  $held  what the entry says today
     * @param  array{count: int, unit: string, from: string|null, from_is: string}|null  $counted  how a day was worked out
     * @param  array<string, mixed>  $suggested  what a clause's own entry would begin with
     */
    public function __construct(
        public string $about,
        public string $identity,
        public Passage $passage,
        public string $confidence,
        public string $state,
        public mixed $value = null,
        public mixed $held = null,
        public ?string $clause = null,
        public ?array $counted = null,
        public array $suggested = [],
        public ?int $factId = null,
        public ?int $findingId = null,
        public ?int $becameRecordId = null,
        public ?int $obligationId = null,
        public ?ComplianceRecordReading $decision = null,
        /** An amount of money, which costs its reader more than the words around it. */
        public bool $money = false,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(RecordKind $kind): array
    {
        $field = $kind->field($this->about);
        $clause = $this->clause === null ? null : Clause::labels()[$this->clause];
        $register = $field === null ? RecordKindRegistry::get($this->about) : null;

        return [
            'about' => $this->about,
            'label' => $field->label ?? $clause['en'] ?? $register?->label,
            'label_ar' => $field->labelAr ?? $clause['ar'] ?? $register?->labelAr,
            'reading' => $this->identity,
            'state' => $this->state,
            'value' => $this->shown($this->value),
            'held' => $this->shown($this->held),
            'counted' => $this->counted,
            'clause' => $this->clause,
            'suggested' => $this->suggested === [] ? null : $this->suggested,
            'quote' => $this->passage->words,
            'cited_page' => $this->passage->page,
            'cited_line' => $this->passage->line,
            'cited_section' => $this->passage->section,
            'confidence' => $this->confidence,
            'became_record_id' => $this->becameRecordId,
            'legal_obligation_id' => $this->obligationId,
            'decided_by' => $this->decision?->decider?->name,
            'decided_at' => $this->decision?->decided_at?->toIso8601String(),
        ];
    }

    /** Compared without the noughts behind it, and shown with the places its currency carries. */
    private function shown(mixed $value): mixed
    {
        return $this->money && is_array($value) ? [...$value, 'amount' => WrittenAmount::of((string) $value['amount'], (string) $value['currency'])] : $value;
    }
}
