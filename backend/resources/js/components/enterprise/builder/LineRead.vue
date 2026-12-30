<script setup>
/* One proposed line: where it goes and what would stand there, how sure it is and why, and the words it was read from. */
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({ line: { type: Object, required: true }, /** The box it is chosen with. */ labels: { type: String, default: null } });
const { locale } = useI18n();
const say = (one) => sentenceOf(one, locale.value);
const PIPS = { sure: 3, likely: 2, guess: 1 };
const written = (value) => (typeof value === 'string' ? value : JSON.stringify(value));
</script>

<template>
  <div class="line">
    <div class="line__what">
      <component :is="labels ? 'label' : 'span'" :for="labels ?? undefined" class="line__where">{{ say(line.where) }}</component>
      <span><code dir="ltr">{{ written(line.value) }}</code></span>
    </div>
    <div class="line__why">
      <p class="sure"><span :class="['pips', { 'pips--guess': line.sure === 'guess' }]" aria-hidden="true"><i v-for="nth in 3" :key="nth" :class="{ on: nth <= PIPS[line.sure] }" /></span>{{ say(line.sure_label) }}</p>
      <p>{{ say(line.because) }} {{ say(line.by) }}</p>
    </div>
    <blockquote v-if="line.passage"><bdi dir="auto">{{ line.passage }}</bdi></blockquote>
    <p v-if="line.source" class="line__from"><bdi dir="ltr">{{ line.source }}</bdi></p>
  </div>
</template>

<style scoped>
.line { display: grid; flex: 1; grid-template-columns: minmax(0, 1.4fr) minmax(0, 1fr); gap: var(--space-2) var(--space-5); min-inline-size: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.line__what { display: grid; align-content: start; gap: var(--space-1); min-inline-size: 0; }
.line__where { font-size: var(--type-2); font-weight: var(--weight-name); }
code { font-size: var(--type-1); overflow-wrap: anywhere; text-align: start; }
.line p { margin: 0; }
.line__why, .line__from { color: var(--text-muted); overflow-wrap: anywhere; }
.sure { display: flex; align-items: center; gap: var(--space-2); font-weight: var(--weight-name); color: var(--text); }
.pips { display: inline-flex; gap: var(--space-1); }
.pips i { inline-size: 8px; block-size: 8px; border: 2px solid var(--teal-hue); border-radius: var(--corner-pill); }
.pips .on { background: var(--teal-hue); }
.pips--guess i { border-color: var(--amber-hue); }
.pips--guess .on { background: var(--amber-hue); }
blockquote { grid-column: 1 / -1; white-space: pre-line; margin: 0; padding-inline-start: var(--space-3); border-inline-start: 2px solid var(--border-control); color: var(--text-2); overflow-wrap: anywhere; }
.line__from { grid-column: 1 / -1; }
@media (max-width: 620px) { .line { grid-template-columns: minmax(0, 1fr); } }
</style>
