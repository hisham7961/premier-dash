<script setup>
/* Every version of a plan, the approved ones as they were approved, and what the one on the screen changes. */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import DataTable from '../../DataTable.vue';
import DifferenceLines from './DifferenceLines.vue';
import StatusChip from '../../StatusChip.vue';
import { formatDateTime } from '../../../lib/format.js';
import { planAt, VERSION_TONES } from '../../../lib/strategy/plans.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ plan: { type: Object, required: true } });
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.plans.versions.${key}`, values);

const shown = computed(() => props.plan.version);
/** A draft against what is in force, and what was approved against what it was written on. */
const before = computed(() => {
    const { version, state, written_on: on } = shown.value;
    if (['draft', 'waiting'].includes(state.value) && props.plan.version_in_force !== null && props.plan.version_in_force !== version) return props.plan.version_in_force;

    return on ?? null;
});
const columns = computed(() => [
    { key: 'version', label: word('version'), primary: true },
    { key: 'state', label: word('state') },
    { key: 'origin', label: word('origin') },
    { key: 'made', label: word('made') },
    { key: 'decided', label: word('decided') },
    { key: 'because', label: word('because'), prose: true },
]);
const who = (name, at) => ({ name, at: at ? formatDateTime(at, locale.value) : null });
const rows = computed(() => props.plan.versions.map((one) => ({ ...one, id: one.version, made: who(one.made_by, one.made_at), decided: who(one.decided_by, one.decided_at) })));
</script>

<template>
  <div class="versions">
    <DifferenceLines v-if="before !== null" :key="`${before}/${shown.version}/${shown.revision}`" :plan="plan.id" :from="before" :version="shown" />
    <CenterRegion framed :title="word('title')" :subtitle="word('note')">
      <DataTable :columns="columns" :rows="rows" :most="10">
        <template #cell-version="{ row }"><router-link class="versions__way" :to="planAt(plan.id, { version: row.version, tab: 'versions' })" :aria-current="row.version === shown.version ? 'true' : null">{{ word(row.version === shown.version ? 'shown' : 'one', { n: row.version }) }}</router-link></template>
        <template #cell-state="{ row }"><StatusChip :tone="VERSION_TONES[row.state.value]" :label="sentenceOf(row.state.label, locale)" /></template>
        <template #cell-origin="{ row }">{{ sentenceOf(row.origin.label, locale) }}</template>
        <template v-for="key in ['made', 'decided']" :key="key" #[`cell-${key}`]="{ row }">
          <span v-if="row[key].at" class="versions__who"><bdi v-if="row[key].name">{{ row[key].name }}</bdi><small>{{ row[key].at }}</small></span>
          <span v-else>{{ word('notYet') }}</span>
        </template>
        <template #cell-because="{ row }"><bdi v-if="row.because">{{ row.because }}</bdi><span v-else aria-hidden="true">–</span></template>
      </DataTable>
    </CenterRegion>
  </div>
</template>

<style scoped>
.versions { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5); }
.versions__way { font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
.versions__way[aria-current] { color: var(--text); }
.versions__who { display: grid; }
.versions__who small { font-size: var(--type-0); color: var(--text-muted); }
</style>
