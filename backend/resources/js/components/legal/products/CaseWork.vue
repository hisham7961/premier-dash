<script setup>
/* Who has what to do about a report of harm, a recall or a market's file, and by when: a line for each, with the way to hand it on. */
import HandOn from '../work/HandOn.vue';
import NothingYet from '../NothingYet.vue';
import StatusChip from '../../StatusChip.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { formatDate } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    title: { type: String, required: true },
    tasks: { type: Array, required: true },
    mayWrite: { type: Boolean, default: false },
    opening: { type: Boolean, default: false },
    wide: { type: Number, default: 12 },
});
defineEmits(['add', 'done']);

const { t, locale } = useI18n();
const TONES = { done: 'positive', blocked: 'warning', cancelled: 'neutral' };
const isOver = ({ state }) => ['done', 'cancelled'].includes(state);
</script>

<template>
  <Tile :title="title" :wide="wide">
    <template v-if="mayWrite" #acts><UiButton size="sm" :loading="opening" @click="$emit('add')">{{ t('legal.products.recalls.addTask') }}</UiButton></template>
    <NothingYet v-if="tasks.length === 0" :text="t('legal.products.recalls.workNone')" />
    <ul v-else class="work">
      <li v-for="row in tasks" :key="row.id" :class="{ 'is-over': isOver(row) }">
        <div class="work__what">
          <b v-if="row.words_withheld">{{ t('legal.products.follows.taskWithheld') }}</b>
          <b v-else><bdi>{{ row.title }}</bdi></b>
          <span v-if="row.detail"><bdi>{{ row.detail }}</bdi></span>
        </div>
        <div class="work__who">
          <span class="sr-only">{{ t('legal.products.recalls.responsible') }}</span>
          <bdi>{{ row.responsible ?? t('legal.duty.work.unheld') }}</bdi>
          <HandOn :work="row.hand_on" :title="row.words_withheld ? null : row.title" @done="$emit('done')" />
        </div>
        <p class="work__when">
          <span>{{ t('legal.products.recalls.dueOn') }}</span>
          <b>{{ row.target_on ? formatDate(row.target_on, locale) : t('legal.shared.notRecorded') }}</b>
        </p>
        <StatusChip class="work__state" :tone="TONES[row.state] ?? 'info'" :label="t(`legal.products.recalls.taskState.${row.state}`)" />
      </li>
    </ul>
  </Tile>
</template>

<style scoped>
.work { container-type: inline-size; display: grid; gap: var(--space-5); margin: 0; padding: 0; list-style: none; }
.work li { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: start; gap: var(--space-1) var(--space-4); }
.work li.is-over { color: var(--text-2); }
.work b { font-weight: var(--weight-name); overflow-wrap: anywhere; }
.work__what { display: grid; grid-column: 1 / -1; font-size: var(--type-2); }
.work__what span, .work__who, .work__when { font-size: var(--type-1); line-height: var(--leading-body); }
.work__what span, .work__when span { color: var(--text-2); }
.work__who { display: flex; flex-wrap: wrap; align-items: center; gap: 0 var(--space-3); grid-column: 1 / -1; }
.work__when { display: flex; flex-wrap: wrap; gap: 0 var(--space-2); margin: 0; }
@container (min-width: 640px) {
    .work li { grid-template-columns: minmax(0, 1fr) minmax(0, 14rem) 9rem 7rem; }
    .work__what, .work__who { grid-column: auto; }
    .work__when { display: grid; }
    .work__state { justify-self: end; }
}
</style>
