<script setup>
/*
 * What each engagement lets its adviser be given, part by part: a part a row, an engagement a column under its number, and the names behind
 * the numbers beside it. What may be given now is whole; what an engagement that has not begun or waits for a second person would open is
 * hatched, because it did not happen; what stays closed is a ring. What is withheld wherever it would stand is counted by itself.
 *
 * `engagements`: { key, name, to, about, days, far, waits, isPlan, areas, opens, copies }.
 */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import { fillOf } from '../../charts/looks.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { formatNumber } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    engagements: { type: Array, required: true },
    /** `meta.choices` of the same answer: the parts there are, in the order of the server. */
    choices: { type: Object, required: true },
});
const near = defineModel('near', { type: [String, Number], default: null });
const { t, locale } = useI18n();

const groups = computed(() => {
    const named = (rows, has) => rows.map((one) => ({ key: one.key, name: inLocale(one, 'name', locale.value), has: (terms) => has(terms).includes(one.key) }));

    return [
        { key: 'areas', name: t('legal.adviser.opens'), rows: named(props.choices.areas, ({ areas }) => areas) },
        { key: 'opens', name: t('legal.adviser.engage.kinds'), rows: [...named(props.choices.categories, ({ opens }) => opens), { key: 'copies', name: t('legal.adviser.copies'), has: ({ copies }) => copies }] },
    ];
});
const look = (one, row) => (row.has(one) ? (one.isPlan ? 'ahead' : 'open') : 'closed');
const SAYS = { open: 'legal.adviser.matrix.open', ahead: 'legal.adviser.matrix.ahead', closed: 'legal.adviser.matrix.closed' };
const looks = computed(() => ['open', 'ahead', 'closed'].filter((key) => props.engagements.some((one) => groups.value.some(({ rows }) => rows.some((row) => look(one, row) === key)))));
const number = (n) => formatNumber(n + 1, { locale: locale.value });
</script>

<template>
  <div class="given" @pointerleave="near = null">
    <ol class="given__who">
      <li v-for="(one, n) in engagements" :key="one.key" :class="{ 'is-quiet': near !== null && near !== one.key }" @pointerenter="near = one.key" @focusin="near = one.key" @focusout="near = null">
        <b class="given__number num" :class="{ 'given__number--plan': one.isPlan }" aria-hidden="true">{{ number(n) }}</b>
        <div class="given__says">
          <OpenableName :to="one.to" class="given__to"><bdi>{{ one.name }}</bdi></OpenableName>
          <p v-if="one.about">{{ one.about }}</p>
          <p v-if="one.purpose" class="given__for"><bdi>{{ one.purpose }}</bdi></p>
          <p class="given__days"><b v-if="one.far">{{ isolateFigures(one.far) }}</b> {{ isolateFigures(one.days) }}</p>
          <p v-for="line in one.waits" :key="line.says" class="given__waits" :class="{ 'given__waits--ours': line.ours }">{{ isolateFigures(line.says) }}</p>
        </div>
      </li>
    </ol>
    <div v-for="(group, g) in groups" :key="group.key" class="given__table" :class="{ 'given__table--next': g > 0 }">
      <table>
        <caption>{{ group.name }}</caption>
        <colgroup><col /><col v-for="one in engagements" :key="one.key" class="given__col" /></colgroup>
        <thead>
          <tr>
            <td />
            <th v-for="(one, n) in engagements" :key="one.key" scope="col" :class="{ 'is-quiet': near !== null && near !== one.key }"><b class="given__number num" :class="{ 'given__number--plan': one.isPlan }" aria-hidden="true">{{ number(n) }}</b><span class="sr-only">{{ one.name }}</span></th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="row in group.rows" :key="row.key">
            <th scope="row">{{ row.name }}</th>
            <td v-for="one in engagements" :key="one.key" :class="{ 'is-quiet': near !== null && near !== one.key }" @pointerenter="near = one.key">
              <svg viewBox="0 0 20 20" class="given__mark" aria-hidden="true">
                <circle v-if="look(one, row) === 'closed'" cx="10" cy="10" r="4" class="given__ring" />
                <circle v-else cx="10" cy="10" r="8" :fill="look(one, row) === 'ahead' ? fillOf('hatch', 'orchid') : 'var(--orchid-hue)'" />
              </svg>
              <span class="sr-only">{{ t(SAYS[look(one, row)]) }}</span>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
    <ul class="given__key" aria-hidden="true">
        <li v-for="key in looks" :key="key">
          <svg viewBox="0 0 20 20" class="given__mark"><circle v-if="key === 'closed'" cx="10" cy="10" r="4" class="given__ring" /><circle v-else cx="10" cy="10" r="8" :fill="key === 'ahead' ? fillOf('hatch', 'orchid') : 'var(--orchid-hue)'" /></svg>{{ t(SAYS[key]) }}
        </li>
    </ul>
  </div>
</template>

<style scoped>
.given { display: grid; gap: var(--space-5) var(--space-6); container-type: inline-size; }
.given p { margin: 0; }
.given ol, .given ul { margin: 0; padding: 0; list-style: none; }
.given__who { display: grid; align-content: start; gap: var(--space-4); }
.given__who li { display: grid; grid-template-columns: auto minmax(0, 1fr); gap: var(--space-3); }
.given__who li, .given th, .given td { transition: opacity var(--time-quick); }
.given .is-quiet { opacity: 0.4; }
.given__number { display: inline-grid; place-items: center; inline-size: var(--space-6); block-size: var(--space-6); border-radius: var(--corner-pill); background: var(--orchid-hue); color: var(--orchid-on); font-size: var(--type-1); font-weight: var(--weight-figure); }
.given__number--plan { background: none; box-shadow: inset 0 0 0 2px var(--orchid-hue); color: var(--text); }
.given__says { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.given__to { font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text); text-decoration: none; overflow-wrap: anywhere; }
.given__to:hover { text-decoration: underline; text-underline-offset: 3px; }
.given__for { color: var(--text); }
.given__days b { font-weight: var(--weight-name); color: var(--text); }
.given__waits--ours { font-weight: var(--weight-name); color: var(--amber-ink); }
.given__table { overflow-x: auto; }
.given table { inline-size: 100%; border-collapse: collapse; table-layout: fixed; }
.given caption { padding-block-end: var(--space-1); font-size: var(--type-1); line-height: var(--leading-head); color: var(--text-2); text-align: start; }
.given th, .given td { padding: var(--space-1) 0; font-size: var(--type-1); font-weight: var(--weight-text); line-height: var(--leading-head); text-align: start; }
.given tbody th { padding-inline-end: var(--space-3); color: var(--text); }
.given__col { inline-size: var(--space-7); }
.given td, .given th[scope='col'] { text-align: center; }
.given tbody tr + tr > * { border-block-start: 1px solid var(--line); }
.given__mark { display: inline-block; inline-size: var(--space-5); block-size: var(--space-5); vertical-align: middle; }
.given__ring { fill: none; stroke: var(--text-3); stroke-width: 1.5; }
.given__key { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); font-size: var(--type-0); color: var(--text-2); }
.given__key li { display: inline-flex; align-items: center; gap: var(--space-1); }
/* Under the first table the numbers are over the same columns already. */
@container (max-width: 1019.98px) {
    .given__table--next thead { position: absolute; inline-size: 1px; block-size: 1px; overflow: hidden; clip-path: inset(50%); }
}
@container (min-width: 640px) {
    .given { grid-template-columns: minmax(0, 15rem) minmax(0, 1fr); }
    .given__who { grid-row: 1 / span 3; }
    .given > :not(.given__who) { grid-column: 2; }
}
@container (min-width: 1020px) {
    .given { grid-template-columns: minmax(0, 1fr) repeat(2, minmax(0, 24rem)); }
    .given__who { grid-row: 1 / span 2; }
    .given > .given__table--next { grid-column: 3; }
    .given > .given__key { grid-column: 2 / -1; }
}
</style>
