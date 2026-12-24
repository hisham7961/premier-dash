<?php

declare(strict_types=1);

namespace App\Domain\Ai\Agents;

/**
 * What the classifier made of a question, and why — carried into the answer so the owner can
 * see it rather than having to trust it.
 *
 * `why` is a sentence, not a code. The execution history §15 asks for is only useful if the
 * owner can read why the Tax specialist answered a question they thought was about sales, and
 * "the question's vocabulary" tells them that in a way `signal: topic` does not.
 */
final class TaskClass
{
    public const SIMPLE = 'simple';

    public const STANDARD = 'standard';

    public const COMPLEX = 'complex';

    /** @var list<string> */
    public const COMPLEXITIES = [self::SIMPLE, self::STANDARD, self::COMPLEX];

    /**
     * Every sentence the classifier gives as its reason, with its Arabic.
     *
     * A turn stores the English sentence as it was said that day. The Arabic is looked up on read,
     * so an owner reading the history in Arabic is not handed the one line of it in English.
     *
     * @var array<string, string>
     */
    public const REASONS_AR = [
        'the question names the task' => 'السؤال يسمّي المهمة',
        'the question\'s vocabulary' => 'مفردات السؤال',
        'the record the reader is looking at' => 'السجل المعروض أمام القارئ',
        'the question\'s vocabulary and the record the reader is looking at' => 'مفردات السؤال والسجل المعروض أمام القارئ',
        'the step of a review this was asked for' => 'خطوة المراجعة التي طُلب شرحها',
        'nothing in the question placed it' => 'لا شيء في السؤال يحدّد موضعه',
        'the contract the reader is looking at, which no other specialist opens' => 'العقد المعروض أمام القارئ، ولا يفتحه مختص آخر',
        'the specialist for this question needs a permission the reader does not hold' => 'المختص بهذا السؤال يحتاج صلاحية لا يملكها القارئ',
        'no company from Odoo is in scope, and this specialist reads the records of a legal entity' => 'لا شركة من أودو ضمن النطاق، وهذا المختص يقرأ سجلات الكيان القانوني',
        'the strategic center of the company the reader is looking at' => 'المركز الاستراتيجي للشركة المعروضة أمام القارئ',
        'no company from Odoo is in scope, and this specialist reads the strategic center of a company' => 'لا شركة من أودو ضمن النطاق، وهذا المختص يقرأ المركز الاستراتيجي للشركة',
    ];

    public function __construct(
        public readonly string $task,
        public readonly AgentProfile $agent,
        public readonly string $why,
        public readonly string $complexity,
        public readonly string $language,
        public readonly bool $hasAttachments,
        public readonly int $historyTurns,
    ) {}

    /**
     * What the reader is shown and what the history stores.
     *
     * The agent's own declaration goes out whole, because *"owner-visible configuration"* means
     * the limits it ran under, not just its name.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'task' => $this->task,
            'why' => $this->why,
            'complexity' => $this->complexity,
            'language' => $this->language,
            'has_attachments' => $this->hasAttachments,
            'history_turns' => $this->historyTurns,
            'agent' => $this->agent->toArray(),
        ];
    }
}
