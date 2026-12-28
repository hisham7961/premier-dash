<script setup>
/*
 * The work of an office by how it stands: what goes on now, what is held up and why, what comes next, what was
 * done. The server counts and says where each stands; nothing is dragged, for work moves only by what happens.
 */
import { computed } from 'vue';
import LineRows from '../shared/LineRows.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import WorkRow from './WorkRow.vue';
import { PARTS } from '../../../lib/workforce/work.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `[{ part, total, rows }]` */
    parts: { type: Array, required: true },
    /** The address of a part as a list. */
    toList: { type: Function, required: true },
});

const { t } = useI18n();
const word = (key, values) => t(`workforce.work.board.${key}`, values);
const columns = computed(() => PARTS.map((key) => props.parts.find(({ part }) => part === key)).filter(Boolean));
</script>

<template>
  <div class="board">
    <section v-for="column in columns" :key="column.part" class="column" :class="`column--${column.part}`" :aria-label="word(column.part)">
      <header class="column__head">
        <h3>{{ word(column.part) }}</h3>
        <strong class="num column__many">{{ column.total }}</strong>
        <OpenableLink v-if="column.total > column.rows.length" :to="toList(column.part)">{{ word('all', { n: column.total }) }}</OpenableLink>
      </header>
      <p v-if="column.total === 0" class="column__none">{{ word(`none.${column.part}`) }}</p>
      <LineRows v-else :label="word(column.part)"><WorkRow v-for="row in column.rows" :key="row.id" :row="row" /></LineRows>
    </section>
  </div>
</template>

<style scoped>
.board { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--gap, var(--space-4)); align-items: start; }
.column { min-width: 0; padding: var(--space-5) var(--space-5) var(--space-3); background: var(--tile); border-radius: var(--corner-tile); }
.column__head { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: baseline; gap: 0 var(--space-3); margin-block-end: var(--space-2); }
.column__head h3 { margin: 0; font-size: var(--type-2); font-weight: 500; color: var(--text); }
.column__head a { grid-column: 1; display: inline-flex; align-items: center; min-height: 32px; font-size: var(--type-1); color: var(--text-2); text-decoration-line: underline; }
.column__many { grid-column: 2; grid-row: 1 / span 2; font-size: var(--type-5); line-height: var(--leading-tight); font-weight: 300; color: var(--text); }
.column--held_up .column__many { color: var(--watch); }
.column__none { margin: 0; padding-block: var(--space-2) var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
@media (max-width: 640px) { .column { padding-inline: var(--space-4); } }
@media (min-width: 760px) { .board { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
@media (min-width: 1320px) { .board { grid-template-columns: repeat(4, minmax(0, 1fr)); } }
</style>
