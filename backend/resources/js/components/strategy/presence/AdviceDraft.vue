<script setup>
/* The text that could be said. It is written, worded and copied here. Nothing here sends it anywhere. */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import CopyButton from '../../CopyButton.vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import UiButton from '../../UiButton.vue';
import { labelOf } from '../../../lib/strategy/presence.js';
import { languageName } from '../../../lib/countries.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyApi } from '../../../composables/useStrategyView.js';

const props = defineProps({
    id: { type: Number, required: true },
    /** `{ text, language, by, person }`, or null while there is none. */
    draft: { type: Object, default: null },
});
const emit = defineEmits(['done']);
const { t, locale } = useI18n();
const auth = useAuthStore();
const center = useStrategyApi();
const dialog = useDialog(() => emit('done'));
const word = (key, values) => t(`strategy.presence.advice.${key}`, values);
const mayWrite = computed(() => auth.can('strategy.prepare'));
const mayWord = computed(() => mayWrite.value && auth.can('strategy.use_ai'));
const by = computed(() => {
    const language = languageName(props.draft.language, locale.value);

    return props.draft.person && props.draft.by.value === 'person' ? word('byPerson', { name: props.draft.person, language }) : word('by', { who: labelOf(props.draft.by, locale.value), language });
});
const languages = computed(() => [{ value: 'ar', label: word('arabic') }, { value: 'en', label: word('english') }]);
const chosen = () => ({ language: props.draft?.language ?? locale.value });
const write = () => dialog.ask({
    title: word(props.draft ? 'edit' : 'write'), said: word('written'), held: { ...chosen(), text: props.draft?.text ?? '' }, size: 'lg',
    fields: [{ key: 'language', type: 'choice', label: word('language'), required: true, options: languages.value }, { key: 'text', type: 'long', label: word('text'), required: true, wide: true }],
    send: (body) => center.put(`/presence/advice/${props.id}/draft`, body),
});
const haveItWorded = () => dialog.ask({
    title: word('word'), body: word('wordBody'), action: word('word'), said: word('worded'), held: chosen(),
    fields: [{ key: 'language', type: 'choice', label: word('language'), required: true, options: languages.value }],
    send: (body) => center.post(`/presence/advice/${props.id}/draft/wording`, body),
});
</script>

<template>
  <CenterRegion :title="word('draft')" :subtitle="word('draftSubtitle')">
    <template v-if="draft">
      <blockquote :lang="draft.language" dir="auto">{{ draft.text }}</blockquote>
      <p class="note">{{ by }}</p>
    </template>
    <p v-else class="note">{{ word('noDraft') }}</p>
    <div class="acts">
      <CopyButton v-if="draft" :key="draft.text" :text="draft.text" :label="word('copy')" :copied="word('copied')" />
      <UiButton v-if="mayWrite" size="sm" @click="write">{{ word(draft ? 'edit' : 'write') }}</UiButton>
      <UiButton v-if="mayWord" size="sm" @click="haveItWorded">{{ word('word') }}</UiButton>
    </div>
    <LegalDialog :dialog="dialog" />
  </CenterRegion>
</template>

<style scoped>
blockquote { margin: 0; padding: var(--space-3) var(--space-4); max-width: 46rem; font-size: var(--type-2); line-height: var(--leading-read); white-space: pre-line; color: var(--text); background: var(--surface); border-radius: var(--radius-md); overflow-wrap: anywhere; }
.note { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: var(--space-2); }
</style>
