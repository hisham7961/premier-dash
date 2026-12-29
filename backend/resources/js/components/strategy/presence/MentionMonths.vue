<script setup>
/*
 * The pages of others that name us, a ball each on the month it was found: amber where there is something to ask, violet where a page only
 * names us. A month without one is an empty place on the floor. Time runs from the left in both languages. Where a month has more than can be counted at a glance the months are posts
 * with a scale instead.
 *
 *     <MentionMonths :months="[{ key, name, value, asks, more }]" :label />
 */
import { computed } from 'vue';
import Posts from '../../marks/Posts.vue';
import { formatNumber } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ months: { type: Array, required: true }, label: { type: String, required: true } });
const { locale } = useI18n();
const most = computed(() => Math.max(0, ...props.months.map(({ value }) => value)));
</script>

<template>
  <Posts v-if="most > 8" :items="months" hue="violet" kind="count" :label="label" :feet="false" :height="230" :now="-1" />
  <ul v-else class="found" :style="{ '--most': most, '--ball': most <= 2 ? '84px' : most <= 4 ? '48px' : '26px' }" :aria-label="label">
    <li v-for="one in months" :key="one.key" :title="`${one.name}. ${one.more}`">
      <span class="found__balls" aria-hidden="true"><i v-for="n in one.value" :key="n" :class="{ 'is-asked': n <= one.asks }" /></span>
      <span class="found__name"><bdi>{{ one.name }}</bdi><b class="num" :class="{ 'sr-only': one.value === 0 }">{{ formatNumber(one.value, { locale }) }}</b><span class="sr-only">. {{ one.more }}</span></span>
    </li>
  </ul>
</template>

<style scoped>
.found { direction: ltr; display: grid; grid-auto-flow: column; grid-auto-columns: minmax(0, 1fr); gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.found li { display: grid; align-content: start; gap: var(--space-2); min-inline-size: 0; }
.found__balls { display: flex; flex-direction: column-reverse; align-items: center; justify-content: flex-start; gap: var(--space-1); min-block-size: calc(var(--most) * (var(--ball) + var(--space-1)) + var(--space-1)); padding-block-end: var(--space-1); border-block-end: 2px solid var(--line); }
.found i { inline-size: min(100%, var(--ball)); aspect-ratio: 1; border-radius: 50%; background: radial-gradient(circle at 35% 30%, var(--violet-lit), var(--violet-deep)); }
.found .is-asked { background: radial-gradient(circle at 35% 30%, var(--amber-lit), var(--amber-deep)); }
.found__name { display: grid; justify-items: center; font-size: var(--type-1); line-height: var(--leading-head); color: var(--text-2); text-align: center; }
.found__name b { font-size: var(--type-3); font-weight: var(--weight-figure); color: var(--text); }
</style>
