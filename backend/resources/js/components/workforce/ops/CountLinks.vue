<script setup>
/* Numbers that each lead to exactly the list they were counted from: the number large, its words beside it. */
import UiIcon from '../../UiIcon.vue';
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
    /** Each with as many dots at the end of its row: how much it is, seen before it is read. */
    dotted: { type: Boolean, default: false },
    /** Beside each other in the cell of a table. */
    inline: { type: Boolean, default: false },
});

const { t, tn, locale } = useI18n();
/** What is a thing that is counted, and not only how some of them stand. */
/** More than this are no longer told apart; the number says how many. */
const MOST = 30;
const BENDS = new Set(['work.needs_answer', 'work.needs_approval', 'projects.stuck', 'projects.to_decide', 'projects.late', 'schedules.missed', 'schedules.due_and_waiting', 'schedules.proposed', 'schedules.stopped', 'quality.for_you', 'quality.waiting_long', 'approvals.for_you']);
</script>

<template>
  <ul class="counts" :class="{ 'counts--small': small, 'counts--inline': inline }">
    <li v-for="one in counts" :key="one.key">
      <router-link :to="listOf(one.key, office)" class="counts__one">
        <span class="counts__number" :class="`counts__number--${one.tone ?? 'plain'}`"><strong class="num">{{ formatNumber(one.count, { locale }) }}</strong></span>{{ ' ' }}
        <span class="counts__words"><UiIcon v-if="['bad', 'waits'].includes(one.tone)" name="alert" :size="14" class="counts__sign" :class="`counts__sign--${one.tone}`" />{{ BENDS.has(one.key) ? tn(`workforce.ops.counts.said.${one.key}`, one.count) : t(`workforce.ops.counts.${one.key}`) }}</span>
        <span v-if="dotted" class="counts__dots" aria-hidden="true"><i v-for="n in Math.min(MOST, one.count)" :key="n" /></span>
      </router-link>
    </li>
  </ul>
</template>

<style scoped>
.counts { display: grid; margin: 0; padding: 0; list-style: none; }
.counts__one { display: flex; align-items: baseline; gap: var(--space-3); min-height: 48px; padding: var(--space-1) 0; color: var(--text); text-decoration: none; }
.counts__one:hover .counts__words, .counts__one:focus-visible .counts__words { text-decoration: underline; text-underline-offset: 3px; }
.counts__number { flex: none; min-width: 1.6em; font-size: var(--type-5); line-height: var(--leading-head); }
.counts__number strong { font-weight: var(--weight-figure); }
.counts__sign { display: inline-block; vertical-align: -2px; margin-inline-end: var(--space-1); }
.counts__sign--bad, .counts__number--bad { color: var(--critical); }
.counts__sign--waits, .counts__number--waits { color: var(--watch); }
.counts__words { font-size: var(--type-2); line-height: var(--leading-body); }
.counts__dots { display: flex; flex: 1 1 0; flex-wrap: wrap; align-self: center; justify-content: flex-end; gap: var(--space-1); min-width: 70px; max-width: 178px; margin-inline-start: auto; }
.counts__dots i { inline-size: 8px; block-size: 8px; border-radius: var(--corner-pill); background: currentcolor; }
.counts--small .counts__one { min-height: 44px; gap: var(--space-2); align-items: center; }
.counts--small .counts__number { font-size: var(--type-3); line-height: var(--leading-head); }
.counts--small .counts__words { font-size: var(--type-1); color: var(--text-muted); }
.counts--inline { display: flex; flex-wrap: wrap; gap: 0 var(--space-4); }
.counts--inline .counts__one { min-height: 44px; gap: var(--space-2); }
.counts--inline:not(.counts--small) .counts__number { min-width: 0; font-size: var(--type-4); line-height: var(--leading-head); }
.counts--inline .counts__words { font-size: var(--type-1); }
</style>
