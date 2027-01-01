<script setup>
/*
 * What waits to be decided over the companies: the open decisions of each, a dot for each of them, and under them the capital that is asked for,
 * every sum in the currency of who asks. The way goes to the company with the most of them.
 */
import { computed } from 'vue';
import DotCount from '../../layout/DotCount.vue';
import FactCell from './FactCell.vue';
import OpenableName from '../../OpenableName.vue';
import UiButton from '../../UiButton.vue';
import { calledBy } from '../../../lib/bilingual.js';
import { formatNumber } from '../../../lib/format.js';
import { isTold, pageOf } from '../../../lib/strategy/group.js';
import { isolateFigures } from '../../figureText.js';
import { numberOf } from '../../../lib/strategy/standing.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** The two lines, as `waitingIn` gives them; either may be missing. */
    decisions: { type: Object, default: null },
    asked: { type: Object, default: null },
    called: { type: Function, required: true },
});
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.group.stand.${key}`, values);
const rows = computed(() => (props.decisions?.of ?? []).map((of) => ({
    id: of.company_id, name: props.called(of.company_id), count: numberOf(of), to: of.fact?.link ? pageOf(of.fact.link, of.company_id) : null,
    why: isTold(of) ? null : sentenceOf(of.fact?.why_none ?? of.why_none, locale.value) ?? t('strategy.parts.notKnown'),
})).sort((one, other) => (other.count ?? -1) - (one.count ?? -1)));
const most = computed(() => Math.max(0, ...rows.value.map(({ count }) => count ?? 0)));
const first = computed(() => (rows.value[0]?.count > 0 ? rows.value[0] : null));
const sums = computed(() => (props.asked?.of ?? []).filter(isTold));
</script>

<template>
  <div class="waits">
    <ul v-if="rows.length > 0">
      <li v-for="one in rows" :key="one.id">
        <OpenableName :to="one.to" class="waits__name"><bdi>{{ one.name }}</bdi></OpenableName>
        <b v-if="one.why === null">{{ formatNumber(one.count, { locale }) }}</b><small v-else>{{ isolateFigures(one.why) }}</small>
        <DotCount v-if="one.count > 0" :count="one.count" :lines="2" :beside="most" aria-hidden="true" />
      </li>
    </ul>
    <section v-if="sums.length > 0" class="waits__asked">
      <h3>{{ sentenceOf(asked.title, locale) }}</h3>
      <div v-for="of in sums" :key="of.company_id"><bdi>{{ called(of.company_id) }}</bdi><FactCell :of="of" bare /></div>
    </section>
    <UiButton v-if="first" variant="primary" :to="first.to" :aria-label="calledBy(word('toDecisions'), word('decisionsOf', { company: first.name }))">{{ word('toDecisions') }}</UiButton>
  </div>
</template>

<style scoped>
.waits { display: grid; justify-items: start; gap: var(--space-4); min-width: 0; }
.waits ul { display: grid; gap: var(--space-3); inline-size: 100%; margin: 0; padding: 0; list-style: none; }
.waits li { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: center; gap: var(--space-1) var(--space-3); }
.waits__name { font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: anywhere; }
.waits b { font-size: var(--type-4); font-weight: var(--weight-figure); line-height: var(--leading-tight); }
.waits li:first-child b { font-size: var(--type-6); font-weight: var(--weight-lead); }
.waits li > :deep(:nth-child(3)) { grid-column: 1 / -1; }
.waits small { grid-column: 1 / -1; font-size: var(--type-1); line-height: var(--leading-body); }
.waits__asked { display: grid; gap: var(--space-1); inline-size: 100%; font-size: var(--type-1); line-height: var(--leading-body); }
.waits__asked h3 { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); }
.waits__asked div { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: 0 var(--space-3); min-width: 0; }
</style>
