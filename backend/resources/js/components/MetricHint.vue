<script setup>
/*
 * One metric, explained where it is shown — V3 §29.
 *
 * §29 asks for a plain-language line beneath the relevant card, chart or table, and an
 * expandable explanation for the rest: source, formula, date basis, currency basis, tax
 * treatment, which record states are in and out, and the permission it sits behind. All of it
 * comes from the registry the engine computes from, so a formula here cannot differ from the
 * implementation — see `useMetricDictionary`.
 *
 * "Do not overload the interface": the line is small, muted and one sentence; everything else is
 * behind a disclosure the reader opens. A metric the catalogue does not carry renders nothing at
 * all rather than an empty box — a figure with no explanation is better than a box labelled "no
 * explanation".
 */
import { computed } from 'vue';
import { useMetricDictionary } from '../composables/useMetricDictionary.js';
import { useI18n } from '../i18n/index.js';

const props = defineProps({
    /** The registry key, e.g. `gross_margin`. */
    metric: { type: String, required: true },
    /** `line` prints the sentence and the disclosure; `inline` prints the disclosure alone. */
    variant: { type: String, default: 'line' },
    /**
     * Which dictionary the figure above came from: `registry` for the analytics vocabulary,
     * `kpis` for the dashboard's own definitions. The two overlap and are not synonyms, so a
     * screen that shows one and explains the other shows a formula it did not compute.
     */
    source: { type: String, default: 'registry' },
});

const { t, locale } = useI18n();
const dictionary = useMetricDictionary(locale);

const entry = computed(() => dictionary.entry(props.metric, props.source));

/*
 * The dictionary is written for every reader of it at once — the API, the assistant and this
 * screen — so its prose carries a developer's marks: `**ordered**` for emphasis, backticks
 * around a field name, and a closing sentence pointing at a file in the repository. An owner
 * reading a card sees asterisks, and a path they cannot open.
 *
 * So the marks are rendered as what they mean and the repository reference is lifted out into
 * its own muted line. Not one word of the explanation is changed: §29's rule is that the
 * formula shown must be the formula computed, and this is the same sentence, legible.
 */
const METHODOLOGY = /\s*(?:See|انظر)\s+(docs\/[\w./-]+)\.?\s*$/;

const plain = (text) => (text ?? '')
    .replace(METHODOLOGY, '')
    .replace(/\*\*(.+?)\*\*/g, '$1')
    .replace(/`(.+?)`/g, '$1')
    .trim();

const methodology = (text) => text?.match(METHODOLOGY)?.[1] ?? null;
const arabic = computed(() => locale.value === 'ar');

const pick = (key) => {
    const row = entry.value;
    if (!row) return null;

    return (arabic.value ? row[`${key}_ar`] : row[key]) || row[key] || null;
};

const description = computed(() => plain(pick('description')));

/** The methodology reference §29 asks for, taken from whichever field carries one. */
const reference = computed(() => methodology(pick('description')) ?? methodology(pick('derivation')));

/*
 * The detail rows, in the order §29 lists them. A row with nothing behind it is dropped rather
 * than printed empty: "Tax treatment: —" tells a reader less than its absence does.
 */
const rows = computed(() => {
    const row = entry.value;
    if (!row) return [];

    const out = [
        ['source', plain(pick('source_description'))],
        ['derivation', plain(pick('derivation'))],
        ['dateBasis', row.date_basis ? t(`hint.dateBasis.${row.date_basis}`, {}, row.date_basis.replace(/_/g, ' ')) : null],
        ['currency', row.currency_behaviour
            ? t(`hint.currency.${row.currency_behaviour}`, {}, row.currency_behaviour.replace(/_/g, ' '))
            : null],
        ['tax', row.tax_basis ? t(`hint.tax.${row.tax_basis}`, {}, row.tax_basis.replace(/_/g, ' ')) : null],
        ['aggregation', row.aggregation
            ? t(`hint.aggregation.${row.aggregation}`, {}, row.aggregation.replace(/_/g, ' '))
            : null],
        ['permission', pick('permission')],
        // Only the dashboard's own definitions carry these two; §29 asks for availability
        // limitations, and a caution is the sentence that stops a figure being read as more
        // than it is. Absent from a registry metric, so absent from its rows.
        ['unavailable', plain(pick('unavailable_when'))],
        ['caution', plain(pick('caution'))],
    ];

    return out.filter(([, value]) => value !== null && value !== '');
});
</script>

<template>
    <div v-if="entry" class="hint">
        <p v-if="variant === 'line' && description" class="hint__line" dir="auto">{{ description }}</p>

        <details class="hint__more">
            <summary>{{ t('hint.more') }}</summary>
            <dl class="hint__rows">
                <template v-for="[key, value] in rows" :key="key">
                    <dt>{{ t(`hint.row.${key}`) }}</dt>
                    <dd dir="auto">{{ value }}</dd>
                </template>
            </dl>
            <p v-if="entry.responds_to_tax_switch" class="hint__note">{{ t('hint.taxSwitch') }}</p>
            <p v-if="reference" class="hint__note">{{ t('hint.methodology', { file: reference }) }}</p>
        </details>
    </div>
</template>

<style scoped>
.hint { margin-block-start: var(--space-2); }
.hint__line {
    margin: 0;
    color: var(--text-muted);
    font-size: var(--type-1);
    line-height: var(--leading-body);
}
.hint__more { margin-block-start: var(--space-1); }
.hint__more summary {
    cursor: pointer;
    color: var(--text-subtle);
    font-size: var(--type-0);
}
.hint__more summary:hover { color: var(--text-muted); }
.hint__rows {
    display: grid;
    grid-template-columns: auto 1fr;
    gap: var(--space-1) var(--space-3);
    margin-block: var(--space-2) 0;
    font-size: var(--type-1);
    line-height: var(--leading-body);
}
.hint__rows dt { color: var(--text-muted); white-space: nowrap; }
.hint__rows dd { margin: 0; }
.hint__note {
    margin-block: var(--space-2) 0;
    color: var(--text-subtle);
    font-size: var(--type-0);
}
</style>
