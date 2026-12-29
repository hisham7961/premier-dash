<script setup>
/*
 * What an employee will do, see and cost, for the one who reads. How far each act reaches is a bar: from what is asked of them, over a
 * set time, to what they begin by themselves. Beside it stand the colleague and what never happens, under it what each skill needs, what
 * they see and the limits. The rights of whoever asks decide, so another reader may see other lines.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import ActReach from '../../../components/workforce/studio/ActReach.vue';
import Colleague from '../../../components/workforce/studio/Colleague.vue';
import FactList from '../../../components/legal/FactList.vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import OpenableName from '../../../components/OpenableName.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import SaysPart from '../../../components/workforce/studio/SaysPart.vue';
import StateMark from '../../../components/workforce/shared/StateMark.vue';
import WaysOut from '../../../components/workforce/shared/WaysOut.vue';
import Piece from '../../../components/layout/Piece.vue';
import FigureText from '../../../components/ui/FigureText.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { formatList } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { standingOf } from '../../../lib/workforce/skills.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';
import { whoIs } from '../../../lib/workforce/studio.js';

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.studio.preview.${key}`, values);
const id = Number(useRoute().params.version);
const resource = useWorkforceResource((ask) => ask(`/versions/${id}/preview`));
const told = computed(() => resource.data.value?.data ?? null);
const own = (row, what = 'name') => inLocale(row, what, locale.value);
const listed = (rows) => formatList(rows.map((one) => own(one)), locale.value);

const WHEN = ['asked', 'on_schedule', 'by_itself'];
const rows = computed(() => (told.value?.does ?? []).filter((act) => WHEN.some((when) => act[when].allowed || act[when].needs_approval)));
/** What it may in no way do, each with its one reason. */
const refused = computed(() => (told.value?.does ?? []).filter((act) => !rows.value.includes(act)));
/** The usual state of a skill has no word: only one that is not ready says why. */
const allReady = computed(() => told.value.skills.length > 0 && told.value.skills.every(({ ready }) => ready));
const limits = computed(() => Object.entries(told.value.costs.limits).filter(([, value]) => value !== null).map(([key, value]) => ({ key, label: word(`limits.${key}`), value })));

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
    ];
});
</script>

<template>
  <WorkforcePage :title="told?.employee ? word('of', { name: own(told.employee) }) : t('workforce.studio.pages.preview')" :subtitle="told ? word('subtitle', { n: told.version.number }) : null">
    <template #actions><OpenableLink class="way" :to="`/workforce/studio/versions/${id}`">{{ word('back') }}</OpenableLink></template>
    <RecordState :resource="resource" :title="t('workforce.studio.build.notThere')" :body="t('workforce.studio.build.notThereBody')">
      <div v-if="told" class="parts">
        <WorkforceRegion class="reach" :title="word('acts')" :subtitle="word('actsNote')" :is-empty="() => rows.length === 0" :empty="word('nothing')">
          <ActReach :acts="rows" :when="WHEN" />
          <FoldedPart v-if="refused.length > 0" :label="tn('workforce.studio.preview.refused', refused.length)"><ul class="refused"><li v-for="one in refused" :key="one.key"><strong>{{ own(one) }}</strong> <span>{{ own(one.asked, 'said') }}</span></li></ul></FoldedPart>
        </WorkforceRegion>
        <aside class="beside">
          <Colleague v-if="told.employee" :who="whoIs(told.employee)" :notes="[own(told.level)]"><FoldedPart :label="t('workforce.studio.new.does')"><SaysPart :says="told.says" /></FoldedPart></Colleague>
          <Piece as="section" class="never" hue="graphite"><h2>{{ word('never') }}</h2><p>{{ word('neverNote') }}</p><ul><li v-for="one in told.never" :key="one.key">{{ own(one) }}</li></ul></Piece>
        </aside>
        <WorkforceRegion class="wide" :title="word('skills')" :subtitle="allReady ? t('workforce.studio.role.allReady') : null" :is-empty="() => told.skills.length === 0" :empty="word('noSkills')">
          <ul class="skills">
            <li v-for="one in told.skills" :key="one.key"><strong><OpenableName :to="`/workforce/skills/${one.key}`">{{ own(one) }}</OpenableName></strong><span>{{ own(one, 'purpose') }}</span><StateMark v-if="!one.ready" of="skill" :state="standingOf(one)" :why="own(one, 'said')" /><WaysOut :ways="(one.ways ?? []).map((way) => ({ ...way, text: null, text_ar: null }))" /><span v-if="one.beyond?.length > 0" class="beyond">{{ word('beyond', { rights: listed(one.beyond) }) }}</span></li>
          </ul>
        </WorkforceRegion>
        <WorkforceRegion class="wide" :title="word('sees')">
          <dl class="limits"><div v-for="one in limits" :key="one.key"><dd class="big"><FigureText :value="one.value" kind="count" /></dd><dt>{{ one.label }}</dt></div></dl>
          <FactList :facts="facts" />
        </WorkforceRegion>
      </div>
    </RecordState>
  </WorkforcePage>
</template>

<style scoped>
.parts { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--frame-gap); align-items: start; }
.parts ul { margin: 0; padding: 0; list-style: none; line-height: var(--leading-body); }
.beside { display: grid; gap: var(--frame-gap); min-width: 0; }
.never { display: grid; gap: var(--space-2); padding: var(--space-5); }
.never :is(h2, p) { margin: 0; line-height: var(--leading-body); }
.never h2 { font-size: var(--type-3); font-weight: var(--weight-name); }
.never p { font-size: var(--type-1); color: var(--text-2); }
.never ul { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-2); margin-block-start: var(--space-2); font-size: var(--type-1); }
.never li { padding: var(--space-1) var(--space-3); border-radius: var(--corner-inner); background: color-mix(in srgb, currentcolor 12%, transparent); }
.refused { display: grid; gap: var(--space-2); }
.refused span { color: var(--text-2); }
.skills { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 280px), 1fr)); gap: var(--space-5) var(--space-6); }
.skills li { display: grid; align-content: start; justify-items: start; gap: var(--space-1); }
.skills li > span { font-size: var(--type-1); color: var(--text-2); }
.skills strong { font-weight: var(--weight-name); }
.skills .beyond { color: var(--warning-text); }
.limits { display: grid; grid-template-columns: repeat(auto-fit, minmax(120px, 1fr)); gap: var(--space-4) var(--space-5); margin: 0 0 var(--space-6); }
.limits div { display: flex; flex-direction: column; gap: var(--space-1); }
.limits dd { margin: 0; font-size: var(--figure-middle); line-height: var(--leading-head); }
.limits dt { font-size: var(--type-1); color: var(--text-2); line-height: var(--leading-body); }
.way { display: inline-flex; align-items: center; min-height: 40px; color: var(--text); font-weight: var(--weight-name); text-decoration-line: underline; }
@media (min-width: 1100px) { .parts { grid-template-columns: minmax(0, 1fr) 372px; } .wide { grid-column: 1 / -1; } }
</style>
