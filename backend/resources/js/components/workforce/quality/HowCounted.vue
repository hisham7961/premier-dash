<script setup>
/*
 * How each measure of one employee is counted, as words to be read and no table: what it came to stands in the lead beside. Under the words stands only
 * what the lead leaves out, a goal nobody set where others have one, by whom it was looked at, what it was not verified for. That a measure was verified is the usual thing and is said once.
 */
import { computed } from 'vue';
import { inLocale, saidIn } from '../../../lib/bilingual.js';
import { formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ measures: { type: Array, required: true } });

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.quality.measures.${key}`, values);
const n = (value) => formatNumber(value, { locale: locale.value });
const hasGoals = computed(() => props.measures.some(({ target }) => target !== null));
const besides = (one) => [
    hasGoals.value && one.target === null ? word('noGoal') : null,
    one.why === null || one.why.code === 'too_few_to_say' ? null : saidIn(one.why, locale.value),
    one.extra.by_people === undefined ? null : word('byWhom', { people: n(one.extra.by_people), ai: n(one.extra.by_ai) }),
    one.extra.came_to_nought > 0 ? tn('workforce.quality.measures.toNought', one.extra.came_to_nought) : null,
].filter(Boolean);
const usual = computed(() => props.measures.find(({ state }) => state.code === 'verified')?.state ?? null);
</script>

<template>
  <div class="how">
    <dl class="how__all">
      <div v-for="one in measures" :key="one.key">
        <dt>{{ inLocale(one, 'name', locale) }}</dt>
        <dd>{{ isolateFigures(inLocale(one, 'how', locale)) }}<span v-for="line in besides(one)" :key="line">{{ isolateFigures(line) }}</span></dd>
      </div>
    </dl>
    <p class="how__once">{{ t('workforce.quality.performance.how') }}<template v-if="usual">{{ ' ' }}{{ t('legal.frame.mostRows', { state: saidIn(usual, locale) }) }}</template></p>
  </div>
</template>

<style scoped>
.how { display: flex; flex-direction: column; gap: var(--space-5); flex: 1 1 auto; }
.how__all { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 200px), 1fr)); gap: var(--space-4) var(--space-5); margin: 0; }
.how__all dt { font-size: var(--type-1); line-height: var(--leading-body); font-weight: var(--weight-name); }
.how__all dd { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.how__all span { display: block; color: var(--text-3); }
.how__once { margin: auto 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
</style>
