<script setup>
/*
 * What is followed, gathered by how it stands: a column of balls for each standing, from what cannot be seen to what was seen on time, a ball
 * for each thing, and the fewer there are the larger they stand. A column can be pressed to see only what is in it, and pressed again to see all.
 *
 *     <StandColumns :columns="[{ key, name, count, says }]" :picked="…" :label @pick="(key) => …" />
 */
import { computed } from 'vue';
import { formatNumber } from '../../../lib/format.js';
import { STANDS } from '../../../lib/strategy/look.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ columns: { type: Array, required: true }, label: { type: String, required: true }, picked: { type: String, default: '' } });
const emit = defineEmits(['pick']);
const { locale } = useI18n();
const MOST = 15;
/** As large as the widest column leaves room for: the balls are the drawing, and fill their piece. */
const ball = computed(() => { const most = Math.max(1, ...props.columns.map(({ count }) => count)); return most <= 4 ? 'lg' : most <= 8 ? 'md' : 'sm'; });
</script>

<template>
  <ul class="columns" :class="`columns--${ball}`" :aria-label="label">
    <li v-for="one in columns" :key="one.key" :class="[`hue-${STANDS[one.key]?.hue ?? 'graphite'}`, `is-${STANDS[one.key]?.mark ?? 'rests'}`]">
      <button type="button" :aria-pressed="picked === one.key" :title="one.says" @click="emit('pick', picked === one.key ? '' : one.key)">
        <span class="columns__balls" aria-hidden="true"><i v-for="n in Math.min(MOST, one.count)" :key="n" /></span>
        <b class="num">{{ formatNumber(one.count, { locale }) }}</b><span class="columns__name">{{ one.name }}</span>
      </button>
    </li>
  </ul>
</template>

<style scoped>
.columns { display: grid; grid-template-columns: repeat(auto-fit, minmax(6.5rem, 1fr)); align-items: end; gap: var(--space-3); margin: auto 0 0; padding: 0; list-style: none; }
.columns li { align-self: stretch; }
.columns button { display: flex; flex-direction: column; align-items: flex-start; justify-content: flex-end; gap: 2px; inline-size: 100%; block-size: 100%; padding: var(--space-3); border: 0; border-radius: var(--corner-inner); background: none; color: var(--text); font: inherit; font-size: var(--type-1); line-height: var(--leading-head); text-align: start; cursor: pointer; }
.columns button:hover, .columns button[aria-pressed='true'] { background: var(--ring-rest); }
.columns b { margin-block-start: var(--space-3); font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
/* Two lines each, so that all stand on one ground. */
.columns__name { min-block-size: 2lh; color: var(--text-2); }
.columns__balls { display: flex; flex-wrap: wrap-reverse; gap: var(--space-1); align-content: flex-start; --ball: 30px; }
.columns i { display: block; inline-size: var(--ball); block-size: var(--ball); border-radius: var(--corner-pill); background: radial-gradient(circle at 35% 30%, var(--hue-lit), var(--hue-deep)); }
.columns .is-late i { background: linear-gradient(90deg, var(--hue) 50%, transparent 50%); box-shadow: inset 0 0 0 3px var(--hue); }
.columns .is-out i { background: repeating-linear-gradient(135deg, var(--hue) 0 3px, transparent 3px 7px); box-shadow: inset 0 0 0 3px var(--hue); }
.columns :is(.is-open, .is-asks, .is-held) i { background: none; box-shadow: inset 0 0 0 3px var(--hue); }
.columns .is-rests i { background: none; box-shadow: inset 0 0 0 3px var(--rest-lit); }
.columns--lg .columns__balls { --ball: 56px; flex-direction: column-reverse; flex-wrap: nowrap; }
.columns--md .columns__balls { --ball: 40px; }
@media (max-width: 640px) { .columns { grid-template-columns: repeat(3, minmax(0, 1fr)); gap: var(--space-2); } .columns button { padding: var(--space-2); } .columns--lg .columns__balls { --ball: 40px; } }
</style>
