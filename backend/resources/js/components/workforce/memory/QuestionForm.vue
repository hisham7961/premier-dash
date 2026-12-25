<script setup>
/* A question put to the memory: what it is about and, in the slot, whatever else the part asks. It is asked when it is sent, and not at every letter, for each time is written into the log. */
import { ref, watch } from 'vue';
import UiButton from '../../UiButton.vue';
import UiField from '../../UiField.vue';
import UiInput from '../../UiInput.vue';

const props = defineProps({
    id: { type: String, required: true },
    about: { type: String, default: '' },
    label: { type: String, required: true },
    /** What might stand there, inside the empty box. */
    example: { type: String, default: null },
    action: { type: String, required: true },
    busy: { type: Boolean, default: false },
});
const emit = defineEmits(['ask']);

const words = ref(props.about);
watch(() => props.about, (now) => { words.value = now; });
const send = () => { if (words.value.trim() !== '') emit('ask', words.value.trim()); };
</script>

<template>
  <form class="question" @submit.prevent="send">
    <UiField class="question__about" :label="label" :for-id="id"><UiInput :id="id" :placeholder="example" v-model="words" type="search" maxlength="300" autocomplete="off" /></UiField>
    <slot />
    <UiButton class="question__ask" type="submit" variant="primary" :loading="busy">{{ action }}</UiButton>
  </form>
</template>

<style scoped>
.question { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 12px; padding: 16px; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-md); }
.question > * { flex: 0 1 200px; min-width: 0; }
.question > .question__about { flex: 1 1 280px; }
.question > .question__ask { flex: none; }
@media (max-width: 720px) { .question > *, .question > .question__about, .question > .question__ask { flex: 1 1 100%; } }
</style>
