<script setup>
/* The dates of one entry that somebody has to act on, each with what it is. */
import { computed } from 'vue';
import DateDue from './DateDue.vue';
import { useI18n } from '../../../i18n/index.js';
import { said } from '../../../lib/compliance.js';
import { formatDateTime } from '../../../lib/format.js';

const props = defineProps({
    record: { type: Object, required: true },
    /** The register's declaration, which says what it calls each of its dates. */
    kind: { type: Object, required: true },
});

const { t, locale } = useI18n();

const dates = computed(() => [
    ['ends_on', props.record.days_left],
    ['due_on', null],
    ['review_on', null],
].filter(([key]) => props.record[key]).map(([key, days]) => ({
    key, days, on: props.record[key], what: said(props.kind.dates[key], locale.value) || t(`legal.compliance.date.${key}`),
})));
</script>

<template>
  <span class="dates">
    <span v-for="one in dates" :key="one.key" class="dates__one">
      <span class="dates__what">{{ one.what }}</span>
      <DateDue :on="one.on" :days="one.days" :settled="record.standing === 'ended'" />
    </span>
    <span v-if="dates.length === 0 && record.known_at" class="dates__one">
      <span class="dates__what">{{ t('legal.compliance.date.known_at') }}</span>
      <span>{{ formatDateTime(record.known_at, locale) }}</span>
    </span>
    <span v-else-if="dates.length === 0" class="dates__what">{{ t('legal.compliance.date.none') }}</span>
  </span>
</template>

<style scoped>
.dates { display: grid; gap: var(--space-1); }
.dates__one { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-2); }
.dates__what { font-size: var(--type-1); color: var(--text-muted); }
</style>
