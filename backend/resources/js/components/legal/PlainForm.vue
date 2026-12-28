<script setup>
/* A form on the page itself, for a step that is nothing but the form. `ActForm` is the same in a dialog. */
import { watch } from 'vue';
import FormFields from './FormFields.vue';
import RefusalNote from './RefusalNote.vue';
import UiButton from '../UiButton.vue';
import { useForm } from '../../composables/useForm.js';

const props = defineProps({
    action: { type: String, required: true },
    /** Fields as `lib/formFields.js` describes them. */
    fields: { type: Array, required: true },
    held: { type: Object, default: () => ({}) },
    /** `(body) => Promise`: the request. */
    send: { type: Function, required: true },
    said: { type: String, default: null },
    /** The question the form belongs to. When it changes the boxes open afresh. */
    about: { type: [String, Number], default: null },
});
const emit = defineEmits(['done']);

const { values, errors, busy, refusals, changed, open, submit } = useForm(props);
// The page asks before somebody leaves with something typed (`composables/useUnsaved.js`).
defineExpose({ changed });

watch(() => props.about, open, { immediate: true });

async function done() {
    const sent = await submit();
    if (sent !== null) emit('done', sent.answer);
}
</script>

<template>
  <form class="plain" @submit.prevent="done">
    <slot :values="values" />
    <FormFields v-model="values" :fields="fields" :errors="errors" />
    <RefusalNote :reasons="refusals" />
    <slot name="before-sending" />
    <div class="plain__foot">
      <UiButton type="submit" variant="primary" :loading="busy">{{ action }}</UiButton>
      <slot name="aside" />
    </div>
  </form>
</template>

<style scoped>
.plain { display: grid; gap: var(--space-4); max-width: 46rem; }
.plain__foot { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); }
</style>
