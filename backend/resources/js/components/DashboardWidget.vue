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
 *   pending      — added in the builder and not saved yet, so it has no answer at all.
 */
import { computed, defineAsyncComponent } from 'vue';
import AnalysisView from './AnalysisView.vue';
import MetricTile from './MetricTile.vue';
import StatusChip from './StatusChip.vue';
import UiIcon from './UiIcon.vue';
import { figureOf, isChart, isFigure, metricsOf, panelRoute, viewFor } from '../lib/widgets.js';
import { definitionsOf, metricKind, metricLabel } from '../lib/analysis.js';
import { formatList } from '../lib/format.js';
import { useOpenable } from '../composables/useOpenable.js';
import { useI18n } from '../i18n/index.js';

/* The panels that say something of their own here. Each is fetched with the first dashboard that has it. */
const LegalBrief = defineAsyncComponent(() => import('./legal/LegalBrief.vue'));
const TowerInShort = defineAsyncComponent(() => import('./strategy/office/TowerInShort.vue'));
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
});

const emit = defineEmits(['edit', 'remove', 'move']);

const { t, locale } = useI18n();

const kind = computed(() => props.widget.kind);
const state = computed(() => props.widget.state);

const definitions = computed(() => definitionsOf(props.widget.meta));

const kindLabel = computed(() => {
    if (!props.spec) return kind.value;

    return (locale.value === 'ar' ? props.spec.label_ar : props.spec.label) || props.spec.label;
});

const title = computed(() => {
    const given = locale.value === 'ar' ? props.widget.title_ar : props.widget.title;
    if (given) return given;

    // No title of its own: the figures it draws are its title, which keeps a dashboard from
    // filling up with tiles called "Chart".
    const names = metricsOf(props.widget)
        .map((id) => metricLabel(definitions.value[id], locale.value) || id);

    return names.length > 0 ? formatList(names, locale.value) : kindLabel.value;
});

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

const refused = computed(() => state.value === 'not_permitted' || state.value === 'no_company_in_scope');

/*
 * A figure widget draws `MetricTile`, which is already a bordered tile carrying the figure's
 * own name. Wrapping that in a second bordered box with the same name above it is the card
 * inside a card — two frames and the label twice — so a drawn figure keeps the tile and drops
 * the widget's own chrome. A title the owner typed is theirs and is still shown.
 */
const bare = computed(() => isFigure(kind.value) && state.value === 'ok');

const named = computed(() => Boolean(props.widget.title || props.widget.title_ar));

const showTitle = computed(() => ! bare.value || named.value);
</script>

<template>
    <article class="widget" :class="[`widget--${state}`, { 'widget--bare': bare }]">
        <header v-if="showTitle || editing" class="widget__head">
            <h3 v-if="showTitle" class="widget__title" dir="auto">{{ title }}</h3>
            <span v-else class="widget__spacer" />

            <div v-if="editing" class="widget__tools">
                <button
                    type="button"
                    class="widget__tool widget__tool--back"
                    :disabled="first"
                    :title="t('builder.moveEarlier')"
                    @click="emit('move', -1)"
                >
                    <UiIcon name="chevron" :size="14" />
                    <span class="sr-only">{{ t('builder.moveEarlier') }}</span>
                </button>
                <button
                    type="button"
                    class="widget__tool widget__tool--next"
                    :disabled="last"
                    :title="t('builder.moveLater')"
                    @click="emit('move', 1)"
                >
                    <UiIcon name="chevron" :size="14" />
                    <span class="sr-only">{{ t('builder.moveLater') }}</span>
                </button>
                <button type="button" class="widget__tool" :title="t('builder.configure')" @click="emit('edit')">
                    <UiIcon name="sliders" :size="14" />
                    <span class="sr-only">{{ t('builder.configure') }}</span>
                </button>
                <button
                    type="button"
                    class="widget__tool widget__tool--danger"
                    :title="t('builder.removeWidget')"
                    @click="emit('remove')"
                >
                    <UiIcon name="close" :size="14" />
                    <span class="sr-only">{{ t('builder.removeWidget') }}</span>
                </button>
            </div>
        </header>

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

        <!-- Added but not saved: the server answers the stored layout, so there is no figure
             for this one yet and borrowing the tile beside it would be a fabrication. -->
        <div v-else-if="state === 'pending'" class="widget__closed">
            <StatusChip tone="info" :label="t('builder.pending')" />
            <p class="widget__reason">{{ t('builder.pendingBody') }}</p>
        </div>

        <div v-else-if="state === 'panel'" class="widget__panel">
            <LegalBrief v-if="widget.source === 'legal.control-tower'" :companies="widget.companies" />
            <TowerInShort v-else-if="widget.source === 'strategy.control-tower'" :companies="widget.companies" />
            <PartOfAView v-else-if="widget.source === 'enterprise.view'" :widget="widget" />
            <p v-else class="widget__panelBody" dir="auto">{{ panelBody }}</p>
            <router-link v-if="route" :to="route" class="widget__go">
                {{ t('builder.openPanel', { name: kindLabel }) }}
            </router-link>
        </div>

        <div v-else-if="isFigure(kind)" class="widget__figures" :class="{ 'widget__figures--many': figures.length > 2 }">
            <MetricTile
                v-for="row in figures"
                :key="row.id"
                :label="row.label"
                :metric="row.metric"
                :percent="row.percent"
                :points="row.points"
                :direction="row.direction"
                :favourable="row.favourable ?? row.favourableDefault"
                :kind="row.kind"
                compact
            />
        </div>

        <AnalysisView
            v-else-if="isChart(kind)"
            class="widget__chart"
            :result="result"
            :meta="widget.meta"
            :view="viewFor(kind)"
            :conditions="false"
            :chart-height="widget.height > 1 ? 220 : 150"
        />
    </article>
</template>

<style scoped>
.widget {
    display: flex;
    flex-direction: column;
    gap: var(--space-2);
    min-width: 0;
    padding: var(--space-3) var(--space-4);
    border-radius: var(--radius-lg);
    background: var(--surface);
}
.widget--failed { box-shadow: inset 0 0 0 1px var(--warning); }
.widget--bare {
    border: none;
    background: none;
    padding: 0;
    gap: var(--space-1);
}

.widget__spacer { flex: 1; }

.widget__head {
    display: flex;
    align-items: start;
    justify-content: space-between;
    gap: var(--space-2);
}
.widget__title {
    margin: 0;
    font-size: var(--type-1);
    font-weight: 500;
    color: var(--text-muted);
    min-width: 0;
    overflow-wrap: anywhere;
}

.widget__tools { display: flex; gap: var(--space-1); flex-shrink: 0; }
.widget__tool {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 26px;
    height: 26px;
    border-radius: var(--radius-sm);
    background: var(--surface);
    color: var(--text-muted);
    cursor: pointer;
}
.widget__tool:disabled { opacity: 0.4; cursor: default; }
.widget__tool--danger { color: var(--danger-text); }

/*
 * One chevron drawn twice. It points the way the page reads, so "earlier" is the mirrored one
 * in English and the upright one in Arabic — a back arrow that keeps pointing left in an RTL
 * page is one of the surest signs nobody looked at the screen in Arabic.
 */
.widget__tool--back .icon { transform: rotate(180deg); }
html[dir='rtl'] .widget__tool--back .icon { transform: none; }
html[dir='rtl'] .widget__tool--next .icon { transform: rotate(180deg); }

.widget__closed,
.widget__panel {
    display: flex;
    flex-direction: column;
    align-items: start;
    gap: var(--space-2);
    padding: var(--space-1) 0;
}
.widget__reason,
.widget__panelBody { margin: 0; font-size: var(--type-0); color: var(--text-muted); }

.widget__go {
    font-size: var(--type-0);
    font-weight: 500;
    color: var(--brand-ink);
    text-decoration-line: underline;
    text-underline-offset: 3px;
}

.widget__figures { display: grid; gap: var(--space-2); grid-template-columns: 1fr; }
.widget__figures--many { grid-template-columns: repeat(auto-fit, minmax(130px, 1fr)); }

.widget__chart { min-width: 0; }
</style>
