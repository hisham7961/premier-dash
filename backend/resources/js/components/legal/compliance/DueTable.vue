<script setup>
/*
 * What falls due, soonest first: entries that run out, reviews, tests, hearings and steps of a
 * workflow in one list, each opening where it can be dealt with.
 */
import { computed, ref } from 'vue';
import DataTable from '../../DataTable.vue';
import DateDue from './DateDue.vue';
import UiButton from '../../UiButton.vue';
import { useI18n } from '../../../i18n/index.js';
import { placeOfDue, said } from '../../../lib/compliance.js';
import { formatNumber } from '../../../lib/format.js';

const props = defineProps({
    items: { type: Array, required: true },
    /** The modules the dates come from. Their names are printed only where there are several. */
    modules: { type: Array, required: true },
    workspace: { type: String, required: true },
    entity: { type: Number, required: true },
    most: { type: Number, default: 8 },
});

const { t, locale } = useI18n();

const all = ref(false);
const names = computed(() => Object.fromEntries(props.modules.map((module) => [module.key, said(module, locale.value)])));
const rows = computed(() => (all.value ? props.items : props.items.slice(0, props.most)));

const columns = computed(() => [
    { key: 'title', label: t('legal.compliance.due.what'), primary: true },
    { key: 'event', label: t('legal.compliance.due.event') },
    { key: 'due_on', label: t('legal.compliance.due.date'), nowrap: true },
    { key: 'owner', label: t('legal.compliance.form.owner') },
]);
</script>

<template>
  <div>
    <DataTable :columns="columns" :rows="rows" row-key="key" :empty-text="t('legal.compliance.due.none')">
      <template #cell-title="{ row }">
        <router-link :to="placeOfDue(row, workspace, entity)" class="what"><bdi>{{ said(row, locale, 'title') }}</bdi></router-link>
        <span v-if="modules.length > 1" class="where">{{ names[row.module] }}</span>
      </template>
      <template #cell-event="{ row }">
        {{ said(row, locale, 'event') }}
        <span v-if="row.set_by_law && row.subject !== 'record'" class="where">{{ t('legal.compliance.due.setByLaw') }}</span>
      </template>
      <template #cell-due_on="{ row }"><span class="when"><DateDue :on="row.due_on" :days="row.days_left" /></span></template>
      <template #cell-owner="{ row }">
        <bdi v-if="row.owner">{{ row.owner.name }}</bdi>
        <span v-else class="where">{{ t('legal.compliance.nobody') }}</span>
      </template>
    </DataTable>
    <div v-if="items.length > most" class="more">
      <UiButton size="sm" variant="ghost" @click="all = !all">
        {{ all ? t('legal.compliance.showFewer') : t('legal.compliance.showAll', { n: formatNumber(items.length, { locale }) }) }}
      </UiButton>
    </div>
  </div>
</template>

<style scoped>
.what { font-weight: 500; color: var(--text); text-decoration: none; }
.what:hover { text-decoration: underline; }
.where { display: block; font-size: var(--type-1); font-weight: 400; color: var(--text-muted); }
.when :deep(.due) { flex-wrap: nowrap; }
.more { padding: var(--space-2) var(--space-3); border-block-start: 1px solid var(--border); }
@media (max-width: 640px) { .more { padding-inline: 0; border: 0; } }
</style>
