<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Due;

use App\Domain\Legal\Modules\ComplianceModuleRegistry;

/**
 * One date somebody has to meet, and what it is the date of.
 *
 * It carries no person's name and no amount, so the same line can be put on a list, in an alert or
 * in an export without a second look at who is reading.
 */
final readonly class DueItem
{
    public const RECORD = 'record';

    public const REQUIREMENT = 'requirement';

    public const CONTROL_TEST = 'control_test';

    public const CONTROL_EXCEPTION = 'control_exception';

    public const LEGAL_CASE = 'legal_case';

    public const WORKFLOW_STEP = 'workflow_step';

    /** @var list<string> */
    public const SUBJECTS = [
        self::RECORD, self::REQUIREMENT, self::CONTROL_TEST, self::CONTROL_EXCEPTION, self::LEGAL_CASE, self::WORKFLOW_STEP,
    ];

    /**
     * @param  string  $subject  What kind of thing it is about, so a client knows which page opens it.
     * @param  string  $event  What happens on the day: it expires, it is due, it is to be reviewed.
     * @param  int  $daysLeft  Below nought once the day has passed.
     * @param  bool  $setByLaw  An approved rule gave the date, rather than a person or a document.
     * @param  int|null  $rowId  The row the date stands on. An entry has a clock in each country that asks, and a workflow its steps.
     * @param  bool  $checked  Somebody confirmed the entry after it was written.
     */
    public function __construct(
        public int $legalEntityId,
        public string $key,
        public string $subject,
        public int $subjectId,
        public string $module,
        public string $title,
        public string $titleAr,
        public string $event,
        public string $eventAr,
        public string $dueOn,
        public int $daysLeft,
        public string $timezone,
        public bool $setByLaw = false,
        public ?int $ruleVersionId = null,
        public ?int $ownerId = null,
        public ?string $ownerName = null,
        public ?string $kind = null,
        public ?string $reference = null,
        public ?int $rowId = null,
        public ?int $jurisdictionId = null,
        public bool $checked = false,
    ) {}

    /** The page something of these registers is read on, under the workspace its area stands in. */
    public static function page(string $module, string $subject, int $id): string
    {
        $workspace = ComplianceModuleRegistry::get($module)->workspaces[0];

        return "/legal/{$workspace}/{$module}".match ($subject) {
            self::RECORD => "/records/{$id}",
            self::REQUIREMENT => "/requirements/{$id}",
            default => '',
        };
    }

    public function isOverdue(): bool
    {
        return $this->daysLeft < 0;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $module = ComplianceModuleRegistry::get($this->module);

        return [
            'key' => $this->key,
            'subject' => $this->subject,
            'subject_id' => $this->subjectId,
            'module' => $this->module,
            'module_label' => $module?->label,
            'module_label_ar' => $module?->labelAr,
            'kind' => $this->kind,
            'title' => $this->title,
            'title_ar' => $this->titleAr,
            'reference' => $this->reference,
            'event' => $this->event,
            'event_ar' => $this->eventAr,
            'due_on' => $this->dueOn,
            'days_left' => $this->daysLeft,
            'overdue' => $this->isOverdue(),
            'timezone' => $this->timezone,
            'set_by_law' => $this->setByLaw,
            'rule_version_id' => $this->ruleVersionId,
            'owner' => $this->ownerId === null ? null : ['id' => $this->ownerId, 'name' => $this->ownerName],
        ];
    }
}
