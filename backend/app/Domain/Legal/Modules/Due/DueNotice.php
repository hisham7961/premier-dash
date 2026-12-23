<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Due;

/**
 * A date worth telling somebody about, in words that may stand on a locked phone.
 *
 * It says which register and which day. The entry's own title stays on the page the link opens,
 * because a title can name whoever the business made a contract with.
 */
final readonly class DueNotice
{
    /**
     * @param  string  $key  One per date and lead time, so the same day said twice is said once.
     * @param  string  $matter  What its reminders are about. Taking one of them on answers the others.
     * @param  list<string>  $askedBefore  Where it is asked about again: what the earlier ones were about.
     * @param  string|null  $requires  A permission narrower than the legal centre's own, for a register only some may open.
     */
    public function __construct(
        public string $key,
        public string $matter,
        public array $askedBefore,
        public int $legalEntityId,
        public DueItem $item,
        public string $title,
        public string $titleAr,
        public string $body,
        public string $bodyAr,
        public string $link,
        public ?string $requires,
    ) {}

    /** @return array<string, int|string|bool> What the notice carries beside its words. Ids and dates only. */
    public function data(): array
    {
        return [
            'legal_entity_id' => $this->legalEntityId,
            'subject' => $this->item->subject,
            'subject_id' => $this->item->subjectId,
            // An entry has several days, and two of them can be the same one.
            'date' => $this->item->key,
            'module' => $this->item->module,
            'due_on' => $this->item->dueOn,
            'days_remaining' => $this->item->daysLeft,
            ...($this->askedBefore === [] ? [] : ['asked_again' => true]),
        ];
    }
}
