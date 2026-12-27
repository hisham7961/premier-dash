<script setup>
/*
 * One duty: how it stands and why, by when, on what evidence, under which rule, and who has it.
 *
 * The status is worked out from the record and is never typed here. What a person can do is record
 * evidence, decide on it, ask for another reading of it, and say how far the work has come.
 */
import { computed } from 'vue';
import DutyEvidence from '../../components/legal/duty/DutyEvidence.vue';
import DutyHistory from '../../components/legal/duty/DutyHistory.vue';
import DutyJudgement from '../../components/legal/duty/DutyJudgement.vue';
import DutyRules from '../../components/legal/duty/DutyRules.vue';
import DutyWork from '../../components/legal/duty/DutyWork.vue';
import ExplainNotes from '../../components/ExplainNotes.vue';
import LeadFigure from '../../components/LeadFigure.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import MissingPieces from '../../components/legal/duty/MissingPieces.vue';
import OfficerMark from '../../components/legal/officer/OfficerMark.vue';
import PageSection from '../../components/PageSection.vue';
import RecordState from '../../components/legal/RecordState.vue';
import ResourceState from '../../components/ResourceState.vue';
import StatusChip from '../../components/StatusChip.vue';
import { duties as api } from '../../api/endpoints.js';
import { isolateFigures } from '../../components/figureText.js';
import { useEntityResource, useRecordId } from '../../composables/useLegalScope.js';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { formatDate } from '../../lib/format.js';
import { comma, daysBetween, howFar, inOneLine, placeAndPeriod, said, STATUS_TONES } from '../../lib/legalDuty.js';
import { useAuthStore } from '../../stores/auth.js';
import { useI18n } from '../../i18n/index.js';

const { t, tn, locale } = useI18n();
const auth = useAuthStore();
const id = useRecordId('duty');

const record = useEntityResource((entity, signal) => api.one(id.value, signal), () => id.value);
const past = useEntityResource((entity, signal) => api.history(id.value, {}, signal), () => id.value);

const duty = computed(() => record.data.value?.data ?? null);
const meta = computed(() => record.data.value?.meta ?? {});
const mayWrite = computed(() => auth.can('legal.manage_obligations'));

function changed() {
    record.load();
    past.load();
}

const title = computed(() => (duty.value ? said(duty.value.title, locale.value) : t('legal.duty.duty')));
const place = computed(() => said({ en: duty.value.jurisdiction_name, ar: duty.value.jurisdiction_name_ar }, locale.value));

/* ── How it stands ─────────────────────────────────────────────────────────────────────── */

const day = (value) => formatDate(value, locale.value);

/** The judgement standing in the status's place, and what the record itself says. */
const judged = computed(() => {
    const { override, worked_out_status: worked } = duty.value.status;
    if (override?.state !== 'in_force') return null;

    return [
        t('legal.duty.judgedInstead', { name: asWritten(override.requested_by), date: day(override.decided_at), reason: asWritten(override.reason) }),
        t('legal.duty.wouldBe', { status: t(`legal.status.${worked}`) }),
        override.until && t('legal.duty.judgedUntil', { date: day(override.until) }),
    ].filter(Boolean).map(isolateFigures).join(' ');
});

/* ── By when ───────────────────────────────────────────────────────────────────────────── */

const due = computed(() => duty.value.due_on);
const settled = computed(() => ['compliant', 'not_applicable'].includes(duty.value.status.status));
const distance = computed(() => (due.value && !settled.value ? howFar(daysBetween(meta.value.today, due.value), { t, tn }) : null));

/** Why there is no date: the first piece that stops one, in the words of that piece. */
const undated = computed(() => (due.value ? null : said(duty.value.missing.find(({ stops }) => stops === 'date')?.why, locale.value)));

const countedFrom = computed(() => {
    const from = duty.value.due_from;
    if (!from) return null;

    return from.on ? `${said(from.anchor, locale.value)}${comma(locale.value)}${day(from.on)}` : said(from.anchor, locale.value);
});
const datedBy = computed(() => {
    const rule = said({ en: duty.value.due_by_rule?.title, ar: duty.value.due_by_rule?.title_ar }, locale.value);
    const version = duty.value.due_by_version?.version_label;

    return rule && version ? t('legal.duty.datedByVersion', { rule: asWritten(rule), version }) : rule;
});

/** The day off its own rule moved it from, by the name of the holiday where it has one. */
const movedFrom = computed(() => {
    const from = duty.value.due_day?.moved_from;
    if (!from) return null;

    const off = { holiday: asWritten(inLocale(from.day.holiday, 'name', locale.value)), weekend: said(from.day, locale.value) }[from.day.code];

    return [off, day(from.on)].filter(Boolean).join(comma(locale.value));
});

/** When it comes back, as far as an approved rule reaches. */
const after = computed(() => inOneLine((duty.value.next_dates ?? []).filter((one) => one.due_on).map((one) => (one.moved_from
    ? t('legal.duty.nextMoved', { date: day(one.due_on), from: day(one.moved_from) }) : day(one.due_on))), locale.value)
    || (duty.value.is_place_switched_off ? t('legal.duty.nextNone') : ''));

const about = computed(() => [
    { key: 'from', label: t('legal.duty.countedFrom'), value: countedFrom.value },
    { key: 'by', label: t('legal.duty.datedBy'), value: datedBy.value },
    { key: 'moved', label: t('legal.duty.movedFrom'), value: movedFrom.value },
    { key: 'next', label: t('legal.duty.next'), value: after.value },
    { key: 'stage', label: t('legal.duty.stage'), value: t(`legal.duty.stages.${duty.value.lifecycle_state}`) },
].filter(({ value }) => value));
</script>

<template>
  <LegalPage :title="title" whose>
    <RecordState :resource="record" :title="t('legal.duty.notHere')" :body="t('legal.duty.notHereBody')">
      <div class="stands">
        <p class="stands__where">
          <StatusChip :tone="STATUS_TONES[duty.status.status]" :label="t(`legal.status.${duty.status.status}`)" />
          <span>{{ isolateFigures(placeAndPeriod(place, duty.period_key, { t, locale })) }}</span>
        </p>
        <p class="stands__why">{{ judged ?? said(duty.status.because, locale) }}</p>
        <p v-if="duty.status.since" class="stands__since">{{ isolateFigures(t('legal.duty.since', { date: day(duty.status.since) })) }}</p>
        <OfficerMark :trace="duty.from_the_officer" />
      </div>

      <LeadFigure :label="t('legal.duty.due')" :statement="due ? day(due) : t('legal.duty.noDate')">
        <dl class="facts">
          <div v-for="fact in about" :key="fact.key">
            <dt>{{ fact.label }}</dt>
            <dd>{{ isolateFigures(fact.value) }}</dd>
          </div>
        </dl>
        <template #answer>
          <p v-if="distance" class="far" :class="{ 'far--late': duty.is_overdue }">{{ isolateFigures(distance) }}</p>
          <p v-else-if="undated" class="far">{{ undated }}</p>
          <p v-if="duty.due_day?.says" class="far far--day">{{ said(duty.due_day.says, locale) }}</p>
        </template>
      </LeadFigure>

      <PageSection v-if="duty.missing.length > 0" :title="t('legal.duty.needed')"><MissingPieces :pieces="duty.missing" /></PageSection>

      <DutyEvidence :duty="duty" :meta="meta" :may-write="mayWrite" @changed="changed" />
      <PageSection :title="t('legal.duty.applies')"><DutyRules :duty="duty" :trust="meta.rule_trust" /></PageSection>
      <DutyWork :duty="duty" :may-write="mayWrite" @changed="changed" />
      <DutyJudgement :duty="duty" :meta="meta" :may-write="mayWrite" :may-approve="auth.can('legal.approve_actions')" @changed="changed" />

      <PageSection :title="t('legal.duty.history.title')">
        <ResourceState :resource="past" :rows="3"><div class="boxed"><DutyHistory :duty="duty" :rows="past.data.value.data" /></div></ResourceState>
      </PageSection>

      <ExplainNotes :title="t('legal.duty.workedOut')" :notes="[said(meta.boundary, locale), due && t('legal.duty.noShift')]" />
    </RecordState>
  </LegalPage>
</template>

<style scoped>
.stands { display: grid; gap: var(--space-2); }
.stands p { margin: 0; }
.stands__where { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.stands__why { max-width: 46rem; font-size: var(--type-2); line-height: var(--leading-read); color: var(--text); overflow-wrap: anywhere; }
.stands__since { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.facts { display: grid; gap: var(--space-2); margin: 0; }
.facts > div { display: grid; grid-template-columns: minmax(0, 2fr) minmax(0, 3fr); gap: var(--space-1) var(--space-3); align-items: baseline; }
.facts dt { color: var(--text-muted); }
.facts dd { margin: 0; min-width: 0; color: var(--text); overflow-wrap: anywhere; }
.far { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.far--late { font-weight: 500; color: var(--danger-text); }
.far--day { max-width: 34rem; font-size: var(--type-1); }
.boxed {
    padding: var(--space-1) var(--space-4);
    background: var(--surface);
    border-radius: var(--radius-lg);
}
</style>
