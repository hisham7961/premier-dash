<script setup>
/* The project that comes first and why: what it waits for in one sentence, the reasons of its place, and the way into it. In the hue of where it stands. */
import { computed } from 'vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { eachItsWay, inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';
import { useOpenable } from '../../../composables/useOpenable.js';

const props = defineProps({
    /** The first line of `GET projects`. */
    project: { type: Object, required: true },
    grips: { type: Object, default: () => ({}) },
});

const { t, locale } = useI18n();
const word = (key) => t(`workforce.chief.list.${key}`);
const opens = useOpenable();
const way = computed(() => opens(props.project.to));
const HUES = { running: 'sky', stuck: 'coral' };
const waits = computed(() => t(`workforce.chief.project.waits.${props.project.state}`, {}, '') || null);
/** That its priority is the usual one is no reason worth a line, and what it waits for is told already. */
const because = computed(() => (props.project.comes_first?.because ?? []).filter(({ key }) => (key !== 'pressed' || ['high', 'urgent'].includes(props.project.priority)) && !(key === 'waits_for_a_person' && waits.value))
    .map((one) => inLocale(one, 'text', locale.value)));
</script>

<template>
  <Tile :hue="HUES[project.state] ?? 'amber'" :title="word('first')" :grips="grips">
    <div class="first">
      <p class="first__name"><bdi>{{ eachItsWay(project.title) }}</bdi></p>
      <p v-if="waits">{{ waits }}</p>
      <div v-if="because.length > 0"><p class="first__label">{{ word('because') }}</p><ul><li v-for="one in because" :key="one">{{ isolateFigures(one) }}</li></ul></div>
      <UiButton v-if="way" variant="primary" class="first__act" :to="way">{{ word('openIt') }}</UiButton>
    </div>
  </Tile>
</template>

<style scoped>
.first { display: flex; flex: 1 1 auto; flex-direction: column; align-items: start; gap: var(--space-4); }
.first p, .first ul { margin: 0; padding: 0; list-style: none; font-size: var(--type-2); line-height: var(--leading-body); }
.first .first__name { font-size: var(--type-4); line-height: var(--leading-head); font-weight: var(--weight-name); overflow-wrap: anywhere; }
.first .first__label { font-size: var(--type-1); }
.first li { font-size: var(--type-3); font-weight: var(--weight-name); }
.first li:first-child { margin-block: var(--space-2) var(--space-3); font-size: var(--type-6); line-height: var(--leading-tight); font-weight: var(--weight-figure); }
.first div { margin-block-start: auto; }
.first__act { margin-block-start: auto; }
</style>
