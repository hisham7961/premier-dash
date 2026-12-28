<script setup>
/* Connectors written here: what waits for a yes, what is in force, and what somebody is still writing. */
import { computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import ApprovalsLink from '../../../components/enterprise/ApprovalsLink.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import PageSection from '../../../components/PageSection.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RowList from '../../../components/legal/RowList.vue';
import UiButton from '../../../components/UiButton.vue';
import { TONES } from '../../../lib/enterprise/builder.js';
import { formatDate } from '../../../lib/format.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseApi, useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';

const { t, tn, locale } = useI18n();
const word = (key, more) => t(`enterprise.builder.list.${key}`, more);
const say = (one) => sentenceOf(one, locale.value);
const nameOf = (names) => names[locale.value] ?? names.en;
const listed = (sets) => sets.map(({ label }) => say(label)).join(locale.value === 'ar' ? '، ' : ', ');
const route = useRoute();
const router = useRouter();
const center = useEnterpriseApi();
const to = (path) => ({ path, query: route.query.entity ? { entity: route.query.entity } : {} });

const versions = useEnterpriseResource((ask) => ask('/builder/versions'));
const mayWrite = computed(() => versions.data.value?.meta.may_write === true);
const seesWriting = computed(() => versions.data.value?.meta.sees_writing === true);
const writing = useEnterpriseResource((ask) => ask('/builder/proposals'), { ready: () => seesWriting.value });

const row = (one) => ({
    key: one.id, name: word('versionOf', { name: nameOf(one.names), n: one.version }), to: to(`/enterprise/connectors/written/${one.id}`), state: say(one.state_label), tone: TONES[one.state] ?? 'neutral',
    about: [listed(one.datasets), one.written_by ? word('writtenBy', { name: one.written_by, day: formatDate(one.written_at, locale.value) }) : null, one.is_own ? (one.shared_says ? { text: say(one.shared_says), tone: 'warning' } : one.is_shared ? word('shared') : null) : word('ofAnother')], quote: one.because,
});
const all = computed(() => versions.data.value?.data ?? []);
const waiting = computed(() => all.value.filter(({ state }) => state === 'waiting').map(row));
const inForce = computed(() => all.value.filter(({ state }) => state === 'in_force').map(row));
const earlier = computed(() => all.value.filter(({ state }) => !['waiting', 'in_force'].includes(state)).map(row));
const proposals = computed(() => (writing.data.value?.data ?? []).map((one) => ({
    key: one.id, name: nameOf(one.names), to: to(`/enterprise/connectors/writing/${one.id}`), state: say(one.state_label), tone: TONES[one.state] ?? 'neutral',
    about: [say(one.came_from), one.follows ? word('follows', { n: one.follows }) : null, one.waiting > 0 ? { text: tn('enterprise.builder.list.linesWait', one.waiting), tone: 'warning' } : null, one.by ? word('writtenBy', { name: one.by, day: formatDate(one.changed_at, locale.value) }) : null],
})));

const dialog = useDialog(({ data }) => router.push(to(`/enterprise/connectors/writing/${data.id}`)));
const begin = () => dialog.ask(async () => {
    const { data: { contracts } } = await center.get('/builder/beginnings');

    return {
        title: word('begin'), action: word('beginAction'), body: word('beginMeans'), said: null,
        fields: [
            { key: 'en', type: 'text', label: word('nameEn'), required: true }, { key: 'ar', type: 'text', label: word('nameAr'), required: true },
            { key: 'name', type: 'text', label: word('short'), hint: word('shortHint'), required: true },
            { key: 'contract', type: 'choice', label: word('contract'), hint: word('contractHint'), options: contracts.map((one) => ({ value: one.key, label: `${nameOf(one.names)} (${one.contract})` })) },
        ],
        send: ({ en, ar, ...rest }) => center.post('/builder/proposals', { ...rest, names: { en, ar } }),
    };
});
</script>

<template>
  <EnterprisePage :title="t('enterprise.builder.pages.connectors')" :subtitle="word('says')">
    <template v-if="mayWrite" #actions><UiButton variant="primary" :loading="dialog.opening.value !== null" @click="begin">{{ word('begin') }}</UiButton></template>
    <ResourceState :resource="versions" :rows="4">
      <PageSection v-if="waiting.length > 0" :title="word('waiting')" :subtitle="word('waitingSays')">
        <template #actions><ApprovalsLink /></template>
        <RowList :rows="waiting" />
      </PageSection>
      <PageSection :title="word('inForce')">
        <NothingYet v-if="inForce.length === 0" :text="word('noneInForce')" />
        <RowList v-else :rows="inForce" />
      </PageSection>
      <PageSection v-if="seesWriting" :title="word('writing')">
        <ResourceState :resource="writing" :rows="2">
          <NothingYet v-if="proposals.length === 0" :text="word('noneWritten')" />
          <RowList v-else :rows="proposals" />
        </ResourceState>
      </PageSection>
      <FoldedPart v-if="earlier.length > 0" :label="tn('enterprise.builder.list.earlier', earlier.length)"><RowList :rows="earlier" /></FoldedPart>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>
