<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools\Definitions;

use App\Domain\Access\Permissions;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Ai\Tools\AiTool;
use App\Domain\Ai\Tools\Argument;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolRefused;
use App\Domain\Ai\Tools\ToolResult;
use App\Domain\Legal\Rules\RulesInForce;
use App\Domain\Legal\Workspace\GroundingGate;
use App\Domain\Legal\Workspace\LegalDisclosure;
use App\Domain\Legal\Workspace\StandingReading;
use App\Models\LegalObligation;
use App\Models\LegalRuleVersion;
use Carbon\CarbonImmutable;

/**
 * "What is this company's legal standing?" — a window onto the legal entity records, not a view.
 *
 * The model does not decide anything here. `StandingReading` reads the registrations,
 * establishments and dated facts the module already serves on its own screens, reaches its own
 * verdict, and this class hands that verdict over with the grounding decision and the disclosure
 * envelope attached. What the model may do is write sentences about it.
 *
 * ## There is no entity argument, and that is the security property
 *
 * The scope is `LegalEntityContext` as the request resolved it. A `legal_entity_id` argument
 * would be an authorisation claim arriving from the model, and §29's rule — *a jurisdiction
 * filter is not an authorisation grant* — applies with more force to an identifier: an Odoo id or
 * an entity id is unique only inside the account that issued it, and a tool that accepted one
 * would be a tool that could be asked for somebody else's company.
 *
 * ## Why the ceiling is confidential whatever the question
 *
 * The rows name legal persons and establishments. `AiTool::ceiling()` requires the declaration to
 * cover every possible call rather than this one, so `confidential` it is, and the minimiser
 * tokenises each entity by id before anything leaves. Under protected mode the names are replaced
 * and the figures travel; the reader gets the names back locally, from a map that never left.
 *
 * ## What is deliberately not in the payload
 *
 * A sensitive fact's value and its count. `StandingReading` carries neither, for any reader —
 * read its docblock for the argument. This tool does not re-add them under a permission check: a
 * permission decides what a reader may see on their own screen, and this payload's destination is
 * a model prompt and a stored tool result.
 */
final class LegalStandingTool implements AiTool
{
    public function __construct(
        private readonly StandingReading $standing,
        private readonly RulesInForce $rules,
    ) {}

    public function key(): string
    {
        return 'legal_standing';
    }

    public function purpose(): string
    {
        return 'Reads this platform\'s record of the legal entities in scope: their registrations '
            .'and licences with validity dates and status, their establishments, and which dated '
            .'fact kinds are on record with what provenance. It also returns the gaps it found — '
            .'a lapsed registration, or a duty the obligation engine determined applies in a '
            .'jurisdiction where no registration is on record — and which jurisdictions have no '
            .'approved rule pack behind them. The verdict is the application\'s, not yours: '
            .'report it as given. There is no compliant verdict and you may not write one. '
            .'"unknown" means this platform cannot see whether the entity is in order, which is '
            .'not the same as saying it is. A sensitive party — shareholder, beneficial owner, '
            .'director, bank, accounting source, advisor — is reported as on record with no value '
            .'and no count; say it is held and not shown, and never guess at it.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'as_of' => [
                    'type' => 'string',
                    'description' => 'The date to read standing as of, as YYYY-MM-DD. Defaults to '
                        .'today. A past date reads the registrations and facts that were in force '
                        .'then.',
                ],
            ],
            'required' => [],
            'additionalProperties' => false,
        ];
    }

    public function ceiling(): string
    {
        return Classification::CONFIDENTIAL;
    }

    public function permission(): ?string
    {
        // `legal.view` and nothing more. The sensitive-party and financial-exposure keys are not
        // required here because this tool returns neither: asking for a permission a payload does
        // not need would narrow who can ask the question without protecting anything.
        return Permissions::LEGAL_VIEW;
    }

    public function run(array $arguments, ToolContext $context): ToolResult
    {
        $asOf = $this->asOf($arguments);

        $reading = $this->standing->read($asOf);
        $version = $this->governingVersion($reading);
        $governs = $version instanceof LegalRuleVersion && $this->rules->governs($version, $reading['as_of']);

        /*
         * The grounding decision, for the same reason the figure check exists.
         *
         * A standing answer is a claim about what is required of a company. R27.17 forbids making
         * one definitively without an approved rule version and a cited source behind it, and the
         * rule version behind *standing* is whichever pack covers the entity's jurisdictions — so
         * when any jurisdiction is uncovered, there is no version to cite and the verdict refuses
         * rather than reporting an empty gap list as a clean bill.
         */
        $grounding = GroundingGate::decide(
            $version,
            self::citedSources($version),
            (bool) $reading['evidence_complete'],
            $governs,
        );

        $arabic = $context->isArabic();

        $disclosure = new LegalDisclosure(
            evidence: $this->citations($reading),
            sourceVersion: self::sourceVersion($version, $governs),
            assumptions: [[
                'en' => 'Standing is read as of '.$reading['as_of'].' from the registrations, '
                    .'establishments and dated facts in force on that date.',
                'ar' => 'يُقرأ الموقف بتاريخ '.$reading['as_of'].' من التسجيلات والمنشآت والوقائع '
                    .'المؤرَّخة السارية في ذلك التاريخ.',
            ]],
            applicabilityBasis: [
                'en' => 'The legal entities this reader\'s own scope resolves to, and the '
                    .'jurisdictions their entity record, establishments and registrations name.',
                'ar' => 'الكيانات القانونية التي ينتهي إليها نطاق هذا القارئ، والولايات القضائية '
                    .'التي يسمّيها سجل الكيان ومنشآته وتسجيلاته.',
            ],
            freshness: [
                'law_as_of' => $reading['as_of'],
                'data_as_of' => $reading['as_of'],
            ],
            uncertainty: $grounding['said'],
            missingPrerequisite: $reading['coverage_unknown'] === [] ? null : [
                'en' => 'One or more jurisdictions in scope have no approved rule pack, so no '
                    .'position is stated for them.',
                'ar' => 'ولاية قضائية أو أكثر ضمن النطاق بلا حزمة قواعد معتمدة، فلا يُقرَّر موقف '
                    .'بشأنها.',
            ],
        );

        return new ToolResult(
            data: [
                'as_of' => $reading['as_of'],
                'verdict' => $reading['verdict'],
                'verdict_reason' => $reading['reason'],
                'grounding' => [
                    'state' => $grounding['state'],
                    'reason' => $grounding['reason'],
                    'why' => $arabic ? $grounding['said']['ar'] : $grounding['said']['en'],
                ],
                'columns' => $this->columns(),
                'rows' => $this->rows($reading, $arabic),
                'findings' => $reading['gaps'],
                'coverage_unknown' => $reading['coverage_unknown'],
                'entities' => $reading['entities'],
                'disclosure' => $disclosure->toArray(),
            ],
            classification: Classification::CONFIDENTIAL,
            entities: $this->identities($reading),
            sources: $this->citations($reading),
            note: LegalDisclosure::statement(),
            direction: 'Carry the disclosure fields and the standing statement into your answer. '
                .'Do not state that anything is required, permitted, compliant or due unless '
                .'grounding.state is "grounded"; where it is not, say what is missing in the words '
                .'the payload gives you.',
        );
    }

    /**
     * The as-of date, refused by name rather than defaulted on a bad one.
     *
     * `EngineReading::range()` sets the house convention here: an unrecognised period is refused
     * instead of being quietly replaced with a default, because a model that asked about 2024 and
     * was answered about today has been answered about the wrong thing without being told.
     *
     * @param  array<string, mixed>  $arguments
     */
    private function asOf(array $arguments): ?CarbonImmutable
    {
        $raw = Argument::text($arguments, 'as_of');

        if ($raw === null) {
            return null;
        }

        if (preg_match('/^\\d{4}-\\d{2}-\\d{2}$/', $raw) !== 1) {
            throw ToolRefused::badArguments('as_of must be a date as YYYY-MM-DD; received: '.$raw.'.');
        }

        try {
            return CarbonImmutable::createFromFormat('!Y-m-d', $raw);
        } catch (\Throwable) {
            throw ToolRefused::badArguments('as_of is not a date that exists: '.$raw.'.');
        }
    }

    /** @return list<array<string, mixed>> */
    private function columns(): array
    {
        return [
            ['key' => 'entity', 'label' => 'Legal entity', 'label_ar' => 'الكيان القانوني', 'kind' => 'dimension'],
            ['key' => 'standing', 'label' => 'Standing', 'label_ar' => 'الموقف', 'kind' => 'dimension'],
            ['key' => 'registrations', 'label' => 'Registrations', 'label_ar' => 'التسجيلات', 'kind' => 'metric'],
            ['key' => 'lapsed', 'label' => 'Lapsed', 'label_ar' => 'منقضية', 'kind' => 'metric'],
        ];
    }

    /**
     * @param  array<string, mixed>  $reading
     * @return list<array<string, mixed>>
     */
    private function rows(array $reading, bool $arabic): array
    {
        $rows = [];

        foreach ((array) $reading['entities'] as $entity) {
            $registrations = (array) ($entity['registrations'] ?? []);
            $lapsed = array_filter($registrations, static fn (array $one): bool => ($one['lapsed'] ?? false) === true);

            $uncovered = array_filter(
                (array) $reading['coverage_unknown'],
                static fn (array $one): bool => ($one['legal_entity_id'] ?? null) === ($entity['legal_entity_id'] ?? null),
            );

            // Per entity rather than from the overall verdict: a group answer that reported one
            // entity's uncovered jurisdiction as the whole group's standing would be presenting
            // one entity's fact as another's, which R27.5 forbids by name.
            $standing = match (true) {
                $uncovered !== [] => $arabic ? 'غير معلوم' : 'unknown',
                $lapsed !== [] => $arabic ? 'بنود مفتوحة' : 'open items',
                default => $arabic ? 'لا بنود مفتوحة مسجَّلة' : 'no open items on record',
            };

            $rows[] = [
                'group' => [
                    'entity' => (string) ($entity['name'] ?? ''),
                    'standing' => $standing,
                ],
                'metrics' => [
                    'registrations' => ['value' => (string) count($registrations), 'state' => 'ok'],
                    'lapsed' => ['value' => (string) count($lapsed), 'state' => 'ok'],
                ],
            ];
        }

        return $rows;
    }

    /**
     * The citations, built here from record ids.
     *
     * @param  array<string, mixed>  $reading
     * @return list<array{kind: string, id: int|string, label: string}>
     */
    private function citations(array $reading): array
    {
        $out = [];

        foreach ((array) $reading['entities'] as $entity) {
            $out[] = [
                'kind' => 'legal_entity',
                'id' => (int) ($entity['legal_entity_id'] ?? 0),
                'label' => (string) ($entity['name'] ?? ''),
            ];
        }

        return $out;
    }

    /**
     * What the minimiser must learn before any of this leaves.
     *
     * Same records as the citations: the tool knows which id each name belongs to, which is what
     * makes tokenising exact rather than a regex over finished text.
     *
     * @param  array<string, mixed>  $reading
     * @return list<array{kind: string, id: int|string, name: ?string}>
     */
    private function identities(array $reading): array
    {
        $out = [];

        foreach ((array) $reading['entities'] as $entity) {
            $out[] = [
                'kind' => 'legal_entity',
                'id' => (int) ($entity['legal_entity_id'] ?? 0),
                'name' => (string) ($entity['name'] ?? ''),
            ];
        }

        return $out;
    }

    /**
     * The rule version a standing claim would rest on, or null when there is none.
     *
     * Null whenever any jurisdiction in scope is uncovered: a standing answer is about the whole
     * of what is required, so one uncovered jurisdiction means the answer cannot be grounded even
     * if every other pack is in force. `GroundingGate` turns that into a named refusal.
     *
     * @param  array<string, mixed>  $reading
     */
    private function governingVersion(array $reading): ?LegalRuleVersion
    {
        if ($reading['coverage_unknown'] !== [] || $reading['entities'] === []) {
            return null;
        }

        $obligations = LegalObligation::query()
            ->whereIn('legal_entity_id', array_map(
                static fn (array $entity): int => (int) ($entity['legal_entity_id'] ?? 0),
                (array) $reading['entities'],
            ))
            ->whereNotNull('determined_rule_version_id')
            ->orderByDesc('determined_at')
            ->first();

        return $obligations?->determinedByVersion;
    }

    /** @return list<int> */
    private static function citedSources(?LegalRuleVersion $version): array
    {
        return $version === null
            ? []
            : array_map(static fn ($source): int => (int) $source->id, $version->sourceVersions()->get()->all());
    }

    /** @return array<string, mixed>|null */
    private static function sourceVersion(?LegalRuleVersion $version, bool $governs): ?array
    {
        if ($version === null) {
            return null;
        }

        return [
            'rule' => (string) ($version->rule?->key ?? ''),
            'version_id' => (int) $version->id,
            // The answer a reader needs. The registry's own word for a version whose replacement is
            // approved and starts later is `superseded`, and it is still the law until then.
            'status' => $governs ? 'in_force' : (string) $version->status,
            'in_force_from' => $version->effective_from?->toDateString(),
            'in_force_to' => $version->effective_to?->toDateString(),
            'sources' => array_map(
                static fn (int $id): string => 'legal_source_version:'.$id,
                self::citedSources($version),
            ),
        ];
    }
}
