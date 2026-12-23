<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools\Definitions;

use App\Domain\Access\Permissions;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Ai\Tools\AiTool;
use App\Domain\Ai\Tools\LegalGround;
use App\Domain\Ai\Tools\OpensMore;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolResult;
use App\Domain\Legal\Workspace\LegalDisclosure;
use App\Domain\Legal\Workspace\PapersReading;
use App\Models\LegalEntity;
use Illuminate\Support\Collection;

/**
 * Which papers are missing, and what each one is wanted for.
 *
 * Read from what the status, the registrations and the compliance registers already say. Where no
 * approved rule says what has to be on file, that is said as not known and never as "nothing is
 * missing".
 */
final class LegalMissingDocumentsTool implements AiTool, OpensMore
{
    /** As many as an answer can show; the count beside them is of all of them. */
    private const MOST_ROWS = 40;

    public function __construct(private readonly PapersReading $papers) {}

    public function key(): string
    {
        return 'legal_missing_documents';
    }

    public function purpose(): string
    {
        return 'What a legal entity ought to have on file and does not: duties with no accepted evidence, '
            .'registrations and licences with no paper behind them, what an approved rule asks for by '
            .'name, and facts nobody recorded, each with what it would settle. Use it for "what '
            .'documents are missing", "what do we still need" and "is our file complete". It says '
            .'separately where nothing approved says what would be needed.';
    }

    public function schema(): array
    {
        return ['type' => 'object', 'properties' => (object) [], 'additionalProperties' => false];
    }

    public function ceiling(): string
    {
        return Classification::CONFIDENTIAL;
    }

    public function permission(): ?string
    {
        return Permissions::LEGAL_VIEW;
    }

    public function opens(array $arguments): array
    {
        // Which tax a registration is for. Without it the answer says only that there is one. And each part
        // of the center is asked for its papers where its page opens.
        return [Permissions::TAX_VIEW_REGISTRATIONS, ...PapersReading::permissions()];
    }

    public function run(array $arguments, ToolContext $context): ToolResult
    {
        $entities = LegalGround::entities();
        $arabic = $context->isArabic();
        $say = $arabic ? 'ar' : 'en';
        $several = $entities->count() > 1;

        /** @var Collection<int, array{entity: LegalEntity, read: array<string, mixed>}> $read */
        $read = $entities->map(fn (LegalEntity $entity): array => ['entity' => $entity, 'read' => $this->papers->of($entity, $context->user)])->values();
        $versions = LegalGround::versions($read->flatMap(static fn (array $one): array => $one['read']['rule_version_ids']));
        $asOf = (string) $read->min(static fn (array $one): string => $one['read']['as_of']);
        $notKnown = $read->flatMap(static fn (array $one): array => $one['read']['not_known'])->unique('en')->values();
        $gaps = $read->flatMap(static fn (array $one): array => array_map(static fn (array $gap): array => $gap + ['of' => $one['entity']], $one['read']['gaps']))->values();
        $grounding = LegalGround::decide($versions, $asOf, $notKnown->isEmpty());

        $citations = [
            ...$entities->map(static fn (LegalEntity $entity): array => LegalGround::citeEntity($entity, $arabic))->all(),
            ...$gaps->take(self::MOST_ROWS)
                ->filter(static fn (array $gap): bool => $gap['record']['kind'] === 'legal_obligation')
                ->unique(static fn (array $gap): int => $gap['record']['id'])
                ->map(static fn (array $gap): array => LegalGround::cite('legal_obligation', $gap['record']['id'], $gap['for'][$say], (int) $gap['of']->id))
                ->values()->all(),
            ...LegalGround::citeRules($versions, $arabic),
        ];

        $disclosed = LegalGround::disclosure(
            evidence: $citations,
            versions: $versions,
            grounding: $grounding,
            basis: [
                'en' => 'The duties, registrations and requirements on this entity’s record, against what is filed under each.',
                'ar' => 'الالتزامات والتسجيلات والمتطلبات المسجَّلة للكيان، قياساً على ما هو محفوظ تحت كل منها.',
            ],
            lawAsOf: $asOf,
            dataAsOf: $asOf,
            assumptions: [[
                'en' => 'A document that exists and was never filed here counts as missing.',
                'ar' => 'المستند الموجود الذي لم يُحفظ هنا يُعدّ ناقصاً.',
            ]],
            missing: LegalGround::joined(...[...$notKnown->take(3)->all(), LegalGround::notAllOf(LegalGround::leftOut($entities))]),
        );

        return new ToolResult(
            data: [
                'as_of' => $asOf,
                'gaps_found' => $gaps->count(),
                'gaps_shown' => min(self::MOST_ROWS, $gaps->count()),
                'not_known' => $notKnown->map(static fn (array $one): string => $one[$say])->all(),
                'grounding' => LegalGround::told($grounding, $arabic),
                'columns' => LegalGround::columns($several, [
                    ['what', 'What is missing', 'الناقص', 'dimension'],
                    ['for', 'What it is for', 'الغرض منه', 'dimension'],
                    ['kind', 'Why it is asked for', 'سبب طلبه', 'dimension'],
                    ['place', 'Jurisdiction', 'الولاية القضائية', 'dimension'],
                    ['due_on', 'Due on', 'تاريخ الاستحقاق', 'dimension'],
                ]),
                'rows' => $gaps->take(self::MOST_ROWS)->map(static fn (array $gap): array => [
                    'group' => [
                        'entity' => $gap['of']->displayName($say),
                        'what' => $gap['what'][$say].($gap['waiting_to_be_read'] > 0 ? ' ('.($arabic ? 'سُلِّم شيء ولم يُراجَع بعد' : 'something was handed in and not reviewed yet').')' : ''),
                        'for' => $gap['for'][$say],
                        'kind' => PapersReading::KINDS[$gap['kind']][$say],
                        'place' => $gap['place'][$say] ?? null,
                        'due_on' => $gap['due_on'],
                    ],
                    'metrics' => [],
                ])->all(),
                'what_settles_it' => $gaps->take(self::MOST_ROWS)
                    ->filter(static fn (array $gap): bool => isset($gap['what_settles_it']))
                    ->map(static fn (array $gap): array => ['what' => $gap['what'][$say], 'how' => $gap['what_settles_it'][$say], 'holds_up' => $gap['holds_up']])
                    ->values()->all(),
                'disclosure' => $disclosed->toArray(),
            ],
            classification: Classification::CONFIDENTIAL,
            entities: LegalGround::identities($entities, $arabic),
            sources: $citations,
            note: LegalDisclosure::statement(),
            direction: 'Name each missing thing with what it is for. An empty list is not a complete file: where `not_known` has '
                .'anything in it, say that what is needed there is not known. Never say the file is complete, and never name a '
                .'document that is not in `rows`.',
        );
    }
}
