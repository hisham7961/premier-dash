<script setup>
/*
 * Forming a company, or closing it, step by step: who has each step, what shows that it was done,
 * and what it waits for. The work that is open leads the life of the company: how far the way has come stands in the lead, and the
 * step that waits stands beside it with its act, in coral where it is late. A work that is over is a sheet among the others.
 */
import { computed } from 'vue';
import FactList from '../FactList.vue';
import FigureText from '../../ui/FigureText.vue';
import Gripping from '../../layout/Gripping.vue';
import OpeningRows from '../OpeningRows.vue';
import Paper from '../Paper.vue';
import Stations from '../../marks/Stations.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { formatDate, formatList, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { nameIn } from '../../../lib/legalRisk.js';
import { nameOf, paperName, registrationName, textOf } from '../../../lib/entityWords.js';
import { titleOfAct } from '../../../lib/decisionWords.js';
import { useEntityRecord } from '../../../composables/useEntityRecord.js';
import { useI18n } from '../../../i18n/index.js';
import { useLifecycleActs } from '../../../composables/useLifecycleActs.js';

const props = defineProps({
    /** A row of `cases` from `/legal/entities/{id}/lifecycle`. */
    one: { type: Object, required: true },
    /** It is the work the page is about: the first that is open. */
    leads: Boolean,
});

const { t, locale } = useI18n();
const { may, words } = useEntityRecord();
const { dialog, giveUp, assign, settle } = useLifecycleActs();

const TONES = { done: 'positive', not_needed: 'neutral', refused: 'danger', blocked: 'danger', in_progress: 'info', awaiting_proof: 'warning', waiting: 'neutral' };
const date = (value) => (value ? formatDate(value, locale.value) : null);
const sep = computed(() => (locale.value === 'ar' ? '، ' : ', '));
const isOpen = computed(() => props.one.state === 'open');
/** What was said of a finished step can be put right after the work is over as well, unless it was given up. */
const mayAct = (stage) => may.write && (stage.is_settled ? props.one.state !== 'given_up' : isOpen.value);

const about = (stage) => {
    if (stage.is_settled) return t('legal.lifecycle.endedOn', { on: date(stage.settled_on) });
    if (!stage.task?.due_on) return stage.task?.owner ? nameIn(stage.task.owner) : t('legal.lifecycle.nobody');

    return [stage.task.owner ? nameIn(stage.task.owner) : t('legal.lifecycle.nobody'), t(stage.task.is_late ? 'legal.lifecycle.wasDue' : 'legal.lifecycle.dueOn', { on: date(stage.task.due_on) })].join(sep.value);
};

/** Late is what matters about a step that is late, unless something holds it up. */
const isLate = (stage) => Boolean(stage.task?.is_late) && !stage.is_settled && stage.status !== 'blocked';
const rows = computed(() => props.one.stages.map((stage) => ({
    key: stage.id, stage,
    name: nameOf(stage, locale.value), about: about(stage),
    state: isLate(stage) ? t('legal.lifecycle.late') : nameOf(stage.status_name, locale.value), tone: isLate(stage) ? 'danger' : TONES[stage.status],
    open: isOpen.value && stage.id === props.one.next,
    /** Coral is for what is late, whatever else holds it up. */
    late: Boolean(stage.task?.is_late) && !stage.is_settled,
    facts: [
        { key: 'needs', label: t('legal.lifecycle.shownBy'), value: textOf(stage.needs, locale.value), sentence: true },
        { key: 'waits', label: t('legal.lifecycle.waitsFor'), value: stage.waits_for.length > 0 ? formatList(stage.waits_for.map((before) => nameOf(before, locale.value)), locale.value) : null, sentence: true },
        { key: 'blocked', label: t('legal.lifecycle.stoppedBy'), value: stage.is_settled ? null : stage.task?.blocked_reason },
        { key: 'paper', label: t('legal.record.paper'), value: paperName(stage.evidence, words.value) },
        { key: 'decision', label: t('legal.record.decision'), value: stage.decision ? titleOfAct(stage.decision, words.value) : null },
        { key: 'registration', label: t('legal.record.registration.title'), value: stage.registration ? registrationName(stage.registration, words.value) : null },
        { key: 'bank', label: t('legal.lifecycle.bankRequest'), value: stage.bank_opening ? (stage.bank_opening.masked ? t('legal.bank.nameWithheld') : stage.bank_opening.bank_name) : null },
        { key: 'by', label: t('legal.lifecycle.saidBy'), value: stage.settled_by },
        { key: 'note', label: t('legal.shared.note'), value: stage.note },
    ],
})));

/** The way itself: what is done, where it stands, what is late and what did not happen yet. Each step's words stand in its row. */
const stations = computed(() => rows.value.map(({ key, name, stage }) => ({
    key, name,
    state: stage.is_settled ? 'done' : isLate(stage) || ['blocked', 'refused'].includes(stage.status) ? 'late' : isOpen.value && stage.id === props.one.next ? 'now' : 'ahead',
})));
const since = computed(() => [
    t('legal.lifecycle.since', { on: date(props.one.opened_on) }),
    props.one.closed_on ? `${nameOf(props.one.state_name, locale.value)} ${date(props.one.closed_on)}` : null,
].filter(Boolean).join(sep.value));
const says = computed(() => [t('legal.lifecycle.stepsDone', { n: props.one.finished, all: props.one.stages.length }), since.value].join(sep.value));
/** The step the work waits at. */
const next = computed(() => (isOpen.value ? rows.value.find(({ open }) => open) ?? null : null));
</script>

<template>
  <Gripping v-if="leads && isOpen" form="step" :rows="[190, 150]">
    <template #lead="{ grips }">
      <Tile rank="lead" :title="nameOf(one, locale)" :wide="12" :grips="grips">
        <div class="case__box"><div class="case__lead">
          <div>
            <p class="case__what">{{ t('legal.lifecycle.stepsFinished') }}</p>
            <p class="case__count"><FigureText :value="one.finished" kind="count" /> <span class="case__of">{{ isolateFigures(t('legal.lifecycle.ofSteps', { all: formatNumber(one.stages.length, { locale }) })) }}</span></p>
            <p class="case__since">{{ isolateFigures(since) }}</p>
            <p v-if="one.note" class="case__note"><bdi>{{ one.note }}</bdi></p>
          </div>
          <Stations :items="stations" hue="sky" :label="nameOf(one, locale)" />
        </div></div>
      </Tile>
    </template>
    <template v-if="next" #beside="{ grips }">
      <Tile :rank="next.late ? null : 'signal'" :hue="next.late ? 'coral' : null" :title="next.late ? next.state : t('legal.folder.nextStep')" :wide="12" :grips="grips">
        <p class="case__next">{{ next.name }}</p>
        <p class="case__who">{{ isolateFigures(next.about) }}</p>
        <template v-if="mayAct(next.stage)" #acts>
          <UiButton size="sm" variant="primary" :loading="dialog.opening.value === `settle-${next.key}`" @click="settle(next.stage)">{{ t('legal.lifecycle.settle') }}</UiButton>
        </template>
      </Tile>
    </template>
    <Paper :title="t('legal.lifecycle.steps')">
      <OpeningRows v-slot="{ row }" :rows="rows">
        <FactList :facts="row.facts" />
        <div v-if="mayAct(row.stage)" class="case__acts">
          <UiButton v-if="row.stage.is_settled" size="sm" variant="ghost" :loading="dialog.opening.value === `settle-${row.key}`" @click="settle(row.stage)">{{ t('legal.lifecycle.correct') }}</UiButton>
          <template v-else>
            <UiButton v-if="row.key !== next?.key" size="sm" variant="primary" :loading="dialog.opening.value === `settle-${row.key}`" @click="settle(row.stage)">{{ t('legal.lifecycle.settle') }}</UiButton>
            <UiButton size="sm" :loading="dialog.opening.value === `assign-${row.key}`" @click="assign(row.stage)">{{ t(row.stage.task ? 'legal.lifecycle.reassign' : 'legal.lifecycle.assign') }}</UiButton>
          </template>
        </div>
      </OpeningRows>
      <UiButton v-if="may.write" class="case__stop" size="sm" variant="ghost" @click="giveUp(one)">{{ t('legal.lifecycle.giveUp') }}</UiButton>
    </Paper>
  </Gripping>
  <Paper v-else :title="nameOf(one, locale)" :subtitle="isolateFigures(says)">
    <p v-if="one.note || one.closing_note" class="case__note"><bdi>{{ one.closing_note ?? one.note }}</bdi></p>
    <Stations :items="stations" hue="sky" :label="nameOf(one, locale)" class="case__way" />
    <OpeningRows v-slot="{ row }" :rows="rows">
      <FactList :facts="row.facts" />
      <div v-if="mayAct(row.stage)" class="case__acts">
        <UiButton v-if="row.stage.is_settled" size="sm" variant="ghost" :loading="dialog.opening.value === `settle-${row.key}`" @click="settle(row.stage)">{{ t('legal.lifecycle.correct') }}</UiButton>
        <template v-else>
          <UiButton size="sm" variant="primary" :loading="dialog.opening.value === `settle-${row.key}`" @click="settle(row.stage)">{{ t('legal.lifecycle.settle') }}</UiButton>
          <UiButton size="sm" :loading="dialog.opening.value === `assign-${row.key}`" @click="assign(row.stage)">{{ t(row.stage.task ? 'legal.lifecycle.reassign' : 'legal.lifecycle.assign') }}</UiButton>
        </template>
      </div>
    </OpeningRows>
    <UiButton v-if="may.write && isOpen" class="case__stop" size="sm" variant="ghost" @click="giveUp(one)">{{ t('legal.lifecycle.giveUp') }}</UiButton>
  </Paper>
</template>

<style scoped>
.case__way { margin-block: var(--space-4) var(--space-5); }
.case__note { margin: 0 0 var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.case__what { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.case__box { container-type: inline-size; }
.case__lead { display: grid; grid-template-columns: minmax(0, 2fr) minmax(0, 3fr); gap: var(--space-5); align-items: start; }
@container (max-width: 30rem) { .case__lead { grid-template-columns: minmax(0, 1fr); gap: var(--space-4); } }
.case__count { display: flex; align-items: baseline; gap: var(--space-2); margin: 0; font-size: var(--figure-lead); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.case__of { font-size: var(--type-3); font-weight: 400; color: var(--text-2); }
.case__since { margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.case__next { margin: 0; font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-head); }
.case__who { margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.case__stop { margin-block-start: var(--space-2); }
.case__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: var(--space-3); }
</style>
