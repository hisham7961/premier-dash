<script setup>
/*
 * Every company this reader has, where the center stands for it, and how many systems it was given.
 *
 * The companies the center runs for are the ones the reader works in, and they stood wherever the server listed them,
 * among six or seven that are off with a dash in every cell. Those that are on come first, then those that were
 * stopped, then those that were never turned on; a company that is on says what it carries, and one that is off says
 * nothing it does not know. Every company the reader has is still here, with its own state, in its own words.
 */
import { computed } from 'vue';
import DataTable from '../DataTable.vue';
import Sheet from '../layout/Sheet.vue';
import SheetPart from '../layout/SheetPart.vue';
import StatusChip from '../StatusChip.vue';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { formatList } from '../../lib/format.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    /** The companies of the store. */
    companies: { type: Array, required: true },
});

const { t, tn, locale } = useI18n();
const STATES = { on: ['positive', 'on'], stopped: ['warning', 'stopped'], off: ['neutral', 'off'] };
/** What the reader can work in first, what wants a hand next, and what was never turned on last. */
const FIRST = ['on', 'stopped', 'off'];

const columns = computed(() => [
    { key: 'company', label: t('strategy.web.settings.company') },
    { key: 'state', label: t('strategy.web.settings.state') },
    // What is closed to this reader says nothing of its systems, which is not the same as none.
    { key: 'systems', label: t('enterprise.base.pages.integrations'), nothing: (row) => row.systems === null },
]);
/** What was given to a company, and how much of it stands behind an active account: only that can be read. */
const systemsOf = ({ sources, sources_active: active }) => {
    if (sources === null) return null;
    if (sources === 0) return t('enterprise.base.tower.noSource');

    return tn('enterprise.base.tower.sources', sources, { active: active > 0 ? tn('enterprise.base.tower.active', active) : t('enterprise.base.tower.noneActive') });
};
const rows = computed(() => props.companies.map((one) => {
    const [tone, word] = STATES[one.state] ?? ['neutral', 'locked'];

    return {
        id: one.id, tone, company: asWritten(inLocale(one, 'name', locale.value)), state: t(`enterprise.base.tower.${word}`),
        rank: Math.max(0, FIRST.indexOf(one.state)),
        systems: systemsOf(one),
    };
}).sort((one, other) => one.rank - other.rank));
/** What was never turned on carries nothing to read in columns: those are named in one line. */
const running = computed(() => { const all = rows.value.filter(({ rank }) => rank < 2); return all.length > 0 ? all : rows.value; });
const off = computed(() => rows.value.filter((row) => !running.value.includes(row)));
</script>

<template>
  <Sheet v-if="rows.length > 0" :title="t('enterprise.base.tower.companies')">
    <SheetPart flush>
      <DataTable :columns="columns" :rows="running" state="ready">
        <template #cell-company="{ row }"><bdi>{{ row.company }}</bdi></template>
        <template #cell-state="{ row }"><StatusChip :tone="row.tone" :label="row.state" /></template>
      </DataTable>
      <p v-if="off.length > 0" class="resting"><b>{{ t('enterprise.base.tower.off') }}</b> <bdi>{{ formatList(off.map(({ company }) => company), locale) }}</bdi></p>
    </SheetPart>
  </Sheet>
</template>

<style scoped>
.resting { margin: var(--space-3) var(--table-inset) 0; color: var(--text-3); font-size: var(--type-1); line-height: var(--leading-body); }
.resting b { margin-inline-end: var(--space-2); color: var(--text-2); font-weight: var(--weight-name); }
</style>
