<script setup>
/*
 * Every subject that is watched for one entity.
 *
 * What was found leads, each finding a way to where it is seen to; a look that did not finish stands before it, because it found
 * nothing only in the sense that nobody knows. What was looked at and is in order is one line of names. Beside it the rounds: how
 * often each subject comes round, and what its last look came to. The days to come are said once, with whose turn each is.
 */
import { computed, ref } from 'vue';
import FigureText from '../../ui/FigureText.vue';
import Gripping from '../../layout/Gripping.vue';
import HoldsLine from '../compliance/HoldsLine.vue';
import LookResult from './LookResult.vue';
import NextLooks from './NextLooks.vue';
import Rounds from './Rounds.vue';
import Tile from '../../layout/Tile.vue';
import { isolateFigures } from '../../figureText.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { counted, said } from '../../../lib/legalDuty.js';
import { PASSES, allFresh, findingLine, gapsOf, isUnfinished, summed } from '../../../lib/legalMonitoring.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    rows: { type: Array, required: true },
    /** `{ paid_research, may_change }`. */
    meta: { type: Object, required: true },
    /** (subject) => the address of what became of each look at it. */
    addressOf: { type: Function, required: true },
});

const { t, tn, locale } = useI18n();
const near = ref(null);
const day = (at) => formatDate(at, locale.value);

const sums = computed(() => summed(props.rows));
const fresh = computed(() => allFresh(props.rows));
const lines = computed(() => [
    t('legal.monitoring.ofAll', { n: formatNumber(props.rows.length, { locale: locale.value }) }),
    fresh.value && t('legal.monitoring.allNew'),
    ...['unfinished', 'blind', 'never'].filter((key) => sums.value[key] > 0).map((key) => tn(`legal.monitoring.${key}`, sums.value[key])),
    t(props.meta.paid_research ? 'legal.monitoring.researchOn' : 'legal.monitoring.researchOff'),
].filter(Boolean).map(isolateFigures));

function lookOf({ last }) {
    if (last === null) return 'never';
    if (isUnfinished(last)) return 'stopped';
    if (last.state.code === 'running') return 'running';

    return last.found > 0 ? 'found' : 'nothing';
}
const all = computed(() => props.rows.map((row) => ({
    ...row,
    key: row.subject.code,
    name: said(row.subject, locale.value),
    cadenceName: said(row.cadence, locale.value),
    look: lookOf(row),
    blind: row.last !== null && !isUnfinished(row.last) && gapsOf(row.last).length > 0,
    to: props.addressOf(row.subject.code),
})));

/** What somebody has to read: what did not finish, what could not see everything, then what was found. */
const RANK = { stopped: 0, running: 3, found: 2 };
const rank = (row) => (row.look !== 'stopped' && row.blind ? 1 : RANK[row.look]);
const toRead = computed(() => all.value.filter((row) => row.look in RANK || row.blind).toSorted((a, b) => rank(a) - rank(b)));
const inOrder = computed(() => all.value.filter((row) => row.look === 'nothing' && !row.blind));
const never = computed(() => all.value.filter((row) => row.look === 'never'));

/** Nothing has been looked at: the days of the first looks are what there is to say. */
const isFirst = computed(() => never.value.length === all.value.length);

const looked = computed(() => [...new Set(all.value.filter(({ last }) => last).map(({ last }) => day(last.started_at)))]);
/** What is in order, a line to each day it was looked at, the latest first. A day that all looks share stands over them, and not here. */
const calm = computed(() => Object.entries(Object.groupBy(inOrder.value, ({ last }) => day(last.started_at)))
    .sort(([, [one]], [, [other]]) => other.last.started_at.localeCompare(one.last.started_at))
    .map(([on, items]) => ({ on, items, word: looked.value.length > 1 ? isolateFigures(`${t('legal.monitoring.nothing')}${locale.value === 'ar' ? '، ' : ', '}${on}`) : t('legal.monitoring.nothing') })));
const says = (row) => {
    if (row.look === 'never') return t('legal.monitoring.notYet');
    if (row.look === 'stopped' || row.look === 'running') return said(row.last.state, locale.value);

    const found = row.last.findings.map((one) => findingLine(one, { t, locale: locale.value, freshSaid: fresh.value }));

    return [
        ...(found.length > 0 || row.last.findings_withheld > 0 ? found : [t('legal.monitoring.nothing')]),
        row.last.findings_withheld > 0 && tn('legal.monitoring.withheld', row.last.findings_withheld),
        row.blind && tn('legal.monitoring.couldNotSee', gapsOf(row.last).length),
    ].filter(Boolean).join('. ');
};
const rings = computed(() => Object.values(Object.groupBy(all.value, ({ cadence }) => cadence.code)).map((held) => ({
    key: held[0].cadence.code,
    name: held[0].cadenceName,
    beads: held.map((row) => ({ key: row.key, name: row.name, look: row.look, blind: row.blind, found: row.last?.found, says: says(row), to: row.to })),
})));
/** Whose turn it is on each day to come. */
const next = computed(() => Object.entries(Object.groupBy(all.value.filter(({ next_on: on }) => on), ({ next_on: on }) => on)).sort(([a], [b]) => a.localeCompare(b)).map(([on, held]) => ({ on, held })));
</script>

<template>
  <Gripping form="step" :wide="7">
    <template #lead="{ grips }">
      <Tile rank="lead" :title="t('legal.monitoring.found')" :period="looked.length === 1 ? isolateFigures(t('legal.monitoring.lastLook', { date: looked[0] })) : null" :wide="12" :grips="grips">
        <div class="told">
          <p class="count"><FigureText class="big" :metric="counted(sums.found)" kind="count" /></p>
          <ul class="lines"><li v-for="line in lines" :key="line">{{ line }}</li></ul>
        </div>
        <ul v-if="toRead.length > 0" class="found" :aria-label="t('legal.monitoring.result')">
          <li v-for="row in toRead" :key="row.key" :class="{ 'is-near': near === row.key }" @pointerenter="near = row.key" @pointerleave="near = null">
            <p><router-link :to="row.to" class="name">{{ row.name }}</router-link><span>{{ row.cadenceName }}<template v-if="looked.length > 1">{{ locale === 'ar' ? '، ' : ', ' }}<bdi>{{ day(row.last.started_at) }}</bdi></template></span></p>
            <LookResult :look="row.last" linked :fresh-said="fresh" />
          </li>
        </ul>
        <HoldsLine v-for="one in calm" :key="one.on" :word="one.word" :items="one.items" :counted="looked.length === 1" />
        <HoldsLine v-if="!isFirst" :word="t('legal.monitoring.notYet')" :items="never" icon="calendar" :hue="null" />
        <template v-else>
          <p class="none">{{ t('legal.monitoring.notYet') }}</p>
          <NextLooks v-model:near="near" :days="next" />
        </template>
      </Tile>
    </template>
    <template #beside="{ grips }">
      <Tile hue="teal" :title="t('legal.monitoring.subjects')" :wide="12" :grips="grips">
        <Rounds v-model:near="near" class="rounds-here" :rings="rings" :label="t('legal.monitoring.subjects')" />
        <p v-if="meta.may_change" class="often"><router-link :to="{ name: 'legal.settings', hash: '#often' }">{{ t('legal.monitoring.howOften') }}</router-link></p>
      </Tile>
    </template>
    <template v-if="next.length > 0 && !isFirst" #default><Tile :title="t('legal.monitoring.next')"><NextLooks v-model:near="near" :days="next" /></Tile></template>
  </Gripping>

  <p class="also">
    {{ t('legal.monitoring.also') }}
    <template v-for="(pass, at) in PASSES" :key="pass">
      <template v-if="at > 0">{{ locale === 'ar' ? '، ' : ', ' }}</template><router-link :to="addressOf(pass)">{{ t(`legal.monitoring.passes.${pass}`) }}</router-link>
    </template>
  </p>
</template>

<style scoped>
.told { display: flex; flex-wrap: wrap; align-items: end; gap: var(--space-2) var(--space-6); margin-block-end: var(--space-5); }
.count { margin: 0; font-size: var(--type-7); line-height: var(--leading-tight); }
.lines { margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.found { margin: 0 0 var(--space-3); padding: 0; list-style: none; container-type: inline-size; }
.found li { display: grid; gap: var(--space-1) var(--space-5); padding: var(--space-2) var(--space-3); margin-inline: calc(-1 * var(--space-3)); border-radius: var(--corner-small); }
.found li.is-near { background: var(--fill-b); }
.found p { margin: 0; font-size: var(--type-1); line-height: var(--leading-head); color: var(--text-2); }
.found p span { display: block; }
.name { font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text); text-decoration: none; }
.name:hover { text-decoration: underline; text-underline-offset: 4px; }
@container (min-width: 480px) { .found li { grid-template-columns: minmax(0, 11rem) minmax(0, 1fr); } }
.none { margin: 0 0 var(--space-5); font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-head); }
.often { margin: auto 0 0; font-size: var(--type-1); }
.often a, .also a { color: inherit; text-underline-offset: 4px; }
.also { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
</style>
