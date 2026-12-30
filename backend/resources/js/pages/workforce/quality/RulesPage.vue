<script setup>
/* How strictly an office looks at its results: who has to look at which work, how many are drawn, which checks there are, and who changed it. */
import { computed } from 'vue';
import DataTable from '../../../components/DataTable.vue';
import FactList from '../../../components/legal/FactList.vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import QualityTabs from '../../../components/workforce/quality/QualityTabs.vue';
import ResourceState from '../../../components/ResourceState.vue';
import SinceWhen from '../../../components/workforce/shared/SinceWhen.vue';
import StateMark from '../../../components/workforce/shared/StateMark.vue';
import UiButton from '../../../components/UiButton.vue';
import WhoLine from '../../../components/workforce/shared/WhoLine.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { formatNumber } from '../../../lib/format.js';
import { inLocale, saidIn } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../../components/figureText.js';
import { markOf, ruleFields, rulesInBoxes, rulesOutOfBoxes } from '../../../lib/workforce/quality.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceApi, useWorkforceResource } from '../../../composables/useWorkforceView.js';
import { useWhatWasRead } from '../../../composables/useWhatWasRead.js';

const RISKS = ['routine', 'moderate', 'sensitive'];
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.quality.rules.${key}`, values);
const api = useWorkforceApi();
const rules = useWorkforceResource((ask) => ask('/quality/rules'));
const now = computed(() => rules.data.value?.data ?? null);
const count = (value) => formatNumber(value, { locale: locale.value });
const columns = computed(() => [{ key: 'kind', label: word('work') }, ...RISKS.map((risk) => ({ key: risk, label: t(`workforce.parts.risk.${risk}`) }))]);
const kinds = computed(() => now.value.holds.map((one) => ({ ...one, id: one.code })));
const facts = computed(() => [
    { key: 'least', label: word('least_sample'), value: tn('workforce.quality.rules.results', now.value.rules.least_sample), sentence: true },
    { key: 'books', label: word('books_days'), value: tn('workforce.quality.rules.days', now.value.rules.books_days), sentence: true },
    { key: 'public', label: word('public_days'), value: tn('workforce.quality.rules.days', now.value.rules.public_days), sentence: true },
]);
const checks = computed(() => now.value.checks.map((one) => ({ ...one, id: one.key })));
const checkColumns = computed(() => [{ key: 'name', label: t('workforce.quality.overview.check') }, { key: 'severity', label: word('ifNot') }, { key: 'aside', label: word('aside') }]);
/** A department asks for more than the platform does: said beneath, because the table is of kinds of work. */
const departments = computed(() => Object.entries(now.value.rules.departments).map(([key, its]) => {
    const of = now.value.departments.find((one) => one.key === key);
    const levels = new Map(now.value.choices.levels.map((one) => [one.code, saidIn(one, locale.value)]));
    const says = RISKS.filter((risk) => its.look?.[risk] || its.sample?.[risk] !== undefined).map((risk) => [
        t(`workforce.parts.risk.${risk}`), its.look?.[risk] ? levels.get(its.look[risk]) : null, its.sample?.[risk] === undefined ? null : word('drawn', { n: count(its.sample[risk]) }),
    ].filter(Boolean).join(': '));

    return { key, label: inLocale(of, 'name', locale.value) ?? word('unnamed'), value: says.join('. '), sentence: true };
}));

const dialog = useDialog(() => rules.load());
const read = useWhatWasRead(() => now.value?.number, () => rules.load());
const change = () => dialog.ask(read.asked({
    title: word('changeTitle'), body: word('changeBody'), action: word('changeAct'), said: word('changed'), size: 'lg',
    fields: ruleFields(now.value, t, locale.value), held: rulesInBoxes(now.value.rules),
    send: ({ why, ...said }) => read.send((seen) => api.put('/quality/rules', { rules: rulesOutOfBoxes(said), why, seen })),
}));
</script>

<template>
  <WorkforcePage :title="t('workforce.quality.pages.rules')" :subtitle="word('subtitle')">
    <template v-if="now?.may.includes('change')" #actions><UiButton @click="change">{{ word('change') }}</UiButton></template>
    <QualityTabs />
    <ResourceState :resource="rules" :rows="8">
      <div v-if="now" class="parts">
        <WorkforceRegion :title="word('who')" :subtitle="word('whoHow')">
          <DataTable :columns="columns" :rows="kinds">
            <template #cell-kind="{ row }"><strong>{{ saidIn(row, locale) }}</strong></template>
            <template v-for="risk in RISKS" :key="risk" #[`cell-${risk}`]="{ row }">
              <span class="look">{{ saidIn(row.look[risk], locale) }}<small>{{ isolateFigures(word('drawn', { n: count(row.sample[risk]) })) }}</small></span>
            </template>
          </DataTable>
          <template v-if="departments.length > 0"><h3 class="sub">{{ word('ofDepartments') }}</h3><FactList :facts="departments" /></template>
        </WorkforceRegion>
        <WorkforceRegion :title="word('numbers')"><FactList :facts="facts" /></WorkforceRegion>
        <WorkforceRegion :title="t('workforce.quality.checks.title')" :subtitle="word('checksHow')">
          <DataTable :columns="checkColumns" :rows="checks" :most="8">
            <template #cell-name="{ row }"><span class="look">{{ inLocale(row, 'name', locale) }}<small>{{ inLocale(row, 'how', locale) }}</small></span></template>
            <template #cell-severity="{ row }"><StateMark v-if="row.severity" :told="markOf('severity', now.choices.severities.find(({ code }) => code === row.severity))" /></template>
            <template #cell-aside="{ row }">{{ word(row.may_be_set_aside ? 'maySetAside' : 'neverSetAside') }}</template>
          </DataTable>
        </WorkforceRegion>
        <p v-if="now.versions.length === 0" class="unchanged">{{ word('noVersions') }}</p>
        <WorkforceRegion v-else :title="word('versions')">
          <FoldedPart v-for="one in now.versions" :key="one.number" :label="word('version', { n: one.number })" :says="one.why"><WhoLine :who="one.by" :size="28" /><SinceWhen :on="one.at" /></FoldedPart>
        </WorkforceRegion>
      </div>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </WorkforcePage>
</template>

<style scoped>
.parts { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5); }
.look { display: grid; }
.look small { font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-muted); white-space: normal; }
.unchanged { margin: 0; padding-inline: var(--space-5); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.sub { margin: var(--space-4) 0 var(--space-2); font-size: var(--type-1); }
</style>
