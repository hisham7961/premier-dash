<script setup>
/*
 * ABC concentration — V3 §32.
 *
 * **The question.** Of all of these, how few carry most of the figure — and which few?
 *
 * **What leads.** How few carry how much, in one drawing: everybody that was ranked stands above, the whole of the
 * figure below, and each class is a band between the two (`abc/FewAndMuch`). Beside it stands the one that carries most.
 *
 * Under them the ranking itself, each bar with its share, the largest eight at first; the classes with what they come to,
 * where the two outside the share say so in words; and how the classes are drawn, behind one mark each. The cumulative
 * share is a column of the table of the ranking. The class is a quiet word on the row, where it is not the usual one.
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
import NoteLine from '../components/ui/NoteLine.vue';
import NoteMark from '../components/ui/NoteMark.vue';
import FewAndMuch from '../components/abc/FewAndMuch.vue';
import Gripping from '../components/layout/Gripping.vue';
import OpenableLink from '../components/legal/OpenableLink.vue';
import PageComing from '../components/layout/PageComing.vue';
import Piece from '../components/layout/Piece.vue';
import Tile from '../components/layout/Tile.vue';
import TileGrid from '../components/layout/TileGrid.vue';
import UiSelect from '../components/UiSelect.vue';
import BarField from '../components/frame/BarField.vue';
import { abc as api } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { useFilterStore } from '../stores/filters.js';
import { theUsual } from '../lib/sameForAll.js';
import { whyMissing } from '../lib/figureNotes.js';
import { useI18n } from '../i18n/index.js';
import { formatNumber } from '../lib/format.js';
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
 * how few they are out of how many were ranked; how much they carry is the figure it stands under. Where no entity carries a positive share
 * there is no concentration to state, and the page says that instead.
 */
const leading = computed(() => classes.value.a ?? null);
const finding = computed(() => {
    if (!data.value?.available) return null;
    if (!leading.value || Number(leading.value.count ?? 0) === 0) return t('abc.findingNone');

    return t('abc.few', { few: leading.value.count, all: data.value.ranked_entities });
});

const leadMetric = computed(() => (leading.value && leading.value.share !== null
    ? { state: 'ok', value: leading.value.share, decimals: 2 }
    : null));

/** Why what a class or the whole brought is not known, each reason once. */
const spreadSays = computed(() => whyMissing([...spread.value.map(({ label: name, contribution }) => ({ label: name, metric: contribution })), { label: t('abc.total'), metric: data.value?.net_total }], { t, locale: locale.value }));

/** The classes that have a share of the whole, for the drawing. */
const drawn = computed(() => spread.value.filter(({ share }) => share !== null).map((row) => ({ key: row.key, name: row.label, count: row.count, share: row.share, say: formatPercent(row.share, { locale: locale.value }) })));
const nameOf = (list, value) => list.find((one) => one.value === value)?.label ?? '';
const scope = computed(() => (data.value?.available ? t('abc.ofAll', { n: data.value.ranked_entities, total: data.value.entities }) : null));
/** The one that carries most. */
const top = computed(() => (data.value?.available ? entries.value.find((entry) => entry.share !== null && entry.share !== undefined) ?? null : null));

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

/** Every class keeps the hue it has in the lead; what stands outside the classes has the quiet one. */
const HUE_OF = { a: 'violet', b: 'teal' };

/** What contributed nothing or could not be measured has no place in the order. */
const keyOf = (entry) => entry.rank ?? `out ${label(entry)}`;
const bars = computed(() => entries.value.map((entry) => ({
    key: keyOf(entry),
    rank: entry.rank === null || entry.rank === undefined ? null : formatNumber(entry.rank, { locale: locale.value }),
    colour: HUE_OF[entry.class] ?? 'graphite',
    name: label(entry),
    note: entry.class === usualClass.value ? null : said(entry, 'class_label'),
    value: entry.contribution?.value ?? null,
    share: entry.share === null || entry.share === undefined ? null : Number(entry.share) / 100,
    to: addressOf(entry),
})));

const currency = computed(() => data.value?.net_total?.currency ?? null);
const decimals = computed(() => data.value?.net_total?.decimals ?? 3);

/** The same ranking as a table, by the button under the bars and always for whoever cannot see them: the page's own, because it carries the class and the cumulative share. */
const table = computed(() => ({
    head: [t('abc.column.rank'), t('abc.column.entity'), t('abc.column.class'), currency.value ? `${t('abc.column.contribution')} (${currency.value})` : t('abc.column.contribution'), t('abc.column.share'), t('abc.column.cumulative')],
    rows: entries.value.map((entry) => ({
        key: keyOf(entry),
        cells: [
            entry.rank === null || entry.rank === undefined ? '—' : formatNumber(entry.rank, { locale: locale.value }),
            label(entry),
            said(entry, 'class_label'),
            formatNumber(entry.contribution?.value ?? null, { locale: locale.value, decimals: decimals.value }),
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
        <PageHeader :title="t('abc.title')" :purpose="t('abc.subtitle')" show-range @open-filters="filterOpen = true" />

        <!-- What the ranking is of and what it is grouped by change every figure on the page, so they stand in the row
             where whose figures and which days are asked, and not in a card of their own above the answer. -->
        <BarField :label="t('abc.metricLabel')"><UiSelect v-model="metric" :options="metrics" /></BarField>
        <BarField :label="t('abc.dimensionLabel')"><UiSelect v-model="dimension" :options="entities" /></BarField>

        <PageComing v-if="ranking.blocked.value || (ranking.state.value === 'loading' && !data)" :state="ranking.state.value" :rows="[150, 300]" @retry="ranking.load()" />

        <template v-else-if="data && data.available === false">
            <Tile rank="lead" :title="t('abc.leadLabel')"><p class="said said--big">{{ t('abc.unavailableTitle') }}</p><p v-if="said(data, 'reason')" class="said">{{ said(data, 'reason') }}</p><p v-if="options.data.value?.meta" class="said">{{ said(options.data.value.meta, 'eligibility') }}</p></Tile>
        </template>

        <template v-else-if="data">
            <Gripping form="step" :rows="[156, 290]">
                <template #lead="{ grips }">
                    <Tile rank="lead" :grips="grips" :title="t('abc.leadLabel')" :period="scope">
                        <p class="much big"><FigureText v-if="leadMetric" :metric="leadMetric" kind="percent" /><template v-else>–</template></p>
                        <p class="said said--big">{{ finding }}</p>
                        <FewAndMuch v-if="drawn.length" class="drawn" :classes="drawn" :label="t('abc.spread')" :of="[nameOf(entities, dimension), nameOf(metrics, metric)]" />
                    </Tile>
                </template>
                <template v-if="top" #beside="{ grips }">
                    <Piece as="section" hue="violet" class="top" :grips="grips" :aria-label="t('abc.largest')">
                        <p class="top__head">{{ t('abc.largest') }}</p>
                        <div class="top__who">
                            <p class="top__name"><OpenableLink v-if="addressOf(top)" :to="addressOf(top)">{{ label(top) }}</OpenableLink><template v-else>{{ label(top) }}</template></p>
                            <p class="top__share big"><FigureText :value="top.share" kind="percent" /></p>
                            <p class="top__label"><FigureText :metric="top.contribution" reason /></p>
                        </div>
                    </Piece>
                </template>
                <Tile :title="t('abc.spread')">
                    <dl class="spread">
                        <div v-for="row in spread" :key="row.key">
                            <dt><b>{{ row.label }}</b><span>{{ t('abc.inClass', { n: row.count }) }}</span></dt>
                            <dd>
                                <FigureText :metric="row.contribution" />
                                <span v-if="row.share === null" class="spread__outside">{{ t('abc.outsideShare') }}</span>
                                <FigureText v-else class="spread__outside" :value="row.share" kind="percent" />
                            </dd>
                        </div>
                        <div class="spread--all"><dt><b>{{ t('abc.total') }}</b></dt><dd><FigureText :metric="data.net_total" /></dd></div>
                    </dl>
                    <NoteLine class="spread__why" :notes="spreadSays" />
                </Tile>
            </Gripping>

            <TileGrid>
                <Tile :title="t('abc.ranked')" :wide="8">
                    <Bars
                        :items="bars" :currency="currency" :decimals="decimals" :label="t('abc.ranked')" :first="8" :table="table" :height="420" hue="violet"
                        :state="ranking.state.value === 'loading' ? 'loading' : 'ready'" ranked shares
                    ><template #mark="{ item }">{{ item.rank }}</template></Bars>
                </Tile>
                <Tile rank="quiet" :title="t('abc.boundaryTitle')" :wide="4">
                    <p class="said">{{ said(data.thresholds, 'boundary') }}</p>
                    <NoteMark :title="t('abc.classesMark')">
                        <p v-for="row in catalogue" :key="row.class"><strong>{{ classLabel(row.class, row) }}</strong> <span class="said">{{ said(row, 'description') }}</span></p>
                    </NoteMark>
                    <NoteMark :title="t('abc.basisMark')">
                        <p class="said">{{ said(data, 'basis') }}</p>
                        <p v-if="options.data.value?.meta" class="said">{{ said(options.data.value.meta, 'eligibility') }}</p>
                    </NoteMark>
                </Tile>
            </TileGrid>
        </template>

        <DateFilterSheet :open="filterOpen" @close="filterOpen = false" />
    </PageBody>
</template>

<style scoped>
.much { margin: 0; font-size: clamp(36px, 4.6vw, 66px); line-height: var(--leading-tight); }
.said { margin: 0 0 var(--space-3); font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-2); }
.said--big { margin: var(--space-1) 0 var(--space-4); font-size: var(--type-2); }
.drawn { margin-block-start: auto; }
/* What it is stands on the tongue over the lead; the rest keeps clear of the lead under it. */
.top { display: flex; flex-direction: column; }
.top__head { display: flex; align-items: center; min-block-size: 84px; margin: 0; padding-inline: var(--space-5); font-size: var(--type-2); font-weight: var(--weight-name); }
.top__who { display: grid; flex: 1; align-content: end; margin-inline-start: var(--reach); padding: 0 var(--space-5) var(--space-5); }
@media (max-width: 719px) { .top__head { min-block-size: 56px; } .top__who { margin-inline-start: 0; } }
.top__label { margin: 0; font-size: var(--type-1); }
.top__name { margin: 0; font-size: var(--type-3); font-weight: var(--weight-lead); }
.top__name a { color: inherit; }
.top__share { margin: 0; font-size: var(--type-6); line-height: var(--leading-tight); }
.spread { display: grid; flex: 1; align-content: space-between; gap: var(--space-1); margin: 0; }
.spread > div { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: var(--space-3); padding-block: var(--space-1); }
.spread__why { margin-block-start: var(--space-3); }
.spread dt { display: grid; font-size: var(--type-1); }
.spread dt b { font-weight: var(--weight-name); }
.spread dt span, .spread__outside { font-size: var(--type-0); color: var(--text-3); }
.spread dd { display: grid; justify-items: end; margin: 0; font-size: var(--type-2); }
.spread--all { border-block-start: 1px solid var(--line); }
</style>
