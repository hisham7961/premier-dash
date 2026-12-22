<?php

declare(strict_types=1);

namespace App\Domain\Legal\Expansion;

use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Workspace\GroundingGate;
use App\Models\ExpansionStudy;
use App\Models\Jurisdiction;
use App\Models\LegalRuleVersion;
use App\Models\User;

/**
 * The comparison, said place by place, for a reader who asks in words.
 *
 * It adds nothing to {@see ComparisonMatrix}: it leaves things out. What nobody reviewed is named as
 * unsaid and its content withheld, so that a proposal cannot be quoted as law, and a place with
 * nothing approved comes back empty with the reason.
 */
final class ExpansionReading
{
    /** Law and research on record, and no company yet for either to be settled against. */
    private const RESEARCH_ONLY = [
        'state' => GroundingGate::UNCERTAIN,
        'reason' => 'recorded_research_without_a_rule',
        'said' => [
            'en' => 'What is here is reviewed research with the date it was read. No approved rule backs it, so confirm it with an adviser there.',
            'ar' => 'الموجود هنا بحث مُراجَع مع تاريخ قراءته، ولا تسنده قاعدة معتمدة، فأكّده مع مستشار هناك.',
        ],
    ];

    public function __construct(private readonly ComparisonMatrix $matrix, private readonly StudyRates $rates) {}

    /**
     * What is on record about some places, whoever is asking to go there.
     *
     * @param  list<int>  $jurisdictionIds
     * @return array{rules_as_of: string, places: list<array<string, mixed>>}
     */
    public function places(array $jurisdictionIds, string $currency, ?User $reader): array
    {
        $question = new ExpansionStudy(['reporting_currency' => $currency]);

        return $this->told($this->matrix->for($question, $jurisdictionIds, ExpansionProfile::fromArray([]), $reader, $this->rates->companyFor($question)), false);
    }

    /**
     * The same for a saved study, with what each answer means for the company it describes.
     *
     * @param  list<int>  $jurisdictionIds
     * @return array{rules_as_of: string, places: list<array<string, mixed>>}
     */
    public function study(ExpansionStudy $study, array $jurisdictionIds, ExpansionProfile $profile, ?User $reader): array
    {
        return $this->told($this->matrix->for($study, $jurisdictionIds, $profile, $reader, $this->rates->companyFor($study)), true);
    }

    /** @return list<array{code: string, name: string, name_ar: string}> */
    public static function placesKnown(): array
    {
        return Jurisdiction::query()->orderBy('code')->get(['code', 'name', 'name_ar'])
            ->map(static fn (Jurisdiction $place): array => [
                'code' => (string) $place->code, 'name' => (string) $place->name, 'name_ar' => (string) $place->name_ar,
            ])->all();
    }

    /**
     * @param  array<string, mixed>  $matrix
     * @return array{rules_as_of: string, places: list<array<string, mixed>>}
     */
    private function told(array $matrix, bool $forAStudy): array
    {
        $versions = $this->versionsCitedIn($matrix);

        return [
            'rules_as_of' => (string) $matrix['rules_as_of'],
            'places' => array_map(
                fn (array $place): array => $this->place($place, $matrix['dimensions'], $versions, $forAStudy),
                $matrix['jurisdictions'],
            ),
        ];
    }

    /**
     * @param  array<string, mixed>  $place
     * @param  list<array<string, mixed>>  $dimensions
     * @param  array<int, LegalRuleVersion>  $versions
     * @return array<string, mixed>
     */
    private function place(array $place, array $dimensions, array $versions, bool $forAStudy): array
    {
        $said = [];
        $rules = [];
        $unsaid = [];
        $cited = [];

        foreach ($dimensions as $row) {
            $cell = $row['cells'][(string) $place['id']];
            $about = ['about' => $cell['label'], 'about_ar' => $cell['label_ar']];

            if ($cell['rules'] !== null) {
                foreach ($cell['rules']['groups'] as $group) {
                    foreach ($group['lines'] as $line) {
                        $cited[] = $line['rule_version_id'];
                        $rules[] = [...$about, 'tax' => $group['label'], 'tax_ar' => $group['label_ar'], ...$line];
                    }

                    if ($group['state'] !== PlaceTaxRules::STATED) {
                        $unsaid[] = [
                            'about' => $group['label'], 'about_ar' => $group['label_ar'],
                            'because' => $group['state'] === PlaceTaxRules::NOT_SETTLED ? 'two_versions_claim_the_day' : 'no_approved_rule_states_it',
                        ];
                    }
                }

                continue;
            }

            if (! $cell['authoritative']) {
                // Researched by a model and looked at by nobody is not content. It is named, and
                // what it says stays out.
                $unsaid[] = [...$about, 'because' => $cell['unavailable']?->reason === Unavailable::NOT_YET_MEASURED ? 'nobody_has_researched_it' : 'nobody_has_reviewed_it'];

                continue;
            }

            $said[] = [
                ...$about,
                'statement' => $cell['statement'],
                'statement_ar' => $cell['statement_ar'],
                'outcome' => $cell['outcome'],
                'cap_percent' => $cell['cap_percent'],
                'cost' => $cell['figure'],
                'as_of' => $cell['as_of'],
                'holds_where' => $cell['applicability'],
                'legal_source_version_id' => $cell['legal_source_version_id'],
                ...($cell['takes'] === null ? [] : ['days_it_takes' => $cell['takes'], 'steps' => $cell['steps']]),
                ...($cell['risks'] === [] ? [] : ['potential_risks' => $cell['risks']]),
                ...($forAStudy ? ['for_this_study' => $cell['for_this_study']] : []),
            ];
        }

        $version = $versions[$cited[0] ?? 0] ?? null;

        return [
            'place' => $place['code'],
            'name' => $place['name'],
            'name_ar' => $place['name_ar'],
            'anything_approved' => $said !== [] || $rules !== [],
            'research' => $said,
            'rules' => $rules,

            // Nothing approved at all is one sentence, and a list of its parts would read as findings.
            'not_on_record' => $said === [] && $rules === [] ? [] : $unsaid,
            'grounding' => match (true) {
                $version instanceof LegalRuleVersion => GroundingGate::decide(
                    $version,
                    $version->sourceVersions->map(static fn ($source): int => (int) $source->id)->values()->all(),
                    false,
                ),
                $said !== [] => self::RESEARCH_ONLY,
                default => GroundingGate::decide(null, [], false),
            },
        ];
    }

    /**
     * @param  array<string, mixed>  $matrix
     * @return array<int, LegalRuleVersion>
     */
    private function versionsCitedIn(array $matrix): array
    {
        $ids = [];

        foreach ($matrix['dimensions'] as $row) {
            foreach ($row['cells'] as $cell) {
                foreach ($cell['rules']['groups'] ?? [] as $group) {
                    $ids = [...$ids, ...array_column($group['lines'], 'rule_version_id')];
                }
            }
        }

        return PlaceTaxRules::versions($ids);
    }
}
