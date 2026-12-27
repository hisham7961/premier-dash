<script setup>
/* Who is asked into a meeting: colleagues, and AI employees with what each has to find out for it. Nobody from outside is in the list. */
import { computed } from 'vue';
import ChooseWho from '../shared/ChooseWho.vue';
import UiField from '../../UiField.vue';
import UiTextArea from '../../UiTextArea.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { isAnEmployee } from '../../../lib/workforce/talk.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ people: { type: Array, required: true } });
/** The ids of whoever is chosen, `d12` and `u7`. */
const who = defineModel({ type: Array, required: true });
/** What each employee has to find out, by its id. */
const asked = defineModel('asked', { type: Object, required: true });

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.talk.call.${key}`, values);
const employees = computed(() => props.people.filter(({ id }) => isAnEmployee(id) && who.value.includes(id)));
</script>

<template>
  <ChooseWho v-model="who" several :legend="word('whoLegend')" :people="people" />
  <div v-if="employees.length > 0" class="asked">
    <UiField v-for="(one, i) in employees" :key="one.id" :label="word('findOut', { name: asWritten(inLocale(one, 'name', locale)) })" :hint="i === 0 ? word('findOutHint') : null" :for-id="`asked-${one.id}`">
      <UiTextArea :id="`asked-${one.id}`" :rows="2" :model-value="asked[one.id] ?? ''" @update:model-value="(words) => { asked = { ...asked, [one.id]: words }; }" />
    </UiField>
  </div>
</template>

<style scoped>
.asked { display: grid; gap: var(--space-3); }
</style>
