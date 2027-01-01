<script setup>
/* How the work of the AI employees of an office turns out, each by the measures of its own role. They stand in the order of their departments and are not ranked. */
import { computed } from 'vue';
import BarField from '../../../components/frame/BarField.vue';
import FellShort from '../../../components/workforce/quality/FellShort.vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import MeasuresOfAll from '../../../components/workforce/quality/MeasuresOfAll.vue';
import OnTheirTables from '../../../components/workforce/quality/OnTheirTables.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import QualityTabs from '../../../components/workforce/quality/QualityTabs.vue';
import OpenableName from '../../../components/OpenableName.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import Tile from '../../../components/layout/Tile.vue';
import WhoFace from '../../../components/workforce/shared/WhoFace.vue';
import UiSelect from '../../../components/UiSelect.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { daysOf } from '../../../lib/strategy/words.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../../components/figureText.js';
import { formatList, formatNumber } from '../../../lib/format.js';
import { measured, tooFewFor } from '../../../lib/workforce/quality.js';
import { useI18n } from '../../../i18n/index.js';
import { useNarrow } from '../../../composables/useNarrow.js';
import { useWorkforceList } from '../../../composables/useWorkforceList.js';
import { useWorkforceView } from '../../../composables/useWorkforceView.js';

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.quality.performance.${key}`, values);
const list = useWorkforceList((ask, params) => ask('/performance', params), ['days']);
const { isNarrowed } = useWorkforceView();
const narrow = useNarrow();
const now = computed(() => list.resource.data.value?.data ?? null);
/** Nobody was ever taken in: no days are there to choose, and the first step is the first employee. */
const isFirst = computed(() => now.value?.staff.length === 0 && !list.isNarrowed.value && !isNarrowed.value);
const lengths = computed(() => [30, 90, 180, 365].map((n) => ({ value: n === 90 ? '' : String(n), label: tn('workforce.quality.performance.last', n) })));
const setDays = (days) => list.set({ days });
/** What its reader may not open is not counted for them, and that is said beside what is. */
const leftOut = computed(() => (now.value?.staff ?? []).reduce((all, one) => all + (one.left_out ?? 0), 0));
const isTold = (one) => one.measures.some((measure) => measured(measure, t, locale.value) !== null);
/** Those of whom something was counted, and those whose work says nothing yet. */
const told = computed(() => (now.value?.staff ?? []).filter(isTold));
const silent = computed(() => (now.value?.staff ?? []).filter((one) => !isTold(one)));
/** In the order the server gave them, one heading for each department. */
const departments = computed(() => {
    const groups = [];
    for (const one of told.value) {
        const name = inLocale(one.who, 'department', locale.value) ?? word('noDepartment');
        if (groups.at(-1)?.name !== name) groups.push({ name, staff: [] });
        groups.at(-1).staff.push(one);
    }

    return groups;
});
const fewer = computed(() => tooFewFor((now.value?.staff ?? []).flatMap((one) => one.measures)));
/** What nobody could count yet of the measures of each role, by name. It is looked up and not watched. */
const missing = computed(() => (now.value?.staff ?? []).map((one) => ({ one, names: one.measures.filter((measure) => measured(measure, t, locale.value) === null).map((measure) => inLocale(measure, 'name', locale.value)) })).filter(({ names }) => names.length > 0)
    .map(({ one, names }) => ({ one, says: t(`workforce.quality.measures.${isTold(one) ? 'unknown' : 'allUnknown'}`, { names: formatList(names, locale.value) }) })));
const toOne = (one) => ({ path: `/workforce/performance/${one.who.id.slice(1)}`, query: list.filters.value.days ? { days: list.filters.value.days } : {} });
</script>

<template>
  <WorkforcePage :title="t('workforce.quality.pages.performance')" :subtitle="word('subtitle')">
    <!-- In a hand the bar has room for the office and whom it is shown for: the days stand beside the pages, where they are read without moving the row along. -->
    <QualityTabs of="performance"><template v-if="narrow && !isFirst" #default><label class="sr-only" for="performance-days">{{ word('days') }}</label><UiSelect id="performance-days" class="days" :model-value="list.filters.value.days" :options="lengths" @update:model-value="setDays" /></template></QualityTabs>
    <BarField v-if="!narrow && !isFirst" :label="word('days')" for-id="performance-days"><UiSelect id="performance-days" :model-value="list.filters.value.days" :options="lengths" @update:model-value="setDays" /></BarField>
    <WorkforceRegion :title="t('workforce.quality.pages.performance')" plain quiet :resource="list.resource" :is-empty="(answer) => answer.data.staff.length === 0" :empty="word('none')" :rows="8">
      <template #empty><OpenableLink v-if="isFirst" to="/workforce/studio">{{ t('workforce.office.toStudio') }}</OpenableLink></template>
      <template #coming="{ state, closed, again }"><PageComing :state="state" :told="closed" form="lead" :rows="[narrow ? 900 : 640]" @retry="again" /></template>
      <div v-if="now" class="turned">
        <template v-if="told.length > 0 && narrow"><MeasuresOfAll :departments="departments" :to-one="toOne" /><OnTheirTables :staff="now.staff" /></template>
        <Gripping v-else-if="told.length > 0" form="step" :wide="7">
          <template #lead="{ grips }"><FellShort :staff="told" :to-one="toOne" :grips="grips" /></template>
          <template #beside="{ grips }"><OnTheirTables :staff="now.staff" :grips="grips" /></template>
        </Gripping>
        <OnTheirTables v-else :staff="now.staff" />
        <FoldedPart v-if="told.length > 0 && !narrow" :label="word('counted')" :says="word('countedSays')"><MeasuresOfAll :departments="departments" :to-one="toOne" /></FoldedPart>
        <Tile v-if="silent.length > 0" :title="word('silent')"><ul class="silent"><li v-for="one in silent" :key="one.who.id"><WhoFace :who="one.who" :size="40" /><span><OpenableName :to="toOne(one)"><bdi>{{ inLocale(one.who, 'name', locale) }}</bdi></OpenableName><small>{{ inLocale(one.who, 'title', locale) }}</small></span></li></ul></Tile>
        <p class="note">{{ isolateFigures(daysOf({ start: now.from, end: now.until }, locale)) }}. {{ word('how') }}{{ fewer === null ? '' : ` ${isolateFigures(word('fewer', { n: formatNumber(fewer) }))}` }}{{ leftOut > 0 ? ` ${isolateFigures(tn('workforce.quality.measures.leftOut', leftOut))}` : '' }}</p>
        <div v-if="missing.length > 0"><FoldedPart :label="word('missing')"><ul class="missing"><li v-for="{ one, says } in missing" :key="one.who.id"><b><bdi>{{ inLocale(one.who, 'name', locale) }}</bdi></b> {{ says }}</li></ul></FoldedPart></div>
      </div>
    </WorkforceRegion>
  </WorkforcePage>
</template>

<style scoped>
.turned { display: flex; flex-direction: column; gap: var(--space-4); }
.days { width: auto; min-height: 44px; padding-inline: var(--space-1) var(--space-5); border-color: transparent; background-color: transparent; box-shadow: none; font-size: var(--type-1); font-weight: var(--weight-name); }
@supports (appearance: base-select) { .days.select::picker-icon { inset-inline-end: var(--space-1); } }
.silent { display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: var(--space-4); margin: 0; padding: 0; list-style: none; }
.silent li { display: flex; align-items: center; gap: var(--space-3); }
.silent li > span { display: grid; font-size: var(--type-2); font-weight: var(--weight-name); }
.silent :deep(a) { color: inherit; text-decoration: none; }
.silent small { font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-3); }
.missing { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.missing b { color: var(--text); }
.note { margin: 0; max-width: 60rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
