<script setup>
/*
 * ABC concentration — V3 §32.
 *
 * **The question.** Of all of these, how few carry most of the figure — and which few?
 *
 * **What leads.** The answer in a sentence, with the share class A carries set alone beside it: *"9 of 24 carry
 * 80.47% of what is measured."* A band of five equal boxes led this page before, one per class, and two of them were
 * a bare per-cent sign over a figure the engine deliberately does not state. A class is not a finding; the
 * concentration is.
 *
 * **What moves.**
 *
 * - The five boxes become **one line per class** under the lead — name, how many, what share, what it comes to —
 *   where the figures stand in one column and the two classes outside the share say so in words instead of printing
 *   a unit with nothing in front of it.
 * - The hand-drawn curve becomes **`charts/Bars`, ranked**: the same order, the same figures, each bar carrying its
 *   share, the largest eight at first and the rest behind a press. It is the product's own drawing, so it has the
 *   figure under the pointer, the table for whoever cannot see it, its own states, and a way to the entity's record
 *   where the reader may open one. The cumulative share, which is what made the old drawing a curve, is the column
 *   the table is read down and the figure the finding above states.
 * - The paragraph about what may be classified, and the seven paragraphs about how the classes are drawn, stand
 *   behind one mark each. Every sentence is kept.
 * - The class is a quiet word on the row, not a tinted chip on all twenty-four.
 *
 * A Pareto curve is the chart that most invites a lie, because a plausible-looking one can be drawn over a total that
 * should never have been added up. The engine refuses to classify anything it was unwilling to total — quantities in
 * units that do not convert, amounts with no rate on the transaction's own date, a distinct count whose parts overlap
 * — and this screen's job is to show the refusal as prominently as it would have shown the drawing.
 *
 * The class boundary rule is published rather than implied: an entity belongs to the class the cumulative share stood
 * in *before* it was added, so the one that carries the cumulative past a threshold sits in the class below it.
 * Without that sentence two readers counting class A from the same table get different answers and both think the
 * other cannot read.
 */
import { computed, onMounted, ref, watch } from 'vue';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import DateFilterSheet from '../components/DateFilterSheet.vue';
import Bars from '../components/charts/Bars.vue';
import FigureText from '../components/ui/FigureText.vue';
import NoteMark from '../components/ui/NoteMark.vue';
import LeadArea from '../components/layout/LeadArea.vue';
import Sheet from '../components/layout/Sheet.vue';
import SheetPart from '../components/layout/SheetPart.vue';
import StateBlock from '../components/StateBlock.vue';
import UiSelect from '../components/UiSelect.vue';
import BarField from '../components/frame/BarField.vue';
import { abc as api } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { useFilterStore } from '../stores/filters.js';
import { theUsual } from '../lib/sameForAll.js';
import { useI18n } from '../i18n/index.js';
import { formatPercent } from '../lib/money.js';

const { t, locale } = useI18n();
const filters = useFilterStore();

const filterOpen = ref(false);
const metric = ref('invoiced_total');
const dimension = ref('customer');

const options = useResource((signal) => api.options(signal));
const ranking = useResource((signal) =>
    api.run(
        { metric: metric.value, dimension: dimension.value, ...filters.query, currency: filters.currency ?? undefined },
        signal,
    ),
);

const said = (row, key) => (locale.value === 'ar' ? (row?.[`${key}_ar`] ?? row?.[key]) : row?.[key]);

const metrics = computed(() =>
    (options.data.value?.data?.metrics ?? []).map((row) => ({ value: row.id, label: said(row, 'label') })),
);

const entities = computed(() =>
    (options.data.value?.data?.entities ?? [])
        .filter((row) => row.available !== false)
        .map((row) => ({ value: row.id, label: said(row, 'label') })),
);

const data = computed(() => ranking.data.value?.data ?? null);
const entries = computed(() => data.value?.entries ?? []);
const classes = computed(() => data.value?.classes ?? {});
const catalogue = computed(() => data.value?.class_catalogue ?? []);

/*
 * Only the classes something is actually in.
 *
 * The engine answers with all six every time, so a tidy business with no negative contributors and nothing excluded
 * would read three lines of "0" and "not available". They are not findings. The catalogue behind the mark at the foot
 * still names and defines every class, which is where a reader goes to ask what `negative` would have meant.
 */
const occupied = computed(() =>
    Object.entries(classes.value).filter(([, row]) => Number(row.count ?? 0) > 0),
);

function classLabel(key, row) {
    if (row && (row.label ?? row.label_ar)) return said(row, 'label');
    const found = catalogue.value.find((entry) => entry.class === key);

    return found ? said(found, 'label') : key;
}

/** One line per class: how many, what share of the figure, what it comes to. */
const spread = computed(() => occupied.value.map(([key, row]) => ({
    key,
    label: classLabel(key, row),
    count: row.count,
    /* A class the engine kept out of the denominator has no share, and says so in words rather than as a bare `%`. */
    share: row.share ?? null,
    contribution: row.contribution,
})));

/*
 * The finding. Class A is the few that carry the first share of the figure, so the sentence the page leads with is
 * how few they are, out of how many were ranked, and how much they carry. Where no entity carries a positive share
 * there is no concentration to state, and the page says that instead.
 */
const leading = computed(() => classes.value.a ?? null);
const finding = computed(() => {
    if (!data.value?.available) return null;
    if (!leading.value || Number(leading.value.count ?? 0) === 0) return t('abc.findingNone');

    return t('abc.finding', {
        few: leading.value.count,
        all: data.value.ranked_entities,
        share: formatPercent(leading.value.share, { locale: locale.value }),
    });
});

const leadMetric = computed(() => (leading.value && leading.value.share !== null
    ? { state: 'ok', value: leading.value.share, decimals: 2 }
    : null));

const facts = computed(() => (data.value ? [
    { key: 'in', label: classLabel('a', leading.value), text: leading.value ? String(leading.value.count) : '—' },
    { key: 'carries', label: t('abc.column.contribution'), metric: leading.value?.contribution },
    { key: 'all', label: t('abc.rankedLabel'), text: t('abc.ofAll', { n: data.value.ranked_entities, total: data.value.entities }) },
] : []));

function label(entry) {
    const labels = entry.labels ?? {};

    return labels[dimension.value] ?? Object.values(labels)[0] ?? '—';
}

/** Where the entity's own record is, for the dimensions that have one. An address nobody may open is not a link. */
const RECORD_OF = { customer: 'customers', product: 'products', supplier: 'suppliers' };
const addressOf = (entry) => {
    const place = RECORD_OF[dimension.value];
    const id = entry.keys?.[dimension.value];

    return place && id ? `/${place}/${id}` : null;
};

/*
 * The drawing: the same ranking, as the product's own bars. Shares are the engine's own — a share of the positive
 * contribution — and are passed rather than worked out from the bars, which would make them shares of the eight that
 * are drawn.
 */
/*
 * The class the drawn entities mostly belong to, which is not drawn under their names.
 *
 * The eight largest are nearly all in class A by what the classes mean, so printing the word under eight names in a
 * row says nothing and hides the one that is not. It is said once, under the figure the panel leads with.
 */
const usualClass = computed(() => theUsual(entries.value.slice(0, 8).map((entry) => entry.class)));

const bars = computed(() => entries.value.map((entry) => ({
    key: entry.rank,
    name: label(entry),
    note: entry.class === usualClass.value ? null : said(entry, 'class_label'),
    value: entry.contribution?.value ?? null,
    share: entry.share === null || entry.share === undefined ? null : Number(entry.share) / 100,
    to: addressOf(entry),
})));

const currency = computed(() => data.value?.net_total?.currency ?? null);
const decimals = computed(() => data.value?.net_total?.decimals ?? 3);

/** The table the drawing hands to whoever cannot see it: the page's own, because it carries the cumulative share. */
const table = computed(() => ({
    head: [t('abc.column.rank'), t('abc.column.entity'), t('abc.column.class'), t('abc.column.contribution'), t('abc.column.share'), t('abc.column.cumulative')],
    rows: entries.value.map((entry) => ({
        key: entry.rank,
        cells: [
            String(entry.rank),
            label(entry),
            said(entry, 'class_label'),
            entry.contribution?.value ?? '',
            formatPercent(entry.share, { locale: locale.value }),
            formatPercent(entry.cumulative_share, { locale: locale.value }),
        ],
    })),
}));

function reload() {
    ranking.load();
}

onMounted(async () => {
    await options.load();
    // What was invoiced where it is theirs to read, and otherwise the first figure that is.
    if (metrics.value.length > 0 && !metrics.value.some(({ value }) => value === metric.value)) metric.value = metrics.value[0].value;
    else ranking.load();
});
watch([metric, dimension], reload);
watch(() => filters.analyticsQuery, reload, { deep: true });
</script>

<template>
    <PageBody>
        <PageHeader :title="t('abc.title')" show-range @open-filters="filterOpen = true" />

        <!-- What the ranking is of and what it is grouped by change every figure on the page, so they stand in the row
             where whose figures and which days are asked, and not in a card of their own above the answer. -->
        <BarField :label="t('abc.metricLabel')"><UiSelect v-model="metric" :options="metrics" /></BarField>
        <BarField :label="t('abc.dimensionLabel')"><UiSelect v-model="dimension" :options="entities" /></BarField>

        <StateBlock v-if="ranking.state.value !== 'ready' && ranking.state.value !== 'loading'" :state="ranking.state.value" page @retry="ranking.load()" />

        <template v-else>
            <!--
              The panel is named for what it holds and the figure leads; the sentence the answer allows stands under
              the figure as a reading, never as the heading (SYSTEM.md, 28 December).
            -->
            <LeadArea
                :label="t('abc.leadLabel')"
                :metric="leadMetric"
                kind="percent"
                :statement="data?.available === false ? t('abc.unavailableTitle') : null"
                :facts="data?.available ? facts : []"
            >
                <template v-if="finding" #change><span class="reading">{{ finding }}</span></template>

                <Bars
                    v-if="data?.available"
                    :items="bars"
                    :currency="currency"
                    :decimals="decimals"
                    :label="t('abc.ranked')"
                    :first="8"
                    :table="table"
                    :state="ranking.state.value === 'loading' ? 'loading' : 'ready'"
                    ranked
                    shares
                    bare
                />
            </LeadArea>

            <Sheet>
                <SheetPart :title="t('abc.spread')" beside>
                    <!-- Each class on a line: how many are in it, what share of the figure it carries, and what that
                         comes to. The two classes the engine keeps out of the denominator say so in words. -->
                    <dl class="spread">
                        <div v-for="row in spread" :key="row.key">
                            <dt>
                                {{ row.label }}
                                <span class="spread__count">{{ t('abc.inClass', { n: row.count }) }}</span>
                            </dt>
                            <dd class="figure-column">
                                <span class="spread__share">
                                    <FigureText v-if="row.share !== null" :value="row.share" kind="percent" />
                                    <span v-else class="spread__outside">{{ t('abc.outsideShare') }}</span>
                                </span>
                                <span class="spread__money"><FigureText :metric="row.contribution" /></span>
                            </dd>
                        </div>
                        <div class="spread--leads">
                            <dt>{{ t('abc.total') }}</dt>
                            <dd class="figure-column">
                                <span class="spread__share" />
                                <span class="spread__money"><FigureText :metric="data?.net_total" /></span>
                            </dd>
                        </div>
                    </dl>
                </SheetPart>

                <SheetPart :title="t('abc.boundaryTitle')" beside>
                    <p class="said">{{ said(data?.thresholds, 'boundary') }}</p>
                    <NoteMark :title="t('abc.classesMark')">
                        <p v-for="row in catalogue" :key="row.class">
                            <strong>{{ classLabel(row.class, row) }}</strong>
                            <span class="said">{{ said(row, 'description') }}</span>
                        </p>
                    </NoteMark>
                    <NoteMark :title="t('abc.basisMark')">
                        <p class="said">{{ said(data, 'basis') }}</p>
                        <p v-if="options.data.value?.meta" class="said">{{ said(options.data.value.meta, 'eligibility') }}</p>
                    </NoteMark>
                </SheetPart>

            </Sheet>
        </template>

        <DateFilterSheet :open="filterOpen" @close="filterOpen = false" />
    </PageBody>
</template>

<style scoped>
/* What the figure means, under it: a reading, not a heading. */
.reading { font-size: var(--type-1); color: var(--text-2); }
.spread { display: grid; gap: var(--space-2); margin: 0; }
.spread > div { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: baseline; gap: var(--space-4); }
.spread dt { font-size: var(--type-1); color: var(--text-2); }
.spread dd { display: flex; align-items: baseline; justify-content: flex-end; gap: var(--space-4); margin: 0; font-size: var(--type-2); }
.spread__count { margin-inline-start: var(--space-2); font-size: var(--type-0); color: var(--text-3); }
.spread__share { min-inline-size: 6ch; text-align: end; }
.spread__money { min-inline-size: 12ch; text-align: end; }
.spread__outside { font-size: var(--type-1); color: var(--text-3); }
.spread--leads { padding-block-start: var(--space-2); border-block-start: 1px solid var(--line); }
.spread--leads dt { color: var(--text); }
.said { margin: 0; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-2); }
</style>
