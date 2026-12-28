<script setup>
/*
 * One result: what it says, whether it counts, its figures as the engine gave them, and what it rests on, is not
 * known and was taken for given. As a file it is made again with the rights of whoever asks.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import GiveFeedback from '../../../components/workforce/shared/GiveFeedback.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import ResultAnswer from '../../../components/workforce/work/ResultAnswer.vue';
import ResultBasis from '../../../components/workforce/work/ResultBasis.vue';
import ResultFigures from '../../../components/workforce/work/ResultFigures.vue';
import SinceWhen from '../../../components/workforce/shared/SinceWhen.vue';
import StateMark from '../../../components/workforce/shared/StateMark.vue';
import UiButton from '../../../components/UiButton.vue';
import WhoLine from '../../../components/workforce/shared/WhoLine.vue';
import WorkQuality from '../../../components/workforce/shared/WorkQuality.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { exportsApi } from '../../../api/endpoints.js';
import { isolateFigures } from '../../../components/figureText.js';
import { saidIn } from '../../../lib/bilingual.js';
import { saveResponse, tokenOf } from '../../../lib/download.js';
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

const takeFile = () => dialog.ask({
    title: word('file.title'), body: word('file.body'), action: word('file.make'), said: word('file.saved'), held: { format: result.value.formats[0] },
    fields: [
        { key: 'format', type: 'choice', label: word('file.format'), required: true, options: result.value.formats.map((value) => ({ value, label: word(`file.formats.${value}`) })) },
        ...(result.value.tables.length > 0 ? [{ key: 'table', type: 'choice', label: word('file.what'), options: [{ value: '', label: word('file.whole') }, ...result.value.tables.map((one) => ({ value: one.id, label: saidIn(one.title, locale.value) }))] }] : []),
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
        <div class="result__main">
          <div class="result__head">
            <div>
              <StateMark of="result" :state="result.state" :why="result.why" />
              <p v-if="!result.is_final" class="result__draft">{{ word('draft') }}</p>
              <p v-if="result.is_of_a_former_aim" class="result__draft">{{ word('former') }}</p>
              <SinceWhen :on="result.at" />
            </div>
            <WhoLine :who="result.who" :size="40" />
          </div>
          <ResultAnswer :result="result" />
          <ResultFigures v-if="result.figures.length > 0 || result.tables.length > 0" :result="result" />
          <p v-else class="result__none">{{ word('noFigures') }}</p>
          <GiveFeedback :order="result.order_id" :result="result.id" />
          <WorkQuality :order="result.order_id" :result="result.id" @changed="record.load()" />
        </div>
        <div class="result__side">
          <p class="result__ways">
            <OpenableLink :to="result.to_order">{{ word('toWork') }}</OpenableLink>
            <OpenableLink v-if="result.to_review" :to="result.to_review">{{ word('review') }}</OpenableLink>
            <OpenableLink :to="`/workforce/lessons?result=${result.id}&of=${result.order_id}`">{{ t('workforce.academy.lessons.fromResult') }}</OpenableLink>
          </p>
          <WorkforceRegion :title="word('basis')"><ResultBasis :result="result" /></WorkforceRegion>
        </div>
      </div>
    </RecordState>
    <LegalDialog :dialog="dialog" />
  </WorkforcePage>
</template>

<style scoped>
.result, .result__main, .result__side { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5); align-content: start; }
.result p { margin: 0; }
.result__head { display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: var(--space-3) var(--space-5); }
.result__head > div:first-child { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); }
.result__draft { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
.result__none { font-size: var(--type-1); color: var(--text-muted); }
.result__ways { display: flex; flex-wrap: wrap; gap: 0 var(--space-4); }
.result__ways a { display: inline-flex; align-items: center; min-height: 40px; color: var(--brand-ink); text-decoration-line: underline; font-weight: 500; }
@media (min-width: 1100px) { .result { grid-template-columns: minmax(0, 1fr) minmax(300px, 380px); gap: var(--space-6); } }
</style>
