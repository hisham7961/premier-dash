<script setup>
/*
 * How each company did over the same days, in the currency of its own books, with what it was before. One whose books
 * stand in two accounts is told book by book. A margin is each company's own and is never made into one of all.
 */
import { computed } from 'vue';
import ChangeBadge from '../../ChangeBadge.vue';
import CompareTable from '../CompareTable.vue';
import FigureValue from '../../FigureValue.vue';
import ListNotes from '../../legal/ListNotes.vue';
import { asWritten } from '../../../lib/bilingual.js';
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
});

const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.group.compare.${key}`, values);
const FIGURES = ['ledger_revenue', 'net_profit', 'cash', 'receivables', 'payables'];
const called = computed(() => callsBy(props.scope, locale.value));
const things = computed(() => props.rows.map((one) => ({ key: String(one.company_id), name: called.value(one.company_id), to: pageOf('/strategy/knowledge', one.company_id) })));
const lines = computed(() => [...FIGURES.slice(0, 2), 'net_margin', ...FIGURES.slice(2)].map((key) => ({ key, label: word(`figures.${key}`), note: key === 'net_margin' ? word('marginNote') : null })));
const rowOf = ({ key }) => props.rows.find((one) => String(one.company_id) === key);
const told = (thing, line) => (rowOf(thing).state === 'told' ? rowOf(thing).figures[line] : null);

/** Why something is missing is said once for each company, with the figures it is about. */
const notes = computed(() => props.rows.flatMap((one) => {
    const who = asWritten(called.value(one.company_id));
    if (one.state !== 'told') return [`${who}: ${sentenceOf(one.said, locale.value)}`];
    const all = [...FIGURES.map((key) => ({ label: word(`figures.${key}`), metric: one.figures[key].figure.metric })), { label: word('figures.net_margin'), metric: one.net_margin }];

    return figureNotes(all, { t, locale: locale.value }).map(({ text, labels, all: isAll }) => (isAll ? `${who}: ${text}` : `${who}, ${formatList(labels, locale.value)}: ${text}`));
}));
const before = computed(() => props.rows.find(({ state }) => state === 'told')?.before ?? null);
</script>

<template>
  <div class="did">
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
.did { display: grid; grid-template-columns: minmax(0, 1fr); gap: 8px; }
.did__cell { display: grid; justify-items: start; gap: 2px; }
.did__cell p { display: grid; margin: 0; }
.did__cell p + p { margin-block-start: 6px; }
.did__cell small { font-size: 12.5px; line-height: 1.6; color: var(--text-muted); }
.did__value { font-size: 15px; font-weight: 600; font-variant-numeric: tabular-nums; }
.did__before { display: flex; flex-wrap: wrap; align-items: baseline; gap: 2px 8px; }
</style>
