<script setup>
/* A connector being written: ten steps, what a description or pages told, a try before anybody is asked, and handing it in. */
import { computed, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import AlertBanner from '../../../components/AlertBanner.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import PageSection from '../../../components/PageSection.vue';
import ProposedLines from '../../../components/enterprise/builder/ProposedLines.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RowList from '../../../components/legal/RowList.vue';
import StatusChip from '../../../components/StatusChip.vue';
import StepForm from '../../../components/enterprise/builder/StepForm.vue';
import TryOut from '../../../components/enterprise/builder/TryOut.vue';
import UiButton from '../../../components/UiButton.vue';
import { TONES } from '../../../lib/enterprise/builder.js';
import { formatNumber } from '../../../lib/format.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useAct } from '../../../composables/useAct.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseApi, useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useUiStore } from '../../../stores/ui.js';
import { useWhileUnderWay } from '../../../composables/useWhileUnderWay.js';
import { useI18n } from '../../../i18n/index.js';

const { t, tn, locale } = useI18n();
const word = (key, more) => t(`enterprise.builder.writing.${key}`, more);
const say = (one) => sentenceOf(one, locale.value);
const route = useRoute();
const router = useRouter();
const ui = useUiStore();
const center = useEnterpriseApi();
const at = `/builder/proposals/${route.params.proposal}`;

const read = useEnterpriseResource((ask) => ask(at));
const known = useEnterpriseResource((ask) => ask('/builder/beginnings'));
/** What an act answered with stands until the page is read again. */
const answered = ref(null);
const one = computed(() => (answered.value ?? read.data.value)?.data ?? null);
const isReading = computed(() => one.value?.state === 'reading');
useWhileUnderWay(() => isReading.value, async () => { await read.load(); answered.value = null; }, 4000);

const mayWrite = computed(() => one.value.may.includes('write'));
const chosen = ref('system');
const step = computed(() => one.value.steps.find(({ key }) => key === chosen.value));
const lock = computed(() => one.value.lock_version);
const { busy, refusals, run } = useAct();
const doing = (act, said = null) => run(async () => { answered.value = await act(); if (said) ui.toast(said, 'success'); });

const keep = (part) => doing(() => center.put(`${at}/steps/${chosen.value}`, { part: JSON.stringify(part), lock_version: lock.value }), word('kept'));
const answer = (its) => doing(() => center.post(`${at}/lines`, { ...its, lock_version: lock.value }));

const dialog = useDialog((its) => { answered.value = its; });
const handing = useDialog(({ data }) => router.replace({ path: `/enterprise/connectors/written/${data.id}`, query: route.query }));
const dropping = useDialog(() => router.replace({ path: '/enterprise/connectors/written', query: route.query }));

const describe = () => dialog.ask({
    title: word('describe'), body: word('describeMeans'), action: word('readIt'), said: null, size: 'lg',
    fields: [{ key: 'file', type: 'file', accept: '.json,.yaml,.yml', label: word('file') }, { key: 'text', type: 'long', label: word('text'), wide: true }],
    send: async ({ file, text }) => center.post(`${at}/description`, { text: file instanceof Blob ? await file.text() : text ?? '', lock_version: lock.value }),
});
const lookUp = () => dialog.ask({
    title: word('pages'), body: word('pagesMean'), action: word('readThem'), said: null,
    fields: [{ key: 'addresses', type: 'long', label: word('addresses'), hint: word('addressesHint'), required: true, wide: true }],
    send: ({ addresses }) => center.post(`${at}/pages`, { addresses: addresses.split('\n').map((line) => line.trim()).filter(Boolean), lock_version: lock.value }),
});
const handIn = () => handing.ask({
    title: word('handIn'), body: word('handInMeans'), action: word('handIn'), said: word('handedIn'),
    fields: [{ key: 'because', type: 'long', label: word('because'), required: true, wide: true }], send: (body) => center.post(`${at}/version`, { ...body, lock_version: lock.value }),
});
const drop = () => dropping.ask({ title: word('drop'), body: word('dropMeans'), action: word('drop'), danger: true, said: null, send: () => center.delete(at) });

const pages = computed(() => one.value.pages.map((page) => ({ key: page.address, name: page.title ?? page.address, about: [page.title ? page.address : null, page.why ? say(page.why) : null], state: word(page.read ? 'wasRead' : page.why ? 'notRead' : 'isRead'), tone: page.read ? 'positive' : page.why ? 'warning' : 'info' })));
const found = computed(() => [...one.value.open.map(({ code, says }) => ({ key: code, name: say(says) })), ...one.value.left_out.map(({ why, says, times }) => ({ key: why, name: `${say(says)}: ${formatNumber(times, { locale: locale.value })}` }))]);
</script>

<template>
  <ResourceState v-if="one === null || !known.data.value" :resource="one === null ? read : known" page />
  <EnterprisePage v-else :title="one.names[locale] ?? one.key" :subtitle="word('says')" :whose="one.names[locale] ?? one.key">
    <template #actions>
      <StatusChip :tone="TONES[one.state] ?? 'neutral'" :label="say(one.state_label)" />
      <UiButton v-if="mayWrite" @click="describe">{{ word('describe') }}</UiButton>
      <UiButton v-if="mayWrite" @click="lookUp">{{ word('pages') }}</UiButton>
      <UiButton v-if="mayWrite" variant="primary" :disabled="one.problems > 0" @click="handIn">{{ word('handIn') }}</UiButton>
      <UiButton v-if="one.may.includes('drop')" variant="danger-quiet" @click="drop">{{ word('drop') }}</UiButton>
    </template>
    <div class="writing">
      <AlertBanner v-if="isReading" tone="info" :body="word('reading')" />
      <AlertBanner v-else-if="one.problems > 0 && mayWrite" tone="info" :body="tn('enterprise.builder.writing.problems', one.problems)" />
      <AlertBanner v-if="refusals.length > 0" tone="danger"><p v-for="line in refusals" :key="line" class="line">{{ line }}</p></AlertBanner>

      <PageSection v-if="pages.length > 0" :title="word('pagesRead')" :subtitle="word('pagesReadSay')"><RowList :rows="pages" /></PageSection>
      <PageSection v-if="one.lines.length > 0" :title="word('proposed')" :subtitle="word('proposedSays')"><ProposedLines :lines="one.lines" :busy="busy" :may-write="mayWrite" @answer="answer" /></PageSection>
      <PageSection v-if="found.length > 0" :title="word('open')"><RowList :rows="found" /></PageSection>

      <PageSection :title="word('steps')">
        <div class="steps">
          <nav :aria-label="word('steps')">
            <button v-for="its in one.steps" :key="its.key" type="button" :aria-current="its.key === chosen ? 'step' : undefined" @click="chosen = its.key">
              <span>{{ say(its.name) }}</span><small v-if="its.problems.length > 0">{{ tn('enterprise.builder.writing.wrong', its.problems.length) }}</small><small v-else-if="its.is_optional">{{ word('optional') }}</small>
            </button>
          </nav>
          <StepForm :key="chosen" :step="step" :known="known.data.value.data.datasets" :busy="busy" :may-write="mayWrite" @keep="keep" />
        </div>
      </PageSection>
      <PageSection v-if="mayWrite" :title="word('try')" :subtitle="word('trySays')"><TryOut :proposal="one" :at="at" @matched="answered = $event" /></PageSection>
    </div>
    <LegalDialog :dialog="dialog" /><LegalDialog :dialog="handing" /><LegalDialog :dialog="dropping" />
  </EnterprisePage>
</template>

<style scoped>
.writing { display: grid; gap: var(--space-5); min-inline-size: 0; }
.writing > * { min-inline-size: 0; }
.line { margin: 0; }
.steps { display: grid; grid-template-columns: 220px minmax(0, 1fr); gap: var(--space-5); align-items: start; }
nav { display: grid; border-inline-end: 1px solid var(--border); }
nav button { display: grid; gap: var(--space-1); padding: var(--space-3) var(--space-3); min-block-size: 44px; align-content: center; text-align: start; font: inherit; font-size: var(--type-1); color: var(--text); background: none; border: 0; border-inline-start: 3px solid transparent; cursor: pointer; }
nav button[aria-current] { border-inline-start-color: var(--brand-500); font-weight: 500; background: var(--surface-sunken); }
nav small { color: var(--text-muted); font-size: var(--type-0); font-weight: 400; }
@media (max-width: 860px) {
  .steps { grid-template-columns: minmax(0, 1fr); }
  nav { grid-template-columns: repeat(2, minmax(0, 1fr)); border-inline-end: 0; border-block-end: 1px solid var(--border); }
}
</style>
