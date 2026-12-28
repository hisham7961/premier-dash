<script setup>
/*
 * Choose how somebody looks in the office: a face, and the colours they wear there. The faces and the colours are
 * those of `resources/office/cast.json`, which the server and the engine of the picture read as well.
 */
import { computed, useId } from 'vue';
import cast from '../../../../office/cast.json' with { type: 'json' };
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import WhoFace from './WhoFace.vue';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    legend: { type: String, required: true },
    /** `ai`, or `human` for a colleague who chooses for themselves. */
    being: { type: String, default: 'ai' },
});
/** `{ cast, cloth, accent }`, or null where nobody has chosen. */
const look = defineModel({ type: Object, default: null });

const { t } = useI18n();
const word = (key, values) => t(`workforce.parts.look.${key}`, values);
const id = useId();
const faces = Object.entries(cast.cast).map(([key, { usual, dress, shape }], at) => ({ key, usual, n: String(at + 1), says: word('face', { n: at + 1, shape: word(`shapes.${shape}`), dress: word(`dress.${dress}`) }) }));
const colours = (list) => list.map((value) => ({ value, label: word(`colours.${value}`) }));
const [cloths, accents] = [colours(cast.cloths), colours(cast.accents)];
const chosen = computed(() => look.value?.cast ?? null);

/** Somebody else begins in what suits them. */
const choose = ({ key, usual: [cloth, accent] }) => { look.value = { cast: key, cloth, accent }; };
</script>

<template>
  <fieldset class="look">
    <legend>{{ legend }}</legend>
    <div class="look__faces">
      <label v-for="one in faces" :key="one.key" class="look__one">
        <input type="radio" class="sr-only" :name="id" :value="one.key" :checked="one.key === chosen" @change="choose(one)" />
        <WhoFace :who="{ being, look: { cast: one.key }, name: one.n }" :size="60" pictured />
        <span class="sr-only">{{ one.says }}</span>
      </label>
    </div>
    <div v-if="chosen" class="look__wear">
      <UiField :label="word('cloth')" :for-id="`${id}-cloth`"><UiSelect :id="`${id}-cloth`" :model-value="look.cloth" :options="cloths" @update:model-value="(cloth) => { look = { ...look, cloth }; }" /></UiField>
      <UiField :label="word('accent')" :for-id="`${id}-accent`"><UiSelect :id="`${id}-accent`" :model-value="look.accent" :options="accents" @update:model-value="(accent) => { look = { ...look, accent }; }" /></UiField>
    </div>
  </fieldset>
</template>

<style scoped>
.look { margin: 0; padding: 0; border: 0; min-width: 0; }
legend { padding: 0; margin-block-end: var(--space-2); font-weight: 500; }
.look__faces { display: grid; grid-template-columns: repeat(auto-fill, minmax(76px, 1fr)); gap: var(--space-2); }
.look__one { display: grid; place-items: center; padding: var(--space-2); border: 1px solid transparent; border-radius: var(--radius-md); cursor: pointer; }
.look__one:hover { background: var(--surface-sunken); }
.look__one:has(input:checked) { border-color: var(--brand-ink); background: var(--brand-50); }
.look__one:has(input:focus-visible) { outline: 2px solid var(--brand-ink); outline-offset: 2px; }
.look__wear { display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: var(--space-3); margin-block-start: var(--space-3); }
</style>
