<script setup>
/*
 * The work about the thing a page shows: who was asked and by when, and whether it was done.
 *
 * Whoever runs the work gives it to somebody else from here. It is finished where it always was,
 * by whoever has it.
 */
import HandOn from './HandOn.vue';
import StatusChip from '../../StatusChip.vue';
import { isolateFigures } from '../../figureText.js';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { inOneLine, said } from '../../../lib/legalDuty.js';
import { WORK_TONES } from '../../../lib/legalWork.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    /** Rows of `work` as the server sends them with a record, what is still to do first. */
    work: { type: Array, required: true },
    /** What has to be done is plain from where it stands, so it is not said again. */
    bare: { type: Boolean, default: false },
});
defineEmits(['changed']);

const { t, locale } = useI18n();
const day = (value) => formatDate(value, locale.value);

/** By when, and who asked. */
const asked = (row) => inOneLine([
    row.target_on && row.state.code !== 'done' && t('legal.duty.work.by', { date: day(row.target_on) }),
    row.asked_by && t('legal.workOn.askedBy', { name: asWritten(row.asked_by), date: day(row.asked_at) }),
], locale.value);
const done = (row) => (row.done_by
    ? t('legal.workOn.doneBy', { name: asWritten(row.done_by), date: day(row.done_at) })
    : t('legal.workOn.doneOn', { date: day(row.done_at) }));
</script>

<template>
  <ul class="works">
    <li v-for="row in work" :key="row.id" class="works__one">
      <p class="works__who">
        <bdi>{{ row.holder ?? t('legal.duty.work.unheld') }}</bdi>
        <StatusChip :tone="WORK_TONES[row.state.code] ?? 'neutral'" :label="said(row.state, locale)" />
      </p>
      <p v-if="!bare" class="works__line">{{ said(row.what, locale) }}</p>
      <p v-if="asked(row)" class="works__line">{{ isolateFigures(asked(row)) }}</p>
      <p v-if="row.detail" class="works__said"><bdi>{{ row.detail }}</bdi></p>
      <p v-if="row.stopped_because" class="works__said">{{ t('legal.inbox.stopped', { reason: asWritten(row.stopped_because) }) }}</p>
      <p v-if="row.done_at" class="works__line">{{ isolateFigures(done(row)) }}</p>
      <p v-if="row.done_note" class="works__said"><bdi>{{ row.done_note }}</bdi></p>
      <HandOn :work="row.hand_on" :title="row.is_title_withheld ? null : said(row.title, locale)" @done="$emit('changed')" />
    </li>
  </ul>
</template>

<style scoped>
.works { margin: 0; padding: 0; list-style: none; }
.works__one { display: grid; justify-items: start; gap: 0; padding: var(--space-3) 0; }
.works p { margin: 0; overflow-wrap: anywhere; }
.works .works__who { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); font-size: var(--type-2); line-height: var(--leading-body); color: var(--text); }
/* Each is a line of its own, whatever word it begins with. */
.works__line::first-letter { text-transform: capitalize; }
.works__line { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.works__said { max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-read); white-space: pre-line; color: var(--text-2); }
/* An act without a ground begins where the words above it begin. */
.works__one > :deep(.hand-on) { margin-inline-start: calc(var(--space-4) * -1); }
</style>
