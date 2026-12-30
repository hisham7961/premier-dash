<script setup>
/* What was decided about one thing, the last first: what, by whom and why, with the way back where the server still allows it. */
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { calledBy } from '../../../lib/bilingual.js';
import { formatDateTime } from '../../../lib/format.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    changes: { type: Array, required: true },
    mayUndo: Boolean,
    grips: { type: Object, default: () => ({}) },
});
defineEmits(['undo']);
const { t, locale } = useI18n();
const word = (key) => t(`enterprise.links.${key}`);
const say = (one) => sentenceOf(one, locale.value);
</script>

<template>
  <Tile :title="word('decisions')" :wide="12" :grips="grips">
    <p v-if="changes.length === 0" class="calm">{{ word('noDecisions') }}</p>
    <ol v-else class="course">
      <li v-for="one in changes" :key="one.id">
        <div><strong>{{ say(one.act.title) }}</strong><span><bdi>{{ one.by ?? word('byRule') }}</bdi></span><span>{{ formatDateTime(one.at, locale) }}</span></div>
        <p><bdi>{{ say(one.why) }}</bdi></p>
        <UiButton v-if="one.may_undo && mayUndo" size="sm" :aria-label="calledBy(word('undo'), say(one.act.title))" @click="$emit('undo', one)">{{ word('undo') }}</UiButton>
      </li>
    </ol>
  </Tile>
</template>

<style scoped>
.calm { margin: var(--space-3) 0 0; font-size: var(--type-2); line-height: var(--leading-body); }
.course { margin: var(--space-3) 0 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); }
.course li { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-4); padding-block: var(--space-3); border-block-start: 1px solid var(--line); }
.course li:first-child { border-block-start: 0; }
.course div { flex: 1 1 200px; display: flex; flex-wrap: wrap; gap: 0 var(--space-3); color: var(--text-2); }
.course strong { flex-basis: 100%; font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text); }
.course p { flex: 2 1 220px; margin: 0; overflow-wrap: anywhere; }
</style>
