<script setup>
/* Numbers that each lead to exactly the list they were counted from: the number large, its words beside it. */
import { formatNumber } from '../../../lib/format.js';
import { listOf } from '../../../lib/workforce/ops.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    /** `[{ key, count, tone }]` of `lib/workforce/ops.js`; `tone` is `bad`, `waits`, `good` or `plain`. */
    counts: { type: Array, required: true },
    /** Beneath a question that has its answer already. */
    small: { type: Boolean, default: false },
    /** Whose numbers they are, where that is another office than the one in view. */
    office: { type: Number, default: null },
    /** Beside each other in the cell of a table. */
    inline: { type: Boolean, default: false },
});

const { t, tn, locale } = useI18n();
/** What is a thing that is counted, and not only how some of them stand. */
const BENDS = new Set(['work.needs_answer', 'work.needs_approval', 'projects.stuck', 'projects.to_decide', 'projects.late', 'schedules.missed', 'schedules.due_and_waiting', 'schedules.proposed', 'schedules.stopped', 'quality.for_you', 'quality.waiting_long', 'approvals.for_you']);
</script>

<template>
  <ul class="counts" :class="{ 'counts--small': small, 'counts--inline': inline }">
    <li v-for="one in counts" :key="one.key">
      <router-link :to="listOf(one.key, office)" class="counts__one">
        <span class="counts__number" :class="`counts__number--${one.tone ?? 'plain'}`"><strong class="num">{{ formatNumber(one.count, { locale }) }}</strong></span>{{ ' ' }}
        <span class="counts__words">{{ BENDS.has(one.key) ? tn(`workforce.ops.counts.said.${one.key}`, one.count) : t(`workforce.ops.counts.${one.key}`) }}</span>
      </router-link>
    </li>
  </ul>
</template>

<style scoped>
.counts { display: grid; margin: 0; padding: 0; list-style: none; }
.counts__one { display: flex; align-items: baseline; gap: 12px; min-height: 48px; padding: 4px 0; color: var(--text); text-decoration: none; }
.counts__one:hover .counts__words, .counts__one:focus-visible .counts__words { text-decoration: underline; text-underline-offset: 3px; }
.counts__number { flex: none; min-width: 1em; font-size: 32px; line-height: 40px; font-weight: 700; }
.counts__number--bad { color: var(--danger-text); }
.counts__number--waits { color: var(--warning-text); }
.counts__number--good { color: var(--positive-text); }
.counts__words { font-size: 15px; line-height: 1.6; }
.counts--small .counts__one { min-height: 44px; gap: 8px; align-items: center; }
.counts--small .counts__number { font-size: 17px; line-height: 24px; }
.counts--small .counts__words { font-size: 14px; color: var(--text-muted); }
.counts--inline { display: flex; flex-wrap: wrap; gap: 0 18px; }
.counts--inline .counts__one { min-height: 44px; gap: 6px; }
.counts--inline:not(.counts--small) .counts__number { min-width: 0; font-size: 24px; line-height: 32px; }
.counts--inline .counts__words { font-size: 14px; }
</style>
