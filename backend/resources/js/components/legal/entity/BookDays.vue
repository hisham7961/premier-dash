<script setup>
/* The two boxes that say over which days a company's own books are read, and why some days are not taken. */
import UiField from '../../UiField.vue';
import UiInput from '../../UiInput.vue';
import { today } from '../../../lib/legalRisk.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** Tells its boxes from those of another list on the same page. */
    name: { type: String, required: true },
    /** From `useBookDays()`. */
    days: { type: Object, required: true },
    /** What is read stands at the end of one day, so there is no first one to choose. */
    atTheEnd: { type: Boolean, default: false },
});

const { t } = useI18n();

/** A first day that is not on the page is not held against the last one: the server finds it again. */
const until = (to) => to && props.days.choose(props.atTheEnd ? { from: undefined, to } : { to });
</script>

<template>
  <div class="days">
    <UiField v-if="!atTheEnd" :label="t('legal.books.days.from')" :for-id="`${name}-from`">
      <UiInput :id="`${name}-from`" type="date" :max="today()" :model-value="days.days().from" @change="$event.target.value && days.choose({ from: $event.target.value })" />
    </UiField>
    <UiField :label="t(atTheEnd ? 'legal.books.days.atTheEnd' : 'legal.books.days.to')" :for-id="`${name}-to`">
      <UiInput :id="`${name}-to`" type="date" :max="today()" :model-value="days.days().to" @change="until($event.target.value)" />
    </UiField>
    <p v-for="why in days.refused.value" :key="why" class="days__why" role="alert">{{ why }}</p>
  </div>
</template>

<style scoped>
.days { display: flex; flex-wrap: wrap; gap: var(--space-3) var(--space-3); }
.days > * { flex: 0 1 11rem; }
@media (max-width: 899px) { .days > :not(.days__why) { flex: 1 1 9rem; min-width: 0; } }
.days__why { flex-basis: 100%; margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--danger-text); }
</style>
