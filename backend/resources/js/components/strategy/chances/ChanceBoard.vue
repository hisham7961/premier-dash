<script setup>
/*
 * Which opportunity is worth an hour now: where each of them is on its way, beside it the one that is asked for first, and under it when the
 * center looked last. What was only found follows by its place in the order, and what left the way before its end is folded.
 */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import ChanceFilters from './ChanceFilters.vue';
import ChanceFirst from './ChanceFirst.vue';
import ChanceFound from './ChanceFound.vue';
import ChanceLook from './ChanceLook.vue';
import ChanceWay from './ChanceWay.vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import Gripping from '../../layout/Gripping.vue';
import NoteLine from '../../ui/NoteLine.vue';
import NothingYet from '../../legal/NothingYet.vue';
import ResourceState from '../../ResourceState.vue';
import RowList from '../../legal/RowList.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate, formatList, formatNumber } from '../../../lib/format.js';
import { ENDED, firstOf, JOURNEY, labelOf, priorityOf, STAGE_TONES } from '../../../lib/strategy/chances.js';
import { sentencesOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyList } from '../../../composables/useStrategyList.js';
import { useStrategyView } from '../../../composables/useStrategyView.js';

defineProps({ mayWrite: { type: Boolean, default: false } });
const { t, locale } = useI18n();
const { isNarrowed: isOneCountry } = useStrategyView();
const word = (key, values) => t(`strategy.chances.pipeline.${key}`, values);
const count = (value) => formatNumber(value, { locale: locale.value });

const list = useStrategyList((ask, params) => ask('/opportunities/board', params), ['type', 'whose', 'words']);
const stages = computed(() => list.rows.value);
const filled = computed(() => stages.value.filter(({ total }) => total > 0));
const vacant = computed(() => formatList(stages.value.filter(({ total }) => total === 0).map(({ stage }) => labelOf(stage, locale.value)), locale.value));
const isOnTheWay = computed(() => filled.value.some(({ stage }) => JOURNEY.includes(stage.value)));
const first = computed(() => firstOf(filled.value));
const found = computed(() => filled.value.find(({ stage }) => stage.value === 'discover') ?? null);
const ended = computed(() => filled.value.filter(({ stage }) => ENDED.includes(stage.value)).map(({ stage, total, rows }) => ({
    key: stage.value, name: labelOf(stage, locale.value), total, hasMore: total > rows.length,
    rows: rows.map((one) => ({
        key: one.id, name: inLocale(one, 'title', locale.value), to: `/strategy/pipeline/${one.id}`, state: labelOf(one.stage, locale.value), tone: STAGE_TONES[stage.value],
        about: [labelOf(one.type, locale.value), priorityOf(one.score, { t, locale: locale.value }), ...sentencesOf(one.blockers, locale.value), one.deferred_until ? word('deferred', { day: formatDate(one.deferred_until, locale.value) }) : null, one.owner ? word('of', { name: asWritten(one.owner.name) }) : null, one.next_step ? word(one.next_step_on ? 'nextOn' : 'next', { step: asWritten(one.next_step), day: one.next_step_on ? formatDate(one.next_step_on, locale.value) : null }) : null].filter(Boolean),
    })),
})));
const isNarrowed = computed(() => list.isNarrowed.value || isOneCountry.value);
</script>

<template>
  <div class="bar"><slot /><ChanceFilters :list="list" /></div>
  <ResourceState :resource="list.resource" :rows="8">
    <template v-if="filled.length > 0">
      <Gripping v-if="isOnTheWay" form="step" stacked beside-first :wide="8" :rows="[250, 120]">
        <template #lead="{ grips }">
          <Tile rank="lead" :title="word('onTheWay')" :wide="12" :grips="grips">
            <ChanceWay :stages="filled" :vacant="vacant" :told="first?.one.id ?? null" />
            <template v-if="list.meta.value?.withheld" #foot><p class="quiet">{{ t('strategy.parts.region.withheld') }}</p></template>
          </Tile>
        </template>
        <template v-if="first" #beside="{ grips }"><ChanceFirst :chosen="first" :may-write="mayWrite" :grips="grips" /></template>
        <Tile :title="t('strategy.chances.look.title')" :wide="12"><ChanceLook :look="list.meta.value.look" :may-ask="mayWrite" @asked="list.resource.load()" /></Tile>
      </Gripping>
      <CenterRegion v-if="found" :title="word('found')" :subtitle="word('boardNote')">
        <template v-if="found.total > found.rows.length" #actions><router-link class="all" :to="{ query: { ...$route.query, view: 'list', stage: 'discover' } }">{{ word('allOf', { n: count(found.total) }) }}</router-link></template>
        <ChanceFound :rows="found.rows" />
      </CenterRegion>
      <FoldedPart v-if="ended.length > 0" :label="word('left')" :says="formatList(ended.map(({ name, total }) => `${name} ${count(total)}`), locale)">
        <RowList v-for="part in ended" :key="part.key" :rows="part.rows" />
        <router-link v-for="part in ended.filter(({ hasMore }) => hasMore)" :key="`all-${part.key}`" class="all" :to="{ query: { ...$route.query, view: 'list', stage: part.key } }">{{ part.name }}: {{ word('allOf', { n: count(part.total) }) }}</router-link>
      </FoldedPart>
    </template>
    <template v-if="filled.length === 0">
      <NothingYet :text="isNarrowed ? t('strategy.parts.region.narrowed') : word('none')"><UiButton v-if="list.isNarrowed.value" size="sm" @click="list.clear()">{{ word('showAll') }}</UiButton></NothingYet>
    </template>
    <!-- Without a way to draw, what stood on it is still said: what is left out, which stages are empty, and when the center looked last. -->
    <template v-if="!isOnTheWay && list.meta.value">
      <NoteLine :notes="[list.meta.value.withheld ? t('strategy.parts.region.withheld') : null, filled.length > 0 && vacant ? word('vacant', { stages: vacant }) : null]" />
      <Tile :title="t('strategy.chances.look.title')" :wide="12"><ChanceLook :look="list.meta.value.look" :may-ask="mayWrite" @asked="list.resource.load()" /></Tile>
    </template>
  </ResourceState>
</template>

<style scoped>
.bar { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); }
.bar > :last-child { flex: 1 1 24rem; min-width: 0; }
.quiet { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.all { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: var(--weight-name); color: var(--text); text-underline-offset: 0.3em; }
</style>
