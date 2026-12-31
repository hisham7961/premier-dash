<script setup>
/*
 * Where the open tasks stand: a column for each stage they stand in, in the order of their way, and a disc for each task. What waits to begin
 * is a ring, what goes on is filled, what waits for a person is amber, what is stuck is coral. Under 640 a stage is a row.
 */
import { computed } from 'vue';
import { formatNumber } from '../../../lib/format.js';
import { toldAs } from '../../../lib/workforce/states.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `by_stage` of `GET costs/load`: how many tasks stand in each. */
    stages: { type: Object, required: true },
});
const { t, locale } = useI18n();
const WAY = [['planned', 'ring'], ['queued', 'ring'], ['waiting', 'ring'], ['running', 'on'], ['stopping', 'on'], ['needs_answer', 'person'], ['needs_approval', 'person'], ['paused', 'person'], ['blocked', 'stuck'], ['failed', 'stuck'], ['in_review', 'look']];
/** More discs than these in one column are said by its figure alone. */
const MOST = 60;
const place = (stage) => WAY.findIndex(([name]) => name === stage);
const columns = computed(() => Object.entries(props.stages).filter(([, orders]) => orders > 0)
    .sort(([one], [other]) => (place(one) + 99) % 99 - (place(other) + 99) % 99)
    .map(([stage, orders]) => ({ stage, orders, look: WAY[place(stage)]?.[1] ?? 'ring', word: t(`workforce.parts.states.order.${toldAs('order', stage).key}`) })));
/** So many discs stand beside each other that the highest column stays low. */
const across = computed(() => Math.max(2, Math.ceil(Math.max(...columns.value.map(({ orders }) => Math.min(MOST, orders)), 1) / 6)));
</script>

<template>
  <div class="stages">
    <ul :style="{ '--across': across }">
      <li v-for="one in columns" :key="one.stage" :class="`is-${one.look}`">
        <span class="stages__discs" aria-hidden="true"><i v-for="n in Math.min(MOST, one.orders)" :key="n" /></span>
        <span class="stages__said"><b>{{ formatNumber(one.orders, { locale }) }}</b> <span>{{ one.word }}</span></span>
      </li>
    </ul>
  </div>
</template>

<style scoped>
.stages { container-type: inline-size; min-inline-size: 0; }
.stages ul { display: flex; align-items: end; justify-content: space-between; gap: var(--space-3); margin: 0; padding: 0; list-style: none; }
.stages li { --disc: 18px; --hue: var(--sky-lit); display: grid; flex: 1 1 0; gap: var(--space-3); min-inline-size: 0; }
.stages .is-person { --hue: var(--amber-lit); }
.stages .is-stuck { --hue: var(--coral-lit); }
.stages .is-look { --hue: var(--teal-lit); }
.stages__discs { display: flex; flex-wrap: wrap-reverse; align-content: start; gap: var(--space-1); max-inline-size: calc(var(--across) * (var(--disc) + var(--space-1))); }
.stages__discs i { box-sizing: border-box; inline-size: var(--disc); block-size: var(--disc); border: 2px solid var(--hue); border-radius: var(--corner-pill); background: var(--hue); }
.stages .is-ring i { background: none; }
.stages__said { display: grid; align-content: start; min-block-size: 76px; padding-block-start: var(--space-2); border-block-start: 2px solid var(--hue); font-size: var(--type-1); line-height: var(--leading-head); color: var(--text-2); }
.stages__said b { font-size: var(--type-4); font-weight: var(--weight-figure); color: var(--text); }
@container (max-width: 640px) {
    .stages ul { display: grid; gap: var(--space-3); }
    .stages li { grid-template-columns: 116px minmax(0, 1fr); align-items: center; }
    .stages__discs { --disc: 14px; max-inline-size: none; }
    .stages__said { grid-column: 1; grid-row: 1; display: flex; align-items: baseline; gap: var(--space-2); min-block-size: 0; padding: 0; border: 0; }
    .stages__said b { flex: none; inline-size: 24px; font-size: var(--type-3); }
}
</style>
