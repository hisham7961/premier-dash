<script setup>
/* Choosing one file from this computer. */
import { useId } from 'vue';
import { fileSize } from '../../lib/closing.js';
import { isolateFigures } from '../figureText.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    file: { type: Object, default: null },
    /** The kinds offered: ".pdf,.csv". The server decides from the bytes, whatever is chosen. */
    accept: { type: String, default: null },
    hint: { type: String, default: null },
});
const emit = defineEmits(['update:file']);

const { t, locale } = useI18n();
const id = useId();

const picked = (event) => { if (event.target.files?.[0]) emit('update:file', event.target.files[0]); };
</script>

<template>
  <div class="choice">
    <input :id="id" type="file" class="choice__input" :accept="accept ?? undefined" @change="picked" />
    <label :for="id" class="choice__button">{{ t(props.file ? 'legal.frame.fileAgain' : 'legal.frame.fileChoose') }}</label>
    <p v-if="file" class="choice__name"><bdi>{{ file.name }}</bdi> <span class="choice__quiet">{{ isolateFigures(fileSize(file.size, locale)) }}</span></p>
    <p v-if="hint" class="choice__quiet">{{ isolateFigures(hint) }}</p>
  </div>
</template>

<style scoped>
.choice {
    position: relative;
    display: grid;
    justify-items: start;
    gap: 8px;
    padding: 16px;
    background: var(--surface-sunken);
    border: 1px dashed var(--border-control);
    border-radius: var(--radius-md);
}
.choice__input { position: absolute; width: 1px; height: 1px; opacity: 0; }
.choice__button {
    display: inline-flex;
    align-items: center;
    min-height: 36px;
    padding: 0 14px;
    font-size: 14px;
    font-weight: 600;
    color: var(--text);
    background: var(--surface);
    border: 1px solid var(--border-strong);
    border-radius: var(--radius-md);
    cursor: pointer;
}
.choice__button:hover { background: var(--surface-raised); }
.choice__input:focus-visible + .choice__button { outline: 2px solid var(--brand-500); outline-offset: 2px; }
.choice__name { margin: 0; font-size: 14px; font-weight: 600; overflow-wrap: anywhere; }
.choice__quiet { margin: 0; font-size: 13px; line-height: 1.6; font-weight: 450; color: var(--text-muted); }
</style>
