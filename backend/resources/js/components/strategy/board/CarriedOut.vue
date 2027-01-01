<script setup>
/*
 * Whether what was approved was also carried out: how many of all, with a disc for each decision, full where it is done, half
 * full where it is under way, hollow where nobody has begun and hatched where it was closed without; more than twelve are one run of lengths. The ways no decision stands in are
 * named in one sentence, and how a decision comes to be counted stands under them.
 *
 *     <CarriedOut :steps="[{ key: 'waits' | 'underway' | 'done' | 'dropped', name, count }]" :grips />
 */
import { computed } from 'vue';
import Tile from '../../layout/Tile.vue';
import { formatFacts, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ steps: { type: Array, required: true }, /** Decisions that are not open to this reader are not counted here. */ withheld: { type: Boolean, default: false }, grips: { type: Object, default: undefined } });
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.board.account.${key}`, values);
const number = (value) => formatNumber(value, { locale: locale.value });
const there = computed(() => props.steps.filter(({ count }) => count > 0));
const all = computed(() => there.value.reduce((sum, { count }) => sum + count, 0));
const done = computed(() => props.steps.find(({ key }) => key === 'done')?.count);
/** Where nothing stands: said once, by name, and never as a row of noughts. */
const empty = computed(() => props.steps.filter(({ key, count }) => key !== 'done' && !(count > 0)));
/** So few that each has a disc of its own. */
const MOST = 12;
const discs = computed(() => (all.value > MOST ? [] : there.value.flatMap(({ key, count }) => Array.from({ length: count }, () => key))));
</script>

<template>
  <Tile :title="word('carried')" :hue="all > 0 ? 'teal' : null" :wide="12" :grips="grips">
    <template v-if="all > 0">
      <p class="carried"><b class="num">{{ number(done) }}</b><span>{{ isolateFigures(word('doneOf', { all: number(all) })) }}</span></p>
      <p class="carried__said">{{ word('doneSaid') }}</p>
      <span v-if="discs.length > 0" class="carried__discs" aria-hidden="true"><i v-for="(key, at) in discs" :key="at" :class="`is-${key}`" /></span>
      <span v-else class="carried__run" aria-hidden="true"><i v-for="one in there" :key="one.key" :class="`is-${one.key}`" :style="{ flexGrow: one.count }" /></span>
      <p v-if="there.some(({ key }) => key !== 'done')" class="carried__names"><span v-for="one in there.filter(({ key }) => key !== 'done')" :key="one.key"><b class="num">{{ number(one.count) }}</b> {{ one.name }}</span></p>
      <p v-if="empty.length > 0" class="carried__none">{{ word('noneIs') }} <span>{{ formatFacts(empty.map(({ name }) => name), locale) }}</span></p>
    </template>
    <p v-else class="note">{{ withheld ? t('strategy.parts.region.withheld') : word('noneApproved') }}</p>
    <p class="carried__rule">{{ word('doneNote') }}</p>
  </Tile>
</template>

<style scoped>
.carried { display: flex; align-items: baseline; gap: var(--space-2); margin: 0; font-size: var(--type-2); }
.carried b { font-size: var(--type-6); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.carried__said { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); }
/* The run is the drawing of the block: it takes the room the words leave, as far as it stays a run. */
.carried__run { direction: ltr; display: flex; flex: 1 1 26px; gap: 4px; min-block-size: 26px; max-block-size: 44px; margin-block: var(--space-3) auto; }
.carried__discs { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block: var(--space-3) auto; }
.carried__discs i { inline-size: 44px; block-size: 44px; }
.carried__run i { flex: 1 1 0; }
:is(.carried__run, .carried__discs) i { border-radius: var(--corner-pill); box-shadow: inset 0 0 0 3px currentColor; }
:is(.carried__run, .carried__discs) .is-done { background: currentColor; }
:is(.carried__run, .carried__discs) .is-underway { background: linear-gradient(90deg, currentColor 50%, transparent 50%); }
:is(.carried__run, .carried__discs) .is-dropped { background: repeating-linear-gradient(135deg, currentColor 0 2px, transparent 2px 6px); box-shadow: none; }
.carried__names { display: grid; gap: 2px; margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-head); }
.carried__none, .carried__rule { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.carried__rule { opacity: 0.82; }
.note { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
</style>
