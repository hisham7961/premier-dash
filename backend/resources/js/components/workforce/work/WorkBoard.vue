<script setup>
/*
 * The first of each part of the work of an office: what is held up and why, what goes on now, what comes next, what was done. How many
 * there are stands over them (`WorkLanes`). The server counts and says where each stands; nothing is dragged, for work moves only by what happens.
 */
import { computed } from 'vue';
import LineRows from '../shared/LineRows.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import StateMark from '../shared/StateMark.vue';
import WorkRow from './WorkRow.vue';
import { PARTS, rowOf } from '../../../lib/workforce/work.js';
import { inLocale } from '../../../lib/bilingual.js';
import { theUsual } from '../../../lib/sameForAll.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `[{ part, total, rows }]` */
    parts: { type: Array, required: true },
    /** The address of a part as a list. */
    toList: { type: Function, required: true },
});

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.work.board.${key}`, values);
const standing = (row) => { const { of = 'order', stage, why } = rowOf(row, (key) => t(`workforce.work.${key}`)); return JSON.stringify({ of, stage, why: (typeof why === 'object' ? inLocale(why, 'text', locale.value) : why) ?? null }); };
/** What is held up is read first, for somebody has to do something about it. How most of a part stand is said once under it. */
const columns = computed(() => ['held_up', ...PARTS.filter((part) => part !== 'held_up')].map((key) => props.parts.find(({ part }) => part === key)).filter((one) => one?.total > 0).map((one) => {
    const said = theUsual(one.rows.map(standing));

    return { ...one, said: said && JSON.parse(said), isAll: one.rows.every((row) => standing(row) === said), rows: one.rows.map((row) => ({ row, usual: said !== null && standing(row) === said ? JSON.parse(said) : null })) };
}));
</script>

<template>
  <div class="board">
    <!-- What the reader has in hand themselves. -->
    <slot />
    <section v-for="column in columns" :key="column.part" class="column" :aria-label="word(column.part)">
      <h2>{{ word(column.part) }}</h2>
      <LineRows :label="word(column.part)"><WorkRow v-for="{ row, usual } in column.rows" :key="row.id" :row="row" :usual="usual" /></LineRows>
      <p v-if="column.said" class="column__usual">{{ t(`workforce.ops.list.${column.isAll ? 'eachIs' : 'mostAre'}`) }} <StateMark :of="column.said.of" :state="column.said.stage" :why="column.said.why" /></p>
      <OpenableLink v-if="column.total > column.rows.length" class="column__all" :to="toList(column.part)">{{ word('all', { n: column.total }) }}</OpenableLink>
    </section>
  </div>
</template>

<style scoped>
.board { columns: 1; column-gap: var(--gap, var(--space-4)); }
.board > * { break-inside: avoid; min-width: 0; margin-block-end: var(--gap, var(--space-4)); }
.column { padding: var(--space-5) var(--space-5) var(--space-4); background: var(--tile); border-radius: var(--corner-tile); }
.column h2 { margin: 0 0 var(--space-2); font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text); }
.column__usual { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-2); margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.column__all { display: inline-flex; align-items: center; min-height: 32px; font-size: var(--type-1); color: var(--text-2); text-decoration-line: underline; }
@media (max-width: 640px) { .column { padding-inline: var(--space-4); } }
@media (min-width: 900px) { .board { columns: 2; } }
</style>
