<script setup>
/* The findings one decision was filed on, each a line: what it was about, which days, what was noted, and the two things to do with it. */
import DaysAway from '../legal/DaysAway.vue';
import Tile from '../layout/Tile.vue';
import UiButton from '../UiButton.vue';
import { formatDate, formatDateTime, formatNumber } from '../../lib/format.js';
import { useI18n } from '../../i18n/index.js';

defineProps({
    /** { key, title, icon, tint, rows } */
    list: { type: Object, required: true },
    wide: { type: Number, default: 12 },
    kindName: { type: Function, required: true },
    subjectOf: { type: Function, required: true },
    isOverdue: { type: Function, required: true },
    /** The one that is being let go at this moment. */
    removing: { type: Number, default: null },
});
defineEmits(['reopen', 'forget']);
const { t, locale } = useI18n();
</script>

<template>
  <Tile :title="list.title" :period="formatNumber(list.rows.length, { locale })" :icon="list.icon" :tint="list.tint" :wide="wide">
    <ul class="rows">
      <li v-for="row in list.rows" :key="row.id" class="row">
        <div class="row__is">
          <h3 class="row__name">{{ kindName(row.kind) }}<bdi v-if="subjectOf(row)">{{ subjectOf(row) }}</bdi></h3>
          <p class="row__days"><bdi>{{ formatDate(row.period?.start, locale) }} – {{ formatDate(row.period?.end, locale) }}</bdi><span class="row__filed">{{ t('decisions.filed', { on: formatDateTime(row.decided_at, locale) }) }}</span></p>
          <p v-if="row.note" class="row__note" dir="auto">{{ row.note }}</p>
        </div>
        <p v-if="list.key === 'follow_up'" class="row__when">
          <template v-if="row.follow_up_on"><b>{{ t(isOverdue(row) ? 'decisions.overdue' : 'decisions.due', { on: formatDate(row.follow_up_on, locale) }) }}</b><DaysAway :on="row.follow_up_on" /></template>
          <template v-else>{{ t('decisions.noDate') }}</template>
        </p>
        <div class="row__acts">
          <UiButton size="sm" @click="$emit('reopen', row)">{{ t('decisions.reopen') }}</UiButton>
          <UiButton variant="ghost" size="sm" :loading="removing === row.id" @click="$emit('forget', row)">{{ t('decisions.forget') }}</UiButton>
        </div>
      </li>
    </ul>
  </Tile>
</template>

<style scoped>
.rows { display: grid; gap: var(--space-1); margin: 0 calc(-1 * var(--space-3)); padding: 0; list-style: none; }
.row { display: grid; grid-template-columns: minmax(0, 1fr) auto auto; align-items: center; gap: var(--space-1) var(--space-4); padding: var(--space-3); border-radius: var(--corner-inner); }
.row:hover { background: var(--up); }
.row__name { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); }
.row__name { display: flex; flex-wrap: wrap; gap: 0 var(--space-2); }
.row__name bdi { font-weight: var(--weight-text); color: var(--text-2); }
.row__days { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); margin: 0; font-size: var(--type-1); color: var(--text-2); }
.row__filed { color: var(--text-3); }
.row__note { margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.row__when { display: grid; justify-items: end; margin: 0; font-size: var(--type-1); color: var(--text-2); }
.row__when b { font-weight: var(--weight-name); color: var(--text); }
.row__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); }
@media (max-width: 720px) { .row { grid-template-columns: minmax(0, 1fr) auto; } .row__acts { grid-column: 1 / -1; } }
</style>
