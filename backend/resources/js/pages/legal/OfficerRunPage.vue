<script setup>
/*
 * One run of the legal officer: how it ended, on whose authority, whose books it read, what it could
 * not do, and then each step with what it left behind.
 *
 * What could not be done stands above what was. A run that did half its work is not to be read as one
 * that found nothing.
 */
import { computed } from 'vue';
import FactList from '../../components/legal/FactList.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import ListNotes from '../../components/legal/ListNotes.vue';
import OfficerStep from '../../components/legal/officer/OfficerStep.vue';
import PageComing from '../../components/layout/PageComing.vue';
import ResourceState from '../../components/ResourceState.vue';
import Sheet from '../../components/layout/Sheet.vue';
import SheetPart from '../../components/layout/SheetPart.vue';
import Bars from '../../components/charts/Bars.vue';
import LeadArea from '../../components/layout/LeadArea.vue';
import StateBlock from '../../components/StateBlock.vue';
import { isolateFigures } from '../../components/figureText.js';
import { legalOfficer as api } from '../../api/endpoints.js';
import { asWritten } from '../../lib/bilingual.js';
import { formatDateTime, formatList, formatNumber } from '../../lib/format.js';
import { said } from '../../lib/legalDuty.js';
import { counted } from '../../lib/legalRisk.js';
import { undoneOf } from '../../lib/legalOfficer.js';
import { useCompanyResource, useRecordId } from '../../composables/useLegalScope.js';
import { useI18n } from '../../i18n/index.js';

const { t, tn, locale } = useI18n();
const id = useRecordId('run');

const record = useCompanyResource((signal) => api.run(id.value, signal), () => id.value);
const run = computed(() => record.data.value?.data ?? null);
const note = computed(() => record.data.value?.meta?.note ?? null);

const words = (key, values) => t(`legal.officer.run.${key}`, values);
const time = (at) => (at === null ? null : formatDateTime(at, locale.value));
const title = computed(() => (run.value === null ? words('plain') : words('title', { date: time(run.value.started_at) })));

const undone = computed(() => (run.value === null ? [] : undoneOf(run.value, { t, locale: locale.value })));

const notes = computed(() => {
    const { made, moved, state, times_taken_up: times } = run.value;
    const nothing = made === 0 && moved === 0 && state.code !== 'running';

    return [
        nothing && words('nothing'),
        times > 1 && tn('legal.officer.run.again', times - 1),
    ].filter(Boolean);
});

const counts = computed(() => [['made', t('legal.officer.runs.made'), run.value.made], ['moved', t('legal.officer.runs.moved'), run.value.moved], ['undone', words('undoneTitle'), undone.value.length]]
    .filter(([, , n]) => n > 0).map(([key, label, n]) => ({ key, label, kind: 'count', metric: counted(n) })));
const leaves = computed(() => run.value.steps
    .map((step) => ({ key: step.key, name: said(step.name, locale.value), value: step.items.filter(({ part }) => part.code !== 'read').length }))
    .filter(({ value }) => value > 0).map((one) => ({ ...one, value: String(one.value) })));

const books = computed(() => {
    const { companies, companies_not_named: hidden } = run.value;
    const names = companies.map(({ name }) => asWritten(name));
    const more = hidden > 0 ? tn('legal.officer.run.hiddenBooks', hidden) : null;

    return names.length > 0 ? { value: formatList(names, locale.value), note: more } : { value: more ?? words('noBooks') };
});

const facts = computed(() => {
    const { started_at: began, finished_at: ended, cause, on_authority_of: whose, asked_by: asked, asked_a_model: model } = run.value;

    return [
        { key: 'began', label: words('began'), value: time(began) },
        { key: 'ended', label: words('ended'), value: time(ended) },
        { key: 'cause', label: words('cause'), value: said(cause, locale.value) },
        { key: 'whose', label: words('authority'), value: whose?.name },
        { key: 'asked', label: words('askedBy'), value: asked?.name },
        { key: 'books', label: words('books'), sentence: true, ...books.value },
        { key: 'model', label: words('model'), value: words(model ? 'modelUsed' : 'modelNone') },
    ];
});

const undoneLine = ({ step, what, count }) => {
    // A sentence that a count follows gives up its stop.
    const line = words('undoneIn', { step: asWritten(step), what: count > 1 ? what.replace(/\.$/, '') : what });

    return count > 1 ? words('counted', { what: line, n: formatNumber(count, { locale: locale.value }) }) : line;
};
</script>

<template>
  <LegalPage :title="isolateFigures(title)">
    <StateBlock v-if="record.error.value?.status === 404" state="empty" :title="words('notHere')" :body="words('notHereBody')" :retryable="false" />
    <ResourceState v-else :resource="record">
      <template #coming="{ state, closed, again }"><PageComing style="--coming-lead: 300px" :state="state" :told="closed" form="plain" @retry="again" /></template>
      <LeadArea :label="words('label')" :statement="said(run.state, locale)" :finding="run.why === null ? null : said(run.why, locale)" :facts="counts">
        <template v-if="notes.length > 0" #change><span v-for="line in notes" :key="line">{{ isolateFigures(line) }}</span></template>
        <!-- Which of its steps left something behind, and how much. -->
        <template v-if="leaves.length > 1" #default><Bars :items="leaves" kind="number" hue="sky" :label="words('steps')" bare /></template>
      </LeadArea>

      <Sheet>
        <template #margin><FactList :facts="facts" /></template>
        <SheetPart v-if="undone.length > 0" :title="words('undoneTitle')" :level="2">
          <ul class="undone">
            <li v-for="one in undone" :key="`${one.step}:${one.what}`">{{ isolateFigures(undoneLine(one)) }}</li>
          </ul>
        </SheetPart>
        <SheetPart v-if="run.steps.length > 0" :title="words('steps')" :level="2">
          <ol class="steps">
            <OfficerStep v-for="step in run.steps" :key="step.key" :step="step" />
          </ol>
        </SheetPart>
      </Sheet>
      <ListNotes v-if="note" :notes="[said(note, locale)]" />
    </ResourceState>
  </LegalPage>
</template>

<style scoped>
.undone, .steps { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.steps { gap: var(--space-1); }
.undone li { max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); overflow-wrap: anywhere; }
</style>
