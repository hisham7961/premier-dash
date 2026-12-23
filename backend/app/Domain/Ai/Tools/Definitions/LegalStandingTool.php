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
use App\Domain\Legal\Rules\RulesInForce;
use App\Domain\Legal\Tax\RegistrationDisclosure;
use App\Domain\Legal\Workspace\GroundingGate;
use App\Domain\Legal\Workspace\LegalDisclosure;
use App\Domain\Legal\Workspace\StandingReading;
use App\Domain\Support\PeriodName;
use App\Models\LegalEntity;
use App\Models\LegalObligation;
use App\Models\LegalRuleVersion;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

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
final class LegalStandingTool implements AiTool, OpensMore
{
    private const SHORTEST_NUMBER = 5;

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
            .'and no count; say it is held and not shown, and never guess at it. A registration '
            .'with a tax authority the reader may not see is listed as one, with the permission it '
            .'takes: say that, and never which tax it is for.';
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

    public function opens(array $arguments): array
    {
        // Which tax a registration is for. Without it the answer says only that there is one.
        return [Permissions::TAX_VIEW_REGISTRATIONS];
    }

    public function run(array $arguments, ToolContext $context): ToolResult
    {
        LegalGround::oneOrTogether();
        $day = LegalGround::day($arguments, 'as_of');
        $reading = $this->standing->read($day === null ? null : CarbonImmutable::parse($day), RegistrationDisclosure::visibleTo($context->user));
        $arabic = $context->isArabic();
        $entities = LegalEntity::query()->whereKey(array_column($reading['entities'], 'legal_entity_id'))->orderBy('id')->get()->keyBy('id');
        $versions = $this->versionsBehind($reading);

        // A standing answer says what is required of a company, so it may be stated only from approved
        // rule versions with their sources. While a jurisdiction in scope is uncovered there is none to
        // cite for the whole of it, and an empty list of gaps must not read as a clean bill.
        $grounding = $reading['coverage_unknown'] === []
            ? LegalGround::decide($versions, $reading['as_of'], (bool) $reading['evidence_complete'], $this->rules)
            : GroundingGate::decide(null, [], false);
        $reading['entities'] = array_map(self::withoutShortNumbers(...), $reading['entities']);
        $named = $this->named($reading['entities']);
        $citations = [
            ...$entities->map(static fn (LegalEntity $entity): array => LegalGround::citeEntity($entity, $arabic))->values()->all(),
            ...$named,
            ...LegalGround::citeRules($versions, $arabic),
        ];

        $disclosure = LegalGround::disclosure(
            evidence: $citations,
            versions: $reading['coverage_unknown'] === [] ? $versions : [],
            grounding: $grounding,
            basis: [
                'en' => 'The legal entities you reach, and the jurisdictions their records, establishments and registrations name.',
                'ar' => 'الكيانات القانونية التي تصل إليها، والولايات القضائية الواردة في سجلاتها ومنشآتها وتسجيلاتها.',
            ],
            lawAsOf: $reading['as_of'],
            dataAsOf: $reading['as_of'],
            assumptions: [[
                'en' => 'Standing is read as of '.PeriodName::day($reading['as_of'], 'en').' from the registrations, establishments and dated facts in force on that day.',
                'ar' => 'يُقرأ الموقف بتاريخ '.PeriodName::day($reading['as_of'], 'ar').' من التسجيلات والمنشآت والوقائع المؤرَّخة السارية في ذلك اليوم.',
            ]],
            missing: $reading['coverage_unknown'] === [] ? null : [
                'en' => 'One or more jurisdictions in scope have no approved rule pack, so no position is stated for them.',
                'ar' => 'ولاية قضائية أو أكثر ضمن النطاق بلا حزمة قواعد معتمدة، فلا يُقرَّر موقف بشأنها.',
            ],
            rules: $this->rules,
        );

        return new ToolResult(
            data: [
                'as_of' => $reading['as_of'],
                'verdict' => $reading['verdict'],
                'verdict_reason' => $reading['reason'],
                'grounding' => LegalGround::told($grounding, $arabic),
                'columns' => $this->columns(),
                'rows' => $this->rows($reading, $entities, $arabic),
                'findings' => $reading['gaps'],
                'coverage_unknown' => $reading['coverage_unknown'],
                'entities' => $reading['entities'],
                'disclosure' => $disclosure->toArray(),
            ],
            classification: Classification::CONFIDENTIAL,
            entities: [
                ...array_map(static fn (array $one): array => ['kind' => $one['kind'], 'id' => $one['id'], 'name' => $one['label']], $named),
                // Last, so that a branch called as its company is told as the company.
                ...LegalGround::identities($entities, $arabic),
            ],
            sources: $citations,
            note: LegalDisclosure::statement(),
            direction: 'Carry the disclosure fields and the standing statement into your answer. '
                .'Do not state that anything is required, permitted, compliant or due unless '
                .'grounding.state is "grounded"; where it is not, say what is missing in the words '
                .'the payload gives you.',
        );
    }

    /**
     * The registrations with their numbers and the branches, each as a record that can be cited.
     *
     * Cited, because a later turn of the conversation takes from the citations what it may not send in
     * plain text, and a number the answer repeated would leave with it.
     *
     * @param  list<array<string, mixed>>  $entities
     * @return list<array{kind: string, id: int, label: string, href: ?string, legal_entity_id: ?int}>
     */
    private function named(array $entities): array
    {
        $out = [];

        foreach ($entities as $entity) {
            $of = (int) $entity['legal_entity_id'];
            $page = ['href' => LegalGround::cite('legal_entity', $of, '', $of)['href']];

            foreach ($entity['registrations'] as $one) {
                if (($one['number'] ?? null) !== null) {
                    $out[] = [...LegalGround::cite('registration', $one['registration_id'], $one['number'], $of), ...$page];
                }
            }

            foreach ($entity['establishments'] as $one) {
                $out[] = [...LegalGround::cite('establishment', $one['establishment_id'], $one['name'], $of), ...$page];
            }
        }

        return $out;
    }

    /**
     * A number of a few digits is also in dates and counts, so no reference can safely take its place.
     * It is said to be on record and is read on the page of the company.
     *
     * @param  array<string, mixed>  $entity
     * @return array<string, mixed>
     */
    private static function withoutShortNumbers(array $entity): array
    {
        foreach ($entity['registrations'] as $i => $one) {
            if (($one['number'] ?? null) !== null && mb_strlen($one['number']) < self::SHORTEST_NUMBER) {
                $entity['registrations'][$i] = ['number' => null, 'number_is' => 'On record, and too short to be given here. It is on the page of the company.'] + $one;
            }
        }

        return $entity;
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
     * @param  Collection<int, LegalEntity>  $entities
     * @return list<array<string, mixed>>
     */
    private function rows(array $reading, Collection $entities, bool $arabic): array
    {
        $rows = [];

        foreach ((array) $reading['entities'] as $entity) {
            $registrations = (array) ($entity['registrations'] ?? []);
            $lapsed = array_filter($registrations, static fn (array $one): bool => ($one['lapsed'] ?? false) === true);

            $of = static fn (string $list): array => array_filter(
                (array) $reading[$list],
                static fn (array $one): bool => ($one['legal_entity_id'] ?? null) === ($entity['legal_entity_id'] ?? null),
            );
            $uncovered = $of('coverage_unknown');

            // Per entity rather than from the overall verdict: a group answer that reported one
            // entity's uncovered jurisdiction as the whole group's standing would be presenting
            // one entity's fact as another's, which R27.5 forbids by name.
            $standing = match (true) {
                $uncovered !== [] => $arabic ? 'غير معلوم' : 'unknown',
                $of('gaps') !== [] => $arabic ? 'بنود مفتوحة' : 'open items',
                default => $arabic ? 'لا بنود مفتوحة مسجَّلة' : 'no open items on record',
            };

            $rows[] = [
                'group' => [
                    'entity' => $entities->get((int) $entity['legal_entity_id'])?->displayName($arabic ? 'ar' : 'en') ?? (string) $entity['name'],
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
     * Every rule version the entities' duties were worked out from.
     *
     * @param  array<string, mixed>  $reading
     * @return Collection<int, LegalRuleVersion>
     */
    private function versionsBehind(array $reading): Collection
    {
        return LegalGround::versions(LegalObligation::query()
            ->whereIn('legal_entity_id', array_column($reading['entities'], 'legal_entity_id'))
            ->whereNotNull('determined_rule_version_id')
            ->distinct()->pluck('determined_rule_version_id'));
    }
}
