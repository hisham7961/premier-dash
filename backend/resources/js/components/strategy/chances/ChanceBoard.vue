<script setup>
/*
 * The opportunities by the stage each is at. A stage with nothing in it takes no column: it is named beneath,
 * so that an empty place is not read as something that failed to load.
 */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import ChanceCard from './ChanceCard.vue';
import ChanceFilters from './ChanceFilters.vue';
import ChanceLook from './ChanceLook.vue';
import NothingYet from '../../legal/NothingYet.vue';
import UiButton from '../../UiButton.vue';
import { formatList, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { labelOf } from '../../../lib/strategy/chances.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyList } from '../../../composables/useStrategyList.js';
import { useStrategyView } from '../../../composables/useStrategyView.js';

/** As many of one stage as a phone shows, so that the stages behind it are not far below. The rest is a list away. */
const ON_A_PHONE = 4;
defineProps({ mayWrite: { type: Boolean, default: false } });
const { t, locale } = useI18n();
const { isNarrowed: isOneCountry } = useStrategyView();
const word = (key, values) => t(`strategy.chances.pipeline.${key}`, values);
const count = (value) => formatNumber(value, { locale: locale.value });

const list = useStrategyList((ask, params) => ask('/opportunities/board', params), ['type', 'whose', 'words']);
const stages = computed(() => list.rows.value);
const filled = computed(() => stages.value.filter(({ total }) => total > 0));
const vacant = computed(() => formatList(stages.value.filter(({ total }) => total === 0).map(({ stage }) => labelOf(stage, locale.value)), locale.value));
const isNarrowed = computed(() => list.isNarrowed.value || isOneCountry.value);
</script>

<template>
  <ChanceLook v-if="list.meta.value" :look="list.meta.value.look" :may-ask="mayWrite" @asked="list.resource.load()" />
  <CenterRegion quiet :title="word('board')" :subtitle="word('boardNote')" :resource="list.resource" :withheld="(answer) => answer.meta.withheld">
    <ChanceFilters :list="list" />
    <div v-if="filled.length > 0" class="board" tabindex="0" role="group" :aria-label="word('board')">
      <section v-for="{ stage, total, rows } in filled" :key="stage.value" class="column">
        <h3>{{ labelOf(stage, locale) }} <span class="column__count">{{ isolateFigures(count(total)) }}</span></h3>
        <ul><li v-for="one in rows" :key="one.id"><ChanceCard :one="one" /></li></ul>
        <router-link v-if="total > Math.min(rows.length, ON_A_PHONE)" class="column__more" :class="{ 'column__more--phone': total <= rows.length }" :to="{ query: { ...$route.query, view: 'list', stage: stage.value } }">{{ word('allOf', { n: count(total) }) }}</router-link>
      </section>
    </div>
    <NothingYet v-else :text="isNarrowed ? t('strategy.parts.region.narrowed') : word('none')"><UiButton v-if="list.isNarrowed.value" size="sm" @click="list.clear()">{{ word('showAll') }}</UiButton></NothingYet>
    <p v-if="filled.length > 0 && vacant" class="vacant">{{ word('vacant', { stages: vacant }) }}</p>
  </CenterRegion>
</template>

<style scoped>
.board { display: flex; align-items: flex-start; gap: var(--space-3); margin-inline: calc(-1 * var(--space-1)); padding: var(--space-1) var(--space-1) var(--space-3); overflow-x: auto; scroll-snap-type: x proximity; }
.column { flex: 1 0 17rem; max-width: 24rem; min-width: 0; padding: var(--space-3); border: 1px solid var(--border); border-radius: var(--radius-lg); background: var(--surface-sunken); scroll-snap-align: start; }
.column h3 { display: flex; justify-content: space-between; gap: var(--space-2); margin: 0 0 var(--space-2); font-size: var(--type-1); font-weight: 500; }
.column__count { color: var(--text-muted); font-variant-numeric: tabular-nums; }
.column ul { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.column__more { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
.column__more--phone { display: none; }
.vacant { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
@media (max-width: 720px) {
    .board { flex-direction: column; align-items: stretch; overflow-x: visible; }
    .column { flex: none; max-width: none; }
    .column li:nth-child(n + 5) { display: none; }
    .column__more--phone { display: inline-flex; }
}
</style>
