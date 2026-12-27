<script setup>
/*
 * What the figures on one card mean — V3 §29.
 *
 * §29 asks for "concise explanatory hints beneath relevant cards, charts, and tables", a
 * tooltip or expandable explanation for the detail, and in the same breath: "Do not overload
 * the interface." Those pull against each other on a card holding eight figures. A sentence
 * under each would be eight paragraphs of small grey type under every panel, which is how a
 * dense financial screen becomes a document nobody reads.
 *
 * So one disclosure sits under the card and explains every figure in it. Closed, it is a single
 * line of small type. Opened, each figure gets its plain-language derivation and, beneath that,
 * the rest of what §29 lists — source, date basis, currency, tax, how it aggregates, the
 * permission it sits behind, when it is not available and what is worth knowing about it.
 *
 * Nothing here writes an explanation. Every word comes from the server's own dictionary, so a
 * formula shown cannot differ from the formula computed — see `useMetricDictionary`.
 */
import { computed } from 'vue';
import MetricHint from './MetricHint.vue';
import { useMetricDictionary } from '../composables/useMetricDictionary.js';
import { useI18n } from '../i18n/index.js';

const props = defineProps({
    /** Registry or dashboard keys, in the order they are shown on the card. */
    metrics: { type: Array, required: true },
    /** Overrides the summary line, where a card's own wording reads better. */
    summary: { type: String, default: null },
    /** `registry` for analytics figures, `kpis` for the ones the dashboard service publishes. */
    source: { type: String, default: 'registry' },
});

const { t, locale } = useI18n();
const dictionary = useMetricDictionary(locale);

/*
 * Only the figures the dictionary actually carries, and each one once. A key the server does
 * not describe is dropped rather than listed with an empty explanation, and a card whose keys
 * are all unknown renders nothing at all: an empty "how is this measured?" is worse than no
 * offer, because the reader opens it to find out they cannot find out.
 */
const known = computed(() =>
    [...new Set(props.metrics)].filter((key) => dictionary.entry(key, props.source)));
</script>

<template>
    <details v-if="known.length" class="notes">
        <summary class="notes__summary">{{ summary ?? t('hint.cardMore') }}</summary>

        <div class="notes__body">
            <section v-for="key in known" :key="key" class="notes__item">
                <h4 class="notes__label" dir="auto">{{ dictionary.label(key, source) }}</h4>
                <MetricHint :metric="key" :source="source" />
            </section>
        </div>
    </details>
</template>

<style scoped>
.notes {
    margin-block-start: var(--space-3);
    padding-block-start: var(--space-3);
    border-block-start: 1px solid var(--border);
}
.notes__summary {
    cursor: pointer;
    color: var(--text-subtle);
    font-size: var(--type-0);
}
.notes__summary:hover { color: var(--text-muted); }
.notes__body {
    display: grid;
    gap: var(--space-4);
    margin-block-start: var(--space-3);
}
.notes__item + .notes__item {
    padding-block-start: var(--space-4);
    border-block-start: 1px solid var(--border);
}
.notes__label {
    margin: 0;
    font-size: var(--type-1);
    font-weight: 500;
    color: var(--text);
}
/* The nested hint already spaces itself from a figure; under a heading it needs less. */
.notes__item :deep(.hint) { margin-block-start: var(--space-1); }
</style>
