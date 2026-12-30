<script setup>
/*
 * A connector tried before anybody approves it: over an example, over one question, and over what a source told already.
 *
 * The kind of data and the answer to try come first. What nearly every answer agrees on, its form, its currency and its days, is
 * folded with what holds. What came stands under it, and what would change of what is here is a question of its own.
 */
import { computed, reactive, ref } from 'vue';
import AlertBanner from '../../AlertBanner.vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import PreviewResult from './PreviewResult.vue';
import UiButton from '../../UiButton.vue';
import UiField from '../../UiField.vue';
import UiInput from '../../UiInput.vue';
import UiSelect from '../../UiSelect.vue';
import UiTextArea from '../../UiTextArea.vue';
import WhatWouldChange from './WhatWouldChange.vue';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useAct } from '../../../composables/useAct.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseApi, useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ proposal: { type: Object, required: true }, at: { type: String, required: true } });
const emit = defineEmits(['matched']);
const { t, locale } = useI18n();
const word = (key, more) => t(`enterprise.builder.try.${key}`, more);
const say = (one) => sentenceOf(one, locale.value);
const center = useEnterpriseApi();
const { busy, refusals, run } = useAct();

const datasets = computed(() => props.proposal.datasets.map(({ key, label }) => ({ value: key, label: say(label) })));
const typed = reactive({ dataset: props.proposal.datasets[0]?.key ?? '', kind: 'json', body: '', currency: '', zone: 'Asia/Kuwait' });
const source = computed(() => ({ currency: typed.currency.trim().toUpperCase() || null, zone: typed.zone.trim() || null }));
const usual = computed(() => word('restSays', { kind: word(`kinds.${typed.kind}`), zone: `\u2068${typed.zone}\u2069` }));
const seen = ref(null);
const changes = ref(null);
const lock = computed(() => props.proposal.lock_version);

const example = () => run(async () => { seen.value = (await center.post(`${props.at}/example`, { dataset: typed.dataset, kind: typed.kind, body: typed.body, ...source.value })).data; });
const match = () => run(async () => { emit('matched', await center.post(`${props.at}/matches`, { dataset: typed.dataset, example: typed.body, lock_version: lock.value })); });

const part = (step) => props.proposal.steps.find(({ key }) => key === step).part;
const nameOf = (one) => one.names?.[locale.value] ?? one.key;
const dialog = useDialog((answer) => { seen.value = answer.data; });
const askOnce = () => dialog.ask({
    title: word('askTitle'), about: datasets.value.find(({ value }) => value === typed.dataset)?.label ?? null, body: word('askBody'), action: word('ask'), said: null,
    fields: [
        ...(part('host').settings ?? []).map((one) => ({ key: `set_${one.key}`, type: one.one_of ? 'choice' : 'text', label: nameOf(one), required: !one.optional, options: (one.one_of ?? []).map((value) => ({ value, label: value })) })),
        ...(part('sign_in').auth?.secrets ?? []).map((one) => ({ key: `right_${one.key}`, type: 'text', label: nameOf(one), hint: word('forgotten'), required: !one.optional })),
    ],
    send: (body) => {
        const of = (start) => Object.fromEntries(Object.entries(body).filter(([key]) => key.startsWith(start)).map(([key, value]) => [key.slice(start.length), value]));

        return center.post(`${props.at}/question`, { dataset: typed.dataset, settings: of('set_'), secrets: of('right_'), ...source.value });
    },
});

const sources = useEnterpriseResource((ask) => ask('/sources'), { ready: () => props.proposal.follows !== null });
const chosen = ref('');
const reading = computed(() => (sources.data.value?.data ?? []).filter((one) => one.account?.provider === props.proposal.key || one.provider === props.proposal.key).map((one) => ({ value: String(one.id), label: one.name })));
const compare = () => run(async () => { changes.value = (await center.post(`${props.at}/changes`, { dataset: typed.dataset, source: Number(chosen.value) })).data; });
</script>

<template>
  <div class="try">
    <p v-if="datasets.length === 0" class="quiet">{{ word('nothingYet') }}</p>
    <template v-else>
      <UiField :label="word('dataset')" for-id="try-dataset"><UiSelect id="try-dataset" v-model="typed.dataset" :options="datasets" /></UiField>
      <UiField :label="word('example')" :hint="word('exampleHint')" for-id="try-body"><UiTextArea id="try-body" v-model="typed.body" :rows="8" dir="ltr" class="code" /></UiField>
      <FoldedPart :label="word('rest')" :says="usual">
        <div class="boxes">
          <UiField :label="word('kind')" for-id="try-kind"><UiSelect id="try-kind" v-model="typed.kind" :options="['json', 'csv', 'text'].map((value) => ({ value, label: word(`kinds.${value}`) }))" /></UiField>
          <UiField :label="word('currency')" for-id="try-currency"><UiInput id="try-currency" v-model="typed.currency" placeholder="KWD" dir="ltr" /></UiField>
          <UiField :label="word('zone')" for-id="try-zone"><UiInput id="try-zone" v-model="typed.zone" dir="ltr" /></UiField>
        </div>
      </FoldedPart>
      <AlertBanner v-if="refusals.length > 0" tone="danger"><p v-for="line in refusals" :key="line" class="line">{{ line }}</p></AlertBanner>
      <div class="acts">
        <UiButton variant="primary" :loading="busy" :disabled="typed.body.trim() === ''" @click="example">{{ word('read') }}</UiButton>
        <UiButton :disabled="busy || typed.body.trim() === '' || typed.kind !== 'json'" @click="match">{{ word('match') }}</UiButton>
        <UiButton :disabled="busy" @click="askOnce">{{ word('askOnce') }}</UiButton>
      </div>
      <section v-if="seen" class="came"><h3>{{ word('came') }}</h3><PreviewResult :seen="seen" /></section>

      <h3 v-if="reading.length > 0" class="apart">{{ word('compareTitle') }}</h3>
      <div v-if="reading.length > 0" class="compare">
        <UiField :label="word('source')" :hint="word('sourceHint')" for-id="try-source"><UiSelect id="try-source" v-model="chosen" :placeholder="word('choose')" :options="reading" /></UiField>
        <UiButton :disabled="busy || chosen === ''" @click="compare">{{ word('compare') }}</UiButton>
      </div>
      <WhatWouldChange v-if="changes" :told="changes" />
    </template>
    <LegalDialog :dialog="dialog" />
  </div>
</template>

<style scoped>
.try { display: grid; gap: var(--space-5); min-inline-size: 0; }
.boxes { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 9rem), 1fr)); gap: var(--space-4); }
.acts, .compare { display: flex; flex-wrap: wrap; align-items: end; gap: var(--space-2); }
.compare > :first-child { flex: 1 1 15rem; }
h3 { margin: 0; font-size: var(--type-3); font-weight: var(--weight-name); }
.came { display: grid; gap: var(--space-3); min-inline-size: 0; }
.came, .apart { padding-block-start: var(--space-5); border-block-start: 1px solid var(--border); }
.line { margin: 0; }
.quiet { margin: 0; font-size: var(--type-2); color: var(--text-muted); }
.code { font-family: var(--font-mono, ui-monospace, monospace); font-size: var(--type-1); }
</style>
