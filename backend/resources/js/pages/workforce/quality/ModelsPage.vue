<script setup>
/*
 * Which approved model is good enough for which kind of work: every kind on one scale with where good enough begins and where each model stands, and
 * beside it what the answer for the chosen kind rests on. A model that was not asked enough is not called bad, and two that agree prove nothing.
 */
import { computed } from 'vue';
import Gripping from '../../../components/layout/Gripping.vue';
import ModelEvidence from '../../../components/workforce/quality/ModelEvidence.vue';
import ModelLevels from '../../../components/workforce/quality/ModelLevels.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import ResourceState from '../../../components/ResourceState.vue';
import Tile from '../../../components/layout/Tile.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import { formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../../components/figureText.js';
import { saidIn } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';
import { useNarrow } from '../../../composables/useNarrow.js';
import { useWorkforceList } from '../../../composables/useWorkforceList.js';

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.quality.models.${key}`, values);
const isNarrow = useNarrow('row');
// The kind that is read is a word of the address and asks the server for nothing: it answers for all of them.
const list = useWorkforceList((ask) => ask('/quality/models'), ['kind']);
const kinds = computed(() => list.rows.value);
const isBare = computed(() => kinds.value.every(({ models }) => models.length === 0));
const asked = computed(() => kinds.value.find(({ kind }) => kind.code === list.filters.value.kind) ?? null);
/** On a desk one of them is always told beside: the chosen, else the first that a model is good enough for. In a hand only the pressed one opens. */
const shown = computed(() => asked.value ?? (isNarrow.value ? null : kinds.value.find(({ models }) => models.some(({ state }) => state.code === 'good_enough')) ?? kinds.value[0] ?? null));
const mayCost = computed(() => list.meta.value?.may.includes('view_costs') === true);
const count = (value) => formatNumber(value, { locale: locale.value });
const least = computed(() => shown.value && isolateFigures(word('least', { n: count(shown.value.least_cases), days: count(list.meta.value.most_days) })));
const choose = (kind) => list.set({ kind: isNarrow.value && asked.value?.kind.code === kind ? '' : kind });
</script>

<template>
  <WorkforcePage :title="t('workforce.quality.pages.models')" :subtitle="word('subtitle')">
    <ResourceState :resource="list.resource" :rows="8">
      <template #coming="{ state, closed, again }"><PageComing :state="state" :told="closed" form="step" :rows="[240, 240]" @retry="again" /></template>
      <NothingYet v-if="isBare" shape="rows" :text="word('noneApproved')" :means="word('noneMeans')"><OpenableLink to="/admin/ai">{{ t('nav.adminAi') }}</OpenableLink></NothingYet>
      <Gripping v-else form="step">
        <template #lead="{ grips }">
          <Tile rank="lead" :title="word('overview')" :grips="grips">
            <ModelLevels :kinds="kinds" :chosen="shown?.kind.code ?? null" :guarded="list.meta.value.never_cheaper ?? []" @choose="choose">
              <template v-if="isNarrow" #told><div class="told"><ModelEvidence :models="shown.models" :least="shown.least_cases" :may-cost="mayCost" /><p class="note">{{ least }}</p></div></template>
            </ModelLevels>
            <p v-if="isNarrow" class="note">{{ word('agreeing') }}</p>
          </Tile>
        </template>
        <template v-if="!isNarrow" #beside="{ grips }">
          <Tile hue="sky" :title="saidIn(shown.kind, locale)" :grips="grips">
            <div class="told">
              <ModelEvidence :models="shown.models" :least="shown.least_cases" :may-cost="mayCost" />
              <div class="told__foot"><p class="note">{{ least }} {{ word('agreeing') }}</p><OpenableLink class="told__way" to="/admin/benchmarks">{{ t('nav.adminBenchmarks') }}</OpenableLink></div>
            </div>
          </Tile>
        </template>
      </Gripping>
    </ResourceState>
  </WorkforcePage>
</template>

<style scoped>
.told { display: flex; flex-direction: column; justify-content: space-between; gap: var(--space-4); flex: 1 1 auto; padding-block-end: var(--space-3); }
.told__foot { display: grid; justify-items: start; gap: var(--space-2); }
.told__way { display: inline-flex; align-items: center; min-block-size: 44px; font-size: var(--type-2); font-weight: var(--weight-name); color: inherit; }
.note { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
</style>
