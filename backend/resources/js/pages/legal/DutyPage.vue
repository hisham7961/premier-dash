<script setup>
/*
 * One duty: the day it is due, how it stands and why, on what evidence, under which rule, and who has it.
 *
 * The status is worked out from the record and is never typed here. What a person can do is record
 * evidence, decide on it, ask for another reading of it, and say how far the work has come.
 */
import { computed } from 'vue';
import DueDay from '../../components/legal/DueDay.vue';
import DutyEvidence from '../../components/legal/duty/DutyEvidence.vue';
import DutyHistory from '../../components/legal/duty/DutyHistory.vue';
import DutyJudgement from '../../components/legal/duty/DutyJudgement.vue';
import DutyRules from '../../components/legal/duty/DutyRules.vue';
import DutyWork from '../../components/legal/duty/DutyWork.vue';
import ExplainNotes from '../../components/ExplainNotes.vue';
import FactList from '../../components/legal/FactList.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import LifeSpan from '../../components/legal/LifeSpan.vue';
import MissingPieces from '../../components/legal/duty/MissingPieces.vue';
import OfficerMark from '../../components/legal/officer/OfficerMark.vue';
import RecordState from '../../components/legal/RecordState.vue';
import ResourceState from '../../components/ResourceState.vue';
import Sheet from '../../components/layout/Sheet.vue';
import SheetPart from '../../components/layout/SheetPart.vue';
import StatusChip from '../../components/StatusChip.vue';
import { duties as api } from '../../api/endpoints.js';
import { isolateFigures } from '../../components/figureText.js';
import { useRecordResource, useRecordId } from '../../composables/useLegalScope.js';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { formatDate } from '../../lib/format.js';
import { comma, inOneLine, placeAndPeriod, said, STATUS_TONES } from '../../lib/legalDuty.js';
import { useAuthStore } from '../../stores/auth.js';
import { useI18n } from '../../i18n/index.js';

const { t, locale } = useI18n();
const auth = useAuthStore();
const id = useRecordId('duty');

const record = useRecordResource((entity, signal) => api.one(id.value, signal), () => id.value);
const past = useRecordResource((entity, signal) => api.history(id.value, {}, signal), () => id.value);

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

/** The days from the first of its period to its own day, while it is still to be met. */
const spans = computed(() => Boolean(duty.value?.period_start && due.value && due.value > duty.value.period_start && !settled.value));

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
].filter(({ value }) => value).map((fact) => ({ ...fact, value: isolateFigures(fact.value) })));
</script>

<template>
  <LegalPage
    :title="title"
    :record="t('legal.duty.duty')"
    :under="duty ? isolateFigures(placeAndPeriod(place, duty.period_key, { t, locale })) : null"
    :figure-label="duty ? t('legal.duty.due') : null"
    :whose="duty ? inLocale(duty, 'legal_entity', locale) : false"
  >
    <template v-if="duty" #figure><DueDay v-if="due" :on="due" :over="settled" /><template v-else>{{ t('legal.duty.noDate') }}</template></template>
    <template v-if="spans" #course><LifeSpan :from="duty.period_start" :to="due" :near="meta.due_soon_days ?? 30" :first-name="t('legal.duty.periodBegins')" :last-name="t('legal.duty.due')" /></template>
    <template v-if="duty" #standing>
      <div class="stands">
        <p class="stands__why">
          <StatusChip :tone="STATUS_TONES[duty.status.status]" :label="t(`legal.status.${duty.status.status}`)" />
          <span>{{ judged ?? said(duty.status.because, locale) }}</span>
        </p>
        <p v-if="duty.status.since" class="quiet">{{ isolateFigures(t('legal.duty.since', { date: day(duty.status.since) })) }}</p>
        <p v-if="undated" class="quiet">{{ undated }}</p>
        <p v-if="duty.due_day?.says" class="quiet">{{ said(duty.due_day.says, locale) }}</p>
        <OfficerMark :trace="duty.from_the_officer" />
      </div>
    </template>

    <RecordState :resource="record" :title="t('legal.duty.notHere')" :body="t('legal.duty.notHereBody')">
      <Sheet>
        <SheetPart v-if="duty.missing.length > 0" :title="t('legal.duty.needed')"><MissingPieces :pieces="duty.missing" /></SheetPart>
        <DutyEvidence :duty="duty" :meta="meta" :may-write="mayWrite" @changed="changed" />
        <DutyWork :duty="duty" :may-write="mayWrite" @changed="changed" />
        <SheetPart :title="t('legal.duty.applies')"><DutyRules :duty="duty" :trust="meta.rule_trust" /></SheetPart>
        <DutyJudgement :duty="duty" :meta="meta" :may-write="mayWrite" :may-approve="auth.can('legal.approve_actions')" @changed="changed" />
        <SheetPart :title="t('legal.duty.history.title')">
          <ResourceState :resource="past" :rows="3"><DutyHistory :duty="duty" :rows="past.data.value.data" /></ResourceState>
        </SheetPart>
        <template #margin><FactList :facts="about" /></template>
      </Sheet>

      <ExplainNotes :title="t('legal.duty.workedOut')" :notes="[said(meta.boundary, locale), due && t('legal.duty.noShift')]" />
    </RecordState>
  </LegalPage>
</template>

<style scoped>
.stands { display: grid; gap: var(--space-1); }
.stands p { margin: 0; }
.stands__why { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-3); max-width: 60rem; line-height: var(--leading-body); overflow-wrap: anywhere; }
.quiet { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
</style>
