<script setup>
/* How strictly an office looks at its results: who has to look at which work, how many are drawn, which checks there are, and who changed it. */
import { computed } from 'vue';
import ChecksByWeight from '../../../components/workforce/quality/ChecksByWeight.vue';
import FactList from '../../../components/legal/FactList.vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import QualityTabs from '../../../components/workforce/quality/QualityTabs.vue';
import ResourceState from '../../../components/ResourceState.vue';
import SinceWhen from '../../../components/workforce/shared/SinceWhen.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import WhoLine from '../../../components/workforce/shared/WhoLine.vue';
import WhoLooks from '../../../components/workforce/quality/WhoLooks.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { formatNumber } from '../../../lib/format.js';
import { inLocale, saidIn } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../../components/figureText.js';
import { ruleFields, rulesInBoxes, rulesOutOfBoxes } from '../../../lib/workforce/quality.js';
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
const facts = computed(() => [
    { key: 'least', label: word('least_sample'), value: tn('workforce.quality.rules.results', now.value.rules.least_sample) },
    { key: 'books', label: word('books_days'), value: tn('workforce.quality.rules.days', now.value.rules.books_days) },
    { key: 'public', label: word('public_days'), value: tn('workforce.quality.rules.days', now.value.rules.public_days) },
]);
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
  <WorkforcePage parted :title="t('workforce.quality.pages.rules')" :subtitle="word('subtitle')">
    <template v-if="now?.may.includes('change')" #actions><UiButton @click="change">{{ word('change') }}</UiButton></template>
    <QualityTabs />
    <ResourceState :resource="rules" :rows="8">
      <template #coming="{ state, closed, again }"><PageComing :state="state" :told="closed" :wide="9" :rows="[180, 180]" @retry="again" /></template>
      <div v-if="now" class="parts">
        <Gripping :wide="9" :reach="64" :rows="[180, 180]">
          <template #lead="{ grips }">
            <Tile rank="lead" :title="word('who')" :grips="grips">
              <WhoLooks :risks="RISKS" :kinds="now.holds" :levels="now.choices.levels" />
              <template v-if="departments.length > 0"><h3 class="sub">{{ word('ofDepartments') }}</h3><FactList :facts="departments" /></template>
              <template #foot><p class="how">{{ word('whoHow') }}</p></template>
            </Tile>
          </template>
          <template #beside="{ grips }">
            <Tile hue="teal" :title="word('numbers')" :grips="grips">
              <dl class="numbers"><div v-for="one in facts" :key="one.key"><dd>{{ isolateFigures(one.value) }}</dd><dt>{{ one.label }}</dt></div></dl>
            </Tile>
          </template>
        </Gripping>
        <Tile :wide="12" :title="t('workforce.quality.checks.title')"><p class="how how--checks">{{ word('checksHow') }}</p><ChecksByWeight :checks="now.checks" :severities="now.choices.severities" /></Tile>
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
.parts { display: flex; flex-direction: column; gap: var(--space-2); }
.how { max-width: 78ch; margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.how--checks { margin-block-end: var(--space-5); }
.numbers { display: flex; flex: 1; flex-direction: column; justify-content: space-evenly; gap: var(--space-5); margin: 0; }
.numbers div { display: grid; gap: var(--space-1); }
.numbers dd { margin: 0; font-size: var(--type-5); line-height: var(--leading-head); font-weight: var(--weight-lead); }
.numbers dt { font-size: var(--type-1); line-height: var(--leading-body); }
.unchanged { margin: 0; padding-inline: var(--space-5); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.sub { margin: var(--space-5) 0 var(--space-2); font-size: var(--type-1); }
</style>
