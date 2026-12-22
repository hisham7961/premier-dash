<script setup>
/*
 * A report built from what the registers hold: which question, which columns, narrowed how. The same
 * choices make the file, so nobody opens a spreadsheet that says more or less than the page did.
 */
import { computed, reactive, ref, watch } from 'vue';
import PageSection from '../../../PageSection.vue';
import ReportTable from '../ReportTable.vue';
import ResourceState from '../../../ResourceState.vue';
import UiButton from '../../../UiButton.vue';
import UiField from '../../../UiField.vue';
import UiSelect from '../../../UiSelect.vue';
import { compliance as api, exportsApi } from '../../../../api/endpoints.js';
import { useEntityResource } from '../../../../composables/useLegalScope.js';
import { useI18n } from '../../../../i18n/index.js';
import { choicesFrom, said } from '../../../../lib/compliance.js';
import { saveResponse, tokenOf } from '../../../../lib/download.js';
import { formatNumber, toApiDate } from '../../../../lib/format.js';
import { isolateFigures } from '../../../figureText.js';
import { refusalsOf } from '../../../../lib/refusals.js';
import { useAuthStore } from '../../../../stores/auth.js';
import { useUiStore } from '../../../../stores/ui.js';

const props = defineProps({
    entity: { type: Number, required: true },
    actions: { type: Object, required: true },
    version: { type: Number, default: 0 },
    /** Only this report, without the choices: the evidence module shows one question. */
    only: { type: String, default: null },
});

const { t, tn, locale } = useI18n();
const auth = useAuthStore();
const ui = useUiStore();

const asked = reactive({ dataset: props.only ?? 'requirements', columns: [], module: '', status: '', jurisdiction_id: '' });
const page = ref(1);
const perPage = ref(50);

const catalogue = useEntityResource((entity, signal) => Promise.all([
    api.reports(entity, signal), api.modules(entity, 'controls', signal), api.modules(entity, 'technology', signal), api.jurisdictions(signal),
]).then(([reports, controls, technology, places]) => ({
    ...reports.data,
    formats: reports.meta.formats,
    // A module of both workspaces is one module.
    modules: [...new Map([...controls.data.modules, ...technology.data.modules].map((one) => [one.key, one])).values()]
        .filter((one) => one.permitted).map((one) => ({ ...one, value: one.key })),
    places: places.data.map((one) => ({ value: String(one.id), label: one.name, label_ar: one.name_ar })),
})), () => props.version);

const known = computed(() => catalogue.data.value ?? { reports: [], saved: [], modules: [], places: [], formats: [] });
const report = computed(() => known.value.reports.find((one) => one.key === asked.dataset));
const question = computed(() => ({
    columns: asked.columns, module: asked.module || null, status: asked.status || null, jurisdiction_id: asked.jurisdiction_id || null,
}));

const answer = useEntityResource(
    (entity, signal) => api.report(entity, asked.dataset, { ...question.value, page: page.value, per_page: perPage.value }, signal),
    () => JSON.stringify([asked, page.value, perPage.value, props.version]),
);
watch([() => JSON.stringify(asked), perPage], () => { page.value = 1; });

/** Another question has other columns and other statuses. */
function ask(dataset) {
    Object.assign(asked, { dataset, columns: [], status: '' });
}
const shows = (column) => asked.columns.length === 0 || asked.columns.includes(column.key);
function toggle(column) {
    const all = report.value.columns.map((one) => one.key);
    const now = asked.columns.length === 0 ? all : asked.columns;
    const next = all.filter((key) => (key === column.key ? !now.includes(key) : now.includes(key)));
    asked.columns = next.length === all.length ? [] : next;
}
const recall = (saved) => Object.assign(asked, {
    dataset: saved.dataset, columns: saved.columns, module: saved.filters.module ?? '', status: saved.filters.status ?? '',
    jurisdiction_id: saved.filters.jurisdiction_id ? String(saved.filters.jurisdiction_id) : '',
});

const keep = () => props.actions.ask({
    title: t('legal.compliance.report.keep'),
    note: t('legal.compliance.report.keepNote'),
    fields: [{ key: 'name', type: 'text', label: t('legal.compliance.report.name'), required: true, wide: true }],
    save: ({ name }) => api.saveReport(props.entity, { ...question.value, dataset: asked.dataset, name }),
});
const forget = (saved) => props.actions.act(`forget-${saved.id}`, () => api.forgetReport(props.entity, saved.id), 'legal.compliance.report.forgotten');

const taking = ref(null);
async function take(format) {
    taking.value = format;
    try {
        const made = await api.exportReport(props.entity, { ...question.value, dataset: asked.dataset, format });
        const file = await exportsApi.download(tokenOf(made.data.download_url));
        // The server names every table taken from a screen alike, so the name is given here.
        await saveResponse({ blob: () => file.blob() }, `compliance-${asked.dataset}-${toApiDate(new Date())}.${format}`);
    } catch (error) {
        ui.toast(refusalsOf(error, t, locale.value).join(' '), 'danger');
    } finally {
        taking.value = null;
    }
}
</script>

<template>
  <ResourceState :resource="catalogue" :rows="3">
    <PageSection v-if="!only && known.saved.length > 0" :title="t('legal.compliance.report.saved')" class="saved">
      <ul class="kept">
        <li v-for="one in known.saved" :key="one.id">
          <button type="button" class="kept__name" @click="recall(one)"><bdi>{{ one.name }}</bdi></button>
          <span class="quiet"><bdi>{{ one.saved_by }}</bdi></span>
          <UiButton v-if="actions.mayWrite.value" size="sm" variant="ghost" :loading="actions.busy.value === `forget-${one.id}`" @click="forget(one)">{{ t('legal.compliance.remove') }}</UiButton>
        </li>
      </ul>
    </PageSection>

    <PageSection :title="report ? said(report, locale) : ''" :subtitle="report ? said(report, locale, 'about') : null" framed>
      <template #actions>
        <UiButton v-if="!only && actions.mayWrite.value" size="sm" @click="keep">{{ t('legal.compliance.report.keep') }}</UiButton>
        <template v-if="auth.can('reports.export')">
          <UiButton v-for="format in known.formats" :key="format" size="sm" :loading="taking === format" :aria-label="t('legal.compliance.report.take', { format: format.toUpperCase() })" @click="take(format)">{{ format.toUpperCase() }}</UiButton>
        </template>
      </template>
      <div v-if="report" class="choices">
        <UiField v-if="!only" :label="t('legal.compliance.report.which')" for-id="report-which">
          <UiSelect id="report-which" :model-value="asked.dataset" :options="known.reports.map((one) => ({ value: one.key, label: said(one, locale) }))" @update:model-value="ask" />
        </UiField>
        <UiField :label="t('legal.compliance.report.module')" for-id="report-module">
          <UiSelect id="report-module" v-model="asked.module" :options="choicesFrom(known.modules, locale)" :placeholder="t('legal.compliance.report.every')" />
        </UiField>
        <UiField :label="t('legal.compliance.report.status')" for-id="report-status">
          <UiSelect id="report-status" v-model="asked.status" :options="choicesFrom(report.statuses, locale)" :placeholder="t('legal.compliance.report.every')" />
        </UiField>
        <UiField v-if="report.columns.some((column) => column.key === 'jurisdiction')" :label="t('legal.compliance.form.country')" for-id="report-country">
          <UiSelect id="report-country" v-model="asked.jurisdiction_id" :options="choicesFrom(known.places, locale)" :placeholder="t('legal.compliance.report.every')" />
        </UiField>
        <details class="columns">
          <summary>{{ isolateFigures(t('legal.compliance.report.columns', { shown: formatNumber(report.columns.filter(shows).length, { locale }), of: formatNumber(report.columns.length, { locale }) })) }}</summary>
          <div class="columns__all" role="group" :aria-label="t('legal.compliance.report.chooseColumns')">
            <label v-for="column in report.columns" :key="column.key"><input type="checkbox" :checked="shows(column)" @change="toggle(column)" /> {{ said(column, locale) }}</label>
          </div>
        </details>
      </div>
      <ResourceState :resource="answer" :rows="4">
        <p class="total">{{ isolateFigures(tn('legal.compliance.report.lines', answer.data.value.meta.total, { n: formatNumber(answer.data.value.meta.total, { locale }) })) }}</p>
        <ReportTable :answer="answer.data.value" @page="page = $event" @per-page="perPage = $event" />
      </ResourceState>
    </PageSection>
  </ResourceState>
</template>

<style scoped>
.choices { display: grid; gap: 12px 16px; padding: 14px 16px; border-block-end: 1px solid var(--border); }
.columns { grid-column: 1 / -1; font-size: 13.5px; color: var(--text-muted); }
.columns summary { width: fit-content; min-height: 32px; cursor: pointer; }
.columns__all { display: grid; grid-template-columns: repeat(auto-fill, minmax(11rem, 1fr)); gap: 0 16px; padding-block-start: 4px; color: var(--text); }
.columns__all label { display: flex; align-items: center; gap: 10px; min-height: 36px; }
.total { margin: 0; padding: 10px 16px; font-size: 13px; color: var(--text-muted); }
.saved { margin-block-end: 24px; }
.kept { margin: 0; padding: 0; list-style: none; border-block: 1px solid var(--border); }
.kept li { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 14px; padding: 6px 2px; }
.kept li + li { border-block-start: 1px solid var(--border); }
.kept__name { min-height: 36px; padding: 0; border: 0; background: none; font: inherit; font-size: 14.5px; font-weight: 600; color: var(--brand-ink); cursor: pointer; }
.quiet { font-size: 13px; color: var(--text-muted); }
@media (min-width: 640px) { .choices { grid-template-columns: repeat(auto-fit, minmax(12rem, 1fr)); } }
</style>
