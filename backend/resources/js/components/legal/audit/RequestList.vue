<script setup>
/* What has already been asked for about a finding, and how far whoever has it has got. */
import StatusChip from '../../StatusChip.vue';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';
import { formatDate } from '../../../lib/format.js';

defineProps({ requests: { type: Array, required: true } });

const { t, locale } = useI18n();
const TONES = { open: 'neutral', in_progress: 'info', blocked: 'warning', done: 'positive', cancelled: 'neutral' };

const where = (task) => [
    task.assigned_to ?? t('legal.audit.finding.nobodyYet'),
    task.target_on && isolateFigures(t('legal.audit.finding.due', { date: formatDate(task.target_on, locale.value) })),
].filter(Boolean);
</script>

<template>
  <ul class="asked">
    <li v-for="request in requests" :key="request.id">
      <p class="asked__note"><bdi>{{ request.withheld ? t('legal.audit.finding.wordsWithheld') : request.note }}</bdi></p>
      <p class="asked__by">
        {{ isolateFigures(t('legal.audit.finding.saidBy', { name: request.requested_by ?? '—', when: formatDate(request.requested_at, locale) })) }}
      </p>
      <p v-if="request.task" class="asked__task">
        <StatusChip :tone="TONES[request.task.state]" :label="t(`legal.audit.task.${request.task.state}`)" />
        <span v-for="said in where(request.task)" :key="said"><bdi>{{ said }}</bdi></span>
      </p>
    </li>
  </ul>
</template>

<style scoped>
.asked { margin: 0; padding: 0; list-style: none; }
.asked li { padding-block: 12px; border-block-end: 1px solid var(--border); }
.asked li:first-child { padding-block-start: 0; }
.asked li:last-child { padding-block-end: 0; border-block-end: 0; }
.asked p { margin: 0; line-height: 1.7; }
.asked__note { font-size: 14px; color: var(--text); overflow-wrap: anywhere; white-space: pre-line; }
.asked__by { font-size: 13px; color: var(--text-muted); }
.asked__task { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 12px; margin-block-start: 6px; font-size: 13px; color: var(--text-muted); }
</style>
