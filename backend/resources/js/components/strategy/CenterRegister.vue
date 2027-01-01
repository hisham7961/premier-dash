<script setup>
/*
 * A list of the center: how many it holds, the few that are not ordinary on the signal, the narrowings worth a press, the
 * one bar for the others, and the rows, with every state a list can be in.
 *
 *     <CenterRegister :label="…" :list="list" :lenses="lenses" :on="on" @lens="choose">
 *         <template #bar><FilterBar>…</FilterBar></template>
 *         <NothingHere v-if="rows.length === 0" … /> <DataTable v-else … />
 *     </CenterRegister>
 *
 * It draws the pager itself. `notes` is what holds of every row, `lacks` what the server says of the whole list: that a
 * part could not be asked, or that more is there than was gathered.
 */
import { computed } from 'vue';
import Register from '../layout/Register.vue';
import ResourceState from '../ResourceState.vue';
import SaidLines from './SaidLines.vue';
import TablePager from '../TablePager.vue';
import { useI18n } from '../../i18n/index.js';
import { useComing } from '../../composables/useComing.js';

const props = defineProps({
    /** What the list holds, in the words of the count: `Questions`. */
    label: { type: String, required: true },
    /** What `useStrategyList` gave. */
    list: { type: Object, required: true },
    notes: { type: Array, default: () => [] },
    /** `{ label, held, lens? }`, as `Register` takes it. */
    exception: { type: Object, default: null },
    lenses: { type: Array, default: () => [] },
    on: { type: String, default: null },
    lacks: { type: [Array, Object], default: null },
    /** The server left something out for this reader. */
    withheld: { type: Boolean, default: false },
    perPage: { type: Array, default: () => [25, 50, 100] },
    rows: { type: Number, default: 6 },
    /** As `Register` takes it: `line` where another piece of the page leads, `band` where nothing is drawn in the head. */
    opening: { type: String, default: 'corner' },
    drawn: { type: String, default: null },
    /** As `Register` takes it: how high its head stands at a desk. */
    stands: { type: Number, default: null },
    hue: { type: String, default: 'ink' },
});
defineEmits(['lens']);

const { t } = useI18n();
const meta = computed(() => props.list.meta.value);
const isComing = useComing(props.list.resource);
const isLost = computed(() => ['error', 'forbidden', 'offline'].includes(props.list.resource.state.value));
const held = computed(() => meta.value?.total ?? (meta.value ? props.list.rows.value.length : null));
const isFirst = computed(() => props.list.isFirst?.value === true && !props.withheld && [props.lacks ?? []].flat().length === 0);
const says = computed(() => [...props.notes, props.withheld ? t('strategy.parts.region.withheld') : null]);
</script>

<template>
  <!-- Nothing was ever written in it: what the page says of that, and no head, no count of nought and no filter over nothing. -->
  <div v-if="isFirst" class="held"><slot /></div>
  <Register v-else :awaits="isComing" :lost="isLost" :label="label" :noun="label" :held="held" :notes="says" :exception="exception ? { key: 'exception', ...exception } : null" :opening="opening" :coming="isComing && stands !== null" :stands="stands" :drawn="drawn" :hue="hue" :lenses="lenses" :on="on" @lens="$emit('lens', $event)">
    <template v-if="$slots.drawing" #drawing><slot name="drawing" /></template>
    <template v-if="$slots.second" #second><slot name="second" /></template>
    <template v-if="$slots.acts" #acts><slot name="acts" /></template>
    <template v-if="$slots.bar" #bar><slot name="bar" /></template>
    <ResourceState :resource="list.resource" :rows="rows">
      <SaidLines v-if="lacks" class="lacks" :said="lacks" />
      <div class="held"><slot /></div>
    </ResourceState>
    <template v-if="meta && meta.last_page > 1" #foot><TablePager :meta="meta" :per-page-options="perPage" @page="list.set({ page: $event })" @per-page="list.set({ per_page: $event })" /></template>
  </Register>
</template>

<style scoped>
.lacks { padding: var(--space-4) var(--table-inset); }
.held { min-width: 0; }
/* A list read beside its rows stands in the register and is no second tile in it. */
.held :deep(.both) { border-radius: 0; background: none; }
</style>
