<script setup>
/*
 * All plans along the same time, a line each: the bar runs from its first day to its last, solid for the one in force, hatched for what is only
 * written, and a line across all of them is today. Who looks after it and what it costs stand once, under its name; its days are the bar and are
 * written at its end. What it is for opens under the line.
 */
import { computed, ref, useId } from 'vue';
import OpenableName from '../../OpenableName.vue';
import OpensUnder from '../../motion/OpensUnder.vue';
import ResultsBar from './ResultsBar.vue';
import StatusChip from '../../StatusChip.vue';
import UiIcon from '../../UiIcon.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { countryName } from '../../../lib/countries.js';
import { formatDate, formatFacts, formatList } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { lastsFrom, sumsOf, VERSION_TONES } from '../../../lib/strategy/plans.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ plans: { type: Array, required: true } });
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`strategy.plans.list.${key}`, values);
const id = useId();
const open = ref(null);
const dayOf = (value) => (value ? Date.parse(`${value}T00:00:00Z`) : null);
const now = Date.now();

const span = computed(() => {
    const days = [now, ...props.plans.flatMap(({ shown }) => [dayOf(shown?.starts_on), dayOf(shown?.ends_on)])].filter((day) => day !== null);
    const [from, to] = [Math.min(...days), Math.max(...days)];

    return { from, to, at: (day) => ((day - from) / Math.max(1, to - from)) * 100 };
});
const today = computed(() => ({ 'inset-inline-start': `${span.value.at(now)}%` }));
const ends = computed(() => ({ from: formatDate(new Date(span.value.from).toISOString().slice(0, 10), locale.value), to: formatDate(new Date(span.value.to).toISOString().slice(0, 10), locale.value) }));

const rows = computed(() => props.plans.map((one) => {
    const { shown } = one;
    const [from, to] = [dayOf(shown?.starts_on), dayOf(shown?.ends_on)];
    const start = from === null ? 0 : span.value.at(from), end = to === null ? 100 : span.value.at(to);

    return {
        key: one.id, one, to: `/strategy/plans/${one.id}`, look: one.state.value, state: sentenceOf(one.state.label, locale.value), tone: VERSION_TONES[one.state.value],
        bar: from === null && to === null ? null : { 'inset-inline-start': `${start}%`, 'inline-size': `max(8px, ${end - start}%)` },
        days: shown ? lastsFrom(shown.starts_on, shown.ends_on, (key, values) => t(`strategy.plans.${key}`, values), locale.value) : null,
        about: formatFacts([shown?.owner ? asWritten(shown.owner.name) : word('noOwner'), shown?.budget === null ? word('budgetWithheld') : shown?.budget.length > 0 ? formatList(sumsOf(shown.budget, locale.value), locale.value) : null], locale.value),
        summary: shown?.summary && shown.summary !== one.name ? asWritten(shown.summary) : null,
        more: [
            shown?.countries.length > 0 ? formatList(shown.countries.map((code) => countryName(code, locale.value)), locale.value) : null,
            shown ? formatFacts([tn('strategy.plans.list.objectives', shown.objectives), tn('strategy.plans.list.initiatives', shown.initiatives)], locale.value) : null,
            one.instead_of ? word('insteadOf', { name: asWritten(one.instead_of.name) }) : null,
        ].filter(Boolean),
        results: one.version_in_force !== null ? (one.results ?? []).filter(({ count }) => count > 0) : [],
        late: one.late > 0 ? tn('strategy.plans.list.late', one.late) : null,
        waits: [
            one.waiting_version ? { key: 'waits', tone: 'warning', label: word('waits', { n: one.waiting_version }) } : null,
            one.has_open_review ? { key: 'review', tone: 'warning', label: word('review') } : null,
            one.drafts > 0 && one.version_in_force !== null ? { key: 'draft', tone: 'info', label: word('draft') } : null,
        ].filter(Boolean),
    };
}));
</script>

<template>
  <div class="time">
    <div class="time__scale" aria-hidden="true"><span>{{ ends.from }}</span><span>{{ ends.to }}</span></div>
    <ul>
      <li v-for="row in rows" :key="row.key">
        <div class="plan">
          <div class="plan__is"><h3><OpenableName :to="row.to"><bdi>{{ row.one.name }}</bdi></OpenableName></h3><p>{{ isolateFigures(row.about) }}</p></div>
          <div class="plan__run">
            <div class="plan__track" dir="ltr" aria-hidden="true"><i v-if="row.bar" class="plan__bar" :class="`is-${row.look}`" :style="row.bar" /><i class="plan__today" :style="today" /></div>
            <p><StatusChip :tone="row.tone" :label="row.state" /><span v-if="row.days">{{ isolateFigures(row.days) }}</span></p>
          </div>
          <button type="button" :aria-expanded="open === row.key" :aria-controls="`${id}-${row.key}`" :aria-label="t('strategy.plans.goals.moreOf', { what: row.one.name })" @click="open = open === row.key ? null : row.key"><UiIcon name="chevron" :size="16" /></button>
        </div>
        <div v-if="row.waits.length > 0 || row.late" class="plan__waits"><span v-if="row.late" class="is-late">{{ isolateFigures(row.late) }}</span><StatusChip v-for="one in row.waits" :key="one.key" :tone="one.tone" :label="one.label" /></div>
        <OpensUnder :id="`${id}-${row.key}`" :open="open === row.key">
          <div class="plan__more"><p v-if="row.summary" class="plan__for"><bdi>{{ row.summary }}</bdi></p><p v-for="line in row.more" :key="line">{{ isolateFigures(line) }}</p><ResultsBar v-if="row.results.length > 0" :results="row.results" /></div>
        </OpensUnder>
      </li>
    </ul>
    <p class="time__today"><i aria-hidden="true" />{{ word('today') }}</p>
  </div>
</template>

<style scoped>
.time { container-type: inline-size; padding: var(--space-4) var(--table-inset); }
.time ul { margin: 0; padding: 0; list-style: none; }
.time li { padding-block: var(--space-3); }
.time p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.time__scale { display: flex; justify-content: space-between; font-size: var(--type-0); color: var(--text-3); }
/* Time runs from left to right, whichever way the words do. */
[dir='rtl'] .time__scale { flex-direction: row-reverse; }
.plan { display: grid; grid-template-columns: minmax(0, 1fr) 44px; align-items: center; gap: var(--space-2) var(--space-4); }
.plan h3 { margin: 0; font-size: var(--type-3); line-height: var(--leading-head); font-weight: var(--weight-name); overflow-wrap: anywhere; }
.plan__run { grid-column: 1 / -1; grid-row: 2; display: grid; gap: var(--space-2); }
.plan__run p { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); }
.plan__track { position: relative; block-size: 26px; border-radius: var(--corner-mark); background: var(--control); }
.plan__track i { position: absolute; }
.plan__bar { inset-block: 0; border-radius: var(--corner-mark); background: var(--azure-hue); }
.plan__bar.is-draft { background: repeating-linear-gradient(135deg, var(--azure-hue) 0 2px, transparent 2px 7px); box-shadow: inset 0 0 0 1px var(--azure-hue); }
.plan__bar.is-ended, .plan__bar.is-replaced { background: var(--rest-lit); }
.plan__today { inset-block: -6px; inline-size: 0; border-inline-start: 2px dotted var(--text); }
.plan button { grid-column: 2; grid-row: 1; display: grid; place-items: center; inline-size: 44px; block-size: 44px; border: 0; border-radius: var(--corner-pill); background: transparent; color: var(--text-3); cursor: pointer; }
.plan button:hover { background: var(--control); color: var(--text); }
.plan button > :deep(svg) { rotate: 90deg; }
.plan button[aria-expanded='true'] > :deep(svg) { rotate: -90deg; }
.plan__waits { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-3); margin-block-start: var(--space-2); font-size: var(--type-1); }
.is-late { color: var(--critical); }
.plan__more { display: grid; gap: var(--space-2); padding-block: var(--space-3) var(--space-2); }
.time .plan__for { max-width: 60ch; font-size: var(--type-2); color: var(--text); }
.time__today { display: flex; align-items: center; gap: var(--space-2); }
.time__today i { block-size: 14px; border-inline-start: 2px dotted var(--text); }
@container (min-width: 46rem) {
    .plan { grid-template-columns: minmax(0, 2fr) minmax(0, 3fr) 44px; }
    .plan__run { grid-column: 2; grid-row: 1; }
    .plan button { grid-column: 3; }
    .time__scale { margin-inline: calc((100% - 44px - 2 * var(--space-4)) * 0.4 + var(--space-4)) calc(44px + var(--space-4)); }
}
</style>
