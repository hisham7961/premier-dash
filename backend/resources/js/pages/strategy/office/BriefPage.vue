<script setup>
/*
 * One brief as it was written, as far as it is open to this reader: its gravest finding over the course of its days, beside it how many
 * points there are of each gravity, which narrows the list below, and the figures it tells as blocks of their matter.
 */
import { computed, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import BriefBody from '../../../components/strategy/office/BriefBody.vue';
import BriefHead from '../../../components/strategy/office/BriefHead.vue';
import FigureText from '../../../components/ui/FigureText.vue';
import GravityField from '../../../components/strategy/office/GravityField.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import PageBody from '../../../components/PageBody.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import ResourceState from '../../../components/ResourceState.vue';
import StateBlock from '../../../components/StateBlock.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import Tile from '../../../components/layout/Tile.vue';
import { figuresOf, gravestOf } from '../../../lib/strategy/office.js';
import { isolateFigures } from '../../../components/figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useBriefWork } from '../../../composables/useBriefWork.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyResource } from '../../../composables/useStrategyView.js';

const { t, locale } = useI18n();
const route = useRoute();
const id = computed((before) => (route.name === 'strategy.brief' || !before ? Number(route.params.brief) : before));
const read = useStrategyResource((ask) => ask(`/office/briefs/${id.value}`), { also: () => id.value });
const brief = computed(() => read.data.value?.data ?? null);
const work = useBriefWork(() => brief.value);
const facts = computed(() => brief.value.sections.flatMap((section) => section.facts));
const gravity = ref(null);
watch(id, () => { gravity.value = null; });
/** Its figures stand as blocks where a finding leads; where none does they are what leads. */
const FIGURE_HUES = { net_invoiced_sales: 'violet', cash: 'azure' };
const figures = computed(() => (gravestOf(brief.value.sections) ? figuresOf(brief.value.sections, (one) => sentenceOf(one, locale.value)).filter(({ name }) => name).slice(0, 2) : []));
</script>

<template>
  <StateBlock v-if="read.error.value?.status === 404" state="empty" page :title="t('strategy.office.brief.missing')" :body="t('strategy.office.brief.missingBody')" :retryable="false" />
  <ResourceState v-else page :resource="read" :rows="8">
    <template #coming="{ state: comes, closed, again }"><PageBody><PageComing :state="comes" :told="closed" form="step" :wide="7" :rows="[230, 190]" words @retry="again" /></PageBody></template>
    <StrategyPage v-if="brief" :title="sentenceOf(brief.title, locale)">
      <div class="brief">
        <Gripping form="step" :rows="[230, 190]" stacked>
          <template #lead="{ grips }"><BriefHead :brief="brief" :work="work" :grips="grips" @done="read.load()" /></template>
          <template v-if="facts.length > 1" #beside="{ grips }">
            <Tile :title="t('strategy.office.brief.gravity')" :wide="5" :grips="grips"><GravityField v-model="gravity" :facts="facts" /></Tile>
          </template>
          <Tile v-for="one in figures" :key="one.key" :title="one.name" :hue="FIGURE_HUES[one.id] ?? 'teal'" :to="one.fact.link">
            <p class="brief__figure"><FigureText :metric="one.metric" compact /></p>
            <p class="brief__says">{{ isolateFigures(one.says) }}</p>
          </Tile>
        </Gripping>
        <BriefBody v-model:gravity="gravity" :brief="brief" :work="work" />
      </div>
    </StrategyPage>
  </ResourceState>
</template>

<style scoped>
.brief { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); }
.brief > :nth-child(n) { grid-column: 1 / -1; }
.brief__figure { margin: 0; font-size: var(--type-4); line-height: var(--leading-tight); font-weight: var(--weight-figure); }
.brief__says { margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
</style>
