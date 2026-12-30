<script setup>
/* How the colleagues of an office stand, in the words they chose themselves: a word once over those who said it. Nobody is measured and nothing is guessed. */
import { computed } from 'vue';
import StandingMark from './StandingMark.vue';
import Tile from '../../layout/Tile.vue';
import WhoFace from '../shared/WhoFace.vue';
import { STANDING } from '../../../lib/workforce/colleagues.js';
import { inLocale } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ people: { type: Array, required: true }, grips: { type: Object, default: () => ({}) } });
const { t, locale } = useI18n();
const ORDER = [...Object.keys(STANDING), 'none'];
/** Two who say the same until different hours stand apart. */
const groups = computed(() => [...Map.groupBy(props.people, (one) => `${one.standing ?? 'none'} ${one.standing_until ?? ''}`)].map(([key, some]) => ({ key, some, of: some[0].standing ?? 'none' })).sort((one, other) => ORDER.indexOf(one.of) - ORDER.indexOf(other.of)));
</script>

<template>
  <Tile class="stands" :title="t('workforce.people.people.stands')" hue="orchid" :grips="grips">
    <ul class="stand">
      <li v-for="{ key, some } in groups" :key="key">
        <h3><StandingMark :one="some[0]" /></h3>
        <ul><li v-for="one in some" :key="one.id"><WhoFace :who="one.who" :size="60" /><bdi>{{ inLocale(one.who, 'name', locale) }}</bdi></li></ul>
      </li>
    </ul>
  </Tile>
</template>

<style scoped>
.stand, .stand ul { margin: 0; padding: 0; list-style: none; }
.stands :deep(.tile__body) { display: grid; }
.stand { display: grid; gap: var(--space-5); }
.stand > li { display: grid; grid-template-rows: auto minmax(0, 1fr); }
.stand h3 { margin: 0 0 var(--space-3); font-size: var(--type-3); line-height: var(--leading-head); font-weight: var(--weight-figure); }
.stand h3 :deep(.chip) { font-size: inherit; font-weight: inherit; }
.stand h3 :deep(small) { font-size: var(--type-1); font-weight: var(--weight-text); color: inherit; }
.stand h3 :deep(small:only-child) { font-size: inherit; font-weight: inherit; }
.stand ul { display: grid; grid-auto-rows: minmax(76px, 1fr); }
.stand ul li + li { border-block-start: 1px solid var(--line); }
.stand ul li { display: flex; align-items: center; gap: var(--space-3); font-size: var(--type-3); line-height: var(--leading-head); font-weight: var(--weight-name); }
</style>
