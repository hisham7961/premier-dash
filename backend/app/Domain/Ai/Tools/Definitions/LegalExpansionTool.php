<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools\Definitions;

use App\Domain\Access\Permissions;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Ai\Tools\AiTool;
use App\Domain\Ai\Tools\Argument;
use App\Domain\Ai\Tools\LegalGround;
use App\Domain\Ai\Tools\OpensMore;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolRefused;
use App\Domain\Ai\Tools\ToolResult;
use App\Domain\Legal\Capabilities\CapabilityStates;
use App\Domain\Legal\Expansion\ExpansionReading;
use App\Domain\Legal\Expansion\StudyLibrary;
use App\Domain\Legal\Workspace\GroundingGate;
use App\Domain\Legal\Workspace\LegalDisclosure;
use App\Models\ExpansionStudy;
use App\Models\Jurisdiction;

/**
 * "What would it take to open in Saudi Arabia?", answered from what is approved and nothing else.
 *
 * A model asked this has read a great deal about every country in the world, some of it out of date
 * and none of it reviewed here. So the answer for a place nobody has covered is decided before the
 * model writes a word: the payload is empty, and the note the reader sees says so whatever the
 * prose does.
 *
 * A study is named by its number and its places. Its title is what a person typed and may name
 * somebody, so it does not travel.
 */
final class LegalExpansionTool implements AiTool, OpensMore
{
    /** Places in one answer. A comparison of more is a table, and there is a page for it. */
    private const MOST_PLACES = 4;

    public function __construct(
        private readonly ExpansionReading $reading,
        private readonly StudyLibrary $studies,
        private readonly CapabilityStates $parts,
    ) {}

    public function key(): string
    {
        return 'legal_expansion';
    }

    public function purpose(): string
    {
        return 'What this platform has on record about opening a company in one or more places: '
            .'ownership, permitted activities, formation cost, residence, audit, the taxes approved '
            .'rules state and what they are silent on. Give `places`, or `study` for a comparison '
            .'that was saved. With neither, it lists the places and the studies there are. Use it '
            .'for any question about opening, forming or expanding abroad, and never answer one from '
            .'what you know about a country.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'places' => [
                    'type' => 'array',
                    'maxItems' => self::MOST_PLACES,
                    'items' => ['type' => 'string', 'description' => 'A country or zone code, such as "SA" or "AE".'],
                    'description' => 'The places asked about, in the order they were asked.',
                ],
                'study' => ['type' => 'integer', 'description' => 'The number of a saved study, from an earlier call.'],
            ],
            'required' => [],
            'additionalProperties' => false,
        ];
    }

    public function ceiling(): string
    {
        // Other countries' published law and fees, and codes for places. No party is named.
        return Classification::INTERNAL;
    }

    public function permission(): ?string
    {
        return Permissions::LEGAL_VIEW;
    }

    public function opens(array $arguments): array
    {
        // What it costs to be in a place. A list of the places and the studies has no amount in it.
        return empty($arguments['places']) && empty($arguments['study']) ? [] : [Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE];
    }

    public function run(array $arguments, ToolContext $context): ToolResult
    {
        if (in_array('expansion', $this->parts->offForReader($context->user), true)) {
            throw ToolRefused::notTurnedOn();
        }

        $study = Argument::whole($arguments, 'study', 0, 0, PHP_INT_MAX);
        $codes = $this->codes($arguments);

        if ($study > 0) {
            return $this->answer(...$this->saved($study, $context));
        }

        if ($codes === []) {
            return $this->whatThereIs();
        }

        $known = Jurisdiction::query()->whereIn('code', $codes)->get()->keyBy('code');
        $ids = [];
        $unknown = [];

        foreach ($codes as $code) {
            $known->has($code) ? $ids[] = (int) $known[$code]->id : $unknown[] = $code;
        }

        return $this->answer($this->reading->places($ids, $context->currency ?? $context->user->effectiveReportingCurrency(), $context->user), $unknown);
    }

    /**
     * @return array{0: array{rules_as_of: string, places: list<array<string, mixed>>}, 1: list<string>, 2: int}
     */
    private function saved(int $id, ToolContext $context): array
    {
        // Scoped: a study out of this reader's reach is absent, exactly as a wrong number is.
        $study = ExpansionStudy::query()->find($id);

        if (! $study instanceof ExpansionStudy) {
            throw ToolRefused::badArguments('There is no study numbered '.$id.'. Call with no arguments to list them.');
        }

        $replay = $this->studies->replay($study);

        if (! $replay['runnable']) {
            throw ToolRefused::badArguments('Study '.$id.' can no longer be compared: '.implode(', ', $replay['problems']).'.');
        }

        return [$this->reading->study($study, $replay['jurisdictions'], $replay['profile'], $context->user), [], $id];
    }

    private function whatThereIs(): ToolResult
    {
        $places = ExpansionReading::placesKnown();
        $codes = Jurisdiction::query()->pluck('code', 'id');

        $studies = ExpansionStudy::query()->whereDoesntHave('revisedBy')->orderByDesc('id')->limit(20)->get()
            ->map(static fn (ExpansionStudy $study): array => [
                'study' => (int) $study->id,
                'places' => array_values(array_filter(array_map(static fn (int $id): ?string => $codes[$id] ?? null, $study->jurisdiction_ids))),
                'recorded_on' => $study->recorded_at?->toDateString(),
            ])->all();

        return new ToolResult(
            data: ['places' => $places, 'studies' => $studies],
            note: LegalDisclosure::statement(),
            direction: 'A place being listed does not mean anything is known about it. Call again with the place asked about before saying anything.',
        );
    }

    /**
     * @param  array{rules_as_of: string, places: list<array<string, mixed>>}  $told
     * @param  list<string>  $unknown
     */
    private function answer(array $told, array $unknown, ?int $study = null): ToolResult
    {
        $empty = array_values(array_filter($told['places'], static fn (array $place): bool => ! $place['anything_approved']));
        $states = [...array_map(static fn (array $place): string => $place['grounding']['state'], $told['places']), ...array_fill(0, count($unknown), GroundingGate::REFUSED)];
        $refused = count(array_keys($states, GroundingGate::REFUSED, true));
        $declined = $this->declined($empty, $unknown);
        $statement = LegalDisclosure::statement();
        $versions = LegalGround::versions(array_merge(...array_values(array_map(static fn (array $place): array => array_column($place['rules'], 'rule_version_id'), $told['places'])), ...[[]]));
        $citations = $this->sources($told['places']);
        $disclosure = LegalGround::disclosure(
            evidence: $citations,
            versions: $versions,
            grounding: [
                'state' => $refused === count($states) ? GroundingGate::REFUSED : GroundingGate::UNCERTAIN,
                'reason' => $refused === count($states) ? GroundingGate::NO_RULE_VERSION : 'what_applies_depends_on_the_company_formed',
                'said' => $refused === count($states) ? [
                    'en' => 'Nothing is approved here for what was asked, so nothing is stated about it.',
                    'ar' => 'لا يوجد هنا محتوى معتمد لما سُئل عنه، فلا يُقال عنه شيء.',
                ] : [
                    'en' => 'What is stated is on record. What applies depends on the company that would be formed, and an advisor there confirms it.',
                    'ar' => 'المذكور هنا مسجَّل. أما ما ينطبق فيتوقف على الشركة التي ستُؤسَّس، ويؤكده مستشار هناك.',
                ],
            ],
            basis: [
                'en' => 'The rules approved for each place and the research a person verified, for a company of the kind asked about.',
                'ar' => 'القواعد المعتمدة لكل مكان والبحث الذي تحقق منه شخص، لشركة من النوع المسؤول عنه.',
            ],
            lawAsOf: $told['rules_as_of'],
            dataAsOf: null,
            missing: $declined,
        );

        return new ToolResult(
            data: [
                'rules_as_of' => $told['rules_as_of'],
                ...($study === null ? [] : ['study' => $study]),
                'findings' => $told['places'],
                'nothing_approved_for' => [...array_column($empty, 'place'), ...$unknown],
                'grounding' => ['state' => match (true) {
                    $refused === count($states) => GroundingGate::REFUSED,
                    default => GroundingGate::UNCERTAIN,
                }],
                'nothing_is_ranked' => true,
                'disclosure' => $disclosure->toArray(),
            ],
            classification: Classification::INTERNAL,
            sources: $citations,
            note: $declined === null ? $statement : [
                'en' => $declined['en'].' '.$statement['en'],
                'ar' => $declined['ar'].' '.$statement['ar'],
            ],
            direction: 'Say only what `findings` holds, and name the rule version or the date beside each point. For a '
                .'place in `nothing_approved_for`, say that nothing is approved here for it and stop: give no rate, cost, '
                .'limit or requirement for it, not even as an estimate or as general knowledge. Name what is in '
                .'`not_on_record` as not on record. What is in `potential_risks` could happen and has not: never say a '
                .'penalty is owed or was imposed. Do not say one place is better or cheaper on tax. Do not say a '
                .'company would qualify, be licensed or be able to open a bank account.',
        );
    }

    /**
     * @param  list<array<string, mixed>>  $empty
     * @param  list<string>  $unknown
     * @return array{en: string, ar: string}|null
     */
    private function declined(array $empty, array $unknown): ?array
    {
        $names = [...array_column($empty, 'name'), ...$unknown];
        $namesAr = [...array_column($empty, 'name_ar'), ...$unknown];

        return $names === [] ? null : [
            'en' => 'Nothing has been approved here for '.implode(', ', $names).', so this answer says nothing about it. That is a gap in what this platform holds, and not a sign that the law there asks for nothing.',
            'ar' => 'لا يوجد هنا محتوى معتمد عن '.implode('، ', $namesAr).'، فلا يقول هذا الجواب عنه شيئاً. وهذا نقص فيما لدى المنصة، لا دليل على أن القانون هناك لا يطلب شيئاً.',
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $places
     * @return list<array{kind: string, id: int|string, label: string}>
     */
    private function sources(array $places): array
    {
        $out = [];

        foreach ($places as $place) {
            foreach ($place['rules'] as $line) {
                $out[$line['rule_version_id']] = [
                    'kind' => 'legal_rule_version',
                    'id' => (int) $line['rule_version_id'],
                    'label' => $place['name'].': '.$line['title'].' ('.$line['rule_version_label'].')',
                ];
            }

            foreach ($place['research'] as $fact) {
                if ($fact['legal_source_version_id'] !== null) {
                    $out['source-'.$fact['legal_source_version_id']] = [
                        'kind' => 'legal_source_version',
                        'id' => (int) $fact['legal_source_version_id'],
                        'label' => $place['name'].': '.$fact['about'],
                    ];
                }

                foreach ($fact['potential_risks'] ?? [] as $risk) {
                    if (($risk['penalty']['rule_version_id'] ?? null) !== null) {
                        $out[$risk['penalty']['rule_version_id']] = [
                            'kind' => 'legal_rule_version',
                            'id' => (int) $risk['penalty']['rule_version_id'],
                            'label' => $place['name'].': '.$risk['penalty']['title'].' ('.$risk['penalty']['rule_version_label'].')',
                        ];
                    }
                }
            }
        }

        return array_values($out);
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return list<string>
     */
    private function codes(array $arguments): array
    {
        $asked = $arguments['places'] ?? [];

        if (! is_array($asked) || array_filter($asked, is_string(...)) !== $asked) {
            throw ToolRefused::badArguments('`places` is a list of codes, such as ["SA", "AE"].');
        }

        if (count($asked) > self::MOST_PLACES) {
            throw ToolRefused::badArguments('At most '.self::MOST_PLACES.' places can be compared in one answer.');
        }

        return array_values(array_unique(array_filter(array_map(
            static fn (string $code): string => mb_strtoupper(trim($code)),
            $asked,
        ))));
    }
}
