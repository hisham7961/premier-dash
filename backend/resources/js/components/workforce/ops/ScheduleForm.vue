<script setup>
/* The form a page of schedules has open: with another employee chosen it offers other kinds of work. */
import ActForm from '../../legal/ActForm.vue';

const props = defineProps({
    /** What `useScheduleActs` gives. */
    acts: { type: Object, required: true },
});
const { spec, close, done } = props.acts.dialog;
</script>

<template>
  <ActForm
    v-if="spec" open :title="spec.title" :action="spec.action" :body="spec.body" :size="spec.size ?? 'md'" :danger="spec.danger ?? false"
    :fields="spec.fields" :held="spec.held ?? {}" :send="spec.send" :said="spec.said" @typed="acts.typed" @close="close" @done="done"
  />
</template>
