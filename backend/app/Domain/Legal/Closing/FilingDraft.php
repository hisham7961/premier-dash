<?php

declare(strict_types=1);

namespace App\Domain\Legal\Closing;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Rules\PackVersions;
use App\Domain\Legal\Rules\RuleName;
use App\Domain\Support\ArtifactClass;
use App\Domain\Support\PeriodName;
use App\Models\ClosingPeriod;
use Carbon\CarbonImmutable;

/**
 * A tax position turned into a submission-shaped artefact, or the refusal to turn it into one —
 * V4 §13 R13.15, R13.26, R13.27, and §12 R12.17.
 *
 * ## This is not an exporter and must never become one
 *
 * `ReportWriter` (in `Domain\Reporting`) is the single file writer. This class produces the
 * **content**, in the shape `ReportWriter::write()` takes, and writes no bytes:
 * {@see self::writerPayload()} is the hand-over. `Legal` and `Reporting` may not import each other,
 * so the two meet in `FilingDocuments`, a provider, which the boundary map leaves free to know both.
 *
 * ## A filing refuses rather than reporting a zero
 *
 * This is the property §13 and §35 care about most, and it is why the class exists at all. A
 * submission is a statement to a government. Where a figure the statement needs is unavailable —
 * no approved rule version covers the period, the reader lacks the grant, the mirror's coverage does
 * not reach back that far — the draft is **refused**, with every missing figure named in both
 * languages. It does not substitute nought, it does not omit the line, and it does not fall back to
 * the recorded figure wearing the estimate's name.
 *
 * `Metric::isAvailable()` is false for a **range**, and that is relied on deliberately: a band is not
 * a figure anybody can file, and a draft that printed a band's midpoint would be inventing the
 * number {@see Metric::range()} exists to refuse.
 *
 * ## Recorded and modelled are two columns and are never netted
 *
 * M4's acceptance requires recorded and estimated tax to stay separated, and `TaxPosition` (in
 * `Domain\Legal\Tax`) keeps them apart upstream. The draft carries both, side by side, with the
 * difference as its own line and its own availability. Nothing here adds one into the other, and
 * nothing consolidates across companies or across Odoo connections.
 *
 * ## Every draft is a draft
 *
 * {@see ArtifactClass::DRAFT} is hard-coded. There is no argument that makes this an accepted
 * submission, because an acceptance comes from an authority. It is recorded on a filing, by
 * `FilingSubmissions`, and the database refuses the word on any file without one. §35: a local draft
 * is never submitted or accepted merely because it was exported.
 */
final class FilingDraft
{
    /**
     * The lines a tax filing draft is made of, in the order they are read.
     *
     * Each entry is `[key, label, labelAr, figure key in the tax position, required]`. `required`
     * means the draft is refused when the figure is unavailable; a line that is not required is
     * rendered with its own named reason instead, because it informs the reader without being part
     * of the statement.
     *
     * The required set is the statement itself: what was charged, what was borne, the net of the
     * two, the base they were charged on, and what an approved rule says the tax should have been.
     * A filing missing any one of those is not a filing with a gap, it is not a filing.
     *
     * @var list<array{0: string, 1: string, 2: string, 3: string, 4: bool}>
     */
    private const LINES = [
        ['output_tax_recorded', 'Output tax recorded', 'ضريبة المخرجات المسجَّلة', 'tax_collected', true],
        ['input_tax_recorded', 'Input tax recorded', 'ضريبة المدخلات المسجَّلة', 'tax_paid', true],
        ['net_tax_recorded', 'Net tax recorded', 'صافي الضريبة المسجَّل', 'tax_net', true],
        ['taxable_base_recorded', 'Taxable base recorded', 'الوعاء الخاضع المسجَّل', 'taxable_base', true],
        ['output_tax_modelled', 'Output tax from approved rules', 'ضريبة المخرجات وفق القواعد المعتمدة', 'tax_estimated', true],
        ['sales_base', 'Sales in the period', 'المبيعات خلال الفترة', 'sales_base', false],
        ['base_at_a_decided_rate', 'Sales a rule decided a rate for', 'المبيعات التي قرّرت قاعدة نسبتها', 'base_at_a_decided_rate', false],
        ['base_relieved', 'Sales an approved relief takes the tax off', 'المبيعات التي يرفع عنها إعفاء معتمد الضريبة', 'base_relieved', false],
        ['base_without_a_decided_rate', 'Sales no rule decided a rate for', 'المبيعات التي لم تقرّر قاعدة نسبتها', 'base_without_a_decided_rate', false],
        ['modelled_less_recorded', 'Approved rules less recorded', 'القواعد المعتمدة ناقص المسجَّل', 'estimate_difference', true],
    ];

    /**
     * Those an approved rule works out from each sale. The entries of a company's own books have no
     * sales in them, so a statement of such books is whole without these and says why they are missing.
     */
    private const OF_EACH_SALE = ['output_tax_modelled', 'modelled_less_recorded'];

    /** @return array<string, array{label: string, label_ar: string, figure: string}> what the statement holds, by line */
    public static function lines(): array
    {
        $lines = [];

        foreach (self::LINES as [$key, $label, $labelAr, $figure]) {
            $lines[$key] = ['label' => $label, 'label_ar' => $labelAr, 'figure' => $figure];
        }

        return $lines;
    }

    /**
     * Build the draft, or the refusal.
     *
     * `$position` is `TaxPosition::for()`'s payload, passed in rather than computed here: this class
     * is about what may be published, not about what the figures are, and a draft that recomputed
     * them would be a second answer to one question.
     *
     * `$period` is optional. A draft produced from a closing period carries that period's label and
     * state fingerprint, so a reader months later can tell which close the statement was taken from;
     * a draft produced from a bare date range carries the range and says so. Neither invents the
     * other.
     *
     * `$closingReadiness` is {@see ClosingReadiness::for()}'s payload for `$period`, where the caller
     * has it. It carries the close's *live* state — the fingerprint of the figures as they stand now
     * and whether anything is holding the close — which is what a statement has to name. The period
     * row's own `source_fingerprint` is a different thing: the state a stage was last *requested*
     * against, which is null until somebody asks for a review. Naming that one would leave the
     * artefact's provenance blank on exactly the drafts nobody has reviewed yet.
     *
     * @param  array<string, mixed>  $position
     * @param  array<string, mixed>|null  $closingReadiness
     * @param  bool  $ownBooks  whether it is of the own books of a company that is not on Odoo
     * @return array<string, mixed>
     */
    public function from(
        array $position,
        ?ClosingPeriod $period = null,
        ?CarbonImmutable $generatedAt = null,
        ?array $closingReadiness = null,
        bool $ownBooks = false,
    ): array {
        /** @var array<string, Metric> $figures */
        $figures = $position['figures'];

        $lines = [];
        $refusals = [];

        foreach (self::LINES as [$key, $label, $labelAr, $figureKey, $required]) {
            $metric = $figures[$figureKey] ?? null;
            $required = $required && ! ($ownBooks && in_array($key, self::OF_EACH_SALE, true));

            if (! $metric instanceof Metric) {
                /*
                 * A figure the tax position did not return at all. Treated as a refusal rather than
                 * skipped, because a line absent from a filing reads as a line with nothing in it,
                 * and this is the shape a renamed key would take.
                 */
                $refusals[] = $this->refusal($key, $label, $labelAr, Unavailable::DATA_NOT_AVAILABLE, null, null);

                continue;
            }

            $available = $metric->isAvailable();

            $lines[] = [
                'key' => $key,
                'label' => $label,
                'label_ar' => $labelAr,
                'state' => $metric->state,
                // A decimal string or null. Never nought as a stand-in: `Metric::decimal()` answers
                // null for an unavailable figure and for a range, and that null travels.
                'amount' => $metric->decimal(),
                'currency' => $metric->money()?->currency ?? $position['currency'] ?? null,
                'reason' => $available ? null : self::whyNoAmount($metric)['en'],
                'reason_ar' => $available ? null : self::whyNoAmount($metric)['ar'],
                'required_to_file' => $required,
            ];

            if ($required && ! $available) {
                $described = self::whyNoAmount($metric);

                $refusals[] = $this->refusal(
                    $key,
                    $label,
                    $labelAr,
                    (string) ($metric->reason ?? Unavailable::DATA_NOT_AVAILABLE),
                    $described['en'],
                    $described['ar'],
                );
            }
        }

        return [
            'artifact_class' => ArtifactClass::DRAFT,
            'artifact_class_note' => ArtifactClass::describe(ArtifactClass::DRAFT),
            // The one bit a caller acts on. False means: do not write a file.
            'may_be_exported' => $refusals === [],
            'refused_because' => $refusals,
            'lines' => $lines,
            'provenance' => $this->provenance($position, $period, $generatedAt ?? CarbonImmutable::now(), $closingReadiness),
            'disclaimer' => ClosingReadiness::disclaimer(),
        ];
    }

    /**
     * The draft as `ReportWriter::write()` wants it: a title, headers, rows, and a meta block.
     *
     * Returns null when the draft is refused. That is the whole point — a refusal must not be
     * renderable, because a file that exists is a file somebody will send. The caller that wanted a
     * file gets null and the reasons, and the export is marked failed rather than completed, which
     * is what R13.16's acceptance asks of a file that fails its own validation.
     *
     * Rows are a list of strings, matching the writer's deliberate rule that numbers are written as
     * text so a three-decimal dinar figure survives a spreadsheet's IEEE doubles.
     *
     * @param  array<string, mixed>  $draft  the return of {@see self::from()}
     * @return array{title: string, headers: list<string>, rows: list<list<string>>, meta: array<string, mixed>}|null
     */
    public function writerPayload(array $draft, string $locale = 'en'): ?array
    {
        if ($draft['may_be_exported'] !== true) {
            return null;
        }

        $arabic = $locale === 'ar';

        $headers = $arabic
            ? ['البند', 'الحالة', 'المبلغ', 'العملة']
            : ['Line', 'State', 'Amount', 'Currency'];

        $rows = [];

        /** @var list<array<string, mixed>> $lines */
        $lines = $draft['lines'];

        foreach ($lines as $line) {
            $rows[] = [
                (string) ($arabic ? $line['label_ar'] : $line['label']),
                self::standingOf((string) $line['state'])[$arabic ? 'ar' : 'en'],
                /*
                 * An unavailable line that was not required still reaches the file, and it reaches
                 * it as its reason rather than as an empty cell. An empty cell in a tax filing reads
                 * as nought to every person who has ever opened a spreadsheet.
                 */
                (string) ($line['amount'] ?? ($arabic ? $line['reason_ar'] : $line['reason']) ?? ''),
                (string) ($line['currency'] ?? ''),
            ];
        }

        /** @var array<string, mixed> $provenance */
        $provenance = $draft['provenance'];

        return [
            'title' => $arabic ? 'مسوّدة إقرار ضريبي' : 'Tax filing draft',
            'headers' => $headers,
            'rows' => $rows,
            'meta' => [
                'locale' => $locale,
                'period' => (string) $provenance['period'],
                'companies' => (string) $provenance['entity'],
                'currency' => (string) ($provenance['currency'] ?? ''),
                'generated' => (string) $provenance['generated'],
                'synced' => null,
                // The writer prints these verbatim under the provenance lines, in every format, so
                // the class, the rule versions and the disclaimer survive a file read months later
                // with no screen to go back to.
                'notes' => $this->notes($draft, $arabic),
            ],
        ];
    }

    /**
     * What the figures were computed from, named on the artefact itself.
     *
     * Every approved rule version the modelled figure used, by id, key and rate, and the published
     * pack version each one came out of. Where no rate was in force no pack is named, because none
     * was used. No taxonomy is named either: this statement is a list of figures and is not mapped
     * to anybody's reporting taxonomy, and it says so instead of leaving the field blank.
     *
     * The entity is the **legal entity**, not the Odoo company. `ReportMeta::build()` resolves
     * `Company::displayName()`, which is the ERP's unit; a filing names the legal person that files.
     *
     * @param  array<string, mixed>  $position
     * @param  array<string, mixed>|null  $readiness
     * @return array<string, mixed>
     */
    private function provenance(
        array $position,
        ?ClosingPeriod $period,
        CarbonImmutable $generatedAt,
        ?array $readiness = null,
    ): array {
        /** @var array{from: string, to: string} $span */
        $span = $position['period'];

        /** @var array<string, mixed> $entity */
        $entity = $position['entity'];

        /** @var array<string, mixed> $basis */
        $basis = $position['basis'];

        /** @var list<array<string, mixed>> $rates */
        $rates = $basis['rates_in_force'] ?? [];

        $packs = PackVersions::behind(array_map(
            static fn (array $rate): int => (int) $rate['rule_version_id'],
            $rates,
        ));

        return [
            'period' => $span['from'].' – '.$span['to'],
            'period_from' => $span['from'],
            'period_to' => $span['to'],
            'entity' => (string) $entity['name'],
            'entity_id' => (int) $entity['id'],
            'entity_country' => (string) $entity['country_code'],
            'currency' => $position['currency'] ?? null,
            'generated' => $generatedAt->toIso8601String(),
            // The rule versions the modelled figure was computed from. This is the provenance that
            // makes the figure reproducible, which is what §33 asks of an approved rule version.
            'rules_in_force' => $rates,
            'companies_counted' => $basis['companies_counted'] ?? null,
            'companies_excluded_unverified' => $basis['companies_excluded_unverified'] ?? null,
            'rule_packs' => $packs,
            'rule_pack_version' => PackVersions::named($packs),
            'taxonomy_version' => null,
            'version_note' => $packs === []
                ? 'No published rule pack was used, because no approved rate covers this period.'
                : 'The rates come from the published rule packs named here.',
            'version_note_ar' => $packs === []
                ? 'لم تُستخدم أي حزمة قواعد منشورة، إذ لا نسبة معتمدة تغطي هذه الفترة.'
                : 'النسب مأخوذة من حزم القواعد المنشورة المذكورة هنا.',
            // Printed on every copy except one written in a taxonomy, which names it.
            'taxonomy_note' => 'This statement is not mapped to an official reporting taxonomy.',
            'taxonomy_note_ar' => 'هذا البيان غير مرتبط بأي تصنيف رسمي للتقارير.',
            // Where a close is bound to the draft, which close and which state of it.
            'closing_period' => $period === null ? null : [
                'id' => (int) $period->id,
                'label' => (string) $period->label,
                'name' => PeriodName::of($period, 'en'),
                'name_ar' => PeriodName::of($period, 'ar'),
                'scope' => (string) $period->scope,
                'status' => (string) $period->status,
                // The live state of the close where the caller computed it, falling back to the
                // state a stage was last requested against. Both are honest; the first is the one a
                // statement is actually taken from.
                'source_fingerprint' => $readiness['source_fingerprint'] ?? $period->source_fingerprint,
                /*
                 * Whether anything was holding the close when this draft was taken, named on the
                 * artefact. A filing drawn from a blocked close is not forbidden — an accountant
                 * drafts the return while they are still chasing a bank statement — but a reader six
                 * months later has to be able to tell which it was, and a lifecycle status of
                 * `in_progress` does not say it.
                 */
                'readiness_state' => $readiness['state'] ?? null,
                'held_back_by' => $readiness === null
                    ? null
                    : count((array) ($readiness['holding_the_close'] ?? [])),
            ],
        ];
    }

    /**
     * The lines printed under the provenance block in every rendered format.
     *
     * @param  array<string, mixed>  $draft
     * @return list<string>
     */
    private function notes(array $draft, bool $arabic): array
    {
        /** @var array<string, mixed> $provenance */
        $provenance = $draft['provenance'];

        /** @var array{en: string, ar: string} $classNote */
        $classNote = $draft['artifact_class_note'];

        /** @var array{en: string, ar: string} $disclaimer */
        $disclaimer = $draft['disclaimer'];

        $notes = [
            $arabic ? $classNote['ar'] : $classNote['en'],
            $arabic ? $disclaimer['ar'] : $disclaimer['en'],
            $arabic ? $provenance['version_note_ar'] : $provenance['version_note'],
            $arabic ? $provenance['taxonomy_note_ar'] : $provenance['taxonomy_note'],
        ];

        /** @var list<array<string, mixed>> $packs */
        $packs = $provenance['rule_packs'];

        foreach ($packs as $pack) {
            $notes[] = $arabic
                ? 'حزمة القواعد: '.$pack['title_ar'].'، النسخة '.$pack['version'].' ('.$pack['pack'].')'
                : 'Rule pack: '.$pack['title'].', version '.$pack['version'].' ('.$pack['pack'].')';
        }

        /** @var list<array<string, mixed>> $rules */
        $rules = $provenance['rules_in_force'];

        foreach ($rules as $rule) {
            [$named, $namedAr] = RuleName::of($rule, $rule['rule_version_id']);

            $notes[] = $arabic
                ? 'قاعدة معتمدة: '.$namedAr.'، بنسبة '.$rule['rate'].'%.'
                : 'Approved rule: '.$named.', at '.$rule['rate'].'%.';
        }

        if ($rules === []) {
            $notes[] = $arabic
                ? 'لا نسخة قاعدة معتمدة سارية على هذه الفترة.'
                : 'No approved rule version is in force for this period.';
        }

        /** @var array<string, mixed>|null $closing */
        $closing = $provenance['closing_period'];

        if ($closing !== null) {
            $notes[] = ($arabic ? 'فترة الإقفال: ' : 'Closing period: ')
                .($arabic ? $closing['name_ar'].'، ' : $closing['name'].', ')
                .(ClosingLifecycle::describe((string) $closing['status'])[$arabic ? 1 : 0] ?? '');
        }

        return $notes;
    }

    /** What the state of a figure is called. @return array{en: string, ar: string} */
    private static function standingOf(string $state): array
    {
        return match ($state) {
            Metric::OK => ['en' => 'Recorded', 'ar' => 'مسجَّل'],
            Metric::ESTIMATED => ['en' => 'Estimate', 'ar' => 'تقدير'],
            Metric::RANGE => ['en' => 'Range', 'ar' => 'نطاق'],
            default => ['en' => 'Unavailable', 'ar' => 'غير متاح'],
        };
    }

    /**
     * One refused line.
     *
     * @return array<string, mixed>
     */
    private function refusal(string $key, string $label, string $labelAr, string $reason, ?string $detail, ?string $detailAr): array
    {
        $described = Unavailable::describe($reason, $detail, $detailAr);

        return [
            'line' => $key,
            'label' => $label,
            'label_ar' => $labelAr,
            'reason' => $reason,
            'detail' => $described['en'],
            'detail_ar' => $described['ar'],
        ];
    }

    /**
     * A metric's reason in both languages.
     *
     * A range has no `reason` of its own — it is an available-shaped state that
     * {@see Metric::isAvailable()} reports false for — so it is named explicitly rather than falling
     * through to a null reason, which would publish a refusal with nothing saying why.
     *
     * @return array{en: string, ar: string}
     */
    public static function whyNoAmount(Metric $metric): array
    {
        if ($metric->isRange()) {
            return [
                'en' => 'This figure is a range, not a single amount. A band cannot be filed and '
                    .'neither of its bounds is the figure.',
                'ar' => 'هذا الرقم نطاق لا مبلغ واحد. والنطاق لا يُقدَّم في إقرار، ولا أيٌّ من حديه هو الرقم.',
            ];
        }

        return Unavailable::because($metric);
    }
}
