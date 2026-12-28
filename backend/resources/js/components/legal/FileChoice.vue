<script setup>
/* Choosing a file, or several, from this computer. */
import { computed, useId } from 'vue';
import { fileSize } from '../../lib/closing.js';
import { isolateFigures } from '../figureText.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    file: { type: Object, default: null },
    /** A list, where any number may be chosen at once. */
    files: { type: Array, default: null },
    /** The kinds offered: ".pdf,.csv". The server decides from the bytes, whatever is chosen. */
    accept: { type: String, default: null },
    hint: { type: String, default: null },
});
const emit = defineEmits(['update:file', 'update:files']);

const { t, locale } = useI18n();
const id = useId();

const chosen = computed(() => props.files ?? (props.file ? [props.file] : []));

function picked(event) {
    const [...all] = event.target.files ?? [];
    if (all.length === 0) return;

    if (props.files) emit('update:files', all);
    else emit('update:file', all[0]);
}
</script>

<template>
  <div class="choice">
    <input :id="id" type="file" class="choice__input" :accept="accept ?? undefined" :multiple="files !== null" @change="picked" />
    <label :for="id" class="choice__button">{{ t(chosen.length > 0 ? 'legal.frame.fileAgain' : 'legal.frame.fileChoose') }}</label>
    <p v-for="one in chosen" :key="one.name" class="choice__name"><bdi>{{ one.name }}</bdi> <span class="choice__quiet">{{ isolateFigures(fileSize(one.size, locale)) }}</span></p>
    <p v-if="hint" class="choice__quiet">{{ isolateFigures(hint) }}</p>
  </div>
</template>

<style scoped>
.choice {
    position: relative;
    display: grid;
    justify-items: start;
    gap: var(--space-2);
    padding: var(--space-4);
    background: var(--surface-sunken);
    border: 1px dashed var(--border-control);
    border-radius: var(--radius-md);
}
.choice__input { position: absolute; width: 1px; height: 1px; opacity: 0; }
.choice__button {
    display: inline-flex;
    align-items: center;
    min-height: 36px;
    padding: 0 var(--space-4);
    font-size: var(--type-1);
    font-weight: 500;
    color: var(--text);
    background: var(--surface);
    border: 1px solid var(--border-strong);
    border-radius: var(--radius-md);
    cursor: pointer;
}
.choice__button:hover { background: var(--surface-raised); }
.choice__input:focus-visible + .choice__button { outline: 2px solid var(--signal-ink); outline-offset: 2px; }
.choice__name { margin: 0; font-size: var(--type-1); font-weight: 500; overflow-wrap: anywhere; }
.choice__quiet { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); font-weight: 400; color: var(--text-muted); }
</style>
