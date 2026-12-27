<script setup>
/*
 * The version the center works with, what the next one would say otherwise, and the ones before. A version
 * is made by a person and never changed after; what rests on the profile is looked at again when one is.
 */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import DataTable from '../../DataTable.vue';
import DifferenceList from './DifferenceList.vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import TablePager from '../../TablePager.vue';
import UiButton from '../../UiButton.vue';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useKnow, useOpened } from '../../../composables/useKnow.js';
import { useStrategyApi, useStrategyResource } from '../../../composables/useStrategyView.js';
import { useStrategyList } from '../../../composables/useStrategyList.js';

const emit = defineEmits(['changed']);
const { t, locale } = useI18n();
const know = useKnow();
const api = useStrategyApi();
const opened = useOpened('version');
const word = (key, more) => t(`strategy.know.versions.${key}`, more);

const draft = useStrategyResource((ask) => ask('/profile/draft'));
const list = useStrategyList((ask, params) => ask('/profile/versions', params));
// What waits may have changed while the question stood open, so the page reads it again either way.
const dialog = useDialog(() => { draft.load(); list.resource.load(); emit('changed'); });

const make = () => dialog.ask({
    title: word('makeTitle'), body: word('makeBody'), action: word('make'), said: word('made'),
    fields: [{ key: 'note', type: 'long', label: word('note'), hint: word('noteHint') }],
    send: async (body) => {
        try {
            return await api.post('/profile/versions', { seal: draft.data.value.data.seal, ...body });
        } catch (refused) {
            draft.load();
            throw refused;
        }
    },
});

const columns = computed(() => [
    { key: 'version', label: word('version'), primary: true }, { key: 'made_at', label: word('madeOn'), nowrap: true }, { key: 'made_by', label: word('madeBy') }, { key: 'note', label: word('note'), prose: true },
]);
</script>

<template>
  <CenterRegion :title="word('next')" :subtitle="word('nextNote')" :resource="draft">
    <template #actions><UiButton v-if="draft.data.value?.data.may_make" variant="primary" size="sm" @click="make">{{ word('make') }}</UiButton></template>
    <template #default="{ answer }">
      <DifferenceList :changes="answer.data.changes" :hidden="answer.data.hidden" />
      <p v-if="answer.data.hidden > 0 && know.may.value.profile" class="note">{{ word('somebodyElse') }}</p>
    </template>
  </CenterRegion>
  <CenterRegion :title="word('all')" :resource="list.resource" :is-empty="(answer) => answer.data.length === 0" :empty="word('none')">
    <DataTable :columns="columns" :rows="list.rows.value" row-key="version" :row-to="(row) => opened.at(row.version)">
      <template #cell-version="{ row }"><router-link class="number" :to="opened.at(row.version)" @click.stop>{{ word('number', { n: formatNumber(row.version, { locale }) }) }}</router-link></template>
      <template #cell-made_at="{ row }">{{ formatDateTime(row.made_at, locale) }}</template>
      <template #cell-made_by="{ row }"><bdi>{{ row.made_by?.name }}</bdi></template>
    </DataTable>
    <TablePager v-if="list.meta.value?.last_page > 1" :meta="list.meta.value" :per-page-options="[list.meta.value.per_page]" @page="list.set({ page: $event })" />
  </CenterRegion>
  <LegalDialog :dialog="dialog" />
</template>

<style scoped>
.note { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.number { font-weight: 500; color: var(--text); }
</style>
