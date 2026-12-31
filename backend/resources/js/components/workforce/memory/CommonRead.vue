<script setup>
/* One thing every office may be told, read whole: its words, its day, its source and what may be done with it. On lime where it waits for the yes of this reader. */
import { computed } from 'vue';
import StateMark from '../shared/StateMark.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { asWritten, directionOf, inLocale } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { wordOf } from '../../../lib/workforce/memory.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ one: { type: Object, required: true }, grips: { type: Object, default: () => ({}) } });
const emit = defineEmits(['act']);
const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.memory.common.${key}`, values);
const day = (value) => formatDate(value, locale.value);
const title = computed(() => inLocale(props.one, 'title', locale.value));
/** In the order they are most often wanted; what takes it away last. */
const ORDER = ['approve', 'correct', 'refuse', 'withdraw'];
const may = computed(() => ORDER.filter((one) => (props.one.may ?? []).includes(one)));
const ground = computed(() => (may.value.includes('approve') ? { rank: 'signal' } : props.one.is_over ? { hue: 'amber' } : {}));
</script>

<template>
  <Tile v-bind="ground" :title="wordOf(t, 'kind', one.kind)" :grips="grips">
    <article class="read">
      <StateMark v-if="one.state !== 'approved'" of="knowledge" :state="one.state" />
      <h3><bdi :dir="directionOf(title, locale)">{{ isolateFigures(title) }}</bdi></h3>
      <p class="read__text"><bdi>{{ inLocale(one, 'text', locale) }}</bdi></p>
      <p v-if="one.is_over" class="read__note">{{ isolateFigures(word('over', { day: day(one.valid_until) })) }}</p>
      <p v-if="one.replaces_id !== null && one.state === 'proposed'" class="read__note">{{ word('replaces') }}</p>
      <ul>
        <li><a v-if="one.source?.url" :href="one.source.url" target="_blank" rel="noopener noreferrer">{{ word('from', { name: asWritten(one.source.name) }) }}</a><template v-else>{{ word('from', { name: asWritten(one.source?.name) }) }}</template></li>
        <li>{{ isolateFigures(word('asOf', { day: day(one.as_of) })) }}</li>
        <li v-if="one.valid_until && !one.is_over">{{ isolateFigures(word('until', { day: day(one.valid_until) })) }}</li>
      </ul>
      <div v-if="may.length > 0" class="read__acts">
        <UiButton v-for="name in may" :key="name" :variant="name === 'approve' || (name === 'correct' && one.is_over) ? 'primary' : name === 'correct' ? 'secondary' : 'ghost'" :aria-label="`${word(name)}: ${title}`" @click="emit('act', name)">{{ word(name) }}</UiButton>
      </div>
    </article>
  </Tile>
</template>

<style scoped>
.read { display: flex; flex: 1 1 auto; flex-direction: column; align-items: start; gap: var(--space-3); }
.read h3 { margin: 0; font-size: var(--type-4); line-height: var(--leading-head); font-weight: var(--weight-name); overflow-wrap: anywhere; }
.read p { margin: 0; }
.read__text { max-inline-size: 60ch; font-size: var(--type-2); line-height: var(--leading-read); white-space: pre-line; overflow-wrap: anywhere; }
.read__note { font-size: var(--type-1); line-height: var(--leading-body); font-weight: var(--weight-name); }
.read ul { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); }
.read a { color: inherit; text-decoration-line: underline; font-weight: var(--weight-name); }
.read__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: auto; padding-block-start: var(--space-2); }
</style>
