<script setup>
/*
 * Which rule holds where several could: the narrowest is asked first, and the question falls to the next wider one until a level has an
 * answer. A level with a rule on it is whole, and one with none is hatched, for the question falls through it.
 *
 *     <WhoIsAsked :levels="[{ key, name, held: 3 }]" :none="t('…')" />
 */
import { formatNumber } from '../../lib/format.js';
import { useI18n } from '../../i18n/index.js';

defineProps({ levels: { type: Array, required: true }, none: { type: String, required: true } });
const { locale } = useI18n();
</script>

<template>
  <ol class="asked">
    <li v-for="(level, i) in levels" :key="level.key" class="asked__level" :class="{ 'asked__level--held': level.held }" :style="{ '--i': i, '--of': levels.length }">
      <b>{{ level.name }}</b><span>{{ level.held ? formatNumber(level.held, { locale }) : none }}</span>
    </li>
  </ol>
</template>

<style scoped>
.asked { --least: 46%; display: grid; grid-auto-rows: 1fr; flex: 1; gap: var(--space-1); margin: 0; padding: 0; list-style: none; }
.asked__level { box-sizing: border-box; display: flex; align-items: center; justify-content: space-between; gap: var(--space-3); inline-size: calc(var(--least) + (100% - var(--least)) * var(--i) / (var(--of) - 1)); min-block-size: 56px; padding-inline: var(--space-5); border: 1.5px dashed var(--edge); border-radius: var(--corner-pill); background: var(--hatched); color: var(--text-2); }
.asked__level b { color: var(--text); font-size: var(--type-3); font-weight: var(--weight-name); }
.asked__level span { flex: none; font-size: var(--type-1); }
.asked__level--held { border: 0; background: linear-gradient(120deg, var(--teal-from), var(--teal-to)); color: var(--teal-on); }
.asked__level--held b { color: inherit; }
.asked__level--held span { font-size: var(--type-4); font-weight: var(--weight-lead); }
@media (max-width: 640px) { .asked { --least: 68%; } }
</style>
