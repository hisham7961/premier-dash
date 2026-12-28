<script setup>
/* One version of a connector: whom it asks, for what and with which right, what differs from the one before, and what can be done about it. */
import { computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import AlertBanner from '../../../components/AlertBanner.vue';
import ApprovalsLink from '../../../components/enterprise/ApprovalsLink.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import PageSection from '../../../components/PageSection.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RowList from '../../../components/legal/RowList.vue';
import StatusChip from '../../../components/StatusChip.vue';
import UiButton from '../../../components/UiButton.vue';
import { TONES } from '../../../lib/enterprise/builder.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useAct } from '../../../composables/useAct.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseApi, useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';

const { t, locale } = useI18n();
const word = (key, more) => t(`enterprise.builder.version.${key}`, more);
const say = (one) => sentenceOf(one, locale.value);
const number = (value) => formatNumber(value, { locale: locale.value });
const route = useRoute();
const router = useRouter();
const center = useEnterpriseApi();
const at = `/builder/versions/${route.params.version}`;
const read = useEnterpriseResource((ask) => ask(at));
const one = computed(() => read.data.value?.data ?? null);
const name = computed(() => (one.value ? t('enterprise.builder.list.versionOf', { name: one.value.names[locale.value], n: one.value.version }) : ''));
const may = (act) => one.value.may.includes(act);

const { busy, refusals, run } = useAct();
const dialog = useDialog(() => read.load());
const goOn = () => run(async () => {
    const { data } = await center.post('/builder/proposals', { from: one.value.id });
    router.push({ path: `/enterprise/connectors/writing/${data.id}`, query: route.query });
});
const SENDS = {
    withdraw: () => center.delete(`${at}/request`), go_back: () => center.post(`${at}/back`), stop: () => center.post(`${at}/stop`), share: () => center.put(`${at}/share`), keep: () => center.delete(`${at}/share`),
};
const sure = (act) => dialog.ask({ title: word(`${act}.title`), body: word(`${act}.means`), action: word(`${act}.do`), danger: ['stop', 'withdraw'].includes(act), send: SENDS[act] });

const written = (value) => (value === null || value === undefined ? null : typeof value === 'string' ? value : JSON.stringify(value));
const FIRST = ['host', 'question', 'right', 'meaning', 'field', 'rest'];
const difference = computed(() => [...one.value.difference].sort((a, b) => FIRST.indexOf(a.what) - FIRST.indexOf(b.what)).map((its) => ({ key: its.at + its.change, name: say(its.where), its, about: [say(its.what_label), its.is_part ? word('isPart') : null], state: say(its.change_label), tone: ['host', 'question', 'right'].includes(its.what) ? 'warning' : 'neutral' })));
const proven = computed(() => one.value.proven.map((its) => ({ key: its.dataset, name: say(its.label), about: [word('provenLine', { came: number(its.came), taken: number(its.taken), refused: number(its.refused), day: formatDate(its.at, locale.value) }), (its.without ?? []).length > 0 ? word('provenWithout', { what: its.without.map(({ label }) => say(label)).join(locale.value === 'ar' ? '، ' : ', ') }) : null], state: its.still_holds ? null : word('provenOld'), tone: 'warning' })));
const facts = computed(() => [
    ['state', null], ['writtenBy', one.value.written_by ? `${one.value.written_by}, ${formatDate(one.value.written_at, locale.value)}` : null], ['decidedBy', one.value.decided_by ? `${one.value.decided_by}, ${formatDate(one.value.decided_at, locale.value)}` : null], ['because', one.value.because],
].filter(([key, value]) => key === 'state' || value));
</script>

<template>
  <ResourceState v-if="one === null" :resource="read" page />
  <EnterprisePage v-else :title="name" :subtitle="word('says')" :whose="name">
    <template #actions>
      <UiButton v-if="may('go_on')" variant="primary" :loading="busy" @click="goOn">{{ word('go_on') }}</UiButton>
      <UiButton v-for="act in ['share', 'keep', 'go_back'].filter(may)" :key="act" :disabled="busy" @click="sure(act)">{{ word(`${act}.do`) }}</UiButton>
      <UiButton v-for="act in ['withdraw', 'stop'].filter(may)" :key="act" variant="danger-quiet" :disabled="busy" @click="sure(act)">{{ word(`${act}.do`) }}</UiButton>
    </template>
    <AlertBanner v-if="refusals.length > 0" tone="danger"><p v-for="line in refusals" :key="line" class="line">{{ line }}</p></AlertBanner>
    <AlertBanner v-if="one.state === 'waiting'" tone="info">{{ word('waits') }} <ApprovalsLink /></AlertBanner>
    <AlertBanner v-if="one.shared_says" tone="warning" :body="say(one.shared_says)" />
    <AlertBanner v-if="!one.is_own" tone="info" :body="word('ofAnother')" />

    <dl class="facts">
      <div v-for="[key, value] in facts" :key="key"><dt>{{ word(key) }}</dt><dd><StatusChip v-if="key === 'state'" :tone="TONES[one.state] ?? 'neutral'" :label="say(one.state_label)" /><bdi v-else>{{ value }}</bdi></dd></div>
    </dl>

    <PageSection :title="word('asksTitle')">
      <dl class="asks"><div v-for="key in ['hosts', 'rights', 'questions']" :key="key"><dt>{{ word(key) }}</dt><dd><code v-for="line in one.asks[key]" :key="line" dir="ltr">{{ line }}</code><span v-if="one.asks[key].length === 0">{{ word('none') }}</span></dd></div></dl>
    </PageSection>
    <PageSection :title="one.follows ? word('differs', { n: one.follows }) : word('allNew')" :subtitle="word('differsSays')">
      <NothingYet v-if="difference.length === 0" :text="word('same')" />
      <RowList v-else :rows="difference">
        <template #within="{ row }"><p v-if="written(row.its.before) !== null" class="change"><span>{{ word('before') }}</span> <code dir="ltr">{{ written(row.its.before) }}</code></p><p v-if="written(row.its.now) !== null" class="change"><span>{{ word('now') }}</span> <code dir="ltr">{{ written(row.its.now) }}</code></p></template>
      </RowList>
      <p v-if="one.not_shown > 0" class="line">{{ word('notShown', { n: number(one.not_shown) }) }}</p>
    </PageSection>
    <PageSection :title="word('proven')">
      <NothingYet v-if="proven.length === 0" :text="word('notProven')" />
      <RowList v-else :rows="proven" />
    </PageSection>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
.line { margin: 0; }
.facts { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 220px), 1fr)); gap: var(--space-3) var(--space-5); margin: 0; }
.asks { display: grid; gap: var(--space-3); margin: 0; }
dt, .change span { font-size: var(--type-1); color: var(--text-muted); }
dd { margin: var(--space-1) 0 0; font-size: var(--type-1); overflow-wrap: anywhere; }
code { overflow-wrap: anywhere; font-size: var(--type-1); text-align: start; }
.asks code { display: block; padding-block: var(--space-1); }
.change { margin: var(--space-1) 0 0; font-size: var(--type-1); }
</style>
