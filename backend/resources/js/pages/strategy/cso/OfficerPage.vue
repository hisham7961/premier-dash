<script setup>
/*
 * The strategy adviser of one company. How it stands leads, over its last days drawn a light for each piece of work; what asks for
 * a yes is answered beside it, with the mandate it works under as three figures. Then what a new mandate would change, what came of
 * the open day, its days in a table, and what it may do by itself, prepare, and never do. `?run=` opens another day, and `?mandate=` names one of the mandates.
 */
import { computed, nextTick, ref, useTemplateRef, watch } from 'vue';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import AsksFirst from '../../../components/strategy/officer/AsksFirst.vue';
import DayLights from '../../../components/strategy/officer/DayLights.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import MandateWaiting from '../../../components/strategy/officer/MandateWaiting.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OfficerDay from '../../../components/strategy/officer/OfficerDay.vue';
import OfficerDays from '../../../components/strategy/officer/OfficerDays.vue';
import OfficerLists from '../../../components/strategy/officer/OfficerLists.vue';
import OfficerMandate from '../../../components/strategy/officer/OfficerMandate.vue';
import OfficerStands from '../../../components/strategy/officer/OfficerStands.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import ResourceState from '../../../components/ResourceState.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import UiButton from '../../../components/UiButton.vue';
import WhoWorksOn from '../../../components/workforce/shared/WhoWorksOn.vue';
import { useAddressFilters } from '../../../composables/useAddressFilters.js';
import { useI18n } from '../../../i18n/index.js';
import { useStepAnswers } from '../../../composables/useStepAnswers.js';
import { useStrategyList } from '../../../composables/useStrategyList.js';
import { useStrategyResource, useStrategyView } from '../../../composables/useStrategyView.js';

const { t } = useI18n();
const { company } = useStrategyView();
const word = (key) => t(`strategy.cso.officer.${key}`);
const { filters, address, set } = useAddressFilters(['run']);

const read = useStrategyResource((ask) => ask('/officer'));
const officer = computed(() => read.data.value?.data ?? null);

const run = computed(() => (/^[1-9]\d*$/.test(filters.value.run) ? Number(filters.value.run) : null));
const isAnother = computed(() => run.value !== null && run.value !== officer.value?.today?.id);
const day = useStrategyResource((ask) => ask(`/officer/runs/${run.value}`), { also: () => run.value, ready: () => isAnother.value });
const shown = computed(() => (isAnother.value ? day.data.value?.data ?? null : officer.value?.today ?? null));

const place = useTemplateRef('place');
watch(run, async () => { await nextTick(); place.value?.scrollIntoView?.({ block: 'start' }); });

/** Its days, in the drawing that leads and in the table under it. */
const days = useStrategyList((ask, params) => ask('/officer/runs', { per_page: 10, ...params }));
/** What asks for a yes today is answered beside how it stands; where nothing does, a new mandate that waits takes its place. */
const asks = computed(() => (officer.value?.today?.steps ?? []).filter(({ state }) => state.key === 'waits_for_a_yes'));
const waitsAlone = computed(() => asks.value.length === 0 && Boolean(officer.value?.proposed));

/** Goes up with everything that is done, and the lists beneath read again. */
const turn = ref(0);
function changed() {
    turn.value += 1;
    read.load();
    days.resource.load();
    if (isAnother.value) day.load();
}
const answers = useStepAnswers(changed);
</script>

<template>
  <StrategyPage :title="t('strategy.cso.pages.officer')" :subtitle="word('subtitle')">
    <template #actions><OpenableLink class="way" to="/strategy/workspace">{{ word('ask') }}</OpenableLink></template>
    <ResourceState :resource="read" :rows="8">
      <div v-if="officer" class="officer">
        <Gripping form="step" :rows="[260, 200]">
          <template #lead="{ grips }">
            <OfficerStands :officer="officer" :grips="asks.length > 0 || waitsAlone ? grips : {}" @changed="changed">
              <template #course><DayLights v-if="days.rows.value.length > 0" :runs="days.rows.value" :at="(id) => address({ run: id })" :chosen="shown?.id ?? null" /></template>
              <WhoWorksOn kind="officer" which="strategy" :entity="company?.id ?? null" />
            </OfficerStands>
          </template>
          <template v-if="asks.length > 0 || waitsAlone" #beside="{ grips }">
            <AsksFirst v-if="asks.length > 0" :steps="asks" :may-answer="officer.may.answer_steps" :busy="answers.answering.value" :refusals="answers.refusals.value" :grips="grips" @answer="answers.answer" />
            <MandateWaiting v-else :key="officer.proposed.id" leads :mandate="officer.proposed" :officer="officer" :grips="grips" @changed="changed" />
          </template>
          <OfficerMandate :officer="officer" :turn="turn" @changed="changed" />
        </Gripping>
        <MandateWaiting v-if="officer.proposed && !waitsAlone" :key="officer.proposed.id" :mandate="officer.proposed" :officer="officer" @changed="changed" />
        <div ref="place" class="officer__day">
          <NothingYet v-if="isAnother && day.error.value?.status === 404" :text="word('day.missing')"><UiButton size="sm" @click="set({ run: null })">{{ word('day.back') }}</UiButton></NothingYet>
          <component :is="isAnother ? ResourceState : 'div'" v-else v-bind="isAnother ? { resource: day, rows: 5 } : {}">
            <OfficerDay v-if="shown" :run="shown" :may-answer="officer.may.answer_steps" :asks-above="!isAnother" @changed="changed">
              <template v-if="isAnother" #actions><UiButton size="sm" @click="set({ run: null })">{{ word('day.back') }}</UiButton></template>
            </OfficerDay>
            <CenterRegion v-else :title="word('day.noneTitle')" :is-empty="() => true" :empty="word('day.none')" />
          </component>
        </div>
        <OfficerDays v-if="officer.today" :at="(id) => address({ run: id })" :list="days" />
        <OfficerLists :lists="officer.lists" :duties="officer.choices.duties.map(({ key }) => key)" />
      </div>
    </ResourceState>
  </StrategyPage>
</template>

<style scoped>
.officer { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); }
/* Each piece has the row: how wide a tile asks to be is for a grid of twelve. */
.officer > :nth-child(n) { grid-column: 1 / -1; }
.officer__day { scroll-margin-block: 80px; min-width: 0; }
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); padding-inline: var(--space-3); font-weight: 500; color: var(--text); text-decoration: underline; text-decoration-color: var(--edge); text-underline-offset: 0.3em; }
</style>
