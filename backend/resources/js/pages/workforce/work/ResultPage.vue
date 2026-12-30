<script setup>
/*
 * One result: its leading figure and what it says, whether it counts, and what is not known. Then what differs or is advised, the notices
 * behind their count, and each of its parts with its figures, tables and sources. As a file it is made again with the rights of whoever asks.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import GiveFeedback from '../../../components/workforce/shared/GiveFeedback.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import ResultLead from '../../../components/workforce/work/ResultLead.vue';
import ResultRest from '../../../components/workforce/work/ResultRest.vue';
import UiButton from '../../../components/UiButton.vue';
import WorkQuality from '../../../components/workforce/shared/WorkQuality.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import { exportsApi } from '../../../api/endpoints.js';
import { isolateFigures } from '../../../components/figureText.js';
import { saidIn } from '../../../lib/bilingual.js';
import { drawnOf, figuresOf, linesOf, untoldIn } from '../../../lib/workforce/resultSays.js';
import { saveResponse, tokenOf } from '../../../lib/download.js';
import { formatDate } from '../../../lib/format.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceApi, useWorkforceResource } from '../../../composables/useWorkforceView.js';

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.work.result.${key}`, values);
const id = Number(useRoute().params.result);
const office = useWorkforceApi();
const dialog = useDialog();

const record = useWorkforceResource((ask) => ask(`/results/${id}`));
const result = computed(() => record.data.value?.data ?? null);
const title = computed(() => result.value?.title ?? t('workforce.work.pages.result'));

const figures = computed(() => figuresOf(result.value));
const leading = computed(() => figures.value.known[0] ?? null);
const untold = computed(() => untoldIn(result.value, figures.value.unknown, locale.value).map((one) => ({ ...one, when: one.day ? `${word('asOf')} ${formatDate(one.day, locale.value)}` : null })));

const takeFile = () => dialog.ask({
    title: word('file.title'), body: word('file.body'), action: word('file.make'), said: word('file.saved'), held: { format: result.value.formats[0] },
    fields: [
        { key: 'format', type: 'choice', label: word('file.format'), required: true, options: result.value.formats.map((value) => ({ value, label: word(`file.formats.${value}`) })) },
        ...(result.value.tables.length > 0 ? [{ key: 'table', type: 'choice', label: word('file.what'), placeholder: word('file.whole'), options: result.value.tables.map((one) => ({ value: one.id, label: saidIn(one.title, locale.value) })) }] : []),
    ],
    send: async (body) => {
        const { data } = await office.post(`/results/${id}/files`, body);
        await saveResponse(await exportsApi.download(tokenOf(data.download_url)), `result-${id}.${body.format}`);
    },
});
</script>

<template>
  <WorkforcePage :title="title" :subtitle="result ? isolateFigures(t('workforce.work.results.number', { n: result.number })) : null">
    <template v-if="result?.may.includes('file')" #actions><UiButton @click="takeFile">{{ word('file.title') }}</UiButton></template>
    <RecordState :resource="record" :title="word('notThere')" :body="word('notThereBody')">
      <div class="result">
        <ResultLead :result="result" :leading="leading" :lines="linesOf(result, figures.known)" :drawn="drawnOf(result, leading)" :untold="untold"><template #under><GiveFeedback :order="result.order_id" :called="title" :result="result.id" /></template></ResultLead>
        <ResultRest :result="result" :figures="figures.known" :leading="leading">
          <template #beside><WorkQuality :order="result.order_id" :called="title" :result="result.id" @changed="record.load()" /></template>
          <template #under><GiveFeedback v-if="untold.length > 0" :order="result.order_id" :called="title" :result="result.id" /></template>
        </ResultRest>
      </div>
    </RecordState>
    <LegalDialog :dialog="dialog" />
  </WorkforcePage>
</template>

<style scoped>
.result { display: flex; flex-direction: column; gap: var(--space-3); min-width: 0; }
</style>
