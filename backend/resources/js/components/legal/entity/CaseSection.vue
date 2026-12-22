<script setup>
/*
 * Forming a company, or closing it, step by step: who has each step, what shows that it was done,
 * and what it waits for.
 */
import { computed } from 'vue';
import FactList from '../FactList.vue';
import OpeningRows from '../OpeningRows.vue';
import PageSection from '../../PageSection.vue';
import UiButton from '../../UiButton.vue';
import { formatDate, formatList } from '../../../lib/format.js';
import { inLanguage, nameIn } from '../../../lib/legalRisk.js';
import { isolateFigures } from '../../figureText.js';
import { nameOf, textOf } from '../../../lib/entityWords.js';
import { useEntityRecord } from '../../../composables/useEntityRecord.js';
import { useI18n } from '../../../i18n/index.js';
import { useLifecycleActs } from '../../../composables/useLifecycleActs.js';

const props = defineProps({
    /** A row of `cases` from `/legal/entities/{id}/lifecycle`. */
    one: { type: Object, required: true },
});

const { t, locale } = useI18n();
const { may } = useEntityRecord();
const { dialog, giveUp, assign, settle } = useLifecycleActs();

const TONES = { done: 'positive', not_needed: 'neutral', refused: 'danger', blocked: 'danger', in_progress: 'info', awaiting_proof: 'warning', waiting: 'neutral' };
const date = (value) => (value ? formatDate(value, locale.value) : null);
const sep = computed(() => (locale.value === 'ar' ? '، ' : ', '));
const isOpen = computed(() => props.one.state === 'open');

const about = (stage) => {
    if (stage.is_settled) return t('legal.lifecycle.endedOn', { on: date(stage.settled_on) });
    if (!stage.task?.due_on) return stage.task?.owner ? nameIn(stage.task.owner) : t('legal.lifecycle.nobody');

    return [stage.task.owner ? nameIn(stage.task.owner) : t('legal.lifecycle.nobody'), t(stage.task.is_late ? 'legal.lifecycle.wasDue' : 'legal.lifecycle.dueOn', { on: date(stage.task.due_on) })].join(sep.value);
};
const paperOf = (paper) => (paper ? (paper.title_masked ? t('legal.record.paperWithheld') : inLanguage(locale.value, paper.title, paper.title_ar)) : null);
const decisionOf = (act) => (act ? (act.masked ? t('legal.decision.titleWithheld') : inLanguage(locale.value, act.title, act.title_ar)) : null);

/** Late is what matters about a step that is late, unless something holds it up. */
const isLate = (stage) => Boolean(stage.task?.is_late) && !stage.is_settled && stage.status !== 'blocked';
const rows = computed(() => props.one.stages.map((stage) => ({
    key: stage.id, stage,
    name: nameOf(stage, locale.value), about: about(stage),
    state: isLate(stage) ? t('legal.lifecycle.late') : nameOf(stage.status_name, locale.value), tone: isLate(stage) ? 'danger' : TONES[stage.status],
    open: isOpen.value && stage.id === props.one.next,
    facts: [
        { key: 'needs', label: t('legal.lifecycle.shownBy'), value: textOf(stage.needs, locale.value), sentence: true },
        { key: 'waits', label: t('legal.lifecycle.waitsFor'), value: stage.waits_for.length > 0 ? formatList(stage.waits_for.map((before) => nameOf(before, locale.value)), locale.value) : null, sentence: true },
        { key: 'blocked', label: t('legal.lifecycle.stoppedBy'), value: stage.is_settled ? null : stage.task?.blocked_reason },
        { key: 'paper', label: t('legal.record.paper'), value: paperOf(stage.evidence) },
        { key: 'decision', label: t('legal.record.decision'), value: decisionOf(stage.decision) },
        { key: 'registration', label: t('legal.record.registration.title'), value: stage.registration ? [nameOf(stage.registration.kind_name, locale.value), nameIn(stage.registration.number)].filter(Boolean).join(' ') : null },
        { key: 'bank', label: t('legal.lifecycle.bankRequest'), value: stage.bank_opening ? (stage.bank_opening.masked ? t('legal.bank.nameWithheld') : stage.bank_opening.bank_name) : null },
        { key: 'by', label: t('legal.lifecycle.saidBy'), value: stage.settled_by },
        { key: 'note', label: t('legal.shared.note'), value: stage.note },
    ],
})));

const says = computed(() => [
    t('legal.lifecycle.stepsDone', { n: props.one.finished, all: props.one.stages.length }),
    t('legal.lifecycle.since', { on: date(props.one.opened_on) }),
    props.one.closed_on ? `${nameOf(props.one.state_name, locale.value)} ${date(props.one.closed_on)}` : null,
].filter(Boolean).join(locale.value === 'ar' ? '، ' : ', '));
</script>

<template>
  <PageSection :title="nameOf(one, locale)" :subtitle="isolateFigures(says)">
    <p v-if="one.note || one.closing_note" class="case__note"><bdi>{{ one.closing_note ?? one.note }}</bdi></p>
    <OpeningRows v-slot="{ row }" :rows="rows">
      <FactList :facts="row.facts" />
      <div v-if="may.write && isOpen" class="case__acts">
        <UiButton v-if="!row.stage.is_settled" size="sm" variant="primary" :loading="dialog.opening.value === `settle-${row.key}`" @click="settle(row.stage)">{{ t('legal.lifecycle.settle') }}</UiButton>
        <UiButton v-if="!row.stage.is_settled" size="sm" :loading="dialog.opening.value === `assign-${row.key}`" @click="assign(row.stage)">{{ t(row.stage.task ? 'legal.lifecycle.reassign' : 'legal.lifecycle.assign') }}</UiButton>
        <UiButton v-if="row.stage.is_settled" size="sm" variant="ghost" :loading="dialog.opening.value === `settle-${row.key}`" @click="settle(row.stage)">{{ t('legal.lifecycle.correct') }}</UiButton>
      </div>
    </OpeningRows>
    <UiButton v-if="may.write && isOpen" class="case__stop" size="sm" variant="ghost" @click="giveUp(one)">{{ t('legal.lifecycle.giveUp') }}</UiButton>
  </PageSection>
</template>

<style scoped>
.case__note { margin: 0 0 8px; font-size: 14px; line-height: 1.7; color: var(--text-muted); }
.case__stop { margin-block-start: 8px; }
.case__acts { display: flex; flex-wrap: wrap; gap: 8px; margin-block-start: 12px; }
</style>
