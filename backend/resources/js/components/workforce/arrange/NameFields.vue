<script setup>
/* A name in both languages, taken when the field is left. Emptied, a room is called after its department again. */
import { ref, useId, watch } from 'vue';
import UiField from '../../UiField.vue';
import UiInput from '../../UiInput.vue';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ thing: { type: Object, required: true } });
const emit = defineEmits(['name']);

const { t } = useI18n();
const id = useId();
const LONG = 80;
/** What was typed here goes before what the server called it. A room nobody named shows its name as a hint alone. */
const heldBy = ({ names, named, label, label_ar: labelAr }) => (names ? { en: names.en ?? '', ar: names.ar ?? '' } : named === false ? { en: '', ar: '' } : { en: label ?? '', ar: labelAr ?? '' });
const typed = ref(heldBy(props.thing));
/** What stood in the fields before anybody typed, and the one that is being typed in: neither that one nor a text not taken yet is changed from outside. */
let was = heldBy(props.thing);
const at = ref(null);
function fresh() {
    const now = heldBy(props.thing);
    for (const key of ['en', 'ar']) if (key !== at.value && typed.value[key] === was[key]) { typed.value[key] = now[key]; was[key] = now[key]; }
}
watch(() => props.thing.id, () => { was = heldBy(props.thing); typed.value = heldBy(props.thing); });
watch(() => Object.values(heldBy(props.thing)).join('\n'), fresh);
const leaves = () => { at.value = null; fresh(); };

function done() {
    const [now, held] = [{ en: typed.value.en.trim().slice(0, LONG), ar: typed.value.ar.trim().slice(0, LONG) }, heldBy(props.thing)];
    typed.value = { ...now };
    was = { ...now };
    if (now.en !== held.en || now.ar !== held.ar) emit('name', now);
}
</script>

<template>
  <div class="names">
    <UiField :label="t('workforce.arrange.panel.nameAr')" :for-id="`${id}-ar`"><UiInput :id="`${id}-ar`" v-model="typed.ar" dir="rtl" :placeholder="thing.label_ar" @focus="at = 'ar'" @blur="leaves" @change="done" @keydown.enter.prevent="done" /></UiField>
    <UiField :label="t('workforce.arrange.panel.nameEn')" :for-id="`${id}-en`"><UiInput :id="`${id}-en`" v-model="typed.en" dir="ltr" :placeholder="thing.label" @focus="at = 'en'" @blur="leaves" @change="done" @keydown.enter.prevent="done" /></UiField>
  </div>
</template>

<style scoped>
.names { display: grid; gap: var(--space-2); }
</style>
