<script setup>
/*
 * Putting a report together: its figures, how they are split, and over which days.
 *
 * A figure is split only by what is recorded with it, so what can be chosen second follows from
 * what was chosen first.
 */
import { computed, ref, watch } from 'vue';
import ActDialog from '../ActDialog.vue';
import FormFields from '../FormFields.vue';
import { customReports as api } from '../../../api/endpoints.js';
import { useAct } from '../../../composables/useAct.js';
import { inLocale } from '../../../lib/bilingual.js';
import { PERIODS, isForAProgram } from '../../../lib/customReports.js';
import { openWith, sendable } from '../../../lib/formFields.js';
import { useI18n } from '../../../i18n/index.js';

/** What `useReportForm()` opened. */
const props = defineProps({ dialog: { type: Object, required: true } });
const { spec, close, done } = props.dialog;

const { t, locale } = useI18n();
const { busy, refusals, run, forget } = useAct();

/** The subjects an authority asks about stand first. */
const FIRST = ['tax', 'finance', 'profit', 'sales'];
const keysOf = (rows) => rows.filter(({ key }) => key !== null).map(({ key }) => key);

const values = ref({});
const held = computed(() => {
    const report = spec.value?.report;

    return report
        ? { ...report, figures: keysOf(report.figures), grouping: keysOf(report.grouping) }
        : { range: 'last_quarter', format: 'pdf', shared: false };
});

/** What there is to choose, and whatever the report already holds that is no longer among it. */
function offered(rows, before, chosen) {
    const known = rows.map((row) => ({ value: row.id, label: inLocale(row, 'label', locale.value), group: row.group }));
    const gone = (before ?? []).filter(({ key }) => key !== null && (chosen ?? []).includes(key) && !rows.some(({ id }) => id === key));

    return [...known, ...gone.map((row) => ({ value: row.key, label: inLocale(row, 'label', locale.value) }))];
}

const chosen = computed(() => (spec.value?.figures ?? []).filter(({ id }) => values.value.figures?.includes(id)));
const figures = computed(() => {
    const rank = ({ group }) => (FIRST.indexOf(group) + 1 || FIRST.length + 1);

    return offered([...(spec.value?.figures ?? [])].sort((a, b) => rank(a) - rank(b)), spec.value?.report?.figures, values.value.figures)
        .map((row) => ({ ...row, group: row.group && t(`metricGroup.${row.group}`) }));
});
const groupings = computed(() => {
    const fit = (spec.value?.groupings ?? []).filter((row) => row.available && chosen.value.every(({ dimensions }) => dimensions.includes(row.id)));

    return offered(fit, chosen.value.length === 0 ? spec.value?.report?.grouping : [], values.value.grouping).map(({ value, label }) => ({ value, label }));
});
/** What stands on one day, such as a stock balance, is not split into months. */
const overTime = computed(() => chosen.value.length > 0 && chosen.value.every(({ aggregation }) => aggregation !== 'semi_additive'));
/** One this reader's role does not open cannot be offered, and so is not kept. */
const loses = computed(() => [...(spec.value?.report?.figures ?? []), ...(spec.value?.report?.grouping ?? [])].some(({ withheld }) => withheld));

const periods = computed(() => [...new Set([...PERIODS, held.value.range, 'custom'])].filter(Boolean).map((value) => ({ value, label: t(value === 'custom' ? 'legal.filing.reports.form.days' : `range.${value}`) })));
const fields = computed(() => [
    { key: 'name', type: 'text', label: t('legal.filing.reports.form.name'), required: true, wide: true },
    { key: 'description', type: 'long', label: t('legal.filing.reports.form.description') },
    { key: 'figures', type: 'several', label: t('legal.filing.reports.form.figures'), hint: t('legal.filing.reports.form.figuresHint'), required: true, options: figures.value },
    { key: 'grouping', type: 'several', label: t('legal.filing.reports.form.grouping'), hint: t('legal.filing.reports.form.groupingHint'), options: groupings.value, when: () => chosen.value.length > 0 && groupings.value.length > 0 },
    { key: 'grain', type: 'choice', label: t('legal.filing.reports.form.grain'), placeholder: t('legal.filing.reports.form.noGrain'), options: (spec.value?.grains ?? []).map((row) => ({ value: row.id, label: row[locale.value] ?? row.en })), when: () => overTime.value },
    { key: 'range', type: 'choice', label: t('legal.filing.period'), required: true, options: periods.value },
    { key: 'start', type: 'date', label: t('legal.filing.reports.form.from'), required: true, when: ({ range }) => range === 'custom' },
    { key: 'end', type: 'date', label: t('legal.filing.reports.form.to'), required: true, when: ({ range }) => range === 'custom' },
    {
        key: 'format',
        type: 'choice',
        label: t('legal.filing.reports.form.format'),
        required: true,
        hint: isForAProgram(values.value.format) ? t('legal.filing.reports.form.forAProgram') : null,
        options: [['pdf', 'PDF'], ['xlsx', 'Excel'], ['csv', 'CSV'], ['xml', 'XML'], ['json', 'JSON']].map(([value, label]) => ({ value, label })),
    },
    { key: 'shared', type: 'yes_no', label: t('legal.filing.reports.form.shared') },
]);
const ready = computed(() => {
    const { name, figures: some, range, start, end } = values.value;

    return Boolean(name?.trim() && some?.length > 0 && range && (range !== 'custom' || (start && end)));
});

watch(spec, (now) => {
    if (now === null) return;
    forget();
    values.value = openWith(fields.value, held.value);
}, { immediate: true });
// A split the figures no longer have in common goes with the figure that ruled it out.
watch(() => values.value.figures, () => {
    if (values.value.grouping) values.value.grouping = values.value.grouping.filter((key) => groupings.value.some(({ value }) => value === key));
});

async function send() {
    const report = spec.value.report;
    let answer = null;
    const saved = await run(async () => {
        const body = sendable(fields.value, values.value, held.value);
        answer = await (report ? api.change(report.id, body) : api.make(body));
    });
    if (!saved) return;

    close();
    done(answer);
}
</script>

<template>
  <ActDialog
    :open="spec !== null"
    size="lg"
    :title="t(spec?.report ? 'legal.filing.reports.change' : 'legal.filing.reports.make')"
    :action="t('legal.filing.reports.form.save')"
    :body="loses ? t('legal.filing.reports.form.loses') : null"
    :disabled="!ready"
    :busy="busy"
    :refusals="refusals"
    @close="close"
    @done="send"
  >
    <FormFields v-if="spec" v-model="values" :fields="fields" />
  </ActDialog>
</template>
