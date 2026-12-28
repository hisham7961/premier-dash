<script setup>
/*
 * Any number of things from a list too long to tick, or in the reader's own words.
 *
 * What is chosen stands above the box, each with its own way out. A word still in the box when the
 * reader moves on is taken: the save button is where they go next, and it would have been lost.
 */
import { computed, ref, useId } from 'vue';
import { nameIn } from '../../lib/legalRisk.js';
import { useI18n } from '../../i18n/index.js';
import UiIcon from '../UiIcon.vue';

const props = defineProps({
    id: { type: String, required: true },
    /**
     * `[{ value, label, group? }]`: everything there is, or only what is suggested when words are
     * `free`. Options with a `group` stand together under its name.
     */
    options: { type: Array, default: () => [] },
    free: { type: Boolean, default: false },
});
const chosen = defineModel({ type: Array, required: true });

const { t } = useI18n();
const list = useId();
const typed = ref('');

const left = computed(() => props.options.filter(({ value }) => !chosen.value.includes(value)));
const groups = computed(() => [...new Set(left.value.map(({ group }) => group ?? null))]
    .map((name) => ({ name, options: left.value.filter(({ group }) => (group ?? null) === name) })));
const named = (value) => props.options.find((one) => one.value === value)?.label ?? value;

function take(value) {
    if (value !== '' && !chosen.value.includes(value)) chosen.value = [...chosen.value, value];
}

function takeWords() {
    for (const word of typed.value.split(/[,\u060c\n]/).map((one) => one.trim())) {
        take(props.options.find(({ label }) => label.toLowerCase() === word.toLowerCase())?.value ?? word);
    }
    typed.value = '';
}

function choose(event) {
    const [picked] = left.value.filter(({ value }) => String(value) === event.target.value);
    if (picked) take(picked.value);
    event.target.value = '';
}

const drop = (value) => { chosen.value = chosen.value.filter((one) => one !== value); };
</script>

<template>
  <div class="pick">
    <ul v-if="chosen.length > 0" class="pick__chosen">
      <li v-for="value in chosen" :key="value" class="pick__one">
        <bdi>{{ named(value) }}</bdi>
        <button type="button" class="pick__drop" :aria-label="t('legal.form.remove', { name: nameIn(String(named(value))) })" @click="drop(value)">
          <UiIcon name="close" :size="14" />
        </button>
      </li>
    </ul>
    <template v-if="free">
      <input :id="id" v-model="typed" type="text" :dir="typed === '' ? null : 'auto'" autocomplete="off" class="pick__box" :list="list" :placeholder="t('legal.form.addWord')" @change="takeWords" @keydown.enter.prevent="takeWords" />
      <datalist :id="list"><option v-for="one in left" :key="one.value" :value="one.label" /></datalist>
    </template>
    <select v-else :id="id" class="pick__box" @change="choose">
      <option value="">{{ t(chosen.length > 0 ? 'legal.form.addAnother' : 'legal.frame.choose') }}</option>
      <template v-for="group in groups" :key="group.name ?? ''">
        <optgroup v-if="group.name" :label="group.name"><option v-for="one in group.options" :key="one.value" :value="one.value">{{ one.label }}</option></optgroup>
        <template v-else><option v-for="one in group.options" :key="one.value" :value="one.value">{{ one.label }}</option></template>
      </template>
    </select>
  </div>
</template>

<style scoped>
.pick { display: grid; gap: var(--space-2); min-width: 0; }
.pick__chosen { display: flex; flex-wrap: wrap; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.pick__one {
    display: inline-flex;
    align-items: center;
    max-width: 100%;
    min-height: 40px;
    padding-inline-start: var(--space-4);
    border-radius: var(--corner-pill);
    background: var(--control-lit);
    box-shadow: var(--pebble-lit);
    font-weight: 500;
    font-size: var(--type-1);
    line-height: var(--leading-body);
    color: var(--text);
}
.pick__one bdi { overflow-wrap: anywhere; }
.pick__drop {
    flex: none;
    display: grid;
    place-items: center;
    width: 40px;
    height: 40px;
    border: 0;
    border-radius: var(--corner-pill);
    background: none;
    color: var(--text-2);
    font: inherit;
    font-size: var(--type-3);
    cursor: pointer;
}
.pick__drop:hover { background: var(--tile); color: var(--text); }
.pick__box {
    width: 100%;
    min-height: 46px;
    padding: 0 var(--space-4);
    border: 1px solid var(--well-rim);
    border-radius: var(--corner-inner);
    background: var(--well);
    box-shadow: var(--well-shade);
    color: var(--text);
    font: inherit;
}
.pick__box:focus-visible { outline: 1px solid var(--reached); outline-offset: 0; border-color: var(--reached); box-shadow: var(--halo); }
.pick__box::placeholder { color: var(--text-3); }
</style>
