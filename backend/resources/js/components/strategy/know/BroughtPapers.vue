<script setup>
/*
 * Catalogues, product sheets, contracts and guidelines somebody brought: read once, and named where a statement or an
 * answer about a partner rests on them. What stands in one opens on the page of the knowledge, for whoever writes the profile.
 */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import DataTable from '../../DataTable.vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import TablePager from '../../TablePager.vue';
import UiButton from '../../UiButton.vue';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useOpened } from '../../../composables/useKnow.js';
import { useStrategyApi } from '../../../composables/useStrategyView.js';
import { useStrategyList } from '../../../composables/useStrategyList.js';

const props = defineProps({
    /** What the papers are for on this page, in place of the usual sentence. */
    note: { type: String, default: null },
    /** Whether a paper can be opened here. */
    opens: { type: Boolean, default: true },
});
const { t, locale } = useI18n();
const auth = useAuthStore();
const mayOpen = computed(() => props.opens && auth.can('strategy.manage_profile'));
const api = useStrategyApi();
const opened = useOpened('paper');
const word = (key, more) => t(`strategy.know.papers.${key}`, more);
const list = useStrategyList((ask, params) => ask('/papers', params), [], { under: 'papers' });
const dialog = useDialog(() => list.resource.load());

const bring = () => dialog.ask({
    title: word('bringTitle'), body: word('bringBody'), action: word('bringAct'), said: word('brought'),
    fields: [
        { key: 'file', type: 'file', required: true, label: word('file'), accept: '.pdf,.docx,.xlsx,.ods,.csv,.txt,.png,.jpg,.jpeg,.webp,.tif,.tiff' },
        { key: 'title', type: 'text', label: word('name'), hint: word('nameHint') },
    ],
    send: ({ file, title }) => { const form = new FormData(); form.append('file', file); if (title) form.append('title', title); return api.post('/papers', form); },
});
const columns = computed(() => [{ key: 'title', label: word('name'), primary: true }, { key: 'pages', label: word('pages'), numeric: true }, { key: 'brought_at', label: word('broughtAt'), nowrap: true }, { key: 'has_been_read', label: word('state') }]);
</script>

<template>
  <CenterRegion :title="word('title')" :subtitle="note ?? word('note')" :resource="list.resource" :is-empty="(answer) => answer.data.length === 0" :empty="word('none')">
    <template #actions><UiButton size="sm" @click="bring">{{ word('bring') }}</UiButton></template>
    <DataTable :columns="columns" :rows="list.rows.value" :row-to="mayOpen ? (row) => opened.at(row.id) : null">
      <template #cell-title="{ row }"><router-link v-if="mayOpen" class="name" :to="opened.at(row.id)" @click.stop><bdi>{{ row.title ?? row.file_name }}</bdi></router-link><bdi v-else class="name">{{ row.title ?? row.file_name }}</bdi></template>
      <template #cell-pages="{ row }">{{ row.pages === null ? '—' : formatNumber(row.pages, { locale }) }}</template>
      <template #cell-brought_at="{ row }">{{ formatDateTime(row.brought_at, locale) }}</template>
      <template #cell-has_been_read="{ row }">{{ word(row.has_been_read ? 'read' : 'notRead') }}</template>
    </DataTable>
    <TablePager v-if="list.meta.value?.last_page > 1" :meta="list.meta.value" :per-page-options="[list.meta.value.per_page]" @page="list.set({ page: $event })" />
  </CenterRegion>
  <LegalDialog :dialog="dialog" />
</template>

<style scoped>
.name { font-weight: 600; color: var(--text); overflow-wrap: anywhere; }
</style>
