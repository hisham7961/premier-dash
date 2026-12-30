<script setup>
/* What the reviews of some days said: one band, a piece for each verdict that was given, and under it each with the way to its reviews, and how many of them people gave. */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import Stretch from '../../marks/Stretch.vue';
import { formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `given` of `GET quality`: how many there are, by verdict and by who gave it. */
    given: { type: Object, required: true },
});
const { t, locale } = useI18n();
const VERDICTS = [['accepted', 'accepted', 'teal', 'full'], ['returned', 'returned', 'amber', 'full'], ['refused', 'refused', 'coral', 'full'], ['cannot_say', 'cannotSay', 'graphite', 'open']];
const count = (value) => formatNumber(value, { locale: locale.value });
/** A verdict nobody gave has no piece and no row. */
const parts = computed(() => VERDICTS.filter(([key]) => props.given[key] > 0).map(([key, word, hue, look]) => ({ key, hue, look, n: props.given[key], name: t(`workforce.quality.overview.${word}`), to: `/workforce/quality/reviews?verdict=${key}` })));
</script>

<template>
  <p v-if="given.all === 0" class="verdicts__by">{{ t('workforce.quality.overview.noneGiven') }}</p>
  <div v-else class="verdicts">
    <div class="verdicts__band" aria-hidden="true"><Stretch v-for="one in parts" :key="one.key" :hue="one.hue" :look="one.look" :style="{ flexGrow: one.n }" /></div>
    <ul>
      <li v-for="one in parts" :key="one.key" :class="`hue-${one.hue}`"><OpenableName class="verdicts__one" :to="one.to"><span>{{ one.name }}</span> <b>{{ count(one.n) }}</b></OpenableName></li>
    </ul>
    <p class="verdicts__by">{{ isolateFigures(t('workforce.quality.overview.byWhom', { people: count(given.by_people), ai: count(given.by_ai) })) }}</p>
  </div>
</template>

<style scoped>
.verdicts { display: grid; gap: var(--space-4); }
.verdicts__band { display: flex; gap: var(--space-1); block-size: 56px; }
.verdicts__band > * { flex: 1 1 0; min-inline-size: 14px; block-size: 100%; }
.verdicts ul { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-6); margin: 0; padding: 0; list-style: none; }
.verdicts li { padding-inline-start: var(--space-3); border-inline-start: 4px solid var(--hue); }
.verdicts li, .verdicts li span { font-size: var(--type-1); line-height: var(--leading-head); color: var(--text-2); }
.verdicts__one { display: grid; min-block-size: 44px; }
.verdicts b { font-size: var(--type-4); font-weight: var(--weight-figure); color: var(--text); font-variant-numeric: tabular-nums; }
.verdicts__by { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
</style>
