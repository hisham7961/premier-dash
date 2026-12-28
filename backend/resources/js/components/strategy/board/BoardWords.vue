<script setup>
/* What the engine worked out, in the words of a model: asked for by a person, with its numbers checked, and never more than wording. */
import { computed } from 'vue';
import DecisionBar from '../DecisionBar.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDateTime } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyApi } from '../../../composables/useStrategyView.js';

const props = defineProps({ session: { type: Object, required: true }, /** One of the voices, or null for the whole. */ voice: { type: String, default: null } });
const emit = defineEmits(['done']);
const { t, locale } = useI18n();
const auth = useAuthStore();
const center = useStrategyApi();
const word = (key, values) => t(`strategy.board.words.${key}`, values);
const kept = computed(() => props.session.words.filter(({ voice }) => (voice ?? null) === props.voice));
const written = computed(() => kept.value.find(({ language }) => language === locale.value) ?? kept.value[0] ?? null);
const acts = computed(() => (auth.can('strategy.use_ai') && written.value?.language !== locale.value ? [{ key: 'words', label: word(written.value ? 'askHere' : 'ask'), said: word('done') }] : []));
const act = () => center.post(`/board-sessions/${props.session.id}/words`, { voice: props.voice, language: locale.value });
</script>

<template>
  <div class="words">
    <template v-if="written">
      <p class="words__text" dir="auto" :lang="written.language">{{ isolateFigures(written.text) }}</p>
      <p class="words__by">{{ isolateFigures(word('by', { model: asWritten(written.model), when: formatDateTime(written.written_at, locale) })) }}</p>
    </template>
    <p v-else-if="acts.length === 0" class="words__by">{{ word('none') }}</p>
    <DecisionBar :acts="acts" :act="act" @done="emit('done')" />
  </div>
</template>

<style scoped>
.words { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); }
.words p { margin: 0; }
.words__text { max-width: 46rem; font-size: var(--type-2); line-height: var(--leading-read); white-space: pre-line; text-align: start; }
.words__by { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
