<script setup>
/*
 * What is asked of every company the reader may open: how each of them stands, and what is asked,
 * grouped by who asks, each line naming the company it is asked of.
 */
import { computed } from 'vue';
import EachCompany from '../EachCompany.vue';
import LeftOut from '../LeftOut.vue';
import RequirementGroups from './RequirementGroups.vue';
import ResourceState from '../../ResourceState.vue';
import Sheet from '../../layout/Sheet.vue';
import SheetPart from '../../layout/SheetPart.vue';
import StateBlock from '../../StateBlock.vue';
import TablePager from '../../TablePager.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import { choicesFrom, wordFor } from '../../../lib/compliance.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** What `useLegalList` gave the page. */
    asked: { type: Object, required: true },
    workspace: { type: String, required: true },
    /** Module names by key, where the rows come from several modules. */
    modules: { type: Object, default: null },
    /** Company by company it is the piece that leads, where nothing before it on the page does. */
    leads: { type: Boolean, default: false },
});

const { t, locale } = useI18n();

const meta = computed(() => props.asked.meta.value);
const rows = computed(() => props.asked.rows.value);
const words = computed(() => meta.value?.words ?? { statuses: [], source_classes: [] });

const TOLD = { not_met: 'danger', needs_review: 'warning', unknown: null, met: null };
/** What some company has stands before what none has: on a phone only the first count stays in sight. */
const nowhere = (key) => !(meta.value?.companies ?? []).some(({ counts }) => counts.by_status[key] !== 0);
const each = computed(() => Object.entries(TOLD).sort(([one], [other]) => nowhere(one) - nowhere(other)).map(([status, tone]) => ({
    key: status, label: wordFor(words.value.statuses, status, locale.value), tone, opens: { status }, of: (counts) => counts.by_status[status],
})));
/** Where nothing is written down for any of them, that is said once, under what is asked. */
const anyAsked = computed(() => meta.value && ((meta.value.turned_off_for ?? 0) > 0 || (meta.value.companies ?? []).some(({ counts }) => Object.values(counts.by_status).some((n) => n !== 0))));
const status = computed(() => props.asked.filters.value.status);
</script>

<template>
  <EachCompany v-if="anyAsked" :meta="meta" :address="asked.address" :figures="each" :leads="leads" />
  <Sheet :title="t('legal.compliance.askedOfEvery')" :notes="[t('legal.compliance.askedApart')]">
    <SheetPart>
    <div class="asked">
      <UiField v-if="meta && (meta.total > 6 || status)" :label="t('legal.compliance.report.status')" for-id="requirement-status" class="only">
        <UiSelect id="requirement-status" :model-value="status" :options="choicesFrom(words.statuses, locale)" :placeholder="t('legal.compliance.report.every')" @update:model-value="asked.set({ status: $event })" />
      </UiField>
      <ResourceState :resource="asked.resource" :rows="3">
        <RequirementGroups v-if="rows.length > 0" :requirements="rows" :words="words" :modules="modules" :workspace="workspace" />
        <StateBlock v-else-if="status" state="empty" :title="t('legal.compliance.requirement.noneOfStatus')" />
        <p v-else class="none">{{ t(asked.viewed.value ? 'legal.view.nothing' : 'legal.compliance.requirement.noneOfEvery') }}</p>
        <TablePager v-if="meta?.last_page > 1" :meta="meta" @page="asked.set({ page: $event })" @per-page="asked.set({ per_page: $event })" />
      </ResourceState>
      <LeftOut :meta="meta" />
    </div>
    </SheetPart>
  </Sheet>
</template>

<style scoped>
.asked { display: grid; gap: var(--space-4); }
.only { max-width: 16rem; }
.none { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
</style>
