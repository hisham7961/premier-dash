<script setup>
/*
 * What has already been asked for about a finding, how far whoever has it has got, and once it is
 * done what was done and the paper that shows it.
 */
import HandOn from '../work/HandOn.vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';
import { formatDate } from '../../../lib/format.js';
import { titleOf } from '../../../lib/legalWords.js';

defineProps({
    requests: { type: Array, required: true },
    /** The legal entity whose papers can show the work was done. */
    entity: { type: Number, default: null },
});
defineEmits(['finish', 'changed']);

const { t, locale } = useI18n();
const TONES = { open: 'neutral', in_progress: 'info', blocked: 'warning', done: 'positive', cancelled: 'neutral' };

const date = (value) => formatDate(value, locale.value);
const by = (name, when) => isolateFigures(t('legal.audit.finding.saidBy', { name: name ?? '—', when: date(when) }));

/** Who has it and by when, or who finished it. */
const where = (task) => (task.completed_at
    ? [by(task.completed_by, task.completed_at)]
    : [
        task.assigned_to ?? t('legal.audit.finding.nobodyYet'),
        task.target_on && isolateFigures(t('legal.audit.finding.due', { date: date(task.target_on) })),
    ].filter(Boolean));
</script>

<template>
  <ul class="asked">
    <li v-for="request in requests" :key="request.id">
      <p class="asked__note"><bdi>{{ request.withheld ? t('legal.audit.finding.wordsWithheld') : request.note }}</bdi></p>
      <p class="asked__by">{{ by(request.requested_by, request.requested_at) }}</p>
      <template v-if="request.task">
        <p class="asked__task">
          <StatusChip :tone="TONES[request.task.state]" :label="t(`legal.audit.task.${request.task.state}`)" />
          <span v-for="said in where(request.task)" :key="said"><bdi>{{ said }}</bdi></span>
        </p>
        <p v-if="request.task.completion_note || request.task.completion_note_withheld" class="asked__note">
          <bdi>{{ request.task.completion_note ?? t('legal.audit.finding.wordsWithheld') }}</bdi>
        </p>
        <p v-if="request.task.completion_document" class="asked__paper">
          {{ t('legal.audit.finding.shownWith') }}
          <router-link :to="{ name: 'legal.document', params: { document: request.task.completion_document.id }, query: { entity } }">
            <bdi>{{ titleOf(request.task.completion_document, locale) ?? t('legal.document.nameWithheld') }}</bdi>
          </router-link>
        </p>
        <div v-if="request.task.may_finish || request.task.hand_on" class="asked__acts">
          <UiButton v-if="request.task.may_finish" size="sm" @click="$emit('finish', request.task)">{{ t('legal.audit.finding.finish') }}</UiButton>
          <HandOn :work="request.task.hand_on" :title="request.withheld ? null : request.note" @done="$emit('changed')" />
        </div>
      </template>
    </li>
  </ul>
</template>

<style scoped>
.asked { margin: 0; padding: 0; list-style: none; }
.asked li { padding-block: var(--space-3); border-block-end: 1px solid var(--border); }
.asked li:first-child { padding-block-start: 0; }
.asked li:last-child { padding-block-end: 0; border-block-end: 0; }
.asked p { margin: 0; line-height: var(--leading-body); }
.asked__note { font-size: var(--type-1); color: var(--text); overflow-wrap: anywhere; white-space: pre-line; }
.asked__by, .asked__paper { font-size: var(--type-1); color: var(--text-muted); }
.asked__task { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); margin-block-start: var(--space-2); font-size: var(--type-1); color: var(--text-muted); }
.asked__paper a { font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; overflow-wrap: anywhere; }
.asked__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: var(--space-2); }
</style>
