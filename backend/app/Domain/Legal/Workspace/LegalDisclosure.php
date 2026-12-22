<?php

declare(strict_types=1);

namespace App\Domain\Legal\Workspace;

/**
 * The seven things a legal answer must say about itself, and the one sentence it must carry.
 *
 * §27's R27.16 names them: the evidence behind the answer, the legal source version, the
 * assumptions applied, the applicability basis, the freshness of the law and of the data, the
 * residual uncertainty, and any missing prerequisite that limited the answer. The requirement is
 * not that the answer *mentions* these — a model will mention anything — but that they arrive as
 * **structured fields the application populated**, which the clients render beside whatever the
 * model wrote so a reader can tell the two apart.
 *
 * ## Why none of the seven may be read from the model's text
 *
 * The owner's rule is *"never fabricate legal obligations, regulations, deadlines, or financial
 * figures"*, and a disclosure envelope assembled from prose is the most convincing way to break
 * it: an answer that cites "Rule v3, in force since January" because the model wrote that
 * sentence is worse than one with no citation at all, because the reader has been given a reason
 * to trust it. So every field here is set by the reading that produced the answer, from record
 * identifiers and statuses, and `fromModelText()` does not exist.
 *
 * ## Absent is a value
 *
 * A field that could not be established is `null`, and `incomplete()` lists it. Nothing here
 * fills a gap with an empty string, a zero, or a cheerful "none" — *"never represent unavailable
 * information as zero or incomplete evidence as confirmed compliance"*. A caller that finds
 * `complete()` false renders the answer as limited rather than as an answer; it does not quietly
 * drop the missing field and present the remaining six as the whole story.
 *
 * ## The standing statement
 *
 * R27.18 asks for a bilingual statement on every legal answer, every legal memory view and every
 * exported legal pack, *placed where the reader sees it*. It lives here rather than in a lang
 * file because it travels with the envelope: a surface that renders the envelope cannot render
 * it without the statement, and a surface that forgets the envelope has no answer to render.
 *
 * It is a **note**, in the house's sense — the fact rendered verbatim to the reader — and never a
 * direction. `ToolResult::$direction` is the imperative written to the model; a disclaimer put
 * there would be addressed to the wrong party and would not reach the reader at all.
 */
final class LegalDisclosure
{
    /**
     * The seven fields, in the order a reader meets them.
     *
     * Named here so a client, a test and an export read the same list rather than three copies
     * of it, and so adding an eighth is one edit.
     *
     * @var list<string>
     */
    public const FIELDS = [
        'evidence',
        'source_version',
        'assumptions',
        'applicability_basis',
        'freshness',
        'uncertainty',
        'missing_prerequisite',
    ];

    /**
     * The standing statement, verbatim.
     *
     * *"AI reviewer roles are not human legal sign-off"* (spec §33) and legal research output is
     * *"a review aid, not licensed legal advice or a binding determination"* (spec §26). Both
     * sentences are compressed into one the owner can actually read at the top of an answer.
     */
    public const STATEMENT_EN = 'A review aid prepared from this platform\'s own records and the '
        .'rule versions in force. It is not licensed legal advice and not a binding '
        .'determination; a qualified adviser signs off on the position itself.';

    public const STATEMENT_AR = 'أداة مراجعة أُعدّت من سجلات هذه المنصة ونسخ القواعد السارية. '
        .'وهي ليست استشارة قانونية مرخَّصة ولا قراراً مُلزِماً؛ والموقف نفسه يعتمده مستشار مؤهَّل.';

    /**
     * @param  list<array{kind: string, id: int|string, label: string}>  $evidence  the records the
     *                                                                              answer rests on,
     *                                                                              built from ids
     * @param  array{rule: string, version_id: int, status: string, in_force_from: ?string,
     *               in_force_to: ?string, sources: list<string>}|null  $sourceVersion
     * @param  list<array{en: string, ar: string}>  $assumptions  what was taken as given
     * @param  array{en: string, ar: string}|null  $applicabilityBasis  why this rule reaches this
     *                                                                  entity at all
     * @param  array{law_as_of: ?string, data_as_of: ?string}|null  $freshness
     * @param  array{en: string, ar: string}|null  $uncertainty  what remains unsettled after the
     *                                                           answer is given
     * @param  array{en: string, ar: string}|null  $missingPrerequisite  what was absent and what it
     *                                                                   would have decided
     */
    public function __construct(
        public readonly array $evidence,
        public readonly ?array $sourceVersion,
        public readonly array $assumptions,
        public readonly ?array $applicabilityBasis,
        public readonly ?array $freshness,
        public readonly ?array $uncertainty,
        public readonly ?array $missingPrerequisite,
    ) {}

    /**
     * The envelope for an answer that could not be grounded at all.
     *
     * Six of the seven are absent because there was nothing to populate them from, and the
     * seventh — the missing prerequisite — says what. This is the honest shape of "I cannot
     * answer that", and it is deliberately *not* an empty envelope: an envelope with every field
     * null and no explanation would read, to a client, as an answer whose disclosure was simply
     * forgotten.
     *
     * @param  array{en: string, ar: string}  $because
     */
    public static function blocked(array $because): self
    {
        return new self(
            evidence: [],
            sourceVersion: null,
            assumptions: [],
            applicabilityBasis: null,
            freshness: null,
            uncertainty: [
                'en' => 'The position could not be established, so there is no uncertainty to '
                    .'quantify — there is no answer.',
                'ar' => 'تعذّر إثبات الموقف، فلا توجد درجة عدم يقين تُقاس — إذ لا توجد إجابة.',
            ],
            missingPrerequisite: $because,
        );
    }

    /**
     * Which of the seven this envelope could not populate.
     *
     * `assumptions` and `evidence` are lists, and an empty list is a real answer for them — an
     * answer resting on no assumption is better than one resting on three. So they count as
     * present when they are arrays at all, which they always are; the emptiness is visible in
     * the payload itself and does not need to be reported as a gap.
     *
     * @return list<string>
     */
    public function incomplete(): array
    {
        $absent = [];

        foreach (['source_version', 'applicability_basis', 'freshness', 'uncertainty'] as $field) {
            if ($this->{self::property($field)} === null) {
                $absent[] = $field;
            }
        }

        // The missing prerequisite is the one field whose absence is good news: nothing was
        // missing. It is reported as absent only when the answer was blocked, which `blocked()`
        // populates, so it is never in this list.
        return $absent;
    }

    /** Whether all seven are populated well enough to present the answer as an answer. */
    public function complete(): bool
    {
        return $this->incomplete() === [];
    }

    /**
     * What goes on the wire.
     *
     * `complete` and `incomplete` travel with the fields rather than being recomputed by each
     * client, because two clients computing "is this answer whole" from seven nullable fields is
     * two chances to compute it differently.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'evidence' => $this->evidence,
            'source_version' => $this->sourceVersion,
            'assumptions' => $this->assumptions,
            'applicability_basis' => $this->applicabilityBasis,
            'freshness' => $this->freshness,
            'uncertainty' => $this->uncertainty,
            'missing_prerequisite' => $this->missingPrerequisite,
            'complete' => $this->complete(),
            'incomplete' => $this->incomplete(),
            'statement' => ['en' => self::STATEMENT_EN, 'ar' => self::STATEMENT_AR],
        ];
    }

    /** The note a tool result carries so the statement reaches the reader verbatim. */
    public static function statement(): array
    {
        return ['en' => self::STATEMENT_EN, 'ar' => self::STATEMENT_AR];
    }

    private static function property(string $field): string
    {
        return match ($field) {
            'source_version' => 'sourceVersion',
            'applicability_basis' => 'applicabilityBasis',
            'missing_prerequisite' => 'missingPrerequisite',
            default => $field,
        };
    }
}
