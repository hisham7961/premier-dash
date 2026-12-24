<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools\Definitions;

use App\Domain\Access\ComparedWithOdoo;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Ai\Privacy\Identities;
use App\Domain\Ai\Tools\AiTool;
use App\Domain\Ai\Tools\EngineReading;
use App\Domain\Ai\Tools\OpensMore;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolRefused;
use App\Domain\Ai\Tools\ToolResult;
use App\Domain\Quality\Finding;
use App\Domain\Quality\QualityCenter;
use App\Domain\Quality\QualityRegistry;
use App\Domain\Quality\QualityScope;

/**
 * §30's conditions and the ones added since, so the assistant can answer *"is the imported data complete?"*
 *
 * §41 asks for exactly that question — *"Check whether the sales data imported from Odoo is
 * complete"* — and §30 ends with *"The AI must consume relevant data quality warnings."* Until this
 * tool existed the assistant had `data_freshness`, which answers a different and smaller question:
 * **when** the mirror was last written. A mirror written an hour ago can still be missing a year of
 * product costs, a currency rate, or every tax line on a month of invoices, and an assistant that
 * reports "synchronised 40 minutes ago" to the question above has answered confidently and wrongly.
 *
 * It runs the same `QualityCenter` the Data Quality Center screen runs, over the same
 * `QualityScope`, so the page and the answer cannot disagree. Nothing here contacts Odoo.
 *
 * ## The four states travel, and the unknowns are the point
 *
 * The payload keeps §30's four states apart — confirmed, warnings, unknowns, healthy — and the
 * direction tells the model what each one licenses it to say. The distinction that matters most is
 * the one a model will otherwise collapse: an `unknown` is a condition that could **not be
 * evaluated**, and summarising a report with four unknowns as "the data is clean" is the failure
 * §30's *"Do not convert a failed check into a healthy result"* exists to prevent. So the count
 * travels in the payload, the note states it in both languages, and the direction forbids the
 * summary that leaves it out.
 *
 * ## No score, and no score invented either
 *
 * `methodology.score` is null on purpose and `why_no_score` says why. A model handed every
 * boolean-ish conditions will offer a percentage if nobody stops it, and a percentage over
 * conditions of wildly different consequence is a number nobody can act on. The direction forbids
 * computing one.
 */
final class DataQualityTool implements AiTool, OpensMore
{
    /** Findings sent per state. The ranking is the centre's, so these are the worst ones. */
    private const PER_STATE = 8;

    public function key(): string
    {
        return 'data_quality';
    }

    public function purpose(): string
    {
        return 'Check whether the data imported from the accounting system is complete and usable: '
            .'the measured conditions covering synchronisation completeness, missing models '
            .'and fields, missing historical periods, currency rates, product costs, unresolved '
            .'relationships, duplicate identities, incomplete invoice and order lines, tax data, '
            .'unit conversions, warehouse mappings, stale records, subscription support, skipped '
            .'records, mapper failures, source schema changes and reconciliation discrepancies. '
            .'Each finding names the dataset, the evidence, the figures it affects and whether '
            .'retrying would close it. Use this for "is the data complete / correct / trustworthy"; '
            .'use data_freshness for "how old is it". Confirmed findings, warnings, unknowns and '
            .'healthy checks are separate and must stay separate in the answer.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'checks' => [
                    'type' => 'array',
                    'items' => ['type' => 'string', 'enum' => QualityRegistry::keysOfTheImport()],
                    'description' => 'Narrow to these condition keys. Omit to run every condition. '
                        .'Narrowing changes which conditions were evaluated, so the answer must say '
                        .'that it looked at a subset.',
                ],
            ],
            'required' => [],
            'additionalProperties' => false,
        ];
    }

    public function ceiling(): string
    {
        // Mostly counts and dataset names, and some examples: the products without a cost, the
        // customers entered twice.
        return Classification::CONFIDENTIAL;
    }

    public function permission(): ?string
    {
        // The same permission the Data Quality Center screen is behind. The assistant is not a
        // second door into a page: §27's rule is that hiding a menu is not authorisation, and the
        // converse holds too — authorising a page does not authorise a tool that reads it.
        return Permissions::ADMIN_VIEW_SYNC_HEALTH;
    }

    public function opens(array $arguments): array
    {
        // How much a figure here and in Odoo differ by, which is said to differ without it, and how much of
        // the expenses is of a kind not known.
        return [...ComparedWithOdoo::everyPermission(), Permissions::FINANCE_VIEW_EXPENSES];
    }

    public function run(array $arguments, ToolContext $context): ToolResult
    {
        $companies = $context->companyIds();

        if ($companies === []) {
            throw ToolRefused::noCompanies();
        }

        $only = $this->only($arguments);
        $scope = QualityScope::of($context->user, $companies);

        if ($scope->isEmpty()) {
            throw ToolRefused::noCompanies();
        }

        // The page also lists what the legal records lack. That is told by the legal tools, which hold
        // a reader to the legal permission and an answer to the care taken over legal records.
        $report = QualityCenter::make()->report($scope, $only ?? QualityRegistry::keysOfTheImport());
        $arabic = $context->isArabic();
        $named = array_merge(...array_map(
            static fn (array $findings): array => array_merge([], ...array_map(static fn (Finding $finding): array => $finding->named, array_slice($findings, 0, self::PER_STATE))),
            [$report['confirmed'], $report['warnings'], $report['unknowns']],
        ));

        return new ToolResult(
            data: [
                'conditions_total' => count(QualityRegistry::keysOfTheImport()),
                'conditions_checked' => $report['methodology']['checks_run'],
                'conditions_this_reader_may_not_see' => $report['methodology']['checks_not_permitted'],
                'checks_asked_for' => $only,
                'counts' => $report['counts'],
                'severities' => $report['severities'],
                'confirmed' => $this->findings($report['confirmed'], $arabic),
                'warnings' => $this->findings($report['warnings'], $arabic),
                'could_not_be_evaluated' => $this->findings($report['unknowns'], $arabic),
                'healthy' => array_map(
                    static fn (Finding $finding): string => $finding->check,
                    $report['healthy'],
                ),
                'score' => $report['methodology']['score'],
                'why_no_score' => $arabic
                    ? $report['methodology']['why_no_score']['ar']
                    : $report['methodology']['why_no_score']['en'],
                'findings_per_state_capped_at' => self::PER_STATE,
            ],
            classification: $named === [] ? Classification::INTERNAL : Classification::CONFIDENTIAL,
            // A finding names the company it is about, and a name goes to a model only as a token.
            entities: [...$named, ...Identities::ofCompaniesNumbered($scope->companyIds)],
            sources: $this->citations($named),
            note: $this->note($report, $arabic),
            direction: 'Keep the four states apart. A confirmed finding is a measured defect; a '
                .'warning is correct behaviour reported honestly, such as a field this Odoo does not '
                .'expose; a condition under `could_not_be_evaluated` was not checked at all. Never '
                .'summarise a report containing unknowns as clean, and never add the states '
                .'together into one number. Do not compute a quality percentage or a score — '
                .'`score` is null deliberately and `why_no_score` says why. Where a finding names '
                .'`affected_metrics`, say which figures are affected rather than describing the '
                .'defect in the abstract, and where `retry_available` is true say that re-running '
                .'the named step may close it. If `checks_asked_for` is not empty, say that only '
                .'those conditions were examined.',
        );
    }

    // ------------------------------------------------------------------ helpers

    /**
     * The products it names, each opening its own page. Two customers under one name are no record.
     *
     * @param  list<array{kind: string, id: int|string, name: string}>  $named
     * @return list<array{kind: string, id: int|string, label: string, href: ?string}>
     */
    private function citations(array $named): array
    {
        $sources = [];

        foreach ($named as $one) {
            if ($one['kind'] === 'product') {
                $sources[$one['id']] = ['kind' => 'product', 'id' => $one['id'], 'label' => $one['name'], 'href' => EngineReading::route('product', $one['id'])];
            }
        }

        return array_values($sources);
    }

    /**
     * The condition keys asked for, validated against the registry.
     *
     * @param  array<string, mixed>  $arguments
     * @return list<string>|null
     */
    private function only(array $arguments): ?array
    {
        $asked = $arguments['checks'] ?? null;

        if (! is_array($asked) || $asked === []) {
            return null;
        }

        $keys = QualityRegistry::keysOfTheImport();
        $only = [];

        foreach ($asked as $key) {
            if (! is_string($key) || ! in_array($key, $keys, true)) {
                throw ToolRefused::badArguments(
                    'Unknown data quality condition. The conditions are: '.implode(', ', $keys).'.'
                );
            }

            $only[] = $key;
        }

        return array_values(array_unique($only));
    }

    /**
     * Findings as a model can read them, worst first and capped.
     *
     * The cap is per state rather than overall, so a report with thirty warnings cannot push the
     * one confirmed defect out of the payload.
     *
     * @param  list<Finding>  $findings
     * @return list<array<string, mixed>>
     */
    private function findings(array $findings, bool $arabic): array
    {
        $read = [];

        foreach (array_slice($findings, 0, self::PER_STATE) as $finding) {
            $read[] = [
                'check' => $finding->check,
                'severity' => $finding->severity,
                'dataset' => $finding->dataset,
                'connection' => $finding->connection,
                'company' => $finding->company,
                'finding' => $arabic ? $finding->title['ar'] : $finding->title['en'],
                'detail' => $arabic ? ($finding->detail['ar'] ?? null) : ($finding->detail['en'] ?? null),
                'evidence' => EngineReading::plain($finding->evidence),
                'affected_metrics' => $finding->affectedMetrics,
                'remediation' => $arabic ? $finding->remediation['ar'] : $finding->remediation['en'],
                'retry_available' => $finding->retryAvailable,
                'last_verified_at' => $finding->lastVerifiedAt,
            ];
        }

        return $read;
    }

    /**
     * @param  array<string, mixed>  $report
     * @return array{en: string, ar: string}|null
     */
    private function note(array $report, bool $arabic): ?array
    {
        $unknown = (int) $report['counts']['unknowns'];
        $confirmed = (int) $report['counts']['confirmed'];

        if ($unknown === 0 && $confirmed === 0) {
            return null;
        }

        $parts = ['en' => [], 'ar' => []];

        if ($confirmed > 0) {
            $parts['en'][] = $confirmed.' confirmed data quality '
                .($confirmed === 1 ? 'issue affects' : 'issues affect').' these figures.';
            $parts['ar'][] = $confirmed.' مشكلة جودة بيانات مؤكَّدة تؤثر في هذه الأرقام.';
        }

        // Conditions, not findings. `counts.unknowns` is a count of rows that could not be
        // settled and one condition can report several of them, so saying "N of the 24
        // conditions" off that number can print a figure larger than the catalogue itself.
        $unknownConditions = (int) ($report['methodology']['conditions_unknown'] ?? 0);

        if ($unknownConditions > 0) {
            $parts['en'][] = $unknownConditions.' of the '.$report['methodology']['checks_run']
                .' conditions that ran could not reach a verdict, so this is not a statement that '
                .'nothing else is wrong.';
            $parts['ar'][] = 'تعذّر على '.$unknownConditions.' من حالات الجودة الـ'
                .$report['methodology']['checks_run']
                .' التي جرى فحصها بلوغُ حكم، فليس هذا تصريحاً بأن لا خطأ سواها.';
        }

        return ['en' => implode(' ', $parts['en']), 'ar' => implode(' ', $parts['ar'])];
    }
}
