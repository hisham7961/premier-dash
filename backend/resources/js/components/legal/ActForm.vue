<script setup>
/*
 * One act that has to be told something first: its fields, sending them, and why it was refused.
 *
 * What was typed stays on screen when the server refuses, with its reasons beneath.
 */
import { watch } from 'vue';
import ActDialog from './ActDialog.vue';
import FormFields from './FormFields.vue';
import { useForm } from '../../composables/useForm.js';

const props = defineProps({
    open: { type: Boolean, default: false },
    title: { type: String, required: true },
    action: { type: String, required: true },
    body: { type: String, default: null },
    /** What it is done to, and a quiet line under it, as `ActDialog` says them. */
    about: { type: [String, Array], default: null },
    note: { type: String, default: null },
    size: { type: String, default: 'md' },
    danger: { type: Boolean, default: false },
    /** Fields as `lib/formFields.js` describes them. One that depends on another says so with `when`. */
    fields: { type: Array, default: () => [] },
    /** What is already known, by key. */
    held: { type: Object, default: () => ({}) },
    /** `(body) => Promise`: the request. */
    send: { type: Function, required: true },
    /** One line said once it is done, or `(answer) => line` where not every answer means that it is. */
    said: { type: [String, Function], default: null },
});
const emit = defineEmits(['close', 'done', 'typed']);

const { values, errors, busy, refusals, changed, open: begin, submit } = useForm(props);

watch(() => props.open, (open) => { if (open) begin(); }, { immediate: true });

// For whoever offers something that depends on what has been filled in so far.
watch(values, (now) => emit('typed', now), { deep: true });

async function done() {
    const sent = await submit();
    if (sent === null) return;

    emit('done', sent.answer);
    emit('close');
}
</script>

<template>
  <ActDialog :open="open" :title="title" :action="action" :body="body" :about="about" :note="note" :size="size" :danger="danger" :busy="busy" :refusals="refusals" :holds="changed()" @close="emit('close')" @done="done">
    <slot :values="values" />
    <!-- What an answer is worked out from stands beside the boxes it goes into, and stays there while they are filled. -->
    <div v-if="$slots.beside" class="bench">
      <FormFields v-if="open" v-model="values" :fields="fields" :errors="errors" />
      <aside><slot name="beside" /></aside>
    </div>
    <!-- An act that asks nothing has no form: the dialog is its name, what it does, and the two ways out. -->
    <FormFields v-else-if="open && fields.length > 0" v-model="values" :fields="fields" :errors="errors" />
    <slot name="after" :values="values" />
    <template v-if="$slots.aside" #aside><slot name="aside" /></template>
  </ActDialog>
</template>

<style scoped>
.bench { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5); align-items: start; }
.bench > * { min-width: 0; }
@media (min-width: 1000px) {
    .bench { grid-template-columns: minmax(0, 7fr) minmax(0, 5fr); }
    .bench > aside { position: sticky; inset-block-start: var(--space-7); max-block-size: 64dvh; overflow-y: auto; }
}
</style>
