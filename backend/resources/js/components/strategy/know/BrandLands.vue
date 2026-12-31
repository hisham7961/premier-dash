<script setup>
/*
 * Where a role in a brand holds: a field for each place, full where a document proves it and hatched where none does, with since when, by whose
 * word and what may be done about it in the field itself. A role that was withdrawn is a line under them.
 *
 *     <BrandLands :lands="[{ id, place, role, says, isProven, isWithdrawn, about, quote }]"><template #acts="{ land }">…</template></BrandLands>
 */
import { computed } from 'vue';
import { asWritten } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';

const props = defineProps({ lands: { type: Array, required: true } });
const alive = computed(() => props.lands.filter(({ isWithdrawn }) => !isWithdrawn));
const gone = computed(() => props.lands.filter(({ isWithdrawn }) => isWithdrawn));
</script>

<template>
  <ul v-if="alive.length > 0" class="lands">
    <li v-for="one in alive" :key="one.id" :class="{ 'is-proven': one.isProven }">
      <div class="lands__place"><b>{{ one.place }}</b><small>{{ one.says }}</small></div>
      <div class="lands__says">
        <b v-if="one.role">{{ one.role }}</b>
        <span v-for="line in one.about" :key="line">{{ isolateFigures(line) }}</span>
        <bdi v-if="one.quote"><q>{{ asWritten(one.quote) }}</q></bdi>
        <div class="lands__acts"><slot name="acts" :land="one" /></div>
      </div>
    </li>
  </ul>
  <ul v-if="gone.length > 0" class="lands__gone">
    <li v-for="one in gone" :key="one.id"><b>{{ one.place }}</b><span>{{ one.role ?? one.name }}</span><span>{{ one.says }}</span><span v-for="line in one.about" :key="line">{{ isolateFigures(line) }}</span><bdi v-if="one.quote"><q>{{ asWritten(one.quote) }}</q></bdi><slot name="acts" :land="one" /></li>
  </ul>
</template>

<style scoped>
.lands { display: flex; flex-wrap: wrap; gap: var(--space-2); inline-size: 100%; margin: var(--space-2) 0 0; padding: 0; list-style: none; }
.lands li { flex: 1 1 16rem; display: flex; flex-direction: column; min-width: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.lands__place { display: flex; flex-wrap: wrap; align-items: end; justify-content: space-between; gap: var(--space-2); min-block-size: 96px; padding: var(--space-4); border-radius: var(--corner-inner); background: repeating-linear-gradient(135deg, var(--teal-hue) 0 2px, transparent 2px 12px); }
.lands__place > * { padding-inline: var(--space-2); border-radius: var(--corner-mark); background: var(--tile); }
.is-proven .lands__place { background: linear-gradient(var(--teal-lit), var(--teal-deep)); color: var(--teal-on); }
.is-proven .lands__place > * { padding-inline: 0; background: none; }
.lands__place b { font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-head); }
.lands__place small { font-size: var(--type-1); }
.lands__says { display: grid; justify-items: start; gap: var(--space-1); padding-block-start: var(--space-3); color: var(--text-2); }
.lands__says b { font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text); }
.lands__acts { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); margin-block-start: var(--space-2); }
.lands__acts:empty { display: none; }
/* A word that is pressed begins where the lines over it begin. */
.lands__acts:has(> button:first-child) { margin-inline-start: calc(-1 * var(--space-4)); }
.lands__gone { display: grid; gap: var(--space-2); margin: var(--space-2) 0 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.lands__gone li { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); }
.lands__gone b { font-weight: var(--weight-name); color: var(--text-2); }
</style>
