<script setup>
/*
 * The checks the business runs on itself: which worked when they were last tested, and what a test
 * found wrong that nobody has put right yet.
 *
 * A control whose definition is not complete is counted neither as working nor as failing, and the
 * page says which part is missing.
 */
import { computed } from 'vue';
import DateDue from '../DateDue.vue';
import FoldedRow from '../FoldedRow.vue';
import LeadFigure from '../../../LeadFigure.vue';
import PageSection from '../../../PageSection.vue';
import ResourceState from '../../../ResourceState.vue';
import StateBlock from '../../../StateBlock.vue';
import StatusChip from '../../../StatusChip.vue';
import UiButton from '../../../UiButton.vue';
import { isolateFigures } from '../../../figureText.js';
import { compliance as api } from '../../../../api/endpoints.js';
import { useEntityResource } from '../../../../composables/useLegalScope.js';
import { useI18n } from '../../../../i18n/index.js';
import { listed, quoted, said, toneOf, wordFor } from '../../../../lib/compliance.js';
import { closureFields, controlFields, controlHeld, controlTestFields, remedyFields, remedyHeld } from '../../../../lib/complianceForms.js';
import { formatDate, formatDateRange, formatList, formatNumber } from '../../../../lib/format.js';

const props = defineProps({
    entity: { type: Number, required: true },
    actions: { type: Object, required: true },
    version: { type: Number, default: 0 },
});

const { t, tn, locale } = useI18n();

const controls = useEntityResource((entity, signal) => api.controls(entity, signal), () => props.version);
const rows = computed(() => controls.data.value?.data ?? []);
const meta = computed(() => controls.data.value?.meta ?? {});
const count = (n) => formatNumber(n, { locale: locale.value });

const unfinished = computed(() => rows.value.filter((row) => !row.complete).length);
const openFaults = computed(() => rows.value.flatMap((row) => row.exceptions).filter((one) => one.state !== 'closed').length);

const parts = (control) => formatList(control.missing.map((part) => wordFor(meta.value.words.parts, part, locale.value)), locale.value);
const covered = (test) => formatDateRange(test.period_start, test.period_end, locale.value);
const answers = (control) => [
    control.obligation && said(control.obligation, locale.value, 'title'),
    control.risk && (control.risk.withheld ? t('legal.compliance.control.riskWithheld') : said(control.risk, locale.value, 'title')),
].filter(Boolean);
const looked = (test) => test.examined.map((one) => one.what
    ?? (one.document?.withheld ? t('legal.compliance.evidence.titleWithheld') : said(one.document, locale.value, 'title'))).filter(Boolean);

const add = () => props.actions.ask({
    title: t('legal.compliance.control.add'),
    fields: controlFields(t, meta.value.words),
    save: (values) => api.addControl(props.entity, { ...values, required_evidence: values.required_evidence ?? [] }),
});
const revise = (control) => props.actions.ask({
    title: said(control, locale.value, 'title'),
    fields: controlFields(t, meta.value.words, { revising: true }),
    held: controlHeld(control),
    save: (values) => api.reviseControl(props.entity, control.id, values),
});
const test = (control) => props.actions.ask({
    title: t('legal.compliance.control.recordTest'),
    note: said(control, locale.value, 'title'),
    fields: controlTestFields(t, meta.value.words),
    save: (values) => api.recordTest(props.entity, control.id, values),
});
const plan = (fault) => props.actions.ask({
    title: t('legal.compliance.control.planRemedy'),
    note: said(fault, locale.value, 'description'),
    fields: remedyFields(t),
    held: remedyHeld(fault),
    save: (values) => api.planRemedy(props.entity, fault.id, values),
});
const close = (fault) => props.actions.ask({
    title: t('legal.compliance.control.closeFault'),
    note: t('legal.compliance.control.closeNote'),
    fields: closureFields(t),
    save: (values) => api.closeException(props.entity, fault.id, values),
});
</script>

<template>
  <ResourceState :resource="controls" :rows="4">
    <LeadFigure :label="t('legal.compliance.control.working')" :metric="meta.coverage" kind="percent">
      <p class="line">{{ isolateFigures(tn('legal.compliance.control.defined', rows.length, { n: count(rows.length) })) }}</p>
      <p v-if="unfinished > 0" class="line">{{ isolateFigures(tn('legal.compliance.control.unfinished', unfinished, { n: count(unfinished) })) }}</p>
      <p class="line" :class="{ 'line--bad': openFaults > 0 }">{{ isolateFigures(tn('legal.compliance.control.openFaults', openFaults, { n: count(openFaults) })) }}</p>
    </LeadFigure>

    <PageSection :title="t('legal.compliance.control.title')">
      <template v-if="actions.mayWrite.value" #actions><UiButton size="sm" @click="add">{{ t('legal.compliance.control.add') }}</UiButton></template>
      <StateBlock v-if="rows.length === 0" state="empty" :title="t('legal.compliance.control.noneTitle')" :body="t('legal.compliance.control.none')" />
      <div v-else class="frame">
        <FoldedRow v-for="control in rows" :key="control.id" :open="control.exceptions.some((one) => one.state !== 'closed')">
          <template #what>
            <bdi>{{ said(control, locale, 'title') }}</bdi> <span class="quiet mono"><bdi>{{ control.control_key }}</bdi></span>
          </template>
          <template #stands>
            <StatusChip v-if="control.tests.length > 0" :tone="toneOf(control.tests[0].result)" :label="wordFor(meta.words.results, control.tests[0].result, locale)" />
            <StatusChip v-else tone="info" :label="t('legal.compliance.control.neverTested')" />
            <StatusChip v-if="!control.complete" tone="warning" :label="t('legal.compliance.control.incomplete')" />
          </template>

          <p v-if="!control.complete" class="warn">{{ t('legal.compliance.stillMissing', { fields: parts(control) }) }}</p>
          <dl class="facts">
            <div v-if="said(control, locale, 'objective')"><dt>{{ t('legal.compliance.control.objective') }}</dt><dd><bdi>{{ said(control, locale, 'objective') }}</bdi></dd></div>
            <div v-if="answers(control).length > 0"><dt>{{ t('legal.compliance.control.answers') }}</dt><dd>{{ listed(answers(control), locale) }}</dd></div>
            <div><dt>{{ t('legal.compliance.form.owner') }}</dt><dd><bdi>{{ control.owner?.name ?? t('legal.compliance.nobody') }}</bdi></dd></div>
            <div v-if="control.test_frequency"><dt>{{ t('legal.compliance.control.frequency') }}</dt><dd>{{ wordFor(meta.words.frequencies, control.test_frequency, locale) }}</dd></div>
            <div v-if="control.required_evidence.length > 0"><dt>{{ t('legal.compliance.control.requiredEvidenceShort') }}</dt><dd>{{ listed(control.required_evidence, locale) }}</dd></div>
          </dl>

          <section v-for="fault in control.exceptions" :key="fault.id" class="fault">
            <p class="fault__head">
              <StatusChip :tone="toneOf(fault.state)" :label="wordFor(meta.words.exception_states, fault.state, locale)" />
              <span>{{ t('legal.compliance.control.severityOf', { severity: wordFor(meta.words.severities, fault.severity, locale) }) }}</span>
              <DateDue v-if="fault.target_date && fault.state !== 'closed'" :on="fault.target_date" />
              <strong v-if="fault.overdue" class="bad">{{ t('legal.compliance.control.late') }}</strong>
            </p>
            <p class="fault__what">{{ isolateFigures(said(fault, locale, 'description')) }}</p>
            <p v-if="fault.remediation_plan" class="fault__plan"><bdi>{{ fault.remediation_plan }}</bdi></p>
            <p v-if="fault.closed_at" class="quiet">{{ t('legal.compliance.control.closedBy', { name: quoted(fault.closed_by), date: formatDate(fault.closed_at, locale) }) }}</p>
            <p v-else-if="actions.mayWrite.value" class="do">
              <UiButton size="sm" @click="plan(fault)">{{ t('legal.compliance.control.planRemedy') }}</UiButton>
              <UiButton v-if="fault.may_close" size="sm" @click="close(fault)">{{ t('legal.compliance.control.closeFault') }}</UiButton>
              <span v-else class="quiet">{{ t('legal.compliance.control.notByTester') }}</span>
            </p>
          </section>

          <ul v-if="control.tests.length > 0" class="tests">
            <li v-for="one in control.tests" :key="one.id">
              <span class="tests__when">{{ covered(one) }}</span>
              <span class="tests__how">
                {{ wordFor(meta.words.results, one.result, locale) }}
                <span v-if="one.tested_by" class="quiet block">{{ t('legal.compliance.control.testedBy', { name: quoted(one.tested_by) }) }}</span>
                <span v-if="looked(one).length > 0" class="quiet block">{{ t('legal.compliance.control.lookedAt', { what: listed(looked(one), locale) }) }}</span>
                <span v-if="one.note" class="quiet block"><bdi>{{ one.note }}</bdi></span>
              </span>
            </li>
          </ul>

          <p v-if="actions.mayWrite.value" class="do">
            <UiButton size="sm" variant="primary" @click="test(control)">{{ t('legal.compliance.control.recordTest') }}</UiButton>
            <UiButton size="sm" @click="revise(control)">{{ t('legal.compliance.revise') }}</UiButton>
          </p>
        </FoldedRow>
      </div>
    </PageSection>
  </ResourceState>
</template>

<style scoped>
.line { margin: 0; }
.line--bad, .bad { font-weight: 500; color: var(--danger-text); }
.frame { overflow: hidden; background: var(--surface); border-radius: var(--radius-lg); }
.quiet { font-size: var(--type-1); font-weight: 400; line-height: var(--leading-body); color: var(--text-muted); }
.block { display: block; }
.warn { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--warning-text); }
.facts { display: grid; gap: var(--space-2) var(--space-5); margin: 0; }
.facts dt { font-size: var(--type-1); color: var(--text-muted); }
.facts dd { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
.fault { padding: var(--space-3) var(--space-4); background: var(--surface-sunken); border-radius: var(--radius-md); }
.fault p { margin: 0; }
.fault__head { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); font-size: var(--type-1); color: var(--text-muted); }
.fault__what { margin-block-start: var(--space-2) !important; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
.fault__plan { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.do { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); margin: 0; }
.fault .do { margin-block-start: var(--space-2); }
.tests { margin: 0; padding: 0; list-style: none; border-block-start: 1px solid var(--border); }
.tests li { display: grid; gap: 0 var(--space-4); padding: var(--space-2) 0; border-block-end: 1px solid var(--border); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
.tests__when { color: var(--text-muted); font-variant-numeric: tabular-nums; }
@media (min-width: 760px) { .facts { grid-template-columns: 1fr 1fr; } .tests li { grid-template-columns: 14rem minmax(0, 1fr); } }
</style>
