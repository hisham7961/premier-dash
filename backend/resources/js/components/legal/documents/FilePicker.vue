<script setup>
/*
 * Choosing one file. What was chosen goes to `picked()`, whichever way it arrived.
 */
import { computed, ref, useId } from 'vue';
import { acceptedKinds, sizeOf } from '../../../lib/documentUpload.js';
import { formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useLegalVocabulary } from '../../../stores/legalVocabulary.js';
import { useI18n } from '../../../i18n/index.js';
import { useAskedFor } from '../../../composables/useAskedFor.js';

const props = defineProps({
    file: { type: Object, default: null },
    error: { type: String, default: null },
});
const emit = defineEmits(['update:file']);

const { t, locale } = useI18n();
const words = useLegalVocabulary();
const id = useId();

const box = ref(null);
/** Asked for by the dialog around it (`ActDialog missing`), until a file is there. */
const { isAsked } = useAskedFor(box, () => true, () => props.file === null);
const vocabulary = computed(() => words.read('documents'));
const limit = computed(() => formatNumber(Math.floor((vocabulary.value?.max_bytes ?? 0) / (1024 * 1024)), { locale: locale.value }));
const size = computed(() => {
    if (!props.file) return null;
    const { unit, n } = sizeOf(props.file.size);

    return isolateFigures(t(unit, { n: formatNumber(n, { locale: locale.value, decimals: Number.isInteger(n) ? 0 : 1 }) }));
});

function picked(event) {
    const file = event.target.files?.[0] ?? null;
    if (file) emit('update:file', file);
}
</script>

<template>
  <div ref="box" class="picker">
    <input :id="id" type="file" class="picker__input" :accept="acceptedKinds(vocabulary)" :aria-describedby="`${id}-hint`" @change="picked" />
    <label :for="id" class="picker__choose">{{ file ? t('legal.document.upload.change') : t('legal.document.upload.choose') }}</label>
    <p v-if="file" class="picker__name"><bdi>{{ file.name }}</bdi> <span class="picker__size">{{ size }}</span></p>
    <p v-if="error || (isAsked && file === null)" class="picker__hint picker__hint--bad" role="alert">{{ error ?? t('app.fileNeeded') }}</p>
    <p v-else :id="`${id}-hint`" class="picker__hint">{{ isolateFigures(t('legal.document.upload.hint', { size: limit })) }}</p>
  </div>
</template>

<style scoped>
.picker {
    position: relative;
    display: grid;
    justify-items: start;
    gap: var(--space-2);
    padding: var(--space-4);
    background: var(--surface-sunken);
    border: 1px dashed var(--border-control);
    border-radius: var(--radius-md);
}
.picker__input {
    position: absolute;
    width: 1px;
    height: 1px;
    opacity: 0;
}
.picker__choose {
    display: inline-flex;
    align-items: center;
    min-height: 36px;
    padding: 0 var(--space-4);
    font-size: var(--type-1);
    font-weight: var(--weight-word);
    color: var(--text);
    background: var(--surface);
    border: 1px solid var(--border-strong);
    border-radius: var(--radius-md);
    cursor: pointer;
}
.picker__choose:hover { background: var(--surface-raised); }
.picker__input:focus-visible + .picker__choose { outline: 2px solid var(--signal-ink); outline-offset: 2px; }
.picker__name {
    margin: 0;
    font-size: var(--type-1);
    font-weight: var(--weight-word);
    overflow-wrap: anywhere;
}
.picker__size { font-weight: 400; color: var(--text-muted); }
.picker__hint {
    margin: 0;
    font-size: var(--type-1);
    line-height: var(--leading-body);
    color: var(--text-muted);
}
.picker__hint--bad { color: var(--danger-text); }
</style>
