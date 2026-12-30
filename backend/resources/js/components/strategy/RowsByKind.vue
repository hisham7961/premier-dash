<script setup>
/*
 * Rows that fall into a few kinds: each kind stands once at the head of its own rows, with its mark and what it means, so that no row has to
 * say it again. A kind of which nothing is known for certain has an open mark.
 *
 *     <RowsByKind :kinds="[{ key, name, means, hue, open, rows }]"><template #acts="{ row }">…</template></RowsByKind>
 *
 * With `lanes` the kinds stand side by side, each under its own head, and with `pairs` the rows of a kind stand two and two: for rows of a few
 * words, which would leave half of a wide window empty.
 *
 * The rows are those of `RowList`, and its slots are handed on. A kind without rows is not drawn.
 */
import { computed } from 'vue';
import ListNotes from '../legal/ListNotes.vue';
import RowList from '../legal/RowList.vue';
import { useUsualState } from '../../composables/useUsualState.js';

const props = defineProps({ kinds: { type: Array, required: true }, lanes: { type: Boolean, default: false }, pairs: { type: Boolean, default: false } });
/** The state most of them share is said once under all of them, and not again under each kind. */
const { isSaid, usual } = useUsualState(() => props.kinds.flatMap(({ rows }) => rows));
const shown = computed(() => props.kinds.filter(({ rows }) => rows.length > 0).map((one) => ({ ...one, rows: one.rows.map((row) => (isSaid(row) ? row : { ...row, state: null })) })));
</script>

<template>
  <div class="kinds" :class="{ 'kinds--lanes': lanes, 'kinds--pairs': pairs }">
    <section v-for="one in shown" :key="one.key" :class="`hue-${one.hue}`">
      <header><h3><i :class="{ 'is-open': one.open }" aria-hidden="true" />{{ one.name }}</h3><p v-if="one.means">{{ one.means }}</p></header>
      <RowList :rows="one.rows" bare>
        <template v-for="(_, name) in $slots" #[name]="given" :key="name"><slot :name="name" v-bind="given ?? {}" /></template>
      </RowList>
    </section>
    <ListNotes v-if="usual.length > 0" :notes="usual" />
  </div>
</template>

<style scoped>
.kinds { display: grid; gap: var(--space-5); min-width: 0; margin-block-start: var(--space-3); }
.kinds section { display: grid; gap: var(--space-2) var(--space-5); align-items: start; min-width: 0; }
.kinds h3 { display: flex; align-items: center; gap: var(--space-2); margin: 0; font-size: var(--type-2); line-height: var(--leading-head); font-weight: var(--weight-name); }
.kinds i { flex: none; inline-size: 14px; block-size: 14px; border-radius: 50%; background: var(--hue); }
.kinds i.is-open { background: none; box-shadow: inset 0 0 0 3px var(--hue); }
.kinds header p { margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
@media (min-width: 1000px) {
    .kinds--lanes { grid-template-columns: repeat(auto-fit, minmax(20rem, 1fr)); gap: var(--space-5) var(--space-6); align-items: start; }
    .kinds--lanes > :deep(.notes) { grid-column: 1 / -1; }
    .kinds--pairs :deep(.rows) { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 0 var(--space-5); }
    .kinds--pairs section + section { padding-block-start: var(--space-3); border-block-start: 1px solid var(--line); }
}
@media (min-width: 1000px) { .kinds:not(.kinds--lanes) section { grid-template-columns: 13rem minmax(0, 1fr); } .kinds:not(.kinds--lanes) header { padding-block-start: var(--space-3); } }
</style>
