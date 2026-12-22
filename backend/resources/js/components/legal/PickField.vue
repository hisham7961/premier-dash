<script setup>
/*
 * One record chosen by name from a list too long for a menu: the server is asked as the reader types.
 */
import { computed, onBeforeUnmount, ref } from 'vue';
import UiButton from '../UiButton.vue';
import UiInput from '../UiInput.vue';
import { UNCHOSEN } from '../../lib/formFields.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    id: { type: String, required: true },
    /** `async (words) => [{ value, label, note? }]` */
    search: { type: Function, required: true },
    /** What it may open with, by name: `[{ value, label }]`. */
    known: { type: Array, default: () => [] },
});
const picked = defineModel({ type: [String, Number, Symbol], default: '' });

const { t } = useI18n();
const typed = ref('');
/** What was found, null before anything is asked and false when the asking failed. */
const found = ref(null);
const chosen = ref(null);
let timer = null;
let asked = 0;

const isPicked = computed(() => !['', null, UNCHOSEN].includes(picked.value));
const name = computed(() => chosen.value?.label ?? props.known.find((one) => one.value === picked.value)?.label ?? String(picked.value));

function type(words) {
    typed.value = words;
    picked.value = words.trim() === '' ? '' : UNCHOSEN;
    clearTimeout(timer);
    const mine = ++asked;
    if (words.trim() === '') { found.value = null; return; }

    timer = setTimeout(async () => {
        const rows = await props.search(words.trim()).catch(() => false);
        if (mine === asked) found.value = rows;
    }, 250);
}

function choose(row) {
    chosen.value = row;
    found.value = null;
    typed.value = '';
    picked.value = row.value;
}

function letGo() {
    chosen.value = null;
    picked.value = '';
}

onBeforeUnmount(() => clearTimeout(timer));
</script>

<template>
  <div v-if="isPicked" class="picked">
    <bdi class="picked__name">{{ name }}</bdi>
    <UiButton size="sm" variant="ghost" @click="letGo">{{ t('legal.form.change') }}</UiButton>
  </div>
  <div v-else>
    <UiInput :id="id" :model-value="typed" type="search" autocomplete="off" :placeholder="t('legal.form.typeToSearch')" @update:model-value="type" @keydown.enter.prevent />
    <p v-if="found === false" class="found__none" role="alert">{{ t('states.errorBody') }}</p>
    <ul v-else-if="found !== null" class="found">
      <li v-if="found.length === 0" class="found__none">{{ t('table.noResults') }}</li>
      <li v-for="row in found" :key="row.value">
        <button type="button" class="found__one" @click="choose(row)">
          <bdi>{{ row.label }}</bdi>
          <bdi v-if="row.note" class="found__note">{{ row.note }}</bdi>
        </button>
      </li>
    </ul>
  </div>
</template>

<style scoped>
.picked {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    min-height: 38px;
    padding-inline: 12px 4px;
    border: 1px solid var(--border-control);
    border-radius: var(--radius-md);
}
.picked__name { min-width: 0; overflow-wrap: anywhere; font-weight: 600; font-size: 14px; }
.found {
    max-height: 224px;
    margin: 6px 0 0;
    padding: 4px;
    overflow-y: auto;
    list-style: none;
    border: 1px solid var(--border);
    border-radius: var(--radius-md);
}
.found__one {
    display: flex;
    flex-wrap: wrap;
    justify-content: space-between;
    gap: 2px 12px;
    width: 100%;
    min-height: 40px;
    padding: 8px 10px;
    border: 0;
    border-radius: var(--radius-sm);
    background: transparent;
    color: var(--text);
    font: inherit;
    font-size: 14px;
    text-align: start;
    cursor: pointer;
}
.found__one:hover { background: var(--surface-sunken); }
.found__note { font-size: 12.5px; color: var(--text-muted); }
.found__none { margin: 0; padding: 10px; font-size: 13.5px; color: var(--text-muted); }
</style>
