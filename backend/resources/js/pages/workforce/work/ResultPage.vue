<script setup>
/*
 * One result: its leading figure and what it says, whether it counts, and what is not known. Then what differs or is advised, the notices
 * behind their count, and each of its parts with its figures, tables and sources. As a file it is made again with the rights of whoever asks.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import GiveFeedback from '../../../components/workforce/shared/GiveFeedback.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import ResultAnswer from '../../../components/workforce/work/ResultAnswer.vue';
import ResultBasis from '../../../components/workforce/work/ResultBasis.vue';
import ResultLead from '../../../components/workforce/work/ResultLead.vue';
import ResultPart from '../../../components/workforce/work/ResultPart.vue';
import UiButton from '../../../components/UiButton.vue';
import WorkQuality from '../../../components/workforce/shared/WorkQuality.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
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
const wantsAWord = ({ key, severity }) => severity === 'urgent' || String(key).startsWith('disagree');
/** What wants a word of its reader stands open; what is only to be known is behind its count. */
const open = computed(() => ({ ...result.value, answer: [], findings: result.value.findings.filter(wantsAWord) }));
const says = computed(() => open.value.findings.length > 0 || result.value.advice.length > 0 || result.value.words !== null);
const notices = computed(() => ({ answer: [], advice: [], words: null, findings: result.value.findings.filter((one) => !wantsAWord(one)) }));
/** What was asked of each skill, with what it gave; the figure that leads has been said. */
const parts = computed(() => {
    const { figures: all, tables, sources } = result.value;
    const keys = [...new Set([...(result.value.parts ?? []).map(({ key }) => key), ...all.map(({ part }) => part), ...tables.map(({ part }) => part)])];

    return keys.map((key) => ({
        key, title: saidIn(result.value.parts?.find((one) => one.key === key)?.title, locale.value) ?? word('figures'), sources: sources.filter(({ part }) => part === key),
        figures: figures.value.known.filter((one) => one.part === key && one !== leading.value), tables: tables.filter(({ part }) => part === key),
    })).filter(({ figures: known, tables: held }) => known.length > 0 || held.length > 0);
});
/** A part without a table is a few figures: such parts stand beside each other, right under what leads. */
const small = computed(() => parts.value.filter(({ tables }) => tables.length === 0));
const large = computed(() => parts.value.filter(({ tables }) => tables.length > 0));
const rest = computed(() => ({ ...result.value, sources: result.value.sources.filter(({ part }) => !parts.value.some(({ key }) => key === part)) }));
const hasRest = computed(() => ['sources', 'opened', 'coverage', 'assumptions'].some((key) => (rest.value[key]?.length ?? 0) > 0) || result.value.sources.length === 0);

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
        <div v-if="says || small.length > 0" class="result__row">
          <ResultPart v-for="{ key, ...one } in small" :key="key" v-bind="one" :reasons="result.unknown" />
          <ResultAnswer v-if="says" :result="open" :level="2" />
        </div>
        <FoldedPart v-if="notices.findings.length > 0" :label="`${word('findings')} (${notices.findings.length})`" :says="isolateFigures(saidIn(notices.findings[0].words, locale))"><ResultAnswer bare :result="notices" /></FoldedPart>
        <ResultPart v-for="{ key, ...one } in large" :key="key" v-bind="one" :reasons="result.unknown" />
        <p v-if="result.figures.length === 0 && result.tables.length === 0" class="result__none">{{ word('noFigures') }}</p>
        <div class="result__end">
          <WorkQuality :order="result.order_id" :called="title" :result="result.id" @changed="record.load()" />
          <div class="result__side">
            <WorkforceRegion v-if="hasRest" :title="word('basis')"><p v-if="result.sources.length === 0" class="result__none">{{ word('noSources') }}</p><ResultBasis rest :result="rest" /></WorkforceRegion>
            <GiveFeedback v-if="untold.length > 0" :order="result.order_id" :called="title" :result="result.id" />
          </div>
        </div>
      </div>
    </RecordState>
    <LegalDialog :dialog="dialog" />
  </WorkforcePage>
</template>

<style scoped>
.result { display: flex; flex-direction: column; gap: var(--space-3); min-width: 0; }
.result__end, .result__side { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3); align-content: start; align-items: start; }
.result__row { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 380px), 1fr)); gap: var(--space-3); }
.result__row > * { grid-column: auto; }
.result__none { margin: 0; font-size: var(--type-1); color: var(--text-2); }
@media (min-width: 1100px) { .result__end { grid-template-columns: minmax(0, 7fr) minmax(0, 5fr); } }
</style>
