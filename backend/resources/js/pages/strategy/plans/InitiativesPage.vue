<script setup>
/*
 * The work of every plan in force on the same months, and beside them the piece of it that wants a hand first, read in full. A row that is pressed is
 * read in its place; in a small window, where one stands alone and where there are more than a window holds, it is read under its own row.
 */
import { computed, ref } from 'vue';
import BarField from '../../../components/frame/BarField.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import ResourceState from '../../../components/ResourceState.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import UiSelect from '../../../components/UiSelect.vue';
import WorkInFull from '../../../components/strategy/plans/WorkInFull.vue';
import WorkMonths from '../../../components/strategy/plans/WorkMonths.vue';
import { firstWork, WHICH } from '../../../lib/strategy/work.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';
import { useNarrow } from '../../../composables/useNarrow.js';
import { useOpenable } from '../../../composables/useOpenable.js';
import { useRoute, useRouter } from 'vue-router';
import { useStrategyResource } from '../../../composables/useStrategyView.js';

const { t } = useI18n();
const auth = useAuthStore();
const opens = useOpenable();
const route = useRoute();
const router = useRouter();
const narrow = useNarrow('bar');
const word = (key, values) => t(`strategy.plans.work.${key}`, values);
const read = useStrategyResource((ask) => ask('/initiatives'));
const PLANS = '/strategy/plans';
/** So many stand beside the one that is read: one alone is a record, and more than this would outgrow it. */
const [FEWEST, MOST] = [2, 9];

const which = computed(() => (WHICH[route.query.which] ? route.query.which : 'all'));
const choices = computed(() => Object.keys(WHICH).map((value) => ({ value, label: word(`which.${value}`) })));
const choose = (value) => router.replace({ path: route.path, query: { ...route.query, which: value === 'all' ? undefined : value } });
const plans = computed(() => (read.data.value?.data ?? []).map((one) => ({ ...one, shown: one.roadmap.lines.filter(WHICH[which.value]) })));
const isYours = computed(() => auth.can('strategy.prepare'));

const shown = computed(() => plans.value.flatMap((one) => one.shown.map((line) => ({ id: `${one.plan.id}.${line.key}`, line, of: one }))));
const pressed = ref(undefined);
/** What was pressed, while it is shown; `null` where the open one was closed again. Until then the one that wants a hand first. */
const chosen = computed(() => {
    if (pressed.value === null) return null;

    return shown.value.find(({ id }) => id === pressed.value) ?? shown.value.find(({ line }) => line === firstWork(shown.value.map((one) => one.line))) ?? null;
});
const readsUnder = computed(() => narrow.value || shown.value.length < FEWEST || shown.value.length > MOST);
const about = ({ line, of }) => ({ line, plan: of.plan, lines: of.roadmap.lines, themes: of.themes, isYours: isYours.value });
const drawn = computed(() => ({ plans: plans.value, none: word(which.value === 'all' ? 'none' : 'noneOfThese'), chosen: chosen.value?.id ?? null }));
</script>

<template>
  <StrategyPage :title="t('strategy.plans.pages.initiatives')" :subtitle="word('pageSubtitle')">
    <BarField v-if="plans.length > 0" :label="word('which.label')"><UiSelect id="work-which" :options="choices" :model-value="which" @update:model-value="choose" /></BarField>
    <ResourceState :resource="read" :rows="6">
      <template #coming="{ state: comes, closed, again }"><PageComing :state="comes" :told="closed ?? {}" form="step" :wide="8" :rows="[420, 0]" @retry="again" /></template>
      <NothingYet v-if="plans.length === 0" :text="word('noPlans')"><UiButton v-if="opens(PLANS)" variant="primary" :to="PLANS">{{ t('strategy.plans.toPlans') }}</UiButton></NothingYet>
      <Tile v-else-if="readsUnder || chosen === null" rank="lead" :title="word('title')" :wide="12">
        <WorkMonths v-bind="drawn" reads-under @choose="pressed = $event"><WorkInFull v-if="chosen" v-bind="about(chosen)" is-under :level="4" /></WorkMonths>
        <div v-if="chosen === null && shown.length === 0 && which !== 'all'"><UiButton size="sm" @click="choose('all')">{{ t('strategy.parts.chart.showAll') }}</UiButton></div>
      </Tile>
      <Gripping v-else form="step" :wide="8" :rows="[380, 0]">
        <template #lead="{ grips }"><Tile rank="lead" :title="word('title')" :wide="12" :grips="grips"><WorkMonths v-bind="drawn" @choose="pressed = $event" /></Tile></template>
        <template #beside="{ grips }"><WorkInFull v-bind="about(chosen)" :grips="grips" /></template>
      </Gripping>
    </ResourceState>
  </StrategyPage>
</template>
