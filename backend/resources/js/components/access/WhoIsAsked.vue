<script setup>
/*
 * Which rule holds where several could: the narrowest is asked first, and the question falls to the next wider one until a level has an
 * answer. A level with a rule on it is whole, and one with none is hatched, for the question falls through it. A level that has any is
 * pressed to see only its own; pressed again it lets go.
 *
 *     <WhoIsAsked v-model="level" :levels="[{ key, name, held: 3 }]" :none="t('…')" />
 */
import { formatNumber } from '../../lib/format.js';
import { useI18n } from '../../i18n/index.js';

defineProps({ levels: { type: Array, required: true }, none: { type: String, required: true } });
const chosen = defineModel({ type: String, default: null });
const { locale } = useI18n();
</script>

<template>
  <ol class="asked">
    <li v-for="(level, i) in levels" :key="level.key" :style="{ '--i': i, '--of': levels.length }">
      <button type="button" class="asked__level" :class="{ 'asked__level--held': level.held }" :disabled="!level.held && !level.off" :aria-pressed="chosen === level.key ? 'true' : 'false'" @click="chosen = chosen === level.key ? null : level.key">
        <b>{{ level.name }}</b><span>{{ level.held ? formatNumber(level.held, { locale }) : none }}</span>
      </button>
    </li>
  </ol>
</template>

<style scoped>
.asked { --least: 46%; display: grid; grid-auto-rows: 1fr; flex: 1; gap: var(--space-1); margin: 0; padding: 0; list-style: none; }
.asked li { display: grid; inline-size: calc(var(--least) + (100% - var(--least)) * var(--i) / (var(--of) - 1)); }
.asked__level { box-sizing: border-box; display: flex; align-items: center; justify-content: space-between; gap: var(--space-3); min-block-size: 48px; padding-inline: var(--space-5); border: 1.5px dashed var(--edge); border-radius: var(--corner-pill); background: var(--hatched); color: var(--text-2); font: inherit; text-align: start; cursor: pointer; }
.asked__level:disabled { cursor: default; }
.asked__level[aria-pressed='true'] { outline: 3px solid var(--text); outline-offset: 2px; }
.asked__level b { color: var(--text); font-size: var(--type-3); font-weight: var(--weight-name); }
.asked__level span { flex: none; font-size: var(--type-1); }
.asked__level--held { border: 0; background: linear-gradient(120deg, var(--teal-from), var(--teal-to)); color: var(--teal-on); }
.asked__level--held b { color: inherit; }
.asked__level--held span { font-size: var(--type-4); font-weight: var(--weight-lead); }
@media (max-width: 640px) { .asked { --least: 68%; } }
</style>
