<script setup>
/*
 * What one part of a dashboard shows and how, beside the dashboard it is on: every choice is seen in its place as it is made. How much
 * room it takes, the figures, what they are split by, and then the days, the comparison and the rest.
 */
import { computed, defineAsyncComponent, ref } from 'vue';
import SizePicker from './SizePicker.vue';
import UiField from '../UiField.vue';
import UiInput from '../UiInput.vue';
import UiSelect from '../UiSelect.vue';
import { RANGE_PRESETS, TAX_PRESENTATIONS } from '../../stores/filters.js';
import { useAuthStore } from '../../stores/auth.js';
import { metricLabel } from '../../lib/analysis.js';
import { useI18n } from '../../i18n/index.js';

/* Fetched by whoever chooses a part of a page of the connectivity center. */
const WhichPart = defineAsyncComponent(() => import('../enterprise/dashboard/WhichPart.vue'));

const props = defineProps({
    widget: { type: Object, required: true },
    spec: { type: Object, default: null },
    kinds: { type: Array, required: true },
    metrics: { type: Array, required: true },
    dimensions: { type: Array, required: true },
    grains: { type: Array, required: true },
    comparisons: { type: Array, required: true },
    limits: { type: Object, required: true },
});
const emit = defineEmits(['patch']);
const { t, tn, locale } = useI18n();
const auth = useAuthStore();
const nameOf = (spec) => (spec ? (locale.value === 'ar' ? spec.label_ar : spec.label) || spec.label : '');

const currencyOptions = computed(() => {
    const codes = new Set();
    if (auth.reportingCurrency) codes.add(auth.reportingCurrency);
    auth.companies.forEach((company) => company.currency_code && codes.add(company.currency_code));
    return [
        { value: '', label: t('builder.followPage') },
        ...[...codes].sort().map((code) => ({ value: code, label: code })),
    ];
});

const presetOptions = computed(() => [
    { value: '', label: t('builder.followPage') },
    ...RANGE_PRESETS.map((key) => ({ value: key, label: t(`range.${key}`) })),
]);

const taxOptions = computed(() => [
    { value: '', label: t('builder.followPage') },
    ...TAX_PRESENTATIONS.map((id) => ({ value: id, label: t(`taxPresentation.${id}`) })),
]);

const comparisonOptions = computed(() =>
    props.comparisons.map((mode) => ({ value: mode.id, label: locale.value === 'ar' ? mode.ar : mode.en })),
);

const grainOptions = computed(() =>
    props.grains.map((grain) => ({ value: grain.id, label: locale.value === 'ar' ? grain.ar : grain.en })),
);

/** The kinds this widget could become without throwing away what it is already asking. */
const swapOptions = computed(() => {
    const widget = props.widget;
    const spec = props.spec;
    if (!widget || !spec || spec.shape !== 'query') return [];

    const chosen = widget.metrics?.length ?? 0;
    const grouped = widget.dimensions?.length ?? 0;

    return props.kinds
        .filter((candidate) => candidate.shape === 'query' && candidate.permitted)
        .filter(
            (candidate) =>
                chosen >= candidate.metrics[0]
                && chosen <= candidate.metrics[1]
                && grouped >= candidate.dimensions[0]
                && grouped <= candidate.dimensions[1],
        )
        .map((candidate) => ({ value: candidate.key, label: nameOf(candidate) }));
});

/*
 * Ninety-odd figures is a catalogue, not a menu. The chips are searchable and the list is
 * capped so that the period, the comparison and the size stay reachable without scrolling
 * past every metric the product has.
 */
const metricSearch = ref('');

const metricGroups = computed(() => {
    const term = metricSearch.value.trim().toLowerCase();
    const groups = new Map();

    props.metrics.forEach((metric) => {
        const matches = term === ''
            || metric.id.includes(term)
            || String(metric.label ?? '').toLowerCase().includes(term)
            || String(metric.label_ar ?? '').includes(metricSearch.value.trim());

        if (!matches) return;
        if (!groups.has(metric.group)) groups.set(metric.group, []);
        groups.get(metric.group).push(metric);
    });

    return [...groups.entries()].map(([id, items]) => ({ id, label: t(`metricGroup.${id}`, {}, id), items }));
});

/** A grouping every chosen figure is recorded against. Said here rather than refused later. */
const offeredDimensions = computed(() => {
    const widget = props.widget;
    if (!widget) return [];

    return props.dimensions.map((dimension) => {
        const missing = (widget.metrics ?? []).filter(
            (id) => !props.metrics.find((metric) => metric.id === id)?.dimensions?.includes(dimension.id),
        );

        return {
            ...dimension,
            offered: missing.length === 0,
            why: missing.length ? t('builder.notRecordedFor', { n: missing.length }) : null,
        };
    });
});

const sortOptions = computed(() => {
    const widget = props.widget;
    if (!widget) return [];

    return [
        { value: '', label: t('builder.sortDefault') },
        ...(widget.metrics ?? []).map((id) => ({
            value: id,
            label: metricLabel(props.metrics.find((metric) => metric.id === id), locale.value) || id,
        })),
    ];
});

function toggleMetric(id) {
    const widget = props.widget;
    const spec = props.spec;
    if (!widget || !spec) return;

    let chosen = [...(widget.metrics ?? [])];
    const at = chosen.indexOf(id);

    if (at >= 0) {
        if (chosen.length <= spec.metrics[0]) return;
        chosen.splice(at, 1);
    } else if (spec.metrics[1] === 1) {
        // A widget that holds exactly one figure should SWAP when another is picked. Refusing
        // the click because the single slot is taken reads as a broken control.
        chosen = [id];
    } else {
        if (chosen.length >= spec.metrics[1]) return;
        chosen.push(id);
    }

    emit('patch', {
        metrics: chosen,
        // Dropping a figure can make the chosen grouping or sort impossible; drop those with
        // it rather than sending a question the server will refuse.
        sort: chosen.includes(widget.sort) ? widget.sort : null,
        dimensions: (widget.dimensions ?? []).filter((dimension) =>
            chosen.every((metric) => props.metrics.find((m) => m.id === metric)?.dimensions?.includes(dimension)),
        ),
    });
}

function toggleDimension(id) {
    const widget = props.widget;
    const spec = props.spec;
    if (!widget || !spec) return;

    const chosen = [...(widget.dimensions ?? [])];
    const at = chosen.indexOf(id);

    if (at >= 0) {
        if (chosen.length <= spec.dimensions[0]) return;
        chosen.splice(at, 1);
    } else {
        if (chosen.length >= spec.dimensions[1]) return;
        chosen.push(id);
    }

    emit('patch', { dimensions: chosen });
}

function setPreset(preset) {
    emit('patch', { range: preset ? { preset } : null });
}

</script>

<template>
    <div class="config">
    <div class="config__row">
        <UiField :label="t('builder.titleLabel')" for-id="widget-title">
            <UiInput
                id="widget-title"
                :model-value="widget.title ?? ''"
                :placeholder="nameOf(spec)"
                @update:model-value="emit('patch', { title: $event || null })"
            />
        </UiField>
        <UiField :label="t('builder.titleArLabel')" for-id="widget-title-ar">
            <UiInput
                id="widget-title-ar"
                :model-value="widget.title_ar ?? ''"
                @update:model-value="emit('patch', { title_ar: $event || null })"
            />
        </UiField>
    </div>

    <div class="config__group">
        <h3 class="config__heading">{{ t('builder.size') }}</h3>
        <SizePicker :width="widget.width ?? 1" :height="widget.height ?? 1" :columns="limits.max_width ?? 4" :rows="limits.max_height ?? 3" :label="t('builder.size')" @choose="emit('patch', $event)" />
    </div>

    <WhichPart v-if="widget.kind === 'enterprise_view'" :view="widget.view ?? null" :block="widget.block ?? null" @choose="emit('patch', $event)" />

    <template v-if="spec?.shape === 'query'">
        <section class="config__group">
            <h3 class="config__heading">
                {{ t('builder.figures') }}
                <span class="config__count">
                    {{ (widget.metrics ?? []).length }}/{{ spec.metrics[1] }}
                </span>
            </h3>
            <UiInput
                :model-value="metricSearch"
                :placeholder="t('builder.findFigure')"
                @update:model-value="metricSearch = $event"
            />
            <div class="config__scroll">
            <div v-for="group in metricGroups" :key="group.id" class="chips">
                <p class="chips__label">{{ group.label }}</p>
                <div class="chips__row">
                    <button
                        v-for="metric in group.items"
                        :key="metric.id"
                        type="button"
                        class="chip"
                        :class="{ 'chip--on': (widget.metrics ?? []).includes(metric.id) }"
                        :aria-pressed="(widget.metrics ?? []).includes(metric.id) ? 'true' : 'false'"
                        :title="locale === 'ar' ? metric.description_ar : metric.description"
                        @click="toggleMetric(metric.id)"
                    >
                        {{ metricLabel(metric, locale) }}
                    </button>
                </div>
            </div>
            <p v-if="!metricGroups.length" class="config__hint">{{ t('builder.noFigure') }}</p>
            </div>
        </section>

        <section v-if="spec.dimensions[1] > 0" class="config__group">
            <h3 class="config__heading">
                {{ t('builder.grouping') }}
                <span class="config__count">
                    {{ (widget.dimensions ?? []).length }}/{{ spec.dimensions[1] }}
                </span>
            </h3>
            <div class="chips__row">
                <button
                    v-for="dimension in offeredDimensions"
                    :key="dimension.id"
                    type="button"
                    class="chip"
                    :class="{
                        'chip--on': (widget.dimensions ?? []).includes(dimension.id),
                        'chip--off': !dimension.offered,
                    }"
                    :disabled="!dimension.offered"
                    :title="dimension.why ?? undefined"
                    @click="toggleDimension(dimension.id)"
                >
                    {{ locale === 'ar' ? dimension.label_ar : dimension.label }}
                </button>
            </div>
        </section>
    </template>

    <div class="config__row">
        <UiField v-if="swapOptions.length > 1" :label="t('builder.kindLabel')">
            <UiSelect
                :model-value="widget.kind"
                :options="swapOptions"
                @update:model-value="emit('patch', { kind: $event })"
            />
        </UiField>

        <UiField :label="t('builder.period')" :hint="t('builder.periodHint')">
            <UiSelect
                :model-value="widget.range?.preset ?? ''"
                :options="presetOptions"
                @update:model-value="setPreset($event)"
            />
        </UiField>

        <UiField v-if="spec?.grain" :label="t('builder.bucket')">
            <UiSelect
                :model-value="widget.grain ?? 'month'"
                :options="grainOptions"
                @update:model-value="emit('patch', { grain: $event })"
            />
        </UiField>

        <template v-if="spec?.shape === 'query'">
            <UiField :label="t('builder.compare')">
                <UiSelect
                    :model-value="widget.compare ?? 'none'"
                    :options="comparisonOptions"
                    @update:model-value="emit('patch', { compare: $event })"
                />
            </UiField>

            <UiField :label="t('builder.tax')">
                <UiSelect
                    :model-value="widget.tax ?? ''"
                    :options="taxOptions"
                    @update:model-value="emit('patch', { tax: $event || null })"
                />
            </UiField>

            <UiField :label="t('builder.currency')">
                <UiSelect
                    :model-value="widget.currency ?? ''"
                    :options="currencyOptions"
                    @update:model-value="emit('patch', { currency: $event || null })"
                />
            </UiField>

            <UiField v-if="spec.dimensions[1] > 0" :label="t('builder.sortBy')">
                <UiSelect
                    :model-value="widget.sort ?? ''"
                    :options="sortOptions"
                    @update:model-value="emit('patch', { sort: $event || null })"
                />
            </UiField>

            <UiField v-if="widget.sort" :label="t('builder.direction')">
                <UiSelect
                    :model-value="widget.direction ?? 'desc'"
                    :options="[
                        { value: 'desc', label: t('builder.highestFirst') },
                        { value: 'asc', label: t('builder.lowestFirst') },
                    ]"
                    @update:model-value="emit('patch', { direction: $event })"
                />
            </UiField>

            <UiField v-if="spec.dimensions[1] > 0" :label="t('builder.rowsLabel')">
                <UiSelect
                    :model-value="String(widget.limit ?? 10)"
                    :options="[5, 10, 20, 50].map((n) => ({ value: String(n), label: String(n) }))"
                    @update:model-value="emit('patch', { limit: Number($event) })"
                />
            </UiField>
        </template>

    </div>
</div>
</template>

<style scoped>
.config { display: grid; gap: var(--space-5); }
.config__row { display: grid; gap: var(--space-3); }
.config__group { display: grid; gap: var(--space-2); }
.config__heading { display: flex; align-items: baseline; justify-content: space-between; margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); }
.config__count { font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-3); }
.config__hint, .chips__label { margin: 0; font-size: var(--type-1); color: var(--text-2); }
.config__scroll { display: grid; gap: var(--space-3); max-block-size: 260px; overflow-y: auto; }
.chips { display: grid; gap: var(--space-1); }
.chips__row { display: flex; flex-wrap: wrap; gap: var(--space-1); }
.chip { min-block-size: 32px; padding: var(--space-1) var(--space-3); border: 0; border-radius: var(--corner-pill); background: var(--up); color: var(--text-2); font: inherit; font-size: var(--type-1); text-align: start; cursor: pointer; }
.chip:hover { color: var(--text); }
.chip--on { background: var(--bone); color: var(--on-bone); font-weight: var(--weight-word); }
.chip--on:hover { color: var(--on-bone); }
.chip--off { opacity: 0.45; cursor: default; }
</style>
