<script setup>
/*
 * Who may do what here because they showed it. The office stands as towers of skills, solid where a skill was passed for; beside it
 * what waits for a person, the most of it first. Under them whoever was tested, with what each may use and until when, and then
 * everybody nobody has tested yet. Progress is exercises passed, and nothing else is counted.
 */
import { computed } from 'vue';
import AcademyTabs from '../../../components/workforce/academy/AcademyTabs.vue';
import FigureText from '../../../components/ui/FigureText.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import NeedsYou from '../../../components/layout/NeedsYou.vue';
import NeverTested from '../../../components/workforce/academy/NeverTested.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import SkillTowers from '../../../components/workforce/academy/SkillTowers.vue';
import StandingRow from '../../../components/workforce/academy/StandingRow.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { isolateFigures } from '../../../components/figureText.js';
import { glide } from '../../../lib/motion.js';
import { standsBy } from '../../../lib/workforce/academy.js';
import { useI18n } from '../../../i18n/index.js';
import { useWhileUnderWay } from '../../../composables/useWhileUnderWay.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';

const { t, tn } = useI18n();
const word = (key, values) => t(`workforce.academy.overview.${key}`, values);
const read = useWorkforceResource((ask) => ask('/academy'));
const rows = computed(() => read.data.value?.data ?? []);
const counts = computed(() => read.data.value?.meta.counts);
useWhileUnderWay(() => (counts.value?.under_way ?? 0) > 0, () => read.again());

const isNever = (row) => !row.trial && !row.holds.was_tried;
const never = computed(() => rows.value.filter(isNever));
const ORDER = ['notYet', 'partly', 'shown'];
const tested = computed(() => rows.value.filter((row) => !isNever(row)).sort((a, b) => ORDER.indexOf(standsBy(a)) - ORDER.indexOf(standsBy(b))));
const count = (value) => ({ metric: { value, state: 'ok' }, kind: 'count' });
/** What waits, each named and with its number: whoever was not tested, a test that ends, and what the other pages hold. */
const WAITS = [
    ['neverTried', 'never_tried', '#never'], ['due', 'due', '#tested'], ['toRead', 'materials_to_read', '/workforce/academy/materials', 'sky'],
    ['remarks', 'feedback_open', '/workforce/academy/feedback?state=open', 'orchid'], ['lessons', 'lessons_open', '/workforce/lessons', 'petrol'],
];
const waits = computed(() => (counts.value ? WAITS.filter(([, key]) => counts.value[key] > 0).map(([key, of, to, hue]) => ({ key, kind: tn(`workforce.academy.overview.said.${key}`, counts.value[of]), figure: count(counts.value[of]), note: key === 'neverTried' ? word('neverNote') : null, to, hue: hue ?? 'graphite' })) : []));
/** Two stand under the first as pieces of their own; what is left is a line at the foot of the towers. */
const others = computed(() => waits.value.slice(1, 3));
const rest = computed(() => waits.value.slice(3));
const inUse = ({ materials: papers, exercises, lessons }) => isolateFigures(word('inUse', { papers, exercises, lessons }));
const goTo = (id) => document.getElementById(id.slice(1))?.scrollIntoView({ block: 'start', behavior: glide() });
</script>

<template>
  <WorkforcePage :title="t('workforce.academy.pages.academy')" :subtitle="word('subtitle')">
    <AcademyTabs />
    <WorkforceRegion :title="t('workforce.academy.tabs.staff')" plain quiet :resource="read" :is-empty="(answer) => answer.data.length === 0" :empty="word('none')" :rows="6">
      <template #coming="{ state, closed, again }"><PageComing :state="state" :told="closed" :wide="8" :rows="[190, 210]" @retry="again" /></template>
      <template #empty><OpenableLink class="way" to="/workforce/studio/new">{{ word('bring') }}</OpenableLink></template>
      <div v-if="counts" class="academy">
        <Gripping :form="waits.length > 0 ? 'step' : 'plain'" :wide="8" :rows="[190, 210]">
          <template #lead="{ grips }">
            <Tile rank="lead" :wide="12" :title="word('skyline')" :grips="grips">
              <SkillTowers :rows="rows" />
              <template #foot>
                <p class="academy__use">
                  <span>{{ inUse(counts) }}</span>
                  <strong v-if="counts.under_way > 0">{{ isolateFigures(tn('workforce.academy.overview.underWay', counts.under_way)) }}</strong>
                  <OpenableLink v-for="one in rest" :key="one.key" :to="one.to">{{ isolateFigures(tn(`workforce.academy.overview.${one.key}`, one.figure.metric.value)) }}</OpenableLink>
                </p>
              </template>
            </Tile>
          </template>
          <template #beside="{ grips }">
            <NeedsYou :title="word('waits')" :items="waits" :nothing="word('waitsNone')" :grips="waits.length > 0 ? grips : null">
              <template #acts="{ item }">
                <UiButton v-if="item.to.startsWith('#')" variant="primary" @click="goTo(item.to)">{{ word('see') }}</UiButton>
                <OpenableLink v-else class="way" :to="item.to">{{ word('see') }}</OpenableLink>
              </template>
            </NeedsYou>
          </template>
          <Tile v-for="one in others" :key="one.key" :title="one.kind" :hue="one.hue" :to="one.to.startsWith('#') ? null : one.to" class="academy__wait"><p class="academy__count big"><FigureText v-bind="one.figure" /></p></Tile>
        </Gripping>
        <WorkforceRegion v-if="tested.length > 0" id="tested" :title="word('tested')" framed>
          <ul class="rows"><StandingRow v-for="row in tested" :key="row.employee.id" :row="row" /></ul>
        </WorkforceRegion>
        <WorkforceRegion v-if="never.length > 0" id="never" :title="word('never')" framed><NeverTested :rows="never" /></WorkforceRegion>
      </div>
    </WorkforceRegion>
  </WorkforcePage>
</template>

<style scoped>
.academy { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); }
.academy > * { scroll-margin-block-start: var(--frame-bar); }
.rows { list-style: none; margin: 0; padding: 0; }
.way { display: inline-flex; align-items: center; min-height: 40px; font-weight: var(--weight-name); color: inherit; }
.academy__use { display: flex; flex-wrap: wrap; gap: 0 var(--space-5); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.academy__use :is(strong, a) { font-weight: var(--weight-word); color: var(--text); }
.academy__count { margin: 0; font-size: var(--type-6); }
</style>
