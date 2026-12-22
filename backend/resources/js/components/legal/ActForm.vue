<script setup>
/*
 * One act that has to be told something first: its fields, sending them, and why it was refused.
 *
 * What was typed stays on screen when the server refuses, with its reasons beneath.
 */
import { ref, watch } from 'vue';
import ActDialog from './ActDialog.vue';
import FormFields from './FormFields.vue';
import { useAct } from '../../composables/useAct.js';
import { formatList } from '../../lib/format.js';
import { openWith, sendable, stillNeeded } from '../../lib/formFields.js';
import { useI18n } from '../../i18n/index.js';
import { useUiStore } from '../../stores/ui.js';

const props = defineProps({
    open: { type: Boolean, default: false },
    title: { type: String, required: true },
    action: { type: String, required: true },
    body: { type: String, default: null },
    size: { type: String, default: 'md' },
    danger: { type: Boolean, default: false },
    /** Fields as `lib/formFields.js` describes them. One that depends on another says so with `when`. */
    fields: { type: Array, default: () => [] },
    /** What is already known, by key. */
    held: { type: Object, default: () => ({}) },
    /** `(body) => Promise`: the request. */
    send: { type: Function, required: true },
    /** One line said once it is done. */
    said: { type: String, default: null },
});
const emit = defineEmits(['close', 'done', 'typed']);

const { t, locale } = useI18n();
const values = ref({});
const { busy, refusals, run, forget } = useAct();

watch(() => props.open, (open) => {
    if (!open) return;
    forget();
    values.value = openWith(props.fields, props.held);
}, { immediate: true });

// For whoever offers something that depends on what has been filled in so far.
watch(values, (now) => emit('typed', now), { deep: true });

async function submit() {
    const needed = stillNeeded(props.fields, values.value);
    if (needed.length > 0) {
        refusals.value = [t('legal.form.needed', { fields: formatList(needed, locale.value) })];

        return;
    }

    let answer = null;
    const done = await run(async () => { answer = await props.send(sendable(props.fields, values.value, props.held)); });
    if (!done) return;

    if (props.said) useUiStore().toast(props.said, 'success');
    emit('done', answer);
    emit('close');
}
</script>

<template>
  <ActDialog :open="open" :title="title" :action="action" :body="body" :size="size" :danger="danger" :busy="busy" :refusals="refusals" @close="emit('close')" @done="submit">
    <slot :values="values" />
    <FormFields v-if="open" v-model="values" :fields="fields" />
    <slot name="after" :values="values" />
  </ActDialog>
</template>
