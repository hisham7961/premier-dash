<script setup>
/*
 * One widget on a built dashboard — V3 §38.
 *
 * The server answers each widget separately, and this draws whichever of the four answers came
 * back. The one that matters most is the third:
 *
 *   ok           — the engine answered. Drawn as a figure, a chart or a table.
 *   panel        — an engine's own screen. Named, with the way through to it. The legal one says
 *                  what wants somebody first, because a name alone would not.
 *   not_permitted / no_company_in_scope — SAID, not hidden. A dashboard that silently dropped
 *                  what a reader may not see would leave them believing they had the whole
 *                  picture, which is worse than telling them a tile is closed to them.
 *   failed       — this one question could not be answered, and the eleven beside it still were.
 *   pending      — chosen in the builder and not answered yet, so its form stands there without a figure.
 *
 * What it wears is told by the page (`lib/widgets.js`): the first drawing leads, and the first figure of a matter is a whole block
 * of its hue. While the dashboard is arranged its head has its handle, which is dragged or moved by the arrows, and its buttons.
 */
import { computed, defineAsyncComponent, ref } from 'vue';
import AnalysisView from './AnalysisView.vue';
import ChangeBadge from './ChangeBadge.vue';
import FigureText from './ui/FigureText.vue';
import KindSketch from './builder/KindSketch.vue';
import NoteLine from './ui/NoteLine.vue';
import Tile from './layout/Tile.vue';
import StatusChip from './StatusChip.vue';
import UiIcon from './UiIcon.vue';
import { figureOf, isChart, isFigure, metricsOf, panelRoute, viewFor } from '../lib/widgets.js';
import { definitionsOf, metricKind, metricLabel } from '../lib/analysis.js';
import { formatList } from '../lib/format.js';
import { isolateFigures } from './figureText.js';
import { basisText, isAvailable, isEstimate, unavailableText } from '../lib/metric.js';
import { useOpenable } from '../composables/useOpenable.js';
import { useI18n } from '../i18n/index.js';

/* The panels that say something of their own here. Each is fetched with the first dashboard that has it. */
const LegalBrief = defineAsyncComponent(() => import('./legal/LegalBrief.vue'));
const TowerInShort = defineAsyncComponent(() => import('./strategy/office/TowerInShort.vue'));
const WaitingInShort = defineAsyncComponent(() => import('./insights/WaitingInShort.vue'));
const PartOfAView = defineAsyncComponent(() => import('./enterprise/dashboard/PartOfAView.vue'));

const props = defineProps({
    widget: { type: Object, required: true },
    /**
     * This kind's row from the server's widget catalogue, which carries the bilingual name and
     * the sentence describing it. Taken from there rather than from a dictionary in the client,
     * so a widget cannot be called one thing in the picker and another on the page.
     */
    spec: { type: Object, default: null },
    /** The builder is open: the widget takes a header with its own controls. */
    editing: { type: Boolean, default: false },
    first: { type: Boolean, default: false },
    last: { type: Boolean, default: false },
    rank: { type: String, default: null },
    hue: { type: String, default: null },
    /** Its settings are open beside the dashboard. */
    chosen: { type: Boolean, default: false },
});

const emit = defineEmits(['edit', 'remove', 'move', 'hold', 'drop']);

const { t, locale } = useI18n();

const away = (event) => (locale.value === 'ar' ? { ArrowLeft: 1, ArrowRight: -1 } : { ArrowLeft: -1, ArrowRight: 1 })[event.key] ?? { ArrowUp: -1, ArrowDown: 1 }[event.key] ?? null;
function byKey(event) {
    const step = away(event);
    if (step === null) return;
    event.preventDefault();
    emit('move', step);
}

const kind = computed(() => props.widget.kind);
const state = computed(() => props.widget.state);

const definitions = computed(() => definitionsOf(props.widget.meta));

const kindLabel = computed(() => {
    if (!props.spec) return kind.value;

    return (locale.value === 'ar' ? props.spec.label_ar : props.spec.label) || props.spec.label;
});

/** What a part of another page is called there, once it has come: six of them on one board are told apart by it. */
const called = ref(null);
const title = computed(() => {
    const given = locale.value === 'ar' ? props.widget.title_ar : props.widget.title;
    if (given) return given;

    // No title of its own: the figures it draws are its title, which keeps a dashboard from
    // filling up with tiles called "Chart".
    const names = metricsOf(props.widget)
        .map((id) => metricLabel(definitions.value[id], locale.value) || id);

    return names.length > 0 ? formatList(names, locale.value) : (called.value ?? kindLabel.value);
});

/** By what a drawing groups its figure: two of the same figure on one dashboard are told apart by it. */
const groupedBy = computed(() => (isChart(kind.value) && !named.value ? (props.widget.meta?.dimensions ?? []).map((id) => t(`dimension.${id}`, {}, '')).filter(Boolean).map((name) => (name.startsWith('Odoo') ? name : name.charAt(0).toLowerCase() + name.slice(1))) : []));
const by = computed(() => (groupedBy.value.length ? t('builder.by', { names: formatList(groupedBy.value, locale.value) }) : null));

/** A chart needs the answer in the shape `AnalysisView` reads. */
const result = computed(() => ({
    rows: props.widget.rows ?? [],
    totals: props.widget.totals ?? {},
    metrics: props.widget.metrics ?? [],
    total_groups: props.widget.total_groups ?? 0,
}));

const figures = computed(() =>
    metricsOf(props.widget).map((id) => {
        const definition = definitions.value[id];

        return {
            id,
            label: metricLabel(definition, locale.value) || id,
            kind: metricKind(definition),
            favourableDefault: definition?.higher_is_better ?? null,
            ...figureOf(props.widget, id),
        };
    }),
);

const opens = useOpenable();
const route = computed(() => opens(panelRoute(props.widget.source)));

const panelBody = computed(() => {
    if (!props.spec) return '';

    return (locale.value === 'ar' ? props.spec.description_ar : props.spec.description) || '';
});

/** A title somebody wrote is theirs, and what the figure is stands under it. */
const named = computed(() => Boolean(props.widget.title || props.widget.title_ar));

const refused = computed(() => state.value === 'not_permitted' || state.value === 'no_company_in_scope');

/** A panel that says something of its own here, and the others, which are the way to their page. */
const speaks = computed(() => ['legal.control-tower', 'strategy.control-tower', 'enterprise.view'].includes(props.widget.source));
/** How many matters wait, once what needs the reader has answered: with none the piece leaves the signal ground. */
const waits = ref(null);
const worn = computed(() => (props.widget.source === 'insights' && waits.value === 0 ? null : props.hue));
const basis = (metric) => (isEstimate(metric) && metric.basis ? basisText(metric, t, locale.value) : null);
const CHART_HEIGHTS = { 1: 150, 2: 260, 3: 420 };
</script>

<template>
    <Tile class="widget" :class="[`widget--${state}`, { 'is-chosen': chosen, 'is-arranged': editing }]" :wide="12" :title="title" :period="by" :rank="rank" :hue="worn" :to="state === 'panel' && !editing ? route : null">
        <template v-if="editing" #acts>
            <div class="widget__tools">
                <button type="button" class="widget__tool widget__tool--grip" draggable="true" :title="t('builder.hold')" @keydown="byKey" @dragstart="emit('hold', $event)" @dragend="emit('drop')">
                    <span class="widget__dots" aria-hidden="true" /><span class="sr-only">{{ t('builder.hold') }}</span>
                </button>
                <button type="button" class="widget__tool widget__tool--back" :disabled="first" :title="t('builder.moveEarlier')" @click="emit('move', -1)"><UiIcon name="chevron" :size="16" /><span class="sr-only">{{ t('builder.moveEarlier') }}</span></button>
                <button type="button" class="widget__tool widget__tool--next" :disabled="last" :title="t('builder.moveLater')" @click="emit('move', 1)"><UiIcon name="chevron" :size="16" /><span class="sr-only">{{ t('builder.moveLater') }}</span></button>
                <button type="button" class="widget__tool" :aria-pressed="chosen ? 'true' : 'false'" :title="t('builder.configure')" @click="emit('edit')"><UiIcon name="sliders" :size="16" /><span class="sr-only">{{ t('builder.configure') }}</span></button>
                <button type="button" class="widget__tool" :title="t('builder.removeWidget')" @click="emit('remove')"><UiIcon name="close" :size="16" /><span class="sr-only">{{ t('builder.removeWidget') }}</span></button>
            </div>
        </template>

        <!-- Said rather than hidden. -->
        <div v-if="refused" class="widget__closed">
            <StatusChip
                tone="neutral"
                :label="state === 'not_permitted' ? t('builder.closed') : t('builder.outOfScope')"
            />
            <p class="widget__reason">{{ widget.reason }}</p>
        </div>

        <div v-else-if="state === 'failed'" class="widget__closed">
            <StatusChip tone="warning" :label="t('builder.notAnswered')" />
            <p class="widget__reason">{{ widget.reason }}</p>
        </div>

        <!-- Not answered yet: its form, and no figure. Borrowing one from the part beside it would be a fabrication. -->
        <div v-else-if="state === 'pending'" class="widget__closed">
            <KindSketch :kind="kind" />
            <p class="widget__reason">{{ t('builder.pendingBody') }}</p>
        </div>

        <template v-else-if="state === 'panel'">
            <LegalBrief v-if="widget.source === 'legal.control-tower'" :companies="widget.companies" />
            <TowerInShort v-else-if="widget.source === 'strategy.control-tower'" :companies="widget.companies" />
            <PartOfAView v-else-if="widget.source === 'enterprise.view'" :widget="widget" @called="called = $event" />
            <WaitingInShort v-else-if="widget.source === 'insights'" :companies="widget.companies" @waits="waits = $event" />
            <div v-else class="widget__page"><KindSketch :kind="kind" /><p dir="auto">{{ panelBody }}</p></div>
            <router-link v-if="route && speaks" :to="route" class="widget__go">{{ t('builder.openPanel', { name: kindLabel }) }}</router-link>
        </template>

        <div v-else-if="isFigure(kind)" class="widget__figures" :class="{ 'widget__figures--many': figures.length > 1 }">
            <div v-for="row in figures" :key="row.id" class="figure">
                <p v-if="figures.length > 1 || named" class="figure__name">{{ row.label }}</p>
                <p v-if="isAvailable(row.metric)" class="figure__is big"><FigureText :metric="row.metric" :kind="row.kind" compact /></p>
                <p v-else class="figure__none">{{ isolateFigures(unavailableText(row.metric, t, locale)) }}</p>
                <ChangeBadge v-if="row.percent || row.points" :percent="row.percent" :points="row.points" :direction="row.direction" :favourable="row.favourable ?? row.favourableDefault" />
                <NoteLine v-if="basis(row.metric)" class="figure__note" :notes="[basis(row.metric)]" />
            </div>
        </div>

        <AnalysisView v-else-if="isChart(kind)" :under="title" class="widget__chart" :result="result" :meta="widget.meta" :view="viewFor(kind)" :conditions="false" :chart-height="CHART_HEIGHTS[Math.min(3, widget.height ?? 1)]" />
    </Tile>
</template>

<style scoped>
.widget { block-size: 100%; }
.widget.is-chosen { box-shadow: inset 0 0 0 3px var(--signal); }
/* While it is arranged, its handle and its buttons stand over its name, however narrow it is. */
.is-arranged > :deep(.tile__head) { flex-wrap: wrap; gap: 0; }
.is-arranged > :deep(.tile__head .tile__acts) { order: -1; flex: 1 1 100%; min-inline-size: 0; margin: 0; }
.widget__tools { display: flex; inline-size: 100%; min-inline-size: 0; }
.widget__tools > :first-child { margin-inline-end: auto; }
.widget__tool { display: grid; flex: 0 1 32px; place-items: center; inline-size: 32px; min-inline-size: 24px; block-size: 32px; padding: 0; border: 0; border-radius: var(--corner-pill); background: none; color: inherit; cursor: pointer; }
.widget__tool:hover, .widget__tool[aria-pressed='true'] { background: color-mix(in srgb, currentColor 16%, transparent); }
.widget__tool:disabled { opacity: 0.4; cursor: default; }
.widget__tool--grip { cursor: grab; }
.widget__tool--grip:active { cursor: grabbing; }
.widget__dots { inline-size: 10px; block-size: 16px; background: radial-gradient(circle, currentColor 1.6px, transparent 2px) 0 0 / 5px 5.4px; }
/* One chevron drawn twice, so that "earlier" points the way the page is read. */
.widget__tool--back .icon { transform: rotate(180deg); }
html[dir='rtl'] .widget__tool--back .icon { transform: none; }
html[dir='rtl'] .widget__tool--next .icon { transform: rotate(180deg); }
.widget__closed { display: grid; flex: 1; align-content: space-between; justify-items: start; gap: var(--space-3); }
.widget__reason { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.widget__page { display: flex; flex: 1; align-items: flex-end; gap: var(--space-3); padding-inline-end: var(--space-7); }
.widget__page > .sketch { flex: none; inline-size: 40px; block-size: 40px; }
.widget__page p { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); }
.widget__go { align-self: flex-start; margin-block-start: auto; font-size: var(--type-1); font-weight: var(--weight-name); color: inherit; text-underline-offset: 3px; }
.widget__figures { container-type: inline-size; display: grid; flex: 1; align-content: end; gap: var(--space-4); }
.widget__figures--many { grid-template-columns: repeat(auto-fit, minmax(130px, 1fr)); }
.figure { display: grid; align-content: end; justify-items: start; gap: var(--space-1); min-inline-size: 0; }
.figure p { margin: 0; }
.figure__name { font-size: var(--type-1); color: var(--text-2); }
.figure__is { font-size: clamp(22px, 15cqi, var(--type-6)); line-height: var(--leading-tight); }
.widget__figures--many .figure__is { font-size: clamp(20px, 8cqi, var(--type-5)); }
.figure__none { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.widget__chart { min-inline-size: 0; }
</style>
