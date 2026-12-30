<script setup>
/* A question put to the memory: what it is about and, in the slot, whatever else the part asks. It is asked when it is sent, and not at every letter, for each time is written into the log. */
import { ref, watch } from 'vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import UiField from '../../UiField.vue';
import UiInput from '../../UiInput.vue';

const props = defineProps({
    id: { type: String, required: true },
    /** What the part is called, and in a sentence what is answered. */
    title: { type: String, required: true },
    says: { type: String, default: null },
    /** What one might ask about: a press asks it. */
    subjects: { type: Array, default: () => [] },
    /** What stands over them. */
    begin: { type: String, default: null },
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
  <Tile rank="lead" :title="title">
  <p v-if="says" class="says">{{ says }}</p>
  <form class="question" @submit.prevent="send">
    <UiField class="question__about" :label="label" :for-id="id"><UiInput :id="id" :placeholder="example" v-model="words" type="search" maxlength="300" autocomplete="off" /></UiField>
    <slot />
    <UiButton class="question__ask" type="submit" variant="primary" :loading="busy">{{ action }}</UiButton>
  </form>
  <div v-if="begin" class="begin">
    <p>{{ begin }}</p>
    <ul v-if="subjects.length > 0"><li v-for="one in subjects" :key="one"><UiButton size="sm" @click="emit('ask', one)"><bdi>{{ one }}</bdi></UiButton></li></ul>
  </div>
  </Tile>
</template>

<style scoped>
.says { margin: 0 0 var(--space-4); max-width: 78ch; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.begin { display: grid; gap: var(--space-2); margin-block-start: var(--space-5); }
.begin p { margin: 0; font-size: var(--type-3); line-height: var(--leading-head); font-weight: var(--weight-name); }
.begin ul { display: flex; flex-wrap: wrap; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.question { display: flex; flex-wrap: wrap; align-items: flex-end; gap: var(--space-3); padding: 0; }
.question > * { flex: 0 1 200px; min-width: 0; }
.question > .question__about { flex: 1 1 280px; }
.question > .question__ask { flex: none; }
@media (max-width: 720px) { .question > *, .question > .question__about, .question > .question__ask { flex: 1 1 100%; } }
</style>
