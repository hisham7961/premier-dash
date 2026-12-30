<script setup>
/*
 * A register of the Legal & Compliance Center: how many there are, the few that want somebody, the one bar that narrows
 * them, and the rows. `layout/Register` draws it; this holds what every one of them does the same way.
 *
 *     const register = useLegalList(…);
 *     <LegalRegister :list="register" :noun="t('legal.case.title')" :nothing="…" :exception="{ key, label, held, shows: { passed: '1' } }"
 *                    :lenses="[{ key: 'open', label, shows: {} }, { key: 'all', label, shows: { show: 'all' } }]" report="legal_cases">
 *       <template #acts>…</template>
 *       <template #drawing>…</template>      what the list is made of, where `opening` has a place for it
 *       <template #bar><FilterBar>…</FilterBar></template>
 *       <template #default="{ rows }"><DataTable … /></template>
 *     </LegalRegister>
 *
 * The count is the server's own (`meta.total`, or `count` where the list has one page). A lens and the exception say in `shows` which filters bring what they
 * name; a lens is on where the address holds just that, among the filters any lens speaks of. A list that opens
 * narrowed and finds nothing says what its opening hides. Under the rows stand the pages of the list and the way to
 * its report.
 */
import { computed } from 'vue';
import HiddenByOpening from './HiddenByOpening.vue';
import Register from '../layout/Register.vue';
import ReportLink from './ReportLink.vue';
import ResourceState from '../ResourceState.vue';
import StateBlock from '../StateBlock.vue';
import TablePager from '../TablePager.vue';
import { useComing } from '../../composables/useComing.js';

const props = defineProps({
    /** What `useLegalList` gave. */
    list: { type: Object, required: true },
    /** The word for the rows, over their count. */
    noun: { type: String, required: true },
    /** What changes how the rows are read, in one line. */
    notes: { type: Array, default: () => [] },
    /** Those that want somebody: `{ key, label, held, shows? }`. */
    exception: { type: Object, default: null },
    /** The narrowings worth a press: `[{ key, label, shows, held? }]`, the opening first. */
    lenses: { type: Array, default: () => [] },
    /** Said where there is no row. */
    nothing: { type: String, required: true },
    /** That sentence's title, where the page has one of its own. */
    none: { type: String, default: null },
    /** The word for the way the list opens, where that leaves something out. */
    opensWith: { type: String, default: null },
    /** How its head is laid out, as `layout/Register` says it: `line` where another piece of the page leads. */
    opening: { type: String, default: 'band' },
    /** The register's own report, by the name the report centre has for it. */
    report: { type: String, default: null },
});

const { meta, rows, filters, hidden } = props.list;
const isComing = useComing(props.list.resource);
const held = computed(() => meta.value?.total ?? meta.value?.count ?? null);

/** Every filter a lens speaks of, so that pressing one lets go of what another had set. */
const spoken = computed(() => [...new Set(props.lenses.flatMap(({ shows }) => Object.keys(shows)))]);
const on = computed(() => props.lenses.find(({ shows }) => spoken.value.every((name) => (filters.value[name] || '') === (shows[name] ?? '')))?.key ?? null);
const waits = computed(() => (props.exception ? { ...props.exception, lens: props.exception.shows ? props.exception.key : undefined } : null));

function look(key) {
    const shows = key === props.exception?.key ? props.exception.shows : props.lenses.find((lens) => lens.key === key)?.shows;
    props.list.set({ ...Object.fromEntries(spoken.value.map((name) => [name, undefined])), ...shows });
}
</script>

<template>
  <!-- Nothing was ever written in it: the sentence and what begins it, and no head, no filter and no report over nothing. -->
  <StateBlock v-if="list.isFirst?.value" state="empty" :title="none" :body="nothing" :retryable="false"><slot name="nothing" /><slot name="acts" /></StateBlock>
  <Register v-else :awaits="isComing" :label="noun" :noun="noun" :opening="opening" :coming="isComing && ['corner', 'across'].includes(opening)" :held="held" :notes="notes" :exception="waits" :lenses="lenses" :on="on" @lens="look">
    <template v-if="$slots.acts" #acts><slot name="acts" /></template>
    <template v-if="$slots.bar" #bar><slot name="bar" /></template>
    <template v-if="$slots.drawing" #drawing><slot name="drawing" /></template>
    <ResourceState :resource="list.resource">
      <div v-if="rows.length === 0" class="none">
        <HiddenByOpening v-if="hidden > 0 && opensWith" :list="list" :opens-with="opensWith" />
        <StateBlock v-else state="empty" :title="none" :body="nothing" :retryable="false"><slot name="nothing" /></StateBlock>
      </div>
      <slot v-else :rows="rows" />
    </ResourceState>
    <template v-if="meta?.last_page > 1 || report" #foot>
      <TablePager v-if="meta?.last_page > 1" :meta="meta" @page="list.set({ page: $event })" @per-page="list.set({ per_page: $event })" />
      <ReportLink v-if="report" :report="report" :of="list.every.value ? 'every' : 'company'" />
    </template>
  </Register>
</template>

<style scoped>
.none { padding: var(--space-4) var(--table-inset); }
</style>
