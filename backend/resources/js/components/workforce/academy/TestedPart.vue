<script setup>
/* On the page of an employee: what it may do because it passed for it, and the way to its exercises. */
import { computed } from 'vue';
import HoldsNow from './HoldsNow.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import WorkforceRegion from '../WorkforceRegion.vue';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';

const props = defineProps({ one: { type: Object, required: true } });

const { t, locale } = useI18n();
const word = (key) => t(`workforce.academy.employee.${key}`);
const read = useWorkforceResource((ask) => ask(`/academy/employees/${props.one.id}`));
const its = computed(() => read.data.value?.data);
const missing = computed(() => its.value.skills.map(({ skill }) => skill).filter(({ key }) => !its.value.holds.covers.some((covered) => covered.key === key)));
const says = computed(() => [its.value.holds.was_tried ? its.value.trial?.why?.[locale.value] : its.value.holds.why?.[locale.value] ?? word('never')].filter(Boolean));
</script>

<template>
  <WorkforceRegion :title="word('part')" :resource="read">
    <HoldsNow :may="its.holds.covers" :not="missing" :verdict="its.trial?.verdict ?? null" :says="says" />
    <OpenableLink class="way" :to="`/workforce/academy/employees/${one.id}`">{{ word('partOpen') }}</OpenableLink>
  </WorkforceRegion>
</template>

<style scoped>
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); }
</style>
