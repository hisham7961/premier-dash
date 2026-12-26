<script setup>
/* The day something is due on, a day of its office. One that is over says so in words, and not by its colour alone. */
import { isolateFigures } from '../../figureText.js';
import { formatDate } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    on: { type: String, default: null },
    late: { type: Boolean, default: false },
    /** What is said where no day was set. */
    none: { type: String, default: null },
    /** Under a heading that names it already the day stands alone. */
    alone: { type: Boolean, default: false },
});

const { t, locale } = useI18n();
</script>

<template>
  <span v-if="on" class="due" :class="{ 'due--late': late }">{{ alone && !late ? formatDate(on, locale) : isolateFigures(t(late ? 'workforce.parts.order.late' : 'workforce.parts.order.due', { day: formatDate(on, locale) })) }}</span>
  <template v-else>{{ none }}</template>
</template>

<style scoped>
.due--late { color: var(--danger-text); font-weight: 600; }
</style>
