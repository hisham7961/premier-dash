<script setup>
/* What each kind of event sets off in a company, from which severity on, and the choice of whoever administers it. */
import { computed } from 'vue';
import DataTable from '../../../components/DataTable.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import ResourceState from '../../../components/ResourceState.vue';
import UiButton from '../../../components/UiButton.vue';
import { say } from '../../../lib/enterprise/hub.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseApi, useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';

const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.hub.rules.${key}`, values);
const api = useEnterpriseApi();
const answer = useEnterpriseResource((ask) => ask('/event-follows'));
const now = computed(() => answer.data.value ?? null);
const rows = computed(() => (now.value?.data ?? []).map((one) => ({ ...one, id: one.type.code })));
const mayChoose = computed(() => now.value?.may.includes('choose') ?? false);
const sets = (row) => row.follows.map((code) => say(now.value.choices.find((one) => one.code === code), locale.value));
const grave = (code) => say(now.value.severities.find((one) => one.code === code), locale.value);

const dialog = useDialog(answer.load);
const address = (row) => `/event-follows/${row.type.code}`;
const change = (row) => dialog.ask({
    title: word('title', { what: say(row.type, locale.value) }), action: word('save'), said: word('saved'), held: { follows: row.follows, from: row.from },
    fields: [
        { key: 'follows', type: 'several', label: word('pick'), options: now.value.choices.map((one) => ({ value: one.code, label: say(one, locale.value) })), wide: true },
        { key: 'from', type: 'choice', required: true, label: word('from'), hint: word('fromHint'), options: now.value.severities.map((one) => ({ value: one.code, label: say(one, locale.value) })) },
    ],
    send: (body) => api.put(address(row), { follows: body.follows ?? [], from: body.from }),
});
const back = (row) => dialog.ask({ title: word('title', { what: say(row.type, locale.value) }), action: word('back'), body: word('backMeans'), said: word('saved'), send: () => api.put(address(row), { follows: null }) });
const columns = computed(() => [{ key: 'kind', label: word('kind'), primary: true }, { key: 'sets', label: word('sets') }, { key: 'from', label: word('from') }, { key: 'whose', label: '' }, ...(mayChoose.value ? [{ key: 'act', label: '' }] : [])]);
</script>

<template>
  <EnterprisePage :title="t('enterprise.hub.pages.follows')" :subtitle="word('subtitle')">
    <ResourceState :resource="answer" :rows="10">
      <DataTable :columns="columns" :rows="rows" framed>
        <template #cell-kind="{ row }"><span class="name">{{ say(row.type, locale) }}</span><span class="quiet">{{ word('usually', { severity: say(row.usually, locale) }) }}</span></template>
        <template #cell-sets="{ row }"><span v-for="one in sets(row)" :key="one" class="line">{{ one }}</span><span v-if="row.follows.length === 0" class="quiet">{{ word('nothing') }}</span></template>
        <template #cell-from="{ row }">{{ row.follows.length === 0 ? '' : grave(row.from) }}</template>
        <template #cell-whose="{ row }"><span class="quiet">{{ word(row.is_chosen ? 'chosen' : 'usual') }}</span></template>
        <template #cell-act="{ row }">
          <span class="acts"><UiButton size="sm" variant="ghost" :aria-label="`${word('change')}: ${say(row.type, locale)}`" @click="change(row)">{{ word('change') }}</UiButton>
            <UiButton v-if="row.is_chosen" size="sm" variant="ghost" :aria-label="`${word('back')}: ${say(row.type, locale)}`" @click="back(row)">{{ word('back') }}</UiButton></span>
        </template>
      </DataTable>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
.name { font-weight: 500; }
.line, .quiet { display: block; font-size: var(--type-1); line-height: var(--leading-body); }
.quiet { color: var(--text-muted); font-size: var(--type-1); }
.acts { display: flex; flex-wrap: wrap; gap: var(--space-1); }
</style>
