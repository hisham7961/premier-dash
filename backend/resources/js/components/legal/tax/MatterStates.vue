<script setup>
/*
 * Where every matter stands, as one band: a part as wide as its share, with how many it has. Solid is covered by a rule, tinted is on
 * record, hatched lacks the record it is read from, and an open outline is what nobody has said anything of. Pressing a part keeps it.
 */
import { formatNumber } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    /** `{ key, name, count }`, none of them empty. */
    states: { type: Array, required: true },
    label: { type: String, required: true },
});
const kept = defineModel({ type: String, default: null });
const { locale } = useI18n();
</script>

<template>
  <div class="band" role="group" :aria-label="label">
    <button v-for="one in states" :key="one.key" type="button" class="part" :class="{ 'part--back': kept !== null && kept !== one.key }" :style="{ '--share': one.count }" :aria-pressed="kept === one.key" @click="kept = kept === one.key ? null : one.key">
      <svg aria-hidden="true"><rect x="1" y="1" width="calc(100% - 2px)" height="calc(100% - 2px)" rx="14" :class="`is-${one.key}`" /></svg>
      <span class="name">{{ one.name }}</span> <b class="num">{{ formatNumber(one.count, { locale }) }}</b>
    </button>
  </div>
</template>

<style scoped>
.band { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.part { flex: var(--share) 1 84px; display: grid; grid-template-rows: 88px auto auto; gap: var(--space-1); min-width: 0; padding: 0; border: 0; background: none; color: inherit; font: inherit; text-align: start; cursor: pointer; transition: opacity var(--time-quick) var(--spring); }
.part--back { opacity: 0.4; }
.part svg { inline-size: 100%; block-size: 88px; }
.part rect { fill: none; stroke: var(--hatch); stroke-width: 1.5; stroke-dasharray: 5 5; }
.part .is-rule_in_force { fill: var(--sky); stroke: none; }
.part .is-on_record { fill: color-mix(in srgb, var(--sky) 40%, transparent); stroke: none; }
.part .is-no_source { fill: url(#hatch-sky); stroke: none; }
.name { align-self: end; font-size: var(--type-1); line-height: var(--leading-head); color: var(--text-2); }
.part b { font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
</style>
