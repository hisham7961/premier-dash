<script setup>
/* How near one of them is to us and what that is made of: a petal for each part, as wide as it counts and as long as they have in common. A part nobody knows is hatched and says why. */
import { computed, ref } from 'vue';
import ConfidenceNote from '../ConfidenceNote.vue';
import Rose from '../../current/Rose.vue';
import Tile from '../../layout/Tile.vue';
import { isolateFigures } from '../../figureText.js';
import { pointsOf, sentenceOf, shareOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ rival: { type: Object, required: true }, grips: { type: Object, default: null } });
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.rivals.overview.${key}`, values);
const HUES = ['teal', 'violet', 'azure', 'amber', 'orchid', 'sky', 'coral'];
const near = ref(null);
const fit = computed(() => props.rival.fit);
const parts = computed(() => (fit.value?.parts ?? []).map((part, n) => ({ key: part.key, name: sentenceOf(part.label, locale.value) ?? part.key, weight: part.weight, value: part.value, hue: HUES[n % HUES.length], says: part.value === null ? sentenceOf(part.missing, locale.value) : pointsOf(part.value, locale.value), counts: pointsOf(part.weight, locale.value) })));
</script>

<template>
  <Tile rank="lead" :title="word('fit')" :wide="12" :grips="grips">
    <div v-if="fit" class="close">
      <Rose v-model:near="near" :label="word('fit')" :parts="parts" :hues="HUES" :size="248"><b v-if="fit.value !== null" class="num close__value">{{ pointsOf(fit.value, locale) }}</b><small>{{ t('strategy.parts.score.value') }}</small></Rose>
      <ul class="close__parts">
        <li v-for="part in parts" :key="part.key" :class="[`hue-${part.hue}`, { 'is-unknown': part.value === null, 'is-near': near === part.key }]" @pointerenter="near = part.key" @pointerleave="near = null">
          <i aria-hidden="true" /><span>{{ part.name }}<small>{{ part.value === null ? part.says : isolateFigures(word('counts', { n: part.counts })) }}</small></span><b v-if="part.value !== null" class="num">{{ part.says }}</b>
        </li>
      </ul>
    </div>
    <p v-else class="close__none">{{ word('noFit') }}</p>
    <template v-if="fit" #foot>
      <p class="close__note">{{ isolateFigures(t('strategy.parts.coverage.says', { share: shareOf(fit.coverage, locale) })) }}. {{ word('fitNote') }}</p>
      <p v-if="fit.out_of_date" class="close__note" role="status">{{ sentenceOf(fit.out_of_date, locale) }}</p>
      <ConfidenceNote v-if="rival.confidence" :confidence="rival.confidence" />
    </template>
  </Tile>
</template>

<style scoped>
.close { display: flex; flex-wrap: wrap; align-items: center; justify-content: center; gap: var(--space-5) var(--space-6); margin-block: auto; }
.close__value { font-size: var(--type-5); font-weight: var(--weight-lead); }
.close small { font-size: var(--type-0); color: var(--text-3); }
.close__parts { flex: 1 1 15rem; display: grid; gap: var(--space-3); margin: 0; padding: 0; list-style: none; }
.close__parts li { display: grid; grid-template-columns: 14px minmax(0, 1fr) auto; align-items: center; gap: var(--space-3); font-size: var(--type-2); line-height: var(--leading-head); }
.close__parts i { inline-size: 14px; block-size: 14px; border-radius: var(--corner-mark); background: var(--hue); }
.close__parts .is-unknown { color: var(--text-2); }
.close__parts .is-unknown i { background: repeating-linear-gradient(135deg, var(--text-3) 0 1.5px, transparent 1.5px 4px); }
.close__parts span { font-weight: var(--weight-word); }
.close__parts span small { display: block; font-weight: var(--weight-text); }
.close__parts b { font-size: var(--type-3); font-weight: var(--weight-figure); }
.close__parts .is-near span { text-decoration: underline; }
.close__none { margin: auto 0; max-width: 34rem; font-size: var(--type-2); line-height: var(--leading-body); color: var(--text-2); }
.close__note { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
</style>
