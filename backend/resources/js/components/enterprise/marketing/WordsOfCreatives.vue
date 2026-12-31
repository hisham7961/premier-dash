<script setup>
/*
 * What the creatives are about, seen at once: a word of the company and a dot for each creative that carries it; those nobody has said
 * anything about are rings at the end. A word is pressed and the list under it keeps those creatives; pressed again it lets go.
 */
import DotCount from '../../layout/DotCount.vue';
import FigureText from '../../ui/FigureText.vue';
import { hueOf } from '../../../lib/enterprise/creatives.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    /** `[{ name, count }]`, the most used first. */
    words: { type: Array, required: true },
    /** All words of the company in its order, which gives each its hue. */
    known: { type: Array, required: true },
    without: { type: Number, required: true },
    /** The word the list is kept to; `''` for those without one, null for all. */
    on: { type: String, default: null },
});
defineEmits(['pick']);
const { t } = useI18n();
/** Rows of dots before a dot stands for several. */
const LINES = 3;
</script>

<template>
  <ul class="words" :class="{ 'words--chosen': on !== null }">
    <li v-for="word in words" :key="word.name">
      <button type="button" class="words__one" :aria-pressed="on === word.name" @click="$emit('pick', on === word.name ? null : word.name)">
        <span class="words__name"><bdi>{{ word.name }}</bdi><FigureText :value="word.count" kind="count" /></span>
        <DotCount :count="word.count" :hue="hueOf(word.name, known)" :lines="LINES" :large="LINES" />
      </button>
    </li>
    <li v-if="without > 0" :class="{ 'words__wide': words.length === 0 }">
      <button type="button" class="words__one" :aria-pressed="on === ''" @click="$emit('pick', on === '' ? null : '')">
        <span class="words__name words__name--none">{{ t('enterprise.marketing.themes.withoutOne') }}<FigureText :value="without" kind="count" /></span>
        <DotCount :count="0" :of="without" :lines="LINES" :large="LINES" />
      </button>
    </li>
  </ul>
</template>

<style scoped>
.words { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 11rem), 1fr)); gap: var(--space-2) var(--space-5); margin: 0; padding: 0; list-style: none; }
.words__wide { grid-column: 1 / -1; }
.words__one { display: grid; gap: var(--space-2); align-content: start; inline-size: 100%; min-block-size: 44px; padding: var(--space-2) 0; text-align: start; color: inherit; background: none; border: 0; cursor: pointer; }
.words__name { display: flex; align-items: baseline; justify-content: space-between; gap: var(--space-3); font-size: var(--type-2); font-weight: var(--weight-name); overflow-wrap: anywhere; }
.words__name--none { font-weight: 400; color: var(--text-2); }
.words--chosen .words__one[aria-pressed='false'] :deep(.dots) { opacity: 0.35; }
.words__one[aria-pressed='true'] .words__name { text-decoration: underline; text-underline-offset: var(--space-1); }
</style>
