<script setup>
/*
 * The checks the business runs on itself. How many worked when they were last tested leads; where nobody can say that, how many
 * failed, or were ever tested, does, and why there is no share stands under it. Below it a lane for each check: its tests in the
 * order of their days, solid where it worked, coral where it failed, empty where nobody ever tested it. What a test found wrong and
 * nobody has put right stands beside it on lime, the most pressing first, where it is dealt with. Each check in full is a line below.
 *
 * A control whose definition is not complete is counted neither as working nor as failing, and the
 * page says which part is missing.
 */
import { computed } from 'vue';
import DateDue from '../DateDue.vue';
import FoldedRow from '../FoldedRow.vue';
import DueRows from '../DueRows.vue';
import FigureText from '../../../ui/FigureText.vue';
import Gripping from '../../../layout/Gripping.vue';
import ResourceState from '../../../ResourceState.vue';
import Sheet from '../../../layout/Sheet.vue';
import StatusChip from '../../../StatusChip.vue';
import Stretch from '../../../marks/Stretch.vue';
import Tile from '../../../layout/Tile.vue';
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
    workspace: { type: String, required: true },
    /** What fell due in this area and what comes, as the page asked for it. */
    late: { type: Array, default: () => [] },
    ahead: { type: Array, default: () => [] },
});

const { t, tn, locale } = useI18n();

const controls = useEntityResource((entity, signal) => api.controls(entity, signal), () => props.version);
const rows = computed(() => controls.data.value?.data ?? []);
const meta = computed(() => controls.data.value?.meta ?? {});
const count = (n) => formatNumber(n, { locale: locale.value });

const unfinished = computed(() => rows.value.filter((row) => !row.complete).length);
/** What a test found wrong and nobody has put right: past its day first, then the nearest. */
const faults = computed(() => rows.value.flatMap((control) => control.exceptions.map((fault) => ({ ...fault, control }))).filter((one) => one.state !== 'closed')
    .sort((a, b) => Number(b.overdue) - Number(a.overdue) || String(a.target_date ?? '9').localeCompare(String(b.target_date ?? '9'))));
const first = computed(() => faults.value[0] ?? null);
/** How many of them there are by their last test: what failed is the news, and otherwise how many were ever tested. */
const failed = computed(() => rows.value.filter((control) => control.tests[0]?.result === 'ineffective').length);
const tested = computed(() => rows.value.filter((control) => control.tests.length > 0).length);
/** Whether the server can say what share worked. Where it cannot, the count of tests leads and the reason stands under it. */
const shared = computed(() => meta.value.coverage?.state === 'ok');
const leads = computed(() => {
    if (rows.value.length === 0) return 'legal.compliance.control.title';
    if (shared.value) return 'legal.compliance.control.working';

    return failed.value > 0 ? 'legal.compliance.control.failedLast' : 'legal.compliance.control.testedOnce';
});
const noShare = computed(() => said(meta.value.coverage, locale.value, 'detail') || said(meta.value.coverage, locale.value, 'reason_label')
    || isolateFigures(tn('legal.compliance.control.unfinished', unfinished.value, { n: count(unfinished.value) })));
const LOOKS = { effective: ['full', 'teal'], ineffective: ['full', 'coral'], not_evaluated: ['unknown', 'graphite'] };
const MOST = 6;
/** Each check with its last tests, the oldest first. The one whose last test failed stands before the others. */
const lanes = computed(() => rows.value.map((control) => ({
    key: control.id, name: said(control, locale.value, 'title'), tests: control.tests.slice(0, MOST).reverse(), last: control.tests[0]?.result ?? null,
})).sort((a, b) => Number(b.last === 'ineffective') - Number(a.last === 'ineffective')));
const otherFaults = (control) => control.exceptions.filter((one) => one.id !== first.value?.id);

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
    about: said(control, locale.value, 'title'),
    fields: controlTestFields(t, meta.value.words),
    save: (values) => api.recordTest(props.entity, control.id, values),
});
const plan = (fault) => props.actions.ask({
    title: t('legal.compliance.control.planRemedy'),
    about: said(fault, locale.value, 'description'),
    fields: remedyFields(t),
    held: remedyHeld(fault),
    save: (values) => api.planRemedy(props.entity, fault.id, values),
});
const close = (fault) => props.actions.ask({
    title: t('legal.compliance.control.closeFault'),
    about: said(fault, locale.value, 'description'),
    note: t('legal.compliance.control.closeNote'),
    fields: closureFields(t),
    save: (values) => api.closeException(props.entity, fault.id, values),
});
</script>

<template>
  <ResourceState :resource="controls" :rows="4">
    <Gripping form="step" :wide="7" :rows="[180, 130]" stacked>
      <template #lead="{ grips }">
        <Tile rank="lead" :title="t(leads)" :wide="12" :grips="grips">
          <template v-if="rows.length === 0">
            <p class="figure figure--word">{{ t('legal.compliance.control.noneTitle') }}</p>
            <p class="quiet">{{ t('legal.compliance.control.none') }}</p>
            <p v-if="actions.mayWrite.value" class="do"><UiButton size="sm" @click="add">{{ t('legal.compliance.control.add') }}</UiButton></p>
          </template>
          <template v-else-if="shared">
            <p class="figure"><FigureText :metric="meta.coverage" kind="percent" /></p>
            <p class="quiet">{{ isolateFigures(tn('legal.compliance.control.defined', rows.length, { n: count(rows.length) })) }} <template v-if="unfinished > 0">{{ isolateFigures(tn('legal.compliance.control.unfinished', unfinished, { n: count(unfinished) })) }}</template></p>
          </template>
          <template v-else>
            <p class="figure">{{ count(failed > 0 ? failed : tested) }} <span class="figure__of">{{ isolateFigures(t('legal.compliance.control.ofAll', { n: count(rows.length) })) }}</span></p>
            <p class="quiet"><span class="figure__less">{{ t('legal.compliance.control.working') }}</span> <FigureText :metric="meta.coverage" kind="percent" /></p>
            <p class="quiet">{{ noShare }}</p>
          </template>
          <ul v-if="lanes.length > 0" class="lanes">
            <li v-for="lane in lanes" :key="lane.key">
              <bdi class="lanes__name">{{ lane.name }}</bdi>
              <span class="lanes__tests" aria-hidden="true">
                <Stretch v-if="lane.tests.length === 0" look="empty" :round="8" />
                <Stretch v-for="one in lane.tests" :key="one.id" :look="(LOOKS[one.result] ?? LOOKS.not_evaluated)[0]" :hue="(LOOKS[one.result] ?? LOOKS.not_evaluated)[1]" :round="8" />
              </span>
              <span class="lanes__last">{{ lane.last ? wordFor(meta.words.results, lane.last, locale) : t('legal.compliance.control.neverTested') }}</span>
            </li>
          </ul>
        </Tile>
      </template>
      <template v-if="first || late.length > 0 || ahead.length > 0" #beside="{ grips }">
        <Tile v-if="first" rank="signal" :title="t('legal.folder.waits')" :grips="grips">
          <p class="fault__what">{{ isolateFigures(tn('legal.compliance.control.openFaults', faults.length, { n: count(faults.length) })) }}</p>
          <p class="fault__of"><bdi>{{ said(first.control, locale, 'title') }}</bdi></p>
          <p class="fault__what">{{ isolateFigures(said(first, locale, 'description')) }}</p>
          <p class="fault__head">
            <span>{{ t('legal.compliance.control.severityOf', { severity: wordFor(meta.words.severities, first.severity, locale) }) }}</span>
            <span>{{ wordFor(meta.words.exception_states, first.state, locale) }}</span>
            <DateDue v-if="first.target_date" :on="first.target_date" />
            <strong v-if="first.overdue">{{ t('legal.compliance.control.late') }}</strong>
          </p>
          <p v-if="first.remediation_plan" class="fault__plan"><bdi>{{ first.remediation_plan }}</bdi></p>
          <p v-if="actions.mayWrite.value" class="do">
            <UiButton size="sm" variant="primary" @click="plan(first)">{{ t('legal.compliance.control.planRemedy') }}</UiButton>
            <UiButton v-if="first.may_close" size="sm" @click="close(first)">{{ t('legal.compliance.control.closeFault') }}</UiButton>
            <span v-else>{{ t('legal.compliance.control.notByTester') }}</span>
          </p>
        </Tile>
        <Tile v-else :hue="late.length > 0 ? 'coral' : 'amber'" :title="t(late.length > 0 ? 'legal.compliance.due.passed' : 'legal.compliance.due.next')" :grips="grips"><DueRows :items="late.length > 0 ? late : ahead" :workspace="workspace" :entity="entity" /></Tile>
      </template>
      <template v-if="first && (late.length > 0 || ahead.length > 0)" #default>
        <Tile v-if="late.length > 0" hue="coral" :title="t('legal.compliance.due.passed')"><DueRows :items="late" :workspace="workspace" :entity="entity" /></Tile>
        <Tile v-if="ahead.length > 0" hue="amber" :title="t('legal.compliance.due.next')"><DueRows :items="ahead" :workspace="workspace" :entity="entity" /></Tile>
      </template>
    </Gripping>

    <slot />

    <Sheet v-if="rows.length > 0" :title="t('legal.compliance.control.title')">
      <template v-if="actions.mayWrite.value" #acts><UiButton size="sm" @click="add">{{ t('legal.compliance.control.add') }}</UiButton></template>
      <div class="all">
        <FoldedRow v-for="control in rows" :key="control.id" :open="otherFaults(control).some((one) => one.state !== 'closed')">
          <template #what>
            <bdi class="name">{{ said(control, locale, 'title') }}</bdi> <span class="quiet mono"><bdi>{{ control.control_key }}</bdi></span>
            <span v-if="!control.complete" class="quiet block">{{ t('legal.compliance.stillMissing', { fields: parts(control) }) }}</span>
          </template>
          <template #stands>
            <StatusChip v-if="control.tests.length > 0" :tone="toneOf(control.tests[0].result)" :label="wordFor(meta.words.results, control.tests[0].result, locale)" />
            <StatusChip v-else tone="info" :label="t('legal.compliance.control.neverTested')" />
            <StatusChip v-if="!control.complete" tone="warning" :label="t('legal.compliance.control.incomplete')" />
          </template>

          <dl class="facts">
            <div v-if="said(control, locale, 'objective')"><dt>{{ t('legal.compliance.control.objective') }}</dt><dd><bdi>{{ said(control, locale, 'objective') }}</bdi></dd></div>
            <div v-if="answers(control).length > 0"><dt>{{ t('legal.compliance.control.answers') }}</dt><dd>{{ listed(answers(control), locale) }}</dd></div>
            <div><dt>{{ t('legal.compliance.form.owner') }}</dt><dd><bdi>{{ control.owner?.name ?? t('legal.compliance.nobody') }}</bdi></dd></div>
            <div v-if="control.test_frequency"><dt>{{ t('legal.compliance.control.frequency') }}</dt><dd>{{ wordFor(meta.words.frequencies, control.test_frequency, locale) }}</dd></div>
            <div v-if="control.required_evidence.length > 0"><dt>{{ t('legal.compliance.control.requiredEvidenceShort') }}</dt><dd>{{ listed(control.required_evidence, locale) }}</dd></div>
          </dl>

          <section v-for="fault in otherFaults(control)" :key="fault.id" class="fault">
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
            <UiButton size="sm" @click="test(control)">{{ t('legal.compliance.control.recordTest') }}</UiButton>
            <UiButton size="sm" variant="ghost" @click="revise(control)">{{ t('legal.compliance.revise') }}</UiButton>
          </p>
        </FoldedRow>
      </div>
    </Sheet>
  </ResourceState>
  <slot v-if="controls.blocked.value" />
</template>

<style scoped>
.figure { margin: 0; font-size: var(--type-6); line-height: var(--leading-tight); font-weight: var(--weight-lead); color: var(--text); }
.figure--word { margin-block-end: var(--space-2); font-size: var(--type-5); line-height: var(--leading-head); }
.figure__of { font-size: var(--type-4); line-height: var(--leading-head); font-weight: var(--weight-text); color: var(--text-2); }
.figure__less { font-weight: var(--weight-name); color: var(--text); }
.quiet { margin: 0; font-size: var(--type-1); font-weight: var(--weight-text); line-height: var(--leading-read); color: var(--text-2); }
.block { display: block; }
.bad { font-weight: var(--weight-name); color: var(--critical); }
/* A lane for each check, its tests in the order of their days. */
.lanes { flex: 1 1 auto; display: grid; grid-auto-rows: minmax(min-content, 1fr); gap: var(--space-4); margin: 0; padding: var(--space-5) 0 0; list-style: none; }
.lanes li { display: grid; grid-template: auto minmax(0, 1fr) / minmax(0, 1fr) auto; gap: var(--space-1) var(--space-4); align-items: baseline; }
.lanes__name { font-size: var(--type-2); line-height: var(--leading-body); font-weight: var(--weight-name); color: var(--text); }
.lanes__last { font-size: var(--type-1); color: var(--text-2); }
.lanes__tests { grid-column: 1 / -1; grid-row: 2; display: flex; align-self: stretch; gap: var(--space-1); min-block-size: var(--space-6); contain: size; }
.lanes__tests > * { flex: 1 1 0; block-size: 100%; }
.name { font-weight: var(--weight-name); }
.all { padding-block-end: var(--space-3); }
.all > :not(:first-child) { border-block-start: 1px solid var(--line); }
.facts { display: grid; gap: var(--space-2) var(--space-5); margin: 0; }
.facts dt { font-size: var(--type-1); color: var(--text-2); }
.facts dd { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
.fault { padding: var(--space-3) var(--space-4); background: var(--up); border-radius: var(--corner-inner); }
.fault p, .fault__of, .fault__what, .fault__plan, .fault__head { margin: 0; }
.fault__of { font-size: var(--type-4); line-height: var(--leading-head); font-weight: var(--weight-name); }
.fault__head { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-3); font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-2); }
.fault__what { font-size: var(--type-1); line-height: var(--leading-read); color: var(--text); }
.fault__plan { padding-inline-start: var(--space-3); border-inline-start: 2px solid currentcolor; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-2); }
.do { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); margin: var(--space-2) 0 0; font-size: var(--type-1); }
.tests { display: grid; gap: var(--space-3); margin: 0; padding: 0; list-style: none; }
.tests li { display: grid; gap: 0 var(--space-4); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
.tests__when { color: var(--text-2); font-variant-numeric: tabular-nums; }
@media (min-width: 760px) { .facts { grid-template-columns: 1fr 1fr; } .tests li { grid-template-columns: 14rem minmax(0, 1fr); } }
</style>
