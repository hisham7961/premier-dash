<script setup>
/*
 * The clocks an entry started, one for each country it reaches.
 *
 * A date is only ever the one an approved rule gives. A country without such a rule is listed with
 * that as its answer, because no date is not the same as nothing to do.
 */
import DateDue from './DateDue.vue';
import { useI18n } from '../../../i18n/index.js';
import { said } from '../../../lib/compliance.js';
import { formatDateTime } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';

defineProps({
    deadlines: { type: Array, required: true },
    settled: { type: Boolean, default: false },
});

const { t, locale } = useI18n();
</script>

<template>
  <ul class="clocks">
    <li v-for="(one, index) in deadlines" :key="index">
      <span class="clocks__place">{{ one.jurisdiction ? said(one.jurisdiction, locale, 'name') : t('legal.compliance.notRecorded') }}</span>
      <span v-if="one.due_on" class="clocks__when">
        <DateDue :on="one.due_on" :settled="settled" />
        <span class="quiet">{{ isolateFigures(t('legal.compliance.deadline.from', { moment: formatDateTime(one.counted_from, locale) })) }}</span>
        <span v-if="one.rule" class="quiet"><bdi>{{ said(one.rule, locale, 'title') }}</bdi></span>
      </span>
      <span v-else class="clocks__when quiet">{{ said(one, locale, 'because') || t('legal.compliance.deadline.none') }}</span>
    </li>
  </ul>
</template>

<style scoped>
.clocks { margin: 0; padding: 0; list-style: none; border-block: 1px solid var(--border); }
.clocks li { display: grid; gap: var(--space-1) var(--space-4); padding: var(--space-3) var(--space-1); }
.clocks li + li { border-block-start: 1px solid var(--border); }
.clocks__place { font-size: var(--type-2); font-weight: 500; color: var(--text); }
.clocks__when { display: grid; gap: var(--space-1); font-size: var(--type-2); }
.quiet { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
@media (min-width: 700px) { .clocks li { grid-template-columns: 14rem minmax(0, 1fr); } }
</style>
