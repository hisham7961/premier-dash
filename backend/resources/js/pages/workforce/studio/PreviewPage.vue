<script setup>
/*
 * What an employee will do, see and cost, for the one who reads: first in sentences, then act by act, with what never
 * happens, what each skill needs, and the limits. The rights of whoever asks decide, so another reader may see other lines.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import DataTable from '../../../components/DataTable.vue';
import FactList from '../../../components/legal/FactList.vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import OpenableName from '../../../components/OpenableName.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import SaysPart from '../../../components/workforce/studio/SaysPart.vue';
import StateMark from '../../../components/workforce/shared/StateMark.vue';
import WaysOut from '../../../components/workforce/shared/WaysOut.vue';
import UiIcon from '../../../components/UiIcon.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { formatList, formatNumber } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { standingOf } from '../../../lib/workforce/skills.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.studio.preview.${key}`, values);
const id = Number(useRoute().params.version);
const resource = useWorkforceResource((ask) => ask(`/versions/${id}/preview`));
const told = computed(() => resource.data.value?.data ?? null);
const own = (row, what = 'name') => inLocale(row, what, locale.value);
const listed = (rows) => formatList(rows.map((one) => own(one)), locale.value);

const WHEN = ['asked', 'on_schedule', 'by_itself'];
const columns = computed(() => [{ key: 'name', label: word('act') }, ...WHEN.map((key) => ({ key, label: word(`when.${key}`) }))]);
const rows = computed(() => (told.value?.does ?? []).filter((act) => WHEN.some((when) => act[when].allowed || act[when].needs_approval)));
/** What it may in no way do, each with its one reason. */
const refused = computed(() => (told.value?.does ?? []).filter((act) => !rows.value.includes(act)));
const answerOf = (act, when) => (act[when].needs_approval ? 'approval' : act[when].allowed ? 'yes' : 'no');
const ICON = { yes: 'check', approval: 'pending', no: 'close' };

const facts = computed(() => {
    const { sees, costs, level } = told.value;
    const hidden = sees.permissions.filter(({ you_hold: holds }) => holds === false);
    const amounts = ['month', 'day', 'run'].filter((key) => (costs.budget?.[key] ?? null) !== null).map((key) => t(`workforce.studio.told.budget.${key}`, { value: `${costs.budget[key]} ${costs.budget.currency}` }));

    return [
        { key: 'level', label: word('level'), value: own(level) },
        { key: 'companies', label: word('companies'), value: listed(sees.companies) },
        { key: 'brands', label: word('brands'), value: listed(sees.brands) },
        { key: 'sources', label: word('sources'), value: listed(sees.sources) },
        { key: 'permissions', label: word('permissions'), value: listed(sees.permissions), note: hidden.length > 0 ? word('notYours', { rights: listed(hidden) }) : null },
        { key: 'budget', label: word('budget'), value: amounts.length > 0 ? formatList(amounts, locale.value) : t('workforce.studio.told.budget.none'), note: costs.shown === false && costs.paid_skills.length > 0 ? word('costsHidden') : null, sentence: true },
        { key: 'model', label: word('model'), value: own(costs.model) },
        ...Object.entries(costs.limits).map(([key, value]) => ({ key, label: word(`limits.${key}`), value: formatNumber(value, { locale: locale.value }) })),
    ];
});
</script>

<template>
  <WorkforcePage :title="told?.employee ? word('of', { name: own(told.employee) }) : t('workforce.studio.pages.preview')" :subtitle="told ? word('subtitle', { n: told.version.number }) : null">
    <template #actions><OpenableLink class="way" :to="`/workforce/studio/versions/${id}`">{{ word('back') }}</OpenableLink></template>
    <RecordState :resource="resource" :title="t('workforce.studio.build.notThere')" :body="t('workforce.studio.build.notThereBody')">
      <div v-if="told" class="parts">
        <div class="lead"><SaysPart :says="told.says" /></div>
        <WorkforceRegion :title="word('acts')" :subtitle="word('actsNote')" :is-empty="() => rows.length === 0" :empty="word('nothing')">
          <DataTable :columns="columns" :rows="rows" row-key="key">
            <template #cell-name="{ row }">{{ own(row) }}</template>
            <template v-for="when in WHEN" :key="when" #[`cell-${when}`]="{ row }"><span class="answer" :class="`answer--${answerOf(row, when)}`"><UiIcon :name="ICON[answerOf(row, when)]" :size="14" />{{ word(`answers.${answerOf(row, when)}`) }}</span></template>
          </DataTable>
          <FoldedPart v-if="refused.length > 0" :label="tn('workforce.studio.preview.refused', refused.length)"><ul class="lines"><li v-for="one in refused" :key="one.key"><strong>{{ own(one) }}</strong> <span>{{ own(one.asked, 'said') }}</span></li></ul></FoldedPart>
        </WorkforceRegion>
        <WorkforceRegion :title="word('never')" :subtitle="word('neverNote')"><p class="never">{{ listed(told.never) }}</p></WorkforceRegion>
        <WorkforceRegion :title="word('skills')" :is-empty="() => told.skills.length === 0" :empty="word('noSkills')">
          <ul class="lines">
            <li v-for="one in told.skills" :key="one.key"><strong><OpenableName :to="`/workforce/skills/${one.key}`">{{ own(one) }}</OpenableName></strong> <span>{{ own(one, 'purpose') }}</span> <StateMark of="skill" :state="standingOf(one)" :why="one.ready ? null : own(one, 'said')" /><WaysOut :ways="(one.ways ?? []).map((way) => ({ ...way, text: null, text_ar: null }))" /><span v-if="one.beyond?.length > 0" class="beyond">{{ word('beyond', { rights: listed(one.beyond) }) }}</span></li>
          </ul>
        </WorkforceRegion>
        <WorkforceRegion :title="word('sees')"><FactList :facts="facts" /></WorkforceRegion>
      </div>
    </RecordState>
  </WorkforcePage>
</template>

<style scoped>
.parts { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-6); }
.lead { max-width: 80ch; font-size: var(--type-2); }
.never { margin: 0; max-width: 90ch; line-height: var(--leading-read); }
.answer { display: inline-flex; align-items: center; gap: var(--space-2); }
.answer--yes > :first-child { color: var(--positive-text); }
.answer--approval { color: var(--warning-text); }
.answer--no { color: var(--text-muted); }
.lines { list-style: none; margin: 0; padding: 0; }
.lines li { display: grid; gap: var(--space-1); padding: var(--space-3) 0; border-block-end: 1px solid var(--border); line-height: var(--leading-body); }
.lines a { color: var(--brand-ink); text-decoration-line: underline; }
.lines li:last-child { border-block-end: 0; }
.lines li > span { font-size: var(--type-1); color: var(--text-muted); }
.lines li > .beyond { color: var(--warning-text); }
.way { display: inline-flex; align-items: center; min-height: 40px; color: var(--brand-ink); font-weight: 500; }
</style>
