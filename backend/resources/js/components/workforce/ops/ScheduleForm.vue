<script setup>
/* The form a page of schedules has open: with another employee chosen it offers other kinds of work, and over the button it says the sentence the schedule will be. */
import ActForm from '../../legal/ActForm.vue';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** What `useScheduleActs` gives. */
    acts: { type: Object, required: true },
});
const { t } = useI18n();
const { spec, close, done } = props.acts.dialog;
</script>

<template>
  <ActForm
    v-if="spec" open :title="spec.title" :about="spec.about ?? null" :action="spec.action" :body="spec.body" :size="spec.size ?? 'md'" :danger="spec.danger ?? false"
    :fields="spec.fields" :held="spec.held ?? {}" :send="spec.send" :said="spec.said" @typed="acts.typed" @close="close" @done="done"
  >
    <template v-if="spec.says" #after="{ values }"><p class="will" role="status"><template v-if="spec.says(values)"><b>{{ t('workforce.ops.form.willBe') }}</b> {{ isolateFigures(spec.says(values)) }}</template></p></template>
  </ActForm>
</template>

<style scoped>
.will { margin: var(--space-4) 0 0; font-size: var(--type-3); line-height: var(--leading-body); font-weight: var(--weight-name); overflow-wrap: anywhere; }
.will:empty { display: none; }
.will b { display: block; font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-2); }
</style>
