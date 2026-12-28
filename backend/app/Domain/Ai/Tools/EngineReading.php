<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\WhatWasRead;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\DimensionDefinition;
use App\Domain\Intelligence\DimensionRegistry;
use App\Domain\Intelligence\FactSource;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Intelligence\ResultRow;
use App\Domain\Reporting\FigureStates;
use App\Domain\Support\Redactor;
use Carbon\CarbonImmutable;
use JsonSerializable;
use Throwable;

/**
 * Turning what the engine returns into what a model may read — once, for every tool.
 *
 * `query_metrics` and `run_report` both end up holding the same thing: rows out of
 * `QueryEngine`, value objects that have to become plain data, dimension groupings that have to
 * become citations, and a period written in words the model chose. Writing that twice would be a
 * second primitive over the same figures, which is the mistake V2.1 found in the change
 * calculator and is not worth repeating for the sake of two files that read a little more
 * directly.
 *
 * Nothing here decides anything. It does not choose metrics, it does not check a permission and
 * it does not know which tool called it. Everything that can be refused is refused by the tool,
 * before this is reached.
 */
final class EngineReading
{
    /**
     * Dimensions whose group label is a named record of this business, declared here.
     *
     * A product, a brand, a company, a member of staff or a team is a thing with a name, and
     * the name belongs to the owner's business rather than to the figures. There is no SQL
     * signature that distinguishes `dim_brand.name` from `dim_journal.name`, so these are
     * written down — but they are only *half* the set. The other half is derived below, and
     * `NOT_AN_IDENTITY` is the other side of the same declaration, so the two lists together
     * have to account for every dimension the registry holds. `DimensionIdentityTest` is what
     * makes that an obligation rather than an intention: a dimension in neither list fails the
     * build, and until someone classifies it `identifyingSet()` treats it as an identity. That
     * is the direction this has to fail in. `counterparty` was added to the registry and to two
     * report definitions and to nobody's privacy list, and every customer and supplier the
     * business charges VAT to went out by name for it (P0, Phase C).
     *
     * `customer_group` and `variant` are not registered dimensions today. They stay listed so
     * that registering one is a registration and not also a privacy decision.
     */
    public const NAMED_RECORDS = [
        'ad_set', 'advertisement', 'article', 'brand', 'business', 'came_from', 'campaign', 'company', 'creative', 'customer_group', 'listing', 'plan', 'product', 'project',
        'sales_team', 'salesperson', 'service', 'source', 'stock_place', 'variant',
    ];

    /**
     * Dimensions whose group label names nobody — declared, for the same reason.
     *
     * A status, a currency, a tax code, a billing cycle, an accounting account, a journal or a
     * stock location is a word about the transaction, not about who was on the other side of
     * it. Two of these deserve their reason stated, because they reach a party row and still
     * are not identities: `country` and `city` are read off the partner the fact points at,
     * but what they return is "Kuwait" and "Hawalli". Tokenising those would withhold nothing
     * and would make a geographic breakdown unreadable, so they are declared here rather than
     * swept in by the join they travel on.
     */
    public const NOT_AN_IDENTITY = [
        'account', 'billing_cycle', 'came_by', 'carrier', 'category', 'city', 'connection', 'cost_category', 'cost_known', 'country', 'coupon', 'currency',
        'customer_kind', 'customer_state', 'delivery_status', 'document_type', 'expense_category', 'expiry_window',
        'fiscal_position', 'invoice_status', 'order_status', 'payment_journal',
        'payment_failure', 'payment_method', 'payment_status', 'product_type', 'revenue_category', 'sales_channel', 'stock_location', 'store_category', 'store_channel',
        'subscription_plan', 'subscription_state', 'supplier_country', 'tax', 'tax_category', 'tax_classification',
        'tax_direction', 'tax_group', 'told_kind', 'told_payment', 'told_state', 'transfer_status', 'usage_measure', 'warehouse',
    ];

    /**
     * A label expression that reads a party's own name, whichever dimension carries it.
     *
     * The derived half. `customer`, `counterparty` and `supplier` all label themselves from
     * `dim_partner`/`dim_parent`'s own `display_name` or `name`, or from the `partner_name`
     * the fact row carries, and any dimension added tomorrow that labels itself the same way
     * is an identity whether or not anyone remembers to say so. Matched on the *label*, which
     * is what reaches the payload: a dimension that merely joins `dim_partner` to read an
     * attribute off it — `dim_partner.country_name`, `dim_partner.city` — is not a party.
     */
    private const PARTY_LABEL = '/(?:\bdim_part(?:ner|ent)\.(?:display_name|name)\b)|(?:\bpartner_name\b)/i';

    /** @var list<string>|null Derived once; the registry does not change inside a request. */
    private static ?array $identifying = null;

    /** Five years. A model asking for more is asking for a dump, not an answer. */
    public const MAX_DAYS = 1830;

    /** Engine value objects as plain data. */
    public static function plain(mixed $value): mixed
    {
        if ($value instanceof JsonSerializable) {
            return self::plain($value->jsonSerialize());
        }

        if (is_array($value)) {
            return array_map(static fn (mixed $item): mixed => self::plain($item), $value);
        }

        return $value;
    }

    /**
     * Every dimension in a grouping that names something. Possibly none; possibly all of them.
     *
     * **A set, not a first element.** This returned `[...][0] ?? null` until Phase D, and
     * `walk()` emitted an entity for that one dimension only — so `['product', 'customer']`
     * taught the minimiser the product and sent the customer's trading name out in plain
     * text beside it, under a turn stored as `minimised: true`. The arity was the defect, and
     * it was a second one: a membership defect in the list and an arity defect at its single
     * consultation are not the same bug and neither fix closes the other.
     *
     * @param  list<string>  $dimensions
     * @return list<string> In the order the grouping asked for them.
     */
    public static function identifying(array $dimensions): array
    {
        $identifying = self::identifyingSet();

        return array_values(array_filter(
            $dimensions,
            static fn (string $dimension): bool => in_array($dimension, $identifying, true),
        ));
    }

    /**
     * Which dimensions carry an identity: what is declared, what is derived, and what is
     * neither.
     *
     * The third case is the one that matters. A dimension the registry holds that appears in
     * neither declaration has not been judged by anybody, and the only safe reading of an
     * unjudged label is that it names someone. So it is treated as identifying: the grouping
     * is classified confidential and the label is tokenised. `kindOf()` gives it no record
     * kind, so it is withheld without a citation being invented for it.
     *
     * @return list<string>
     */
    public static function identifyingSet(): array
    {
        if (self::$identifying !== null) {
            return self::$identifying;
        }

        $identifying = self::NAMED_RECORDS;

        foreach (DimensionRegistry::all() as $id => $definition) {
            if (in_array($id, $identifying, true)) {
                // Declared an identity already.
                continue;
            }

            if (self::labelsAParty($definition)) {
                // Derived: it labels its groups with a party's own name.
                $identifying[] = $id;

                continue;
            }

            if (! in_array($id, self::NOT_AN_IDENTITY, true)) {
                // Judged by nobody. Withheld until somebody judges it.
                $identifying[] = $id;
            }
        }

        sort($identifying);

        return self::$identifying = array_values(array_unique($identifying));
    }

    /** Does any fact source label this dimension with a party's own name? */
    public static function labelsAParty(DimensionDefinition $definition): bool
    {
        foreach ($definition->expressions as $expression) {
            if (preg_match(self::PARTY_LABEL, (string) ($expression['label'] ?? '')) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * Which kind of record a dimension's groups are, for the token letter and the citation.
     *
     * `record` rather than `customer` for anything unrecognised. The old default said customer
     * for every dimension it had not heard of, which is how an unclassified dimension would
     * have been cited at `/customers/<its own key>` — a link to whatever customer happens to
     * hold that id. A withheld name with no citation is the honest outcome; a citation built
     * on a guess is not. `Minimiser::KINDS` has no letter for `record`, so it tokenises under
     * its fallback, and `route()` gives it no href.
     */
    public static function kindOf(string $dimension): string
    {
        return match ($dimension) {
            'supplier' => 'supplier',
            'product', 'variant' => 'product',
            'brand' => 'brand',
            'salesperson', 'sales_team' => 'person',
            'company' => 'company',
            'customer', 'customer_group', 'counterparty' => 'customer',
            'business' => 'legal_entity',
            // What a connected source calls its own things. They have no page a link could lead to.
            'ad_set', 'advertisement', 'article', 'came_from', 'campaign', 'creative', 'listing', 'plan', 'project', 'service', 'source', 'stock_place' => 'named',
            default => 'record',
        };
    }

    /**
     * Where a cited record lives in this application, or null when it has no page of its own.
     *
     * Only the kinds with a real detail screen get a link. A brand or a sales team is a
     * grouping, not a record, and a citation that opened a 404 would be worse than one that
     * stayed a label.
     */
    public static function route(string $kind, mixed $id): ?string
    {
        return match ($kind) {
            'customer' => '/customers/'.$id,
            'product' => '/products/'.$id,
            'supplier' => '/suppliers/'.$id,
            default => null,
        };
    }

    /**
     * Walk the engine's rows once: plain data out, identities out with them.
     *
     * Once, because they are a generator. Walking them for the entities and then expecting them
     * to still be there for the payload is how a generator yields nothing the second time.
     *
     * Identity comes from `keys`, which holds the record's own id, and the readable name from
     * `labels`. That is what makes minimisation work by identity rather than by matching strings
     * in finished text, and what makes a citation resolve: the id in a source is the id the
     * engine grouped by.
     *
     * @param  iterable<ResultRow|array<string, mixed>>  $rows  Engine rows, or the comparison
     *                                                          engine's already-paired ones.
     * @param  list<string>  $dimensions  Every identifying dimension in the grouping, from
     *                                    `identifying()`. One entity per identifying dimension
     *                                    per row, not one per row: a row grouped by product and
     *                                    customer holds two names and the minimiser has to be
     *                                    taught both of them.
     * @return array{rows: list<array<string, mixed>>, entities: list<array<string, mixed>>, sources: list<array<string, mixed>>}
     */
    public static function walk(iterable $rows, array $dimensions): array
    {
        $kinds = [];

        foreach ($dimensions as $dimension) {
            $kinds[$dimension] = self::kindOf($dimension);
        }

        $flat = [];
        $entities = [];
        $sources = [];

        foreach ($rows as $row) {
            // The engine yields `ResultRow` objects; the comparison engine yields rows it has
            // already paired into plain arrays of the same four parts.
            $metrics = $row instanceof ResultRow ? $row->metrics : (array) ($row['metrics'] ?? []);
            $bucket = $row instanceof ResultRow ? $row->bucket : ($row['bucket'] ?? null);
            $labels = $row instanceof ResultRow ? $row->labels : (array) ($row['labels'] ?? []);
            $keys = $row instanceof ResultRow ? $row->keys : (array) ($row['keys'] ?? []);

            $plain = ['metrics' => self::plain($metrics)];

            if ($bucket !== null) {
                $plain['period'] = $bucket;
            }

            if ($labels !== []) {
                $plain['group'] = $labels;
            }

            if (! $row instanceof ResultRow && isset($row['present_in'])) {
                // Which of the two periods this group traded in. A group that appears only in
                // the earlier one has not shrunk to zero; it has stopped, and the model must be
                // able to tell those apart.
                $plain['present_in'] = (string) $row['present_in'];
            }

            $flat[] = $plain;

            foreach ($kinds as $dimension => $kind) {
                $id = $keys[$dimension] ?? null;
                $label = $labels[$dimension] ?? null;

                if ($id === null) {
                    /*
                     * No record to cite, and possibly still a name to withhold.
                     *
                     * `keys` and `labels` come off different SQL columns, so a row can carry a
                     * readable name with no key behind it: `customer` labels itself from the
                     * fact's own `partner_name` when the partner row has not been mirrored
                     * yet, and `counterparty` coalesces to the literal 'Unnamed'. Skipping the
                     * row outright — which is what this did — left that name in `group` with
                     * nothing having taught the minimiser about it. It is tokenised under its
                     * own text instead, and no source is built, because there is no record for
                     * a citation to open.
                     */
                    if ($label !== null && trim((string) $label) !== '') {
                        $entities[] = ['kind' => $kind, 'id' => (string) $label, 'name' => (string) $label];
                    }

                    continue;
                }

                $entities[] = ['kind' => $kind, 'id' => $id, 'name' => $label === null ? null : (string) $label];
                // Built here, from the record's own identifier. The model never composes one — and
                // the link is this application's own route, resolved from the kind, so a citation
                // opens the record it names and cannot be made to point anywhere else.
                $sources[] = [
                    'kind' => $kind,
                    'id' => $id,
                    'label' => (string) ($label ?? $id),
                    'href' => self::route((string) $kind, $id),
                ];
            }
        }

        return ['rows' => $flat, 'entities' => $entities, 'sources' => $sources];
    }

    /**
     * One entry per column in `rows`, in the order a table would show them.
     *
     * Labels come from the metric and dimension registries, so the assistant and the Statistics
     * Centre cannot disagree about what a column is called. *"Maintain one authoritative source
     * for metric definitions."*
     *
     * @param  list<string>  $dimensions
     * @param  list<string>  $metrics
     * @return list<array<string, mixed>>
     */
    public static function columns(array $dimensions, array $metrics, bool $hasPeriod): array
    {
        $columns = [];

        if ($hasPeriod) {
            $columns[] = ['key' => 'period', 'kind' => 'period', 'label' => 'Period', 'label_ar' => 'الفترة'];
        }

        foreach ($dimensions as $dimension) {
            if (! DimensionRegistry::has($dimension)) {
                continue;
            }

            $definition = DimensionRegistry::get($dimension);

            $columns[] = [
                'key' => $dimension,
                'kind' => 'dimension',
                'label' => $definition->label,
                'label_ar' => $definition->labelAr,
            ];
        }

        foreach ($metrics as $metric) {
            if (! MetricRegistry::has($metric)) {
                continue;
            }

            $definition = MetricRegistry::get($metric);

            $columns[] = [
                'key' => $metric,
                'kind' => 'metric',
                'label' => $definition->label,
                'label_ar' => $definition->labelAr,
                'value_type' => $definition->valueType,
                'unit' => $definition->unit,
            ];
        }

        return $columns;
    }

    /**
     * What has to be said of figures nobody measured, for the reader and for the model.
     *
     * Each figure brings its state and its reason with it. With nothing more than that, whether the
     * reader hears of them is the model's choice, so they are the tool's own remark too: it is drawn on
     * the answer whatever the model writes.
     *
     * The engine counts what is in the mirror, and a mirror nobody has filled counts to nought. No figure
     * carries that, so it is asked here of the figures the reader named.
     *
     * @param  callable(bool): FigureStates  $states  in Arabic, or in English
     * @param  list<string>  $metrics
     * @param  array{en: string, ar: string}|null  $note  what the tool has to say besides
     * @return array{note: array{en: string, ar: string}|null, direction: string|null, doubted: list<string>}
     */
    public static function remark(callable $states, array $metrics, ?array $note = null): array
    {
        $en = $states(false);
        $unread = self::notRead($metrics);
        $says = array_values(array_filter([$note, $unread]));

        if ($en->notes() !== []) {
            $says[] = ['en' => implode(' ', $en->notes()), 'ar' => implode(' ', $states(true)->notes())];
        }

        $directions = array_filter([
            $unread === null ? null : 'Say so in the same sentence as these figures, and never state a nought among them '
                .'as something that was measured.',
            $en->notes() === [] ? null : 'In the same sentence as such a figure, say that it is an estimate and why. Never state it, '
                .'or a change worked out from it, as something that was measured. Where a figure is missing, say so '
                .'and why, and put no other number in its place.',
        ]);

        return [
            'note' => $says === [] ? null : [
                'en' => implode(' ', array_column($says, 'en')),
                'ar' => implode(' ', array_column($says, 'ar')),
            ],
            'direction' => $directions === [] ? null : implode(' ', $directions),
            'doubted' => $unread === null ? $en->doubted() : $metrics,
        ];
    }

    /**
     * What Odoo has not handed over of the records behind these figures, or null where all of it is here.
     *
     * @param  list<string>  $metrics
     * @return array{en: string, ar: string}|null
     */
    private static function notRead(array $metrics): ?array
    {
        $datasets = array_map(
            static fn (string $id): array => FactSource::syncSteps(MetricRegistry::get($id)->source),
            array_values(array_filter($metrics, MetricRegistry::has(...))),
        );

        return app(WhatWasRead::class)->remark(app(CompanyContext::class)->ids(), array_values(array_unique(array_merge([], ...$datasets))));
    }

    /**
     * The period the model asked for, as a range this application recognises.
     *
     * Named, never substituted. Quietly reading the last thirty days for a period the model
     * called something else produces figures for a period nobody asked about, under prose that
     * names the period the model asked for — and nothing anywhere in the answer says the two
     * differ. A refusal it can correct is the only outcome that keeps the figure and its period
     * the same thing.
     *
     * @param  array<string, mixed>  $arguments
     *
     * @throws ToolRefused
     */
    public static function range(array $arguments, string $default = 'last_30_days'): DateRange
    {
        $preset = Argument::text($arguments, 'range') ?? $default;

        if ($preset !== 'custom') {
            if (! in_array($preset, DateRange::presets(), true)) {
                throw ToolRefused::badArguments(
                    "'".Redactor::string(mb_substr($preset, 0, 60))."' is not a period this system knows. "
                    .'Use one of: '.implode(', ', DateRange::presets()).'; or "custom" with start and end.',
                );
            }

            return DateRange::preset($preset);
        }

        $start = Argument::text($arguments, 'start') ?? '';
        $end = Argument::text($arguments, 'end') ?? '';

        if ($start === '' || $end === '') {
            throw ToolRefused::badArguments('A custom range needs both start and end, as YYYY-MM-DD.');
        }

        // Strictly YYYY-MM-DD. Carbon will happily read "last tuesday" and "today", and a range
        // silently resolved from words the schema never offered is a range nobody chose.
        foreach ([$start, $end] as $date) {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
                throw ToolRefused::badArguments('Dates must be written as YYYY-MM-DD. Received: '.$date);
            }
        }

        try {
            $range = DateRange::of(CarbonImmutable::parse($start), CarbonImmutable::parse($end), 'custom');
        } catch (Throwable) {
            throw ToolRefused::badArguments('Those dates could not be read. Use YYYY-MM-DD.');
        }

        if ($range->days() > self::MAX_DAYS) {
            throw ToolRefused::badArguments('That range is longer than five years. Ask about a narrower period.');
        }

        return $range;
    }
}
