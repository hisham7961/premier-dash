<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools\Definitions;

use App\Domain\Access\Permissions;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Ai\Tools\AdvisorPackOffer;
use App\Domain\Ai\Tools\AiTool;
use App\Domain\Ai\Tools\Argument;
use App\Domain\Ai\Tools\LegalGround;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolRefused;
use App\Domain\Ai\Tools\ToolResult;
use App\Domain\Legal\Workspace\GroundingGate;
use App\Domain\Legal\Workspace\LegalDisclosure;
use App\Models\LegalEntity;

/**
 * Offers a pack for an outside accountant or lawyer. It makes nothing.
 *
 * What comes back is what the pack would hold, for which entity and period, and the one address that
 * makes it. The reader presses the button, and the route refuses them there if they may not have it.
 */
final class LegalWorkpaperPackTool implements AiTool
{
    public function __construct(private readonly AdvisorPackOffer $packs) {}

    public function key(): string
    {
        return 'legal_workpaper_pack';
    }

    public function purpose(): string
    {
        return 'Offers a pack of workpapers for an outside accountant or lawyer: the duties, the returns, the '
            .'tax, the papers on file and the rules relied on, for one entity over a period. It returns an '
            .'offer the reader can press and makes no file. `purpose`, `from` and `to` are required; ask the '
            .'reader for what they did not say.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'purpose' => ['type' => 'string', 'enum' => array_keys($this->packs->purposes()), 'description' => 'What the advisor wants it for.'],
                'from' => ['type' => 'string', 'description' => 'First day of the period, as YYYY-MM-DD.'],
                'to' => ['type' => 'string', 'description' => 'Last day of the period, as YYYY-MM-DD.'],
            ],
            'required' => ['purpose', 'from', 'to'],
            'additionalProperties' => false,
        ];
    }

    public function ceiling(): string
    {
        return Classification::CONFIDENTIAL;
    }

    public function permission(): ?string
    {
        return Permissions::LEGAL_VIEW;
    }

    public function run(array $arguments, ToolContext $context): ToolResult
    {
        $purposes = $this->packs->purposes();
        $purpose = Argument::text($arguments, 'purpose');

        if ($purpose === null || ! isset($purposes[$purpose])) {
            throw ToolRefused::badArguments('`purpose` is one of: '.implode(', ', array_keys($purposes)).'. Ask the reader what the advisor wants it for.');
        }

        [$from, $to] = LegalGround::period($arguments, $this->packs->mostDays());
        $entities = LegalGround::entities();
        $arabic = $context->isArabic();
        $why = $this->packs->whyNot($context->user);
        $citations = $entities->map(static fn (LegalEntity $entity): array => LegalGround::citeEntity($entity, $arabic))->all();
        $grounding = [
            'state' => GroundingGate::UNCERTAIN,
            'reason' => 'a_pack_is_a_record_and_not_a_conclusion',
            'said' => [
                'en' => 'The pack hands over what is on record. It concludes nothing, and what is missing from the record is missing from it.',
                'ar' => 'يسلّم الملف ما هو مسجَّل ولا يستنتج شيئاً، وما ينقص السجل ينقصه.',
            ],
        ];
        $disclosed = LegalGround::disclosure(
            evidence: $citations,
            versions: [],
            grounding: $grounding,
            basis: [
                'en' => 'Everything recorded for the entity over the period, whichever rule applies to it.',
                'ar' => 'كل ما سُجِّل للكيان خلال الفترة، أياً كانت القاعدة المنطبقة عليه.',
            ],
            lawAsOf: $to,
            dataAsOf: null,
            missing: LegalGround::joined($why, LegalGround::notAllOf(LegalGround::leftOut($entities))),
        );

        return new ToolResult(
            data: [
                'period' => ['from' => $from, 'to' => $to],
                'purpose' => $purposes[$purpose][$arabic ? 'ar' : 'en'],
                'holds' => array_column($this->packs->holds(), $arabic ? 'ar' : 'en'),
                'can_be_made_by_this_reader' => $why === null,
                'grounding' => LegalGround::told($grounding, $arabic),
                'offers' => $entities->map(fn (LegalEntity $entity): array => [
                    'key' => 'advisor_pack',
                    'label' => $this->packs->label(),
                    // One pack to an entity: two companies' papers are never put in one file.
                    'about' => $entity->displayName($arabic ? 'ar' : 'en'),
                    'holds' => $this->packs->holds(),
                    'path' => $this->packs->pathFor($entity),
                    'parameters' => ['purpose' => $purpose, 'from' => $from, 'to' => $to],
                    'can_make' => $why === null,
                    'why_not' => $why,
                ])->all(),
                'disclosure' => $disclosed->toArray(),
            ],
            classification: Classification::CONFIDENTIAL,
            entities: LegalGround::identities($entities, $arabic),
            sources: $citations,
            note: LegalDisclosure::statement(),
            direction: 'Say that the pack can be made with the button below the answer and what it will hold. Do not say that it was '
                .'made, attached, sent or shared: nothing was. If the reader may not have it, give the reason in the payload.',
        );
    }
}
