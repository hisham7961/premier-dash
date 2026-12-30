<script setup>
/*
 * The words of one text, opened to be read: a copy the server keeps, or a text on record.
 *
 * They are shown as they came. A copy that is no longer what was read has no words to show, and says
 * so. What somebody wrote beside them, a translation or a reading, stands under its own name, so that
 * nobody takes it for the law itself.
 */
import { computed, watch } from 'vue';
import ResourceState from '../../ResourceState.vue';
import UiModal from '../../UiModal.vue';
import { legalSources as api } from '../../../api/endpoints.js';
import { isolateFigures } from '../../figureText.js';
import { said } from '../../../lib/legalDuty.js';
import { picturesIn } from '../../../lib/legalSources.js';
import { useResource } from '../../../composables/useResource.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `{ title, words, note?, parts? }`, or `{ title, source, copy }` for one to ask for. Null while closed. */
    text: { type: Object, default: null },
});
const emit = defineEmits(['close']);

const { t, tn, locale } = useI18n();
const kept = useResource((signal) => api.copy(props.text.source, props.text.copy, signal));

watch(() => props.text?.copy, (id) => {
    kept.clear();
    if (id) kept.load();
}, { immediate: true });

const copy = computed(() => kept.data.value?.data ?? null);
const words = computed(() => props.text?.words ?? copy.value?.words ?? null);
const notes = computed(() => [
    props.text?.note,
    copy.value && !copy.value.is_intact && t('legal.source.altered'),
    copy.value?.addresses_an_assistant && t('legal.source.aimed'),
    copy.value?.truncated && t('legal.source.cut'),
    copy.value && picturesIn(copy.value, { tn, locale: locale.value }),
].filter(Boolean));

/** Why there is nothing to read, where nothing above has said it. */
const none = computed(() => (words.value || notes.value.length > 0 || props.text?.parts?.length > 0 ? null : said(copy.value?.state, locale.value) ?? t('legal.source.noWords')));
</script>

<template>
  <UiModal :open="text !== null" :title="text?.title ?? ''" size="lg" @close="emit('close')">
    <component :is="text?.copy ? ResourceState : 'div'" v-bind="text?.copy ? { resource: kept, rows: 6 } : {}">
      <p v-for="note in notes" :key="note" class="note">{{ isolateFigures(note) }}</p>
      <p v-if="none" class="note">{{ none }}</p>
      <div v-if="words" class="words" dir="auto" tabindex="0">{{ words }}</div>
      <section v-for="part in text?.parts ?? []" :key="part.key" class="part">
        <h3>{{ part.title }}</h3>
        <p v-if="part.note" class="note">{{ part.note }}</p>
        <div class="words" dir="auto">{{ part.words }}</div>
      </section>
    </component>
  </UiModal>
</template>

<style scoped>
.note { margin: 0 0 var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
/* A text read from top to foot begins every line where its own language begins it. */
.words {
    max-width: 46rem;
    text-align: start;
    font-size: var(--type-2);
    line-height: var(--leading-read);
    white-space: pre-wrap;
    overflow-wrap: anywhere;
    color: var(--text);
}
.part { margin-block-start: var(--space-4); padding-block-start: var(--space-4); border-block-start: 1px solid var(--border); }
.part:first-child { margin-block-start: 0; padding-block-start: 0; border-block-start: 0; }
.part h3 { margin: 0 0 var(--space-2); font-size: var(--type-1); font-weight: 500; line-height: var(--leading-body); color: var(--text); }
.part .note { margin-block-end: var(--space-2); font-size: var(--type-1); }
</style>
