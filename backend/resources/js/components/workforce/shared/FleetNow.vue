<script setup>
/*
 * The fleet of an office as it is in this moment: every employee as its face, standing with the others that are at the
 * same. What waits for somebody comes first, whoever is free last. Each face leads to its page. Where the office is not
 * open to this reader there is nothing here.
 */
import { computed } from 'vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import StateMark from './StateMark.vue';
import WhoFace from './WhoFace.vue';
import { formatNumber } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';

const { locale } = useI18n();
const ORDER = ['failed', 'blocked', 'waiting_approval', 'waiting_answer', 'stopping', 'working', 'meeting', 'reviewing', 'queued', 'done', 'available', 'paused', 'off', 'unknown'];
const read = useWorkforceResource((ask) => ask('/now'));
const groups = computed(() => {
    const fleet = (read.data.value?.data?.figures ?? []).filter(({ being }) => being === 'ai');
    const place = (state) => (ORDER.includes(state) ? ORDER.indexOf(state) : ORDER.length);

    return [...new Set(fleet.map(({ state }) => state))].sort((one, other) => place(one) - place(other)).map((state) => ({ state, who: fleet.filter((one) => one.state === state) }));
});
defineExpose({ again: () => read.again() });
</script>

<template>
  <ul v-if="groups.length > 0" class="fleet">
    <li v-for="{ state, who } in groups" :key="state" class="fleet__group">
      <p class="fleet__state"><StateMark :state="state" /> <span class="num">{{ formatNumber(who.length, { locale }) }}</span></p>
      <ul class="fleet__faces">
        <li v-for="one in who" :key="one.id">
          <OpenableLink v-if="one.to" :to="one.to" class="fleet__one" :title="inLocale(one, 'name', locale)"><WhoFace :who="one" :size="40" /><span class="sr-only">{{ inLocale(one, 'name', locale) }}</span></OpenableLink>
          <WhoFace v-else :who="one" :size="40" />
        </li>
      </ul>
    </li>
  </ul>
</template>

<style scoped>
.fleet, .fleet__faces { margin: 0; padding: 0; list-style: none; }
.fleet { display: flex; flex-wrap: wrap; gap: var(--space-4) var(--space-6); }
.fleet__group { display: grid; gap: var(--space-2); min-width: 0; align-content: start; }
.fleet__state { display: flex; align-items: baseline; gap: var(--space-2); margin: 0; font-size: var(--type-1); color: var(--text-2); }
.fleet__faces { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-3); }
.fleet__one { display: block; border-radius: var(--corner-inner); transition: transform var(--time-quick) var(--spring); }
.fleet__one:hover { transform: translateY(-2px); }
</style>
