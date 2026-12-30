<script setup>
/*
 * What an account can mean, a drawer for each meaning with the accounts that lie in it. One that nothing lies in is hatched, so that what is
 * still empty is seen without opening anything; the drawer that is pressed says under them what it means, and is the one an account can be
 * put into from outside.
 *
 *     <MeaningDrawers v-model="target" :drawers="[{ key, name, says, accounts: [{ code, name }] }]" :label="…" />
 */
import { computed } from 'vue';
import { formatNumber } from '../../lib/format.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({ drawers: { type: Array, required: true }, label: { type: String, required: true } });
const chosen = defineModel({ type: String, default: null });
const { locale } = useI18n();
const MOST = 3;
const open = computed(() => props.drawers.find(({ key }) => key === chosen.value) ?? null);
</script>

<template>
  <div class="drawers">
    <div class="drawers__all" role="group" :aria-label="label">
      <button v-for="one in drawers" :key="one.key" type="button" class="drawer" :class="{ 'drawer--empty': !one.accounts.length }" :aria-pressed="chosen === one.key ? 'true' : 'false'" @click="chosen = chosen === one.key ? null : one.key">
        <span class="drawer__name">{{ one.name }}</span>
        <span v-if="one.accounts.length" class="drawer__in"><bdi v-for="account in one.accounts.slice(0, MOST)" :key="account.code" :title="account.name">{{ account.code }}</bdi><b v-if="one.accounts.length > MOST">+{{ formatNumber(one.accounts.length - MOST, { locale }) }}</b></span>
      </button>
    </div>
    <p v-if="open?.says" class="drawers__says" role="status"><b>{{ open.name }}</b> {{ open.says }}</p>
  </div>
</template>

<style scoped>
.drawers { display: grid; gap: var(--space-4); container-type: inline-size; }
.drawers__all { display: grid; grid-template-columns: repeat(auto-fill, minmax(140px, 1fr)); gap: var(--space-2); }
.drawer { display: flex; flex-direction: column; justify-content: space-between; gap: var(--space-2); min-inline-size: 0; min-block-size: 72px; padding: var(--space-3); border: 0; border-radius: var(--corner-small); background: linear-gradient(120deg, var(--teal-from), var(--teal-to)); color: var(--teal-on); font: inherit; font-size: var(--type-1); line-height: var(--leading-head); text-align: start; cursor: pointer; }
.drawer--empty { background: var(--hatched); color: var(--text); box-shadow: inset 0 0 0 1px var(--edge); }
.drawer:hover { filter: brightness(1.08); }
.drawer[aria-pressed='true'] { outline: 3px solid var(--text); outline-offset: -3px; }
.drawer__name { font-weight: var(--weight-name); }
.drawer__in { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-2); font-variant-numeric: tabular-nums; }
.drawers__says { margin: 0; max-inline-size: 46rem; min-block-size: calc(2 * var(--leading-body) * var(--type-2)); line-height: var(--leading-body); }
@container (max-width: 400px) { .drawers__all { grid-template-columns: repeat(2, minmax(0, 1fr)); } .drawer { min-block-size: 60px; } }
</style>
