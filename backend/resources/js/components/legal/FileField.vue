<script setup>
/* Choosing one file: the browser's own box, under a button that says it in the reader's language. */
import { useI18n } from '../../i18n/index.js';

defineProps({
    id: { type: String, required: true },
    /** The kinds of file offered, as `accept` writes them. */
    accept: { type: String, default: null },
});
const file = defineModel({ default: null });
const { t } = useI18n();

function chosen(event) {
    // Closing the browser's window without choosing leaves the file that was there.
    file.value = event.target.files?.[0] ?? file.value;
}
</script>

<template>
  <div class="file">
    <input :id="id" type="file" class="file__input" :accept="accept" @change="chosen" />
    <label :for="id" class="file__choose">{{ t(file ? 'legal.form.changeFile' : 'legal.form.chooseFile') }}</label>
    <bdi v-if="file" class="file__name">{{ file.name }}</bdi>
  </div>
</template>

<style scoped>
.file { position: relative; display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); }
.file__input { position: absolute; inline-size: 1px; block-size: 1px; opacity: 0; }
.file__choose {
    display: inline-flex;
    align-items: center;
    min-height: 40px;
    padding: 0 var(--space-4);
    font-size: var(--type-1);
    font-weight: 500;
    color: var(--text);
    background: var(--surface);
    border: 1px solid var(--border-control);
    border-radius: var(--radius-md);
    cursor: pointer;
}
.file__choose:hover { background: var(--surface-sunken); }
.file__input:focus-visible + .file__choose { outline: 2px solid var(--brand-ink); outline-offset: 2px; }
.file__name { font-size: var(--type-1); color: var(--text-muted); overflow-wrap: anywhere; }
</style>
