<script setup>
/*
 * How each company did over the same days, in the currency of its own books, with what it was before. One whose books
 * stand in two accounts is told book by book. A margin is each company's own and is never made into one of all.
 */
import { computed, ref } from 'vue';
import ChangeBadge from '../../ChangeBadge.vue';
import CompareTable from '../CompareTable.vue';
import FigureValue from '../../FigureValue.vue';
import FilterBar from '../../legal/FilterBar.vue';
import ListNotes from '../../legal/ListNotes.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { callsBy, pageOf } from '../../../lib/strategy/group.js';
import { figureNotes } from '../../../lib/figureNotes.js';
import { formatDateRange, formatList } from '../../../lib/format.js';
import { isAvailable } from '../../../lib/metric.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `[{ company_id, state, said?, days, before, figures, net_margin }]` */
    rows: { type: Array, required: true },
    scope: { type: Object, required: true },
    /** `[{ key, name, name_ar, company_ids }]`: what companies earn with, as far as their profiles say. */
    models: { type: Array, default: () => [] },
});

const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.group.compare.${key}`, values);
const FIGURES = ['ledger_revenue', 'net_profit', 'cash', 'receivables', 'payables'];
const called = computed(() => callsBy(props.scope, locale.value));
const model = ref('');
const nameOf = (one) => inLocale(one, 'name', locale.value);
const choices = computed(() => [{ value: '', label: word('everyModel') }, ...props.models.map((one) => ({ value: one.key, label: nameOf(one) }))]);
const shown = computed(() => {
    const only = props.models.find(({ key }) => key === model.value)?.company_ids;

    return only ? props.rows.filter((one) => only.includes(one.company_id)) : props.rows;
});
const things = computed(() => shown.value.map((one) => ({
    key: String(one.company_id), name: called.value(one.company_id), to: pageOf('/strategy/knowledge', one.company_id),
    note: formatList(props.models.filter(({ company_ids: ids }) => ids.includes(one.company_id)).map(nameOf), locale.value) || null,
})));
const lines = computed(() => [...FIGURES.slice(0, 2), 'net_margin', ...FIGURES.slice(2)].map((key) => ({ key, label: word(`figures.${key}`), note: key === 'net_margin' ? word('marginNote') : null })));
const rowOf = ({ key }) => props.rows.find((one) => String(one.company_id) === key);
const told = (thing, line) => (rowOf(thing).state === 'told' ? rowOf(thing).figures[line] : null);

/** Why something is missing is said once for each company, with the figures it is about. */
const notes = computed(() => shown.value.flatMap((one) => {
    const who = asWritten(called.value(one.company_id));
    if (one.state !== 'told') return [`${who}: ${sentenceOf(one.said, locale.value)}`];
    const all = [...FIGURES.map((key) => ({ label: word(`figures.${key}`), metric: one.figures[key].figure.metric })), { label: word('figures.net_margin'), metric: one.net_margin }];

    return figureNotes(all, { t, locale: locale.value }).map(({ text, labels, all: isAll }) => (isAll ? `${who}: ${text}` : `${who}, ${formatList(labels, locale.value)}: ${text}`));
}));
const before = computed(() => props.rows.find(({ state }) => state === 'told')?.before ?? null);
</script>

<template>
  <div class="did">
    <FilterBar v-if="models.length > 0" class="did__model"><UiField :label="word('model')" for-id="compare-model"><UiSelect id="compare-model" v-model="model" :options="choices" /></UiField></FilterBar>
    <CompareTable :things="things" :lines="lines" :caption="word('caption')">
      <template #cell-net_margin="{ thing }"><FigureValue class="did__value" :metric="rowOf(thing).net_margin ?? null" kind="percent" /></template>
      <template v-for="key in FIGURES" :key="key" #[`cell-${key}`]="{ thing }">
        <div class="did__cell">
          <template v-if="told(thing, key)?.figure.parts.length > 0">
            <p v-for="part in told(thing, key).figure.parts" :key="part.name"><small><bdi>{{ part.name }}</bdi></small><FigureValue class="did__value" :metric="part.metric" /></p>
          </template>
          <template v-else>
            <FigureValue class="did__value" :metric="told(thing, key)?.figure.metric ?? null" />
            <span v-if="isAvailable(told(thing, key)?.before)" class="did__before"><ChangeBadge :percent="told(thing, key).change.percent" :direction="told(thing, key).change.direction" :favourable="told(thing, key).change.favourable" /> <small>{{ word('was') }} <FigureValue :metric="told(thing, key).before" /></small></span>
          </template>
        </div>
      </template>
    </CompareTable>
    <ListNotes :notes="[before ? word('beforeDays', { days: formatDateRange(before.from, before.to, locale) }) : null, ...notes].filter(Boolean)" />
  </div>
</template>

<style scoped>
.did { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); }
.did__model { max-width: 22rem; }
.did__cell { display: grid; justify-items: start; gap: var(--space-1); }
.did__cell p { display: grid; margin: 0; }
.did__cell p + p { margin-block-start: var(--space-2); }
.did__cell small { font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-muted); }
.did__value { font-size: var(--type-2); font-weight: 500; font-variant-numeric: tabular-nums; }
.did__before { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-2); }
</style>
