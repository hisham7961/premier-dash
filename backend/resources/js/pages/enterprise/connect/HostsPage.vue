<script setup>
/* The servers of the company's own that may be asked, each named by one person and approved by another. */
import { computed } from 'vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RowList from '../../../components/legal/RowList.vue';
import UiButton from '../../../components/UiButton.vue';
import { HOST } from '../../../lib/enterprise/connecting.js';
import { formatDateTime } from '../../../lib/format.js';
import { asWritten } from '../../../lib/bilingual.js';
import { inLanguage } from '../../../lib/legalWords.js';
import { opensPart } from '../../../lib/pages.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseApi, useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';

const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.center.hosts.${key}`, values);
const api = useEnterpriseApi();
const auth = useAuthStore();
const hosts = useEnterpriseResource((ask) => ask('/hosts'));
const dialog = useDialog(hosts.load);
const mayName = computed(() => opensPart(auth.pageOf('enterprise.hosts'), 'connect'));
const at = (moment) => formatDateTime(moment, locale.value);
const rows = computed(() => hosts.data.value.data.map((one) => ({
    key: one.id, one, name: one.host, state: inLanguage(locale.value, one.state_label, one.state_label_ar), tone: HOST[one.state] ?? 'neutral',
    quote: one.why, about: [one.asked_by ? word('by', { name: asWritten(one.asked_by), at: at(one.asked_at) }) : null, one.decided_by ? word('decided', { name: asWritten(one.decided_by), at: at(one.decided_at) }) : null].filter(Boolean),
})));
const name = () => dialog.ask({
    title: word('nameTitle'), action: word('name'), said: word('asked'),
    fields: [{ key: 'host', type: 'text', label: word('host'), hint: word('hostHint'), required: true, wide: true }, { key: 'why', type: 'long', label: word('why'), required: true, wide: true }], send: (body) => api.post('/hosts', body),
});
const decide = (one, approve) => dialog.ask({ title: one.host, body: approve ? word('approveSays', { host: one.host }) : null, action: word(approve ? 'approve' : 'decline'), said: word(approve ? 'approved' : 'declined'), fields: [], send: () => api.put(`/hosts/${one.id}/decision`, { approve }) });
const drop = (one) => dialog.ask({ title: word('dropTitle', { host: one.host }), body: word('dropSays'), action: word('drop'), said: word('dropped'), danger: true, fields: [], send: () => api.delete(`/hosts/${one.id}`) });
</script>

<template>
  <EnterprisePage :title="t('enterprise.center.pages.hosts')" :subtitle="word('subtitle')">
    <template v-if="mayName" #actions><UiButton size="sm" @click="name">{{ word('name') }}</UiButton></template>
    <ResourceState :resource="hosts" :rows="4">
      <NothingYet v-if="rows.length === 0" :text="word('none')" />
      <RowList v-else :rows="rows">
        <template #acts="{ row }">
          <UiButton v-if="row.one.may.includes('approve')" size="sm" variant="primary" @click="decide(row.one, true)">{{ word('approve') }}</UiButton>
          <UiButton v-if="row.one.may.includes('refuse')" size="sm" variant="ghost" @click="decide(row.one, false)">{{ word('decline') }}</UiButton>
          <UiButton v-if="row.one.may.includes('take_back')" size="sm" variant="ghost" @click="drop(row.one)">{{ word('drop') }}</UiButton>
        </template>
      </RowList>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>
