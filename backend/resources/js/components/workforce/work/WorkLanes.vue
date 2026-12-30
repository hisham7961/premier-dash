<script setup>
/*
 * All the work of an office on four lanes, by how it stands: how much of each, and a disc for every piece of it, so that what is held up is
 * seen against what goes on. A lane leads to its pieces as a list. A part that holds nothing says so in its words.
 */
import { computed } from 'vue';
import DotCount from '../../layout/DotCount.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import { PARTS } from '../../../lib/workforce/work.js';
import { formatNumber } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `[{ part, total, rows }]` */
    parts: { type: Array, required: true },
    /** The address of a part as a list. */
    toList: { type: Function, required: true },
});
const HUES = { now: 'sky', held_up: 'amber', next: 'chalk', done: 'teal' };
const { t, locale } = useI18n();
const word = (key) => t(`workforce.work.board.${key}`);
const lanes = computed(() => PARTS.map((key) => props.parts.find(({ part }) => part === key)).filter(Boolean));
</script>

<template>
  <ol class="lanes" :aria-label="t('workforce.work.order.stands')">
    <li v-for="{ part, total } in lanes" :key="part" class="lane" :class="`hue-${HUES[part]}`">
      <OpenableLink :to="toList(part)" class="lane__name"><strong class="num">{{ formatNumber(total, { locale }) }}</strong>{{ ' ' }}<span>{{ word(part) }}</span></OpenableLink>
      <p v-if="total === 0" class="lane__none">{{ word(`none.${part}`) }}</p>
      <DotCount v-else :count="total" :hue="HUES[part]" :lines="4" />
    </li>
  </ol>
</template>

<style scoped>
.lanes { container: lanes / inline-size; display: grid; align-content: space-evenly; gap: var(--space-4); block-size: 100%; margin: 0; padding: 0; list-style: none; }
.lane { display: grid; grid-template-columns: 172px minmax(0, 1fr); align-items: center; gap: var(--space-2) var(--space-5); min-block-size: 64px; }
.lane__name { display: flex; align-items: baseline; gap: var(--space-3); color: inherit; font-size: var(--type-2); text-decoration: none; }
.lane__name strong { min-inline-size: 1.4em; font-size: var(--type-6); line-height: var(--leading-tight); font-weight: var(--weight-lead); }
.lane__name:hover span { text-decoration: underline; text-underline-offset: 3px; }
.lane__none { margin: 0; font-size: var(--type-1); color: var(--text-2); }
@container lanes (max-width: 460px) { .lane { grid-template-columns: minmax(0, 1fr); min-block-size: 0; } .lane__name strong { font-size: var(--type-5); } }
</style>
