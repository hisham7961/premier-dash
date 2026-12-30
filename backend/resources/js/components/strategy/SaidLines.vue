<script setup>
/* Sentences of the center under one another, each once. Where there are none, nothing is drawn. */
import { computed } from 'vue';
import UiIcon from '../UiIcon.vue';
import { directionOf } from '../../lib/bilingual.js';
import { isolateFigures } from '../figureText.js';
import { sentencesOf } from '../../lib/strategy/words.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    /** One sentence or a list: `{ key, text, text_ar }`, `{ said }` or plain text. */
    said: { type: [Object, Array, String], default: null },
    title: { type: String, default: null },
    /** neutral | danger, for what stands in the way. The words say it as well. */
    tone: { type: String, default: 'neutral' },
});

const { locale } = useI18n();
const lines = computed(() => sentencesOf(props.said ?? [], locale.value));
/** Many that are a few words each stand in two columns where each has room for its line, so that what comes after them is not pushed out of sight. */
const isShort = computed(() => lines.value.length > 5 && lines.value.every((line) => line.length <= 48));
</script>

<template>
  <div v-if="lines.length > 0" class="said-lines" :class="`said-lines--${tone}`">
    <p v-if="title" class="said__title"><UiIcon v-if="tone === 'danger'" name="alert" :size="16" />{{ title }}</p>
    <p v-if="lines.length === 1" class="said__line"><bdi :dir="directionOf(lines[0], locale)">{{ isolateFigures(lines[0]) }}</bdi></p>
    <ul v-else :class="{ 'said__short': isShort }">
      <li v-for="line in lines" :key="line" class="said__line"><bdi :dir="directionOf(line, locale)">{{ isolateFigures(line) }}</bdi></li>
    </ul>
  </div>
</template>

<style scoped>
.said-lines { max-width: 70ch; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.said__title { display: flex; align-items: center; gap: var(--space-2); margin: 0 0 var(--space-1); font-weight: 500; color: var(--text); }
.said__line { margin: 0; overflow-wrap: anywhere; }
.said-lines ul { display: grid; gap: var(--space-1); margin: 0; padding: 0; list-style: none; }
.said-lines .said__short { display: block; columns: 14rem 2; column-gap: var(--space-4); }
.said__short li { break-inside: avoid; }
/* What stands in the way: its mark and its name in the colour, the sentences in full ink. */
.said-lines--danger { color: var(--text); }
.said-lines--danger .said__title { color: var(--critical); }
</style>
