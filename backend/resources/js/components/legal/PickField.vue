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
/** A record whose name nobody sent is told as one: its number alone reads as if it were the name. */
const name = computed(() => chosen.value?.label ?? props.known.find((one) => one.value === picked.value)?.label ?? t('legal.form.nameNotKnown', { n: String(picked.value) }));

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
    gap: var(--space-2);
    min-height: 46px;
    padding-inline: var(--space-4) var(--space-1);
    border: 1px solid var(--well-rim);
    background: var(--control-lit);
    border-radius: var(--corner-inner);
}
.picked__name { min-width: 0; overflow-wrap: anywhere; font-weight: 500; font-size: var(--type-1); }
.found {
    max-height: 224px;
    margin: var(--space-2) 0 0;
    padding: var(--space-1);
    overflow-y: auto;
    list-style: none;
    background: var(--float);
    border-radius: var(--corner-inner);
    box-shadow: inset 0 0 0 1px var(--line), var(--e2);
}
.found__one {
    display: flex;
    flex-wrap: wrap;
    justify-content: space-between;
    gap: var(--space-1) var(--space-3);
    width: 100%;
    min-height: 44px;
    padding: var(--space-2) var(--space-3);
    border: 0;
    border-radius: var(--space-4);
    background: transparent;
    color: var(--text);
    font: inherit;
    font-size: var(--type-1);
    text-align: start;
    cursor: pointer;
}
.found__one:hover { background: var(--control); }
.found__note { font-size: var(--type-0); color: var(--text-3); }
.found__none { margin: 0; padding: var(--space-3); font-size: var(--type-1); color: var(--text-3); }
/* A name of the other script begins at the edge every other name begins at. */
.found__one bdi { text-align: -webkit-match-parent; text-align: match-parent; }
@media (pointer: coarse) { .picked__name { font-size: var(--type-3); } }
</style>
