<script setup>
/*
 * The work of an office by how it stands: what goes on now, what is held up and why, what comes next, what was
 * done. The server counts and says where each stands; nothing is dragged, for work moves only by what happens.
 */
import { computed } from 'vue';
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
        <h3>{{ word(column.part) }} <span class="num column__many">{{ column.total }}</span></h3>
        <OpenableLink v-if="column.total > column.rows.length" :to="toList(column.part)">{{ word('all', { n: column.total }) }}</OpenableLink>
      </header>
      <p v-if="column.total === 0" class="column__none">{{ word(`none.${column.part}`) }}</p>
      <ul v-else><WorkRow v-for="row in column.rows" :key="row.id" :row="row" compact /></ul>
    </section>
  </div>
</template>

<style scoped>
.board { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4); align-items: start; }
.column { min-width: 0; padding: var(--space-1) var(--space-4) var(--space-2); background: var(--surface); border-radius: var(--radius-lg); }
.column__head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 0 var(--space-3); min-height: 44px; border-block-end: 1px solid var(--border); }
.column__head h3 { margin: 0; font-size: var(--type-2); font-weight: 500; color: var(--text); }
.column__head a { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
.column__many { color: var(--text-muted); font-weight: 500; }
.column__none { margin: 0; padding: var(--space-3) 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.column ul { list-style: none; margin: 0; padding: 0; }
@media (min-width: 760px) { .board { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
@media (min-width: 1320px) { .board { grid-template-columns: repeat(4, minmax(0, 1fr)); } }
</style>
