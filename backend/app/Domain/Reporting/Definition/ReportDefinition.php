<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Definition;

use App\Domain\Access\DimensionPermissions;
use App\Domain\Access\MissingPermission;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Business\LedgerDisclosure;
use App\Domain\Intelligence\AnalysisDefinition;
use App\Domain\Intelligence\DimensionRegistry;
use App\Domain\Intelligence\FactSource;
use App\Domain\Intelligence\Grain;
use App\Domain\Intelligence\InvalidAnalyticsQuery;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Intelligence\TaxPresentation;
use App\Domain\Support\ArtifactClass;
use App\Models\User;
use JsonSerializable;

/**
 * One report, declared in full.
 *
 * The brief's rule for the Reports Centre is that the report drives the page: change the
 * report and the filters, the columns, the sort and the view all change with it, without a
 * reload. That only works if a report is a description rather than a screen, so everything
 * the interface needs to redraw itself is a property here — in both languages, because the
 * owner reads Arabic.
 *
 * There are two kinds, and the difference is where the numbers come from.
 *
 * **Analysis** reports are questions for the Business Intelligence engine: a list of metric
 * identifiers and the dimensions they are cut by. They own no arithmetic of their own. This
 * is section 8's rule — one engine, not a calculation per screen — and it is why a figure in
 * a report equals the same figure on the dashboard rather than merely resembling it.
 *
 * **Record** reports list rows of the mirror: an order register, a stock position, a
 * delivery log. There is no aggregation to get wrong, but there are columns a reader may not
 * be allowed to see, so each column declares its own permission.
 *
 * `requires` is what keeps the catalogue honest. A report whose source data is not in the
 * mirror is still listed — hiding it would leave the owner wondering where it went — but it
 * is listed as unavailable, with the reason, and it cannot be run. The brief: *reports with
 * insufficient or unsupported source data must clearly state their availability limitations;
 * do not create fake working reports.*
 */
final class ReportDefinition implements JsonSerializable
{
    public const KIND_ANALYSIS = 'analysis';

    public const KIND_RECORDS = 'records';

    /** How a report may be drawn. The engine ignores it; it is the interface's starting point. */
    public const VISUALISATIONS = ['table', 'bar', 'line', 'area', 'donut'];

    /** What the export engine can write. A report offers the ones that suit it. */
    public const FORMATS = [...self::DATA_FORMATS, self::PACKAGE_FORMAT, ...self::TAXONOMY_FORMATS];

    /** Several tables in one file. Only a package is written as this. */
    public const PACKAGE_FORMAT = 'zip';

    /** Any table can be saved as these, a view somebody built on screen included. */
    public const TABLE_FORMATS = ['csv', 'xlsx', 'pdf'];

    /** Read by a program. The columns are declared, and the file is checked against them. */
    public const PROGRAM_FORMATS = ['xml', 'json'];

    /** What a report whose columns are declared can be saved as. */
    public const DATA_FORMATS = [...self::TABLE_FORMATS, ...self::PROGRAM_FORMATS];

    /** And these only for a filing, because they need every figure to have a name in a taxonomy. */
    public const TAXONOMY_FORMATS = ['xbrl', 'ixbrl'];

    /**
     * @param  list<string>  $metrics  Analysis kind: the figures, by registry identifier.
     * @param  list<string>  $dimensions  Analysis kind: the default grouping.
     * @param  list<string>  $optionalDimensions  Dimensions the reader may add or swap in.
     * @param  list<string>  $filters  Filter identifiers this report offers. A report that cannot
     *                                 honour a filter must not offer it: an ignored filter reads as a filter that found
     *                                 nothing.
     * @param  array<string, list<scalar>>  $fixedFilters  Narrowing the report *is*, rather than
     *                                                     narrowing the reader asked for. "Tax collected from customers" is
     *                                                     the customer side of the tax ledger, and a reader who could widen it
     *                                                     back to both sides would be reading a report whose title no longer
     *                                                     describes it. These are applied on every run, including exports and
     *                                                     scheduled deliveries, and are not offered as chips.
     * @param  list<ReportColumn>  $columns  Record kind: the columns, in order.
     * @param  list<string>  $requires  Availability requirements, resolved by ReportAvailability.
     * @param  list<string>  $formats  Export formats this report can be written to.
     */
    public function __construct(
        public readonly string $id,
        public readonly string $category,
        public readonly string $label,
        public readonly string $labelAr,
        public readonly string $description,
        public readonly string $descriptionAr,
        public readonly string $kind,
        public readonly string $source,
        public readonly string $permission,
        public readonly array $metrics = [],
        public readonly array $dimensions = [],
        public readonly array $optionalDimensions = [],
        public readonly ?string $grain = null,
        public readonly array $filters = [],
        public readonly array $fixedFilters = [],
        public readonly array $columns = [],
        public readonly array $requires = [],
        /*
         * A HINT, not a gate, and now named like one.
         *
         * It was `$sensitivePermission`, a name that states an enforcement it has never
         * performed: nothing reads it to refuse anything. `permits()` does not consult it,
         * `columnsFor()` does not consult it, and `metricsFor()` does not consult it. The one
         * reader is `ExportController::index()`, which publishes it as the boolean
         * `includes_sensitive_columns` so the Reports Centre can warn that a file will have
         * fewer columns than the screen promised.
         *
         * Enforcement lives where it belongs and already works: a record report's sensitive
         * columns each declare their own permission and are filtered out by `columnsFor()`,
         * and an analysis report's figures are filtered by `metricsFor()` through the metric
         * registry. So no figure is exposed today, and the cost was the next report to declare
         * this field and rely on it, plus an auditor reading the catalogue and reasonably
         * concluding that the four reports carrying it are gated on those keys.
         *
         * `ReportPermissionFieldsAreEnforcedTest` holds the rule: a permission-shaped property
         * on this class is either read by `permits()`, `columnsFor()` or `metricsFor()`, or it
         * is named so a reader can see it is informational.
         *
         * The published JSON key is deliberately still `sensitive_permission`: it is part of
         * the contract `tools/screens/fixtures/reports.json` was captured against, and
         * renaming a key is a change to the API rather than to this class's honesty.
         */
        public readonly ?string $sensitiveHint = null,
        public readonly ?string $sort = null,
        public readonly string $direction = 'desc',
        public readonly string $visualisation = 'table',
        public readonly array $formats = self::TABLE_FORMATS,
        public readonly bool $respondsToTaxSwitch = false,
        public readonly bool $respondsToCurrency = true,
        public readonly string $methodology = '',
        public readonly string $methodologyAr = '',
        public readonly ?string $drilldown = null,
        /*
         * A second key the reader must hold as well, for the reports whose subject needs two.
         *
         * Almost every definition needs one: the figures and the act of reading them are the
         * same permission. §27's forecast and simulation keys broke that, because they gate a
         * *kind of statement* rather than a subject — `dashboard.view_forecasts` is "may be told
         * about dates that have not happened", and the figures being projected still need their
         * own key. A route can stack two middlewares and did; a definition could not, so
         * "Revenue outlook" sat on `sales.view` alone and a reader refused the forecast endpoint
         * read the same projection out of the Reports Centre.
         *
         * It is deliberately one extra key and not a list. Two is what the requirement produced,
         * and a list invites a definition to accumulate gates nobody can reason about.
         */
        public readonly ?string $alsoRequires = null,
        /**
         * The segments of the ledger this statement lays open, by `LedgerDisclosure`'s own names.
         *
         * A trial balance shows every account, so its reader has to be somebody who may open every
         * segment. Leaving a segment out of the rows instead would give it away: what is missing is
         * the total less what is shown.
         *
         * @var list<string>
         */
        public readonly array $ledgerSegments = [],
        /** Whether it lists the entries themselves and not only what each account comes to. */
        public readonly bool $listsEntries = false,
        /** What kind of thing the finished file is, printed on it: one of `ArtifactClass`. */
        public readonly string $artifactClass = ArtifactClass::MANAGEMENT_REPORT,
        /**
         * Whether there is nothing to draw up until somebody says which days it covers.
         *
         * A list of orders with no dates is all the orders. A statement with none is a statement of
         * nothing, and one of a period nobody chose would be printed as though it had been asked for.
         */
        public readonly bool $needsPeriod = false,
        /**
         * What opens some of its amounts and not the report: whoever lacks one reads the report without them.
         *
         * @var list<string>
         */
        public readonly array $partsNeed = [],
    ) {}

    /**
     * What every tax report has to say about itself, in both languages.
     *
     * §11 is explicit: *"Do not describe the resulting report as a legally compliant tax return
     * unless it has been independently validated for the specific jurisdiction."* Fourteen
     * reports are filed under `category: 'tax'` and exactly one of them said so — `tax_summary`,
     * in its own methodology — while `docs/v2/TAX.md` and the requirements matrix both asserted
     * the caveat travelled with all fourteen (TAX-01).
     *
     * Written once and appended by `methodologyFor()` rather than pasted into fourteen
     * methodology strings, because fourteen copies of a legal caveat is thirteen chances for one
     * of them to be edited away. A report added to the tax category tomorrow carries it without
     * anybody remembering to.
     *
     * @var array{en: string, ar: string}
     */
    public const TAX_CAVEAT = [
        'en' => 'These are the figures Odoo recorded, not a tax return: nothing here knows which '
            .'input tax your jurisdiction allows you to recover, and none of it has been validated '
            .'against the rules of any jurisdiction.',
        'ar' => 'هذه هي الأرقام التي سجّلها أودو، لا إقراراً ضريبياً: لا شيء هنا يعرف أي ضريبة '
            .'مدخلات تسمح جهتك باستردادها، ولم يُراجَع أيٌّ منها وفق قواعد أي جهة اختصاص.',
    ];

    /**
     * The methodology a reader is shown, which is not always the one that was declared.
     *
     * The single place the tax caveat is attached, so the payload, the PDF, the spreadsheet and
     * the AI's own account of a report cannot disagree about whether it was attached.
     */
    public function methodologyFor(string $locale = 'en'): string
    {
        $declared = $locale === 'ar' ? $this->methodologyAr : $this->methodology;

        if ($this->category !== 'tax') {
            return $declared;
        }

        $caveat = self::TAX_CAVEAT[$locale === 'ar' ? 'ar' : 'en'];

        return trim($declared) === '' ? $caveat : rtrim($declared).' '.$caveat;
    }

    public function isAnalysis(): bool
    {
        return $this->kind === self::KIND_ANALYSIS;
    }

    /** Whether the bucket size should follow the period rather than be fixed. */
    public function autoGrain(): bool
    {
        return $this->grain === 'auto';
    }

    /**
     * The date this report measures on, named so the reader is not left guessing.
     *
     * For an analysis report the fact source decides it — order date, invoice date, payment
     * date — and the registry already knows. A record report declares it in its methodology.
     */
    public function dateBasis(): ?string
    {
        return $this->isAnalysis() && FactSource::valid($this->source)
            ? FactSource::dateBasis($this->source)
            : null;
    }

    /**
     * The report as a question for the engine.
     *
     * The reader's own period and tax presentation win over the declaration; the figures and
     * the grouping come from it. The result is the same structured configuration a saved
     * analysis uses, which is how a report can be opened in the Data Explorer and taken
     * further without changing engine.
     *
     * @throws InvalidAnalyticsQuery
     */
    public function definition(DateRange $range, string $tax = TaxPresentation::EXCLUDING, ?User $user = null): AnalysisDefinition
    {
        if (! $this->isAnalysis()) {
            throw new InvalidAnalyticsQuery('report', "Report '{$this->id}' lists records and is not an engine question.");
        }

        $metrics = $user === null ? $this->metrics : $this->metricsFor($user);
        // A grouping this reader may not see is dropped from the question for the same reason
        // a figure is: the report is a declaration, not something they asked for. Only the
        // groupings the owner's decision allows to be withheld can come out of this list —
        // `permits()` has already refused the report over any other (D4).
        $dimensions = $user === null ? $this->dimensions : $this->dimensionsFor($user);
        $sort = $this->sort ?? ($dimensions === [] ? null : ($metrics[0] ?? null));

        return AnalysisDefinition::fromArray([
            'metrics' => $metrics,
            'dimensions' => $dimensions,
            'filters' => $this->fixedFilters,
            'grain' => $this->autoGrain() ? Grain::suggest($range) : $this->grain,
            'tax' => $this->respondsToTaxSwitch ? $tax : TaxPresentation::EXCLUDING,
            // A sort on a figure this reader may not see would 403 the whole report; it
            // falls back to the first figure they can.
            'sort' => in_array($sort, $metrics, true) || $sort === null || $sort === 'time' || $sort === 'label'
                ? $sort
                : ($metrics[0] ?? null),
            'direction' => $this->direction,
            'range' => $range->preset,
            'start' => $range->start->toDateString(),
            'end' => $range->end->toDateString(),
            'visualisation' => $this->visualisation,
        ]);
    }

    /**
     * The columns this reader is allowed to see, in order.
     *
     * @return list<ReportColumn>
     */
    public function columnsFor(User $user): array
    {
        return array_values(array_filter(
            $this->columns,
            static fn (ReportColumn $column): bool => $column->visibleTo($user),
        ));
    }

    /**
     * The figures this reader may see, in the order the report declares them.
     *
     * A report is a declaration, not a choice the reader made, so a figure their role does
     * not open is left out rather than used to refuse the whole report — the same rule a
     * record report's sensitive columns follow.
     *
     * @return list<string>
     */
    public function metricsFor(User $user): array
    {
        return $user->actsAsOwner()
            ? $this->metrics
            : MetricRegistry::readableBy($user, $this->metrics);
    }

    /** @return non-empty-list<string> the permissions it is declared behind: its own, and the second one some reports name */
    public function declaredBehind(): array
    {
        return array_values(array_filter([$this->permission, $this->alsoRequires]));
    }

    /**
     * Each permission that opens something of it, for whatever is kept of what somebody read in it.
     *
     * @return list<string>
     */
    public function opensWith(): array
    {
        $behind = [...$this->declaredBehind(), ...array_filter(array_map(static fn (ReportColumn $column): ?string => $column->permission, $this->columns))];

        return array_values(array_unique([
            ...array_merge(...array_map(Permissions::figuresNeed(...), $behind)),
            ...$this->journalPermissions(),
            ...$this->partsNeed,
            ...MetricRegistry::permissionsBehind($this->metrics),
            ...DimensionPermissions::behind($this->dimensions),
        ]));
    }

    /**
     * The same for a file of it, which asks for more than the page.
     *
     * @return list<string>
     */
    public function fileOpensWith(): array
    {
        return array_values(array_unique([...$this->opensWith(), ...$this->aFileNeeds()]));
    }

    /** The first permission this reader lacks for running it, so that whatever is read off it can name what it needs. */
    public function whatIsMissing(User $user): ?string
    {
        foreach ($this->declaredBehind() as $permission) {
            if (($lacks = $user->missingForFiguresOf($permission)) !== null) {
                return $lacks;
            }
        }

        $lacks = $user->firstMissing($this->journalPermissions());

        // One whose every figure is closed to somebody is closed to them itself.
        return $lacks !== null || $this->permits($user)
            ? $lacks
            : $user->firstMissing(MetricRegistry::permissionsBehind($this->metrics)) ?? $this->permission;
    }

    /** The permission this reader lacks for a file of it, or null where they may have one. */
    public function whatAFileLacks(User $user): ?string
    {
        return $user->firstMissing($this->aFileNeeds());
    }

    /** @return list<string> */
    private function aFileNeeds(): array
    {
        return [
            ...Permissions::filesNeed($this->declaredBehind()),
            ...($this->laysOpenJournals() ? [Permissions::FINANCE_EXPORT_SENSITIVE_JOURNALS] : []),
        ];
    }

    /**
     * Whether it states accounts that are opened one by one, so that its file costs a permission of its own.
     */
    public function laysOpenJournals(): bool
    {
        return array_intersect([...$this->declaredBehind(), ...$this->journalPermissions()], Permissions::overJournals()) !== [];
    }

    /**
     * What is missing where nothing is but permissions on journals. Such a reader may read everything
     * around this report and is told by name what it takes. Anybody else is not told that it exists.
     *
     * @return list<string>
     */
    public function closedByJournals(User $user): array
    {
        $lacks = array_values(array_filter(
            [...array_merge(...array_map(Permissions::figuresNeed(...), $this->declaredBehind())), ...$this->journalPermissions()],
            static fn (string $permission): bool => ! $user->hasPermission($permission),
        ));

        return array_diff($lacks, Permissions::overJournals()) === [] ? $lacks : [];
    }

    /** @return list<string> */
    private function journalPermissions(): array
    {
        return [
            ...array_values(array_column(array_intersect_key(LedgerDisclosure::segments(), array_flip($this->ledgerSegments)), 'permission')),
            ...($this->listsEntries ? [Permissions::FINANCE_VIEW_JOURNAL_DETAILS] : []),
        ];
    }

    /** Whether this reader may have it as a file, which takes more than running it. */
    public function permitsFile(User $user): bool
    {
        return $this->permits($user) && $this->whatAFileLacks($user) === null;
    }

    /**
     * Whether this reader may run the report at all.
     *
     * The report's own permission opens it. For an analysis report there is a second
     * condition: at least one of its figures must be readable, because a report reduced to
     * no figures at all is not a report with something missing — it is nothing, and
     * offering it would be offering an empty table under a promising name.
     */
    public function permits(User $user): bool
    {
        if (! $user->mayReadFiguresOf($this->permission)) {
            return false;
        }

        if ($this->alsoRequires !== null && ! $user->mayReadFiguresOf($this->alsoRequires)) {
            return false;
        }

        if ($user->firstMissing($this->journalPermissions()) !== null) {
            return false;
        }

        /*
         * And the groupings, now that a grouping is authorised as well as a figure.
         *
         * A figure the reader may not see is dropped from the question — a report is a
         * declaration rather than a choice they made, and the rest of it is still worth
         * answering. A grouping cannot be dropped the same way: `sales_by_customer` without
         * the customer column is one undifferentiated row under a promising name. So the
         * report is not offered at all, which also keeps the catalogue honest: without this,
         * `ReportCatalogue::permitted()` listed four customer reports to a reader holding
         * `reports.view` and `sales.view`, and `AnalyticsQuery` then refused every one of
         * them — a download button that 403s is worse than a report that is not there.
         */
        foreach ($this->dimensions as $dimension) {
            if (DimensionPermissions::permitted($dimension, $user)) {
                continue;
            }

            /*
             * Unless the grouping is one the report survives without, which `counterparty`
             * is by the owner's decision of 2026-12-19 (D4). Then the column is withheld with
             * a reason — `withheldDimensionsFor()` names it, `dimensionsFor()` drops it from
             * the question — and the rest of the report is answered, exactly as a figure the
             * reader may not see is dropped rather than used to refuse the whole thing. The
             * tax reports are documented to carry that column and their figures are the ones
             * a return is filed from; see `DimensionPermissions::WITHHELD_FROM_REPORTS`.
             */
            if (! DimensionPermissions::withheldFromReports($dimension)) {
                return false;
            }
        }

        return ! $this->isAnalysis() || $this->metricsFor($user) !== [];
    }

    /**
     * The declared groupings this reader may see, in the order the report declares them.
     *
     * Everything a withheld grouping touches reads this rather than `$this->dimensions`: the
     * engine question, the column list, the catalogue entry and the exported file. A grouping
     * left in the question would be refused by `AnalyticsQuery` with 403 and take the whole
     * report with it; left in the column list alone it would head an empty column, which
     * `ReportColumn`'s own rule forbids — "a column the reader may not see is dropped from the
     * header as well as from the rows: left in place and blank it would still disclose that
     * the figure exists".
     *
     * @return list<string>
     */
    public function dimensionsFor(User $user): array
    {
        return array_values(array_filter(
            $this->dimensions,
            static fn (string $dimension): bool => DimensionPermissions::permitted($dimension, $user),
        ));
    }

    /**
     * The optional groupings this reader may swap in.
     *
     * Same reasoning as `columnsFor()`: the catalogue must offer what the run endpoint will
     * actually honour. A chip the reader can tap that answers 403 is the download button that
     * 403s, one control along.
     *
     * @return list<string>
     */
    public function optionalDimensionsFor(User $user): array
    {
        return array_values(array_filter(
            $this->optionalDimensions,
            static fn (string $dimension): bool => DimensionPermissions::permitted($dimension, $user),
        ));
    }

    /**
     * The groupings this report would have carried and this reader may not see.
     *
     * Named rather than silently absent, because silence is what the owner's decision was
     * about: a tax report whose counterparty column had simply vanished would read as a report
     * that never had one. The reason code is `Unavailable::NOT_PERMITTED`, which every client
     * already turns into a sentence in both languages, so nothing new has to be translated.
     *
     * @return list<array{id: string, label: string, label_ar: string, reason: string, permission: string}>
     */
    public function withheldDimensionsFor(User $user): array
    {
        $withheld = [];

        foreach ([...$this->dimensions, ...$this->optionalDimensions] as $dimension) {
            if (DimensionPermissions::permitted($dimension, $user)) {
                continue;
            }

            $definition = DimensionRegistry::has($dimension) ? DimensionRegistry::get($dimension) : null;

            $withheld[$dimension] = [
                'id' => $dimension,
                'label' => $definition->label ?? $dimension,
                'label_ar' => $definition->labelAr ?? $dimension,
                'reason' => Unavailable::NOT_PERMITTED,
                'permission' => (string) DimensionPermissions::for($dimension),
            ];
        }

        return array_values($withheld);
    }

    /** @return array<string, mixed> */
    /**
     * The definition as one reader may see it.
     *
     * `jsonSerialize()` publishes the raw `columns` and `metrics` arrays, which is right for a
     * reader with every permission and wrong for anybody else: the catalogue endpoint spread
     * it straight into its response, so a reader without `inventory.view_valuation` was told
     * that `inventory_balances` carries a column called "Value" — in a listing they reach on
     * the default path — while the run endpoint, the file writer and the sort-key list all
     * asked `columnsFor($user)` and left it out.
     *
     * No figure was disclosed either way. The existence and the name of the figure were, and
     * `ReportColumn`'s own docblock states the principle this broke: "a column the reader may
     * not see is dropped from the header as well as from the rows: left in place and blank it
     * would still disclose that the figure exists."
     *
     * So every consumer that has a reader asks this, and `jsonSerialize()` stays what it is —
     * the whole declaration, for a caller that has no reader to filter by.
     *
     * @return array<string, mixed>
     */
    public function toArray(User $user): array
    {
        return [
            ...$this->jsonSerialize(),
            'columns' => $this->columnsFor($user),
            'metrics' => $this->metricsFor($user),
            // And the groupings, for the same reason the figures are filtered here: a
            // grouping this reader may not see is dropped from the question the run endpoint
            // will actually ask, so the catalogue must not name it as a column they will get
            // or a chip they may swap in. `withheld_dimensions` is what keeps that honest
            // rather than silent — a column that simply vanished would read as a report that
            // never carried one (D4, the owner's decision of 2026-12-19).
            'dimensions' => $this->dimensionsFor($user),
            'optional_dimensions' => $this->optionalDimensionsFor($user),
            'withheld_dimensions' => $this->withheldDimensionsFor($user),
            // Offered as a file or not, and if not by which permission, in the words an administrator
            // would look for.
            'file_needs' => MissingPermission::field($this->whatAFileLacks($user), $user),
        ];
    }

    public function jsonSerialize(): array
    {
        return [
            'id' => $this->id,
            'category' => $this->category,
            'label' => $this->label,
            'label_ar' => $this->labelAr,
            'description' => $this->description,
            'description_ar' => $this->descriptionAr,
            'kind' => $this->kind,
            'source' => $this->source,
            'source_description' => $this->isAnalysis() && FactSource::valid($this->source)
                ? FactSource::describe($this->source)
                : null,
            'date_basis' => $this->dateBasis(),
            'metrics' => $this->metrics,
            'dimensions' => $this->dimensions,
            'optional_dimensions' => $this->optionalDimensions,
            'grain' => $this->grain,
            'auto_grain' => $this->autoGrain(),
            'filters' => $this->filters,
            'columns' => $this->columns,
            'permission' => $this->permission,
            'sensitive_permission' => $this->sensitiveHint,
            'also_requires' => $this->alsoRequires,
            'artifact_class' => $this->artifactClass,
            'needs_period' => $this->needsPeriod,
            'sort' => $this->sort,
            'direction' => $this->direction,
            'visualisation' => $this->visualisation,
            'formats' => $this->formats,
            'responds_to_tax' => $this->respondsToTaxSwitch,
            'responds_to_currency' => $this->respondsToCurrency,
            'methodology' => $this->methodologyFor('en'),
            'methodology_ar' => $this->methodologyFor('ar'),
            'drilldown' => $this->drilldown,
            'requires' => $this->requires,
        ];
    }
}
