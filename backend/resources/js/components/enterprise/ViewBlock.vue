<script setup>
/*
 * One part of a view, by its kind. The kinds are a closed list on both sides. One this client does not know is told
 * by its name and says so: a newer server may not make an older page fall apart, nor leave something out in silence.
 */
import { computed, defineAsyncComponent, h } from 'vue';
import BarsBlock from './blocks/BarsBlock.vue';
import BesideBlock from './blocks/BesideBlock.vue';
import CohortsBlock from './blocks/CohortsBlock.vue';
import FiguresBlock from './blocks/FiguresBlock.vue';
import FoundBlock from './blocks/FoundBlock.vue';
import FunnelBlock from './blocks/FunnelBlock.vue';
import LeadsBlock from './blocks/LeadsBlock.vue';
import NothingYet from '../legal/NothingYet.vue';
import PageSection from '../PageSection.vue';
import PathsBlock from './blocks/PathsBlock.vue';
import SaidBlock from './blocks/SaidBlock.vue';
import SharesBlock from './blocks/SharesBlock.vue';
import StateBlock from '../StateBlock.vue';
import TableBlock from './blocks/TableBlock.vue';
import TimelineBlock from './blocks/TimelineBlock.vue';
import TrustBlock from './blocks/TrustBlock.vue';
import { isolateFigures } from '../figureText.js';
import { holdsNothing } from '../../lib/enterprise/blocks.js';
import { sentenceOf } from '../../lib/strategy/words.js';
import { useI18n } from '../../i18n/index.js';

/** Those with a picture bring the library that draws it. A page without one does not wait for it. */
const later = (loader) => defineAsyncComponent({ loader, loadingComponent: () => h(StateBlock, { state: 'loading' }), delay: 0 });
const KINDS = {
    figures: FiguresBlock, bars: BarsBlock, shares: SharesBlock, funnel: FunnelBlock, table: TableBlock, cohorts: CohortsBlock,
    paths: PathsBlock, beside: BesideBlock, timeline: TimelineBlock, found: FoundBlock, said: SaidBlock, trust: TrustBlock, leads: LeadsBlock,
    course: later(() => import('./blocks/CourseBlock.vue')),
    steps: later(() => import('./blocks/StepsBlock.vue')),
    points: later(() => import('./blocks/PointsBlock.vue')),
};

const props = defineProps({
    block: { type: Object, required: true },
    companies: { type: Array, default: () => [] },
    /** On a dashboard its frame has the title already. */
    quiet: { type: Boolean, default: false },
});
const { t, locale } = useI18n();
const drawn = computed(() => KINDS[props.block.kind] ?? null);
/** Only this one names companies by itself. */
const own = computed(() => (props.block.kind === 'trust' ? { companies: props.companies } : {}));
</script>

<template>
  <PageSection :title="sentenceOf(block.title, locale)" :subtitle="isolateFigures(sentenceOf(block.says, locale))" :quiet="quiet">
    <NothingYet v-if="drawn === null" :text="t('enterprise.ground.unknownKind')" />
    <NothingYet v-else-if="holdsNothing(block)" :text="t('enterprise.ground.nothingHere')" />
    <component :is="drawn" v-else v-bind="own" :block="block" />
  </PageSection>
</template>
