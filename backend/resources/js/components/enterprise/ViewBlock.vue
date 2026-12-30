<script setup>
/*
 * One part of a view, by its kind. The kinds are a closed list on both sides. One this client does not know is told
 * by its name and says so: a newer server may not make an older page fall apart, nor leave something out in silence.
 */
import { computed, defineAsyncComponent, h, inject, provide, ref } from 'vue';
import BarsBlock from './blocks/BarsBlock.vue';
import BesideBlock from './blocks/BesideBlock.vue';
import CohortsBlock from './blocks/CohortsBlock.vue';
import FiguresBlock from './blocks/FiguresBlock.vue';
import FoundBlock from './blocks/FoundBlock.vue';
import FunnelBlock from './blocks/FunnelBlock.vue';
import LeadsBlock from './blocks/LeadsBlock.vue';
import NothingYet from '../legal/NothingYet.vue';
import NoughtsBlock from './blocks/NoughtsBlock.vue';
import NoteLine from '../ui/NoteLine.vue';
import PathsBlock from './blocks/PathsBlock.vue';
import SaidBlock from './blocks/SaidBlock.vue';
import SharesBlock from './blocks/SharesBlock.vue';
import StateBlock from '../StateBlock.vue';
import TableBlock from './blocks/TableBlock.vue';
import Tile from '../layout/Tile.vue';
import TimelineBlock from './blocks/TimelineBlock.vue';
import TrustBlock from './blocks/TrustBlock.vue';
import { isolateFigures } from '../figureText.js';
import { holdsNothing } from '../../lib/enterprise/blocks.js';
import { sentenceOf } from '../../lib/strategy/words.js';
import { useI18n } from '../../i18n/index.js';

/** Those with a picture bring the library that draws it. A page without one does not wait for it. */
const later = (loader) => defineAsyncComponent({ loader, loadingComponent: () => h(StateBlock, { state: 'loading' }), delay: 0 });
const KINDS = {
    figures: FiguresBlock, noughts: NoughtsBlock, bars: BarsBlock, shares: SharesBlock, funnel: FunnelBlock, table: TableBlock, cohorts: CohortsBlock,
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
    /** Of twelve columns, where parts stand beside each other. */
    wide: { type: Number, default: 12 },
    /** It is the first of the page, on the piece that leads. */
    leads: { type: Boolean, default: false },
    /** Its name was said over a picture of it: what follows are its rows. */
    isNamed: { type: Boolean, default: false },
});
const { t, locale } = useI18n();
/** A list of no days, of payments or of papers, does not say that these days hold nothing. */
const isOfDays = inject('enterprise.isOfDays', ref(true));
const title = computed(() => sentenceOf(props.block.title, locale.value));
const says = computed(() => isolateFigures(sentenceOf(props.block.says, locale.value)));
/** What a table in it is called for whoever hears it. */
provide('table.named', computed(() => ({ 'aria-label': title.value })));
const drawn = computed(() => KINDS[props.block.kind] ?? null);
/** Only this one names companies by itself. */
const own = computed(() => (props.block.kind === 'trust' ? { companies: props.companies } : {}));
</script>

<template>
  <component :is="quiet ? 'section' : Tile" v-bind="quiet ? { 'aria-label': title } : { title: isNamed ? t('enterprise.ground.rowByRow') : title, wide, rank: leads ? 'lead' : null }" class="part" :class="`part--${block.kind}`">
    <h2 v-if="quiet" class="sr-only">{{ title }}</h2>
    <NoteLine v-if="says" class="part__says" :notes="[says]" />
    <NothingYet v-if="drawn === null" :text="t('enterprise.ground.unknownKind')" />
    <NothingYet v-else-if="holdsNothing(block)" :text="t(isOfDays ? 'enterprise.ground.nothingHere' : 'enterprise.ground.nothingIn')" />
    <component :is="drawn" v-else v-bind="own" :block="block" />
  </component>
</template>

<style scoped>
.part { min-width: 0; }
.part__says { margin-block: calc(-1 * var(--space-1)) var(--space-4); color: var(--text-3); }
</style>
