<script setup>
/*
 * How far this platform is from being able to hand a filing to each authority by itself. It is
 * shipped connected to none, and a person carries every filing until all of this is in place.
 */
import { computed } from 'vue';
import FilingsTabs from '../../components/legal/filings/FilingsTabs.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import PageSection from '../../components/PageSection.vue';
import ResourceState from '../../components/ResourceState.vue';
import RowList from '../../components/legal/RowList.vue';
import StandingLead from '../../components/legal/StandingLead.vue';
import UiButton from '../../components/UiButton.vue';
import { filingConnections as api } from '../../api/endpoints.js';
import { useDialog } from '../../composables/useDialog.js';
import { useCompanyResource } from '../../composables/useLegalScope.js';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { formatDate } from '../../lib/format.js';
import { useAuthStore } from '../../stores/auth.js';
import { useI18n } from '../../i18n/index.js';

const TONES = { connected: 'positive', no_connector: 'warning', host_not_approved: 'warning', no_verified_endpoint: 'neutral' };

const { t, tn, locale } = useI18n();
const auth = useAuthStore();
const word = (key, values) => t(`legal.filing.connections.${key}`, values);

const known = useCompanyResource((signal) => api.list(signal));
const dialog = useDialog(() => known.load());

const authorities = computed(() => known.data.value?.data ?? []);
const isOpen = computed(() => known.data.value?.meta.sending_is_open === true);
const connected = computed(() => new Set(authorities.value.filter(({ state }) => state === 'connected').map(({ authority_id: id }) => id)).size);
const standing = computed(() => (connected.value === 0
    ? { word: word('none'), tone: 'neutral', why: word('noneWhy') }
    : { word: tn('legal.filing.connections.some', connected.value), tone: isOpen.value ? 'positive' : 'neutral', why: word('someWhy') }));

const mayRecord = computed(() => auth.can('legal.manage_jurisdictions'));
const mayAllow = computed(() => auth.can('legal.manage_settings'));

const rows = computed(() => authorities.value.map((row, at) => ({
    key: `${row.authority_id} ${row.endpoint?.id ?? 0}`,
    id: row.authority_id,
    // An authority with two addresses takes two rows, and an address is added to it once.
    first: authorities.value.findIndex(({ authority_id: id }) => id === row.authority_id) === at,
    endpoint: row.endpoint,
    name: inLocale(row, 'authority', locale.value),
    state: inLocale(row, 'state_label', locale.value),
    tone: TONES[row.state],
    about: [
        inLocale(row, 'jurisdiction', locale.value),
        row.endpoint && word(row.endpoint.environment === 'live' ? 'liveAt' : 'testAt', { address: asWritten(row.endpoint.url) }),
        row.endpoint?.verified_at && word('seen', { date: formatDate(row.endpoint.verified_at, locale.value), where: asWritten(row.endpoint.verified_from) }),
    ],
})));

/* ── What may be done about one ────────────────────────────────────────────────────────── */

const add = (row) => dialog.ask({
    title: word('add'),
    body: word('addBody', { authority: row.name }),
    fields: [
        { key: 'url', type: 'text', label: word('address'), hint: word('addressHint'), required: true, wide: true },
        { key: 'environment', type: 'choice', label: word('environment'), required: true, options: ['test', 'live'].map((value) => ({ value, label: word(`environments.${value}`) })) },
        { key: 'connector', type: 'text', label: word('connector'), hint: word('connectorHint'), required: true },
    ],
    held: { environment: 'test' },
    send: (body) => api.add({ ...body, authority_id: row.id }),
});
const verify = (row) => dialog.ask({
    title: word('verify'),
    body: word('verifyBody', { address: asWritten(row.endpoint.url) }),
    fields: [{ key: 'verified_from', type: 'long', label: word('where'), hint: word('whereHint'), required: true }],
    send: ({ verified_from: where }) => api.verify(row.endpoint.id, where),
});
const allow = (row) => dialog.ask({
    title: word('allow'),
    action: word('allow'),
    body: word('allowBody', { address: asWritten(row.endpoint.url) }),
    send: () => api.allow(row.endpoint.id),
});
const remove = (row) => dialog.ask({
    title: word('remove'),
    action: word('remove'),
    body: word('removeBody', { address: asWritten(row.endpoint.url) }),
    danger: true,
    send: () => api.remove(row.endpoint.id),
});
</script>

<template>
  <LegalPage :title="t('legal.filing.tabs.connections')" :subtitle="word('subtitle')">
    <FilingsTabs />

    <ResourceState :resource="known" :rows="5">
      <template v-if="rows.length > 0">
        <StandingLead :label="word('lead')" :standing="standing.word" :tone="standing.tone" :why="standing.why" :notes="isOpen ? [] : [word('switchedOff')]" />
        <PageSection :title="word('authorities')" :subtitle="word('steps')">
          <RowList :rows="rows">
            <template v-if="mayRecord || mayAllow" #acts="{ row }">
              <template v-if="row.endpoint">
                <UiButton v-if="mayRecord && !row.endpoint.verified_at" size="sm" @click="verify(row)">{{ word('verify') }}</UiButton>
                <UiButton v-if="mayAllow && row.endpoint.verified_at && !row.endpoint.allowed_at" size="sm" @click="allow(row)">{{ word('allow') }}</UiButton>
                <UiButton v-if="mayRecord" size="sm" variant="ghost" @click="remove(row)">{{ t('legal.filing.forms.remove') }}</UiButton>
              </template>
              <UiButton v-if="mayRecord && row.first" size="sm" :variant="row.endpoint ? 'ghost' : 'secondary'" @click="add(row)">{{ word('add') }}</UiButton>
            </template>
          </RowList>
        </PageSection>
      </template>
      <NothingYet v-else :text="t('legal.filing.published.noAuthority')" />
    </ResourceState>

    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>
