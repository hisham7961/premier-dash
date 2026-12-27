<script setup>
/*
 * A report built from what the registers hold: which question, which columns, narrowed how. The same
 * choices make the file, so nobody opens a spreadsheet that says more or less than the page did.
 */
import { computed, reactive, ref, watch } from 'vue';
import FileNeeds from '../../../FileNeeds.vue';
import PageSection from '../../../PageSection.vue';
import PickSeveral from '../../PickSeveral.vue';
import ReportTable from '../ReportTable.vue';
import ResourceState from '../../../ResourceState.vue';
import UiButton from '../../../UiButton.vue';
import UiField from '../../../UiField.vue';
import UiInput from '../../../UiInput.vue';
import UiSelect from '../../../UiSelect.vue';
import WaitedFile from '../../../WaitedFile.vue';
import { compliance as api, exportsApi } from '../../../../api/endpoints.js';
import { useEntityResource } from '../../../../composables/useLegalScope.js';
import { useWaitedFile } from '../../../../composables/useWaitedFile.js';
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
    /** The report it begins with, where the reader may ask for it. */
    begins: { type: String, default: null },
});

const { t, tn, locale } = useI18n();
const auth = useAuthStore();
const ui = useUiStore();

const everything = { columns: [], module: '', status: '', jurisdiction_id: '', documents: '', from: '', to: '', others: [] };
/** An adviser begins with the one their page was opened for, and otherwise with the first that was given to them. */
const first = auth.isFromOutside ? (auth.engagement?.pages ?? []).filter((one) => one.startsWith('report:')).map((one) => one.slice(7)) : ['requirements'];
const asked = reactive({ dataset: props.only ?? (first.includes(props.begins) ? props.begins : first[0] ?? ''), ...everything });
const page = ref(1);
const perPage = ref(50);

/** The modules an answer can be narrowed to. They are pages of the business, and an adviser is given no list of them. */
async function modulesOf(entity, signal) {
    if (auth.isFromOutside) return [];
    const workspaces = await Promise.all(['controls', 'technology'].map((one) => api.modules(entity, one, signal)));

    // A module of both workspaces is one module.
    return [...new Map(workspaces.flatMap(({ data }) => data.modules).map((one) => [one.key, one])).values()]
        .filter((one) => one.permitted).map((one) => ({ ...one, value: one.key }));
}

const catalogue = useEntityResource((entity, signal) => Promise.all([
    api.reports(entity, signal), modulesOf(entity, signal), api.jurisdictions(signal),
]).then(([reports, modules, places]) => ({
    ...reports.data,
    formats: reports.meta.formats,
    documents: reports.meta.documents,
    others: (reports.meta.entities ?? []).map((one) => ({ ...one, value: String(one.id) })),
    mayPackage: reports.meta.may_package === true,
    packageNeeds: reports.meta.package_needs ?? null,
    modules,
    places: places.data.map((one) => ({ value: String(one.id), label: one.name, label_ar: one.name_ar })),
})), () => props.version);

const known = computed(() => catalogue.data.value ?? { reports: [], saved: [], modules: [], places: [], formats: [], documents: [], others: [] });
const report = computed(() => known.value.reports.find((one) => one.key === asked.dataset));
const hasCountry = (one) => one.columns.some((column) => column.key === 'jurisdiction');
/** A period that ends before it begins is no question: no list is shown for it, and none is kept or taken. */
const backwards = computed(() => asked.from !== '' && asked.to !== '' && asked.to < asked.from);
const question = computed(() => ({
    columns: asked.columns, module: asked.module || null, status: asked.status || null, jurisdiction_id: asked.jurisdiction_id || null,
    documents: asked.documents || null, from: asked.from || null, to: (!backwards.value && asked.to) || null,
    // Left out altogether where nobody added another: an empty list would name no entity at all.
    entities: asked.others.length > 0 ? [props.entity, ...asked.others.map(Number)] : undefined,
}));

const answer = useEntityResource(
    async (entity, signal) => asked.dataset === '' ? null : api.report(entity, asked.dataset, { ...question.value, page: page.value, per_page: perPage.value }, signal),
    () => JSON.stringify([asked.dataset, question.value, page.value, perPage.value, props.version]),
);
watch([() => JSON.stringify(asked), perPage], () => { page.value = 1; });

/** Another question has other columns and other statuses, and may know no country and no papers. */
function ask(dataset) {
    const next = known.value.reports.find((one) => one.key === dataset);
    Object.assign(asked, {
        dataset, columns: [], status: '',
        jurisdiction_id: hasCountry(next) ? asked.jurisdiction_id : '', documents: next.counts_documents ? asked.documents : '',
    });
}
const shows = (column) => asked.columns.length === 0 || asked.columns.includes(column.key);
function toggle(column) {
    const all = report.value.columns.map((one) => one.key);
    const now = asked.columns.length === 0 ? all : asked.columns;
    const next = all.filter((key) => (key === column.key ? !now.includes(key) : now.includes(key)));
    asked.columns = next.length === all.length ? [] : next;
}
function recall({ dataset, columns, filters: { entities = [], ...filters } }) {
    Object.assign(asked, {
        ...everything, ...filters, dataset, columns,
        jurisdiction_id: filters.jurisdiction_id ? String(filters.jurisdiction_id) : '',
        others: entities.filter((one) => one !== props.entity).map(String),
    });
}

const keep = () => props.actions.ask({
    title: t('legal.compliance.report.keep'),
    note: t('legal.compliance.report.keepNote'),
    fields: [{ key: 'name', type: 'text', label: t('legal.compliance.report.name'), required: true, wide: true }],
    save: ({ name }) => api.saveReport(props.entity, { ...question.value, dataset: asked.dataset, name }),
});
const forget = (saved) => props.actions.act(`forget-${saved.id}`, () => api.forgetReport(props.entity, saved.id), 'legal.compliance.report.forgotten');

/** Of the reports an adviser was given, a file only of those that were given to take away. */
const mayTake = computed(() => auth.can('reports.export') && (!auth.isFromOutside || (auth.engagement?.pages_to_take ?? []).includes(`report:${asked.dataset}`)));
const taking = ref(null);
const { waited, ready } = useWaitedFile();
async function fetched(format, name, make) {
    if (taking.value !== null) return;
    taking.value = format;
    try {
        const made = await ready(await make());
        if (made === null) return;
        const file = await exportsApi.download(tokenOf(made.download_url));
        // The server names every table taken from a screen alike, so the name is given here.
        await saveResponse({ blob: () => file.blob() }, `compliance-${name}-${toApiDate(new Date())}.${format}`);
    } catch (error) {
        ui.toast(refusalsOf(error, t, locale.value).join(' '), 'danger');
    } finally {
        taking.value = null;
    }
}
const take = (format) => fetched(format, asked.dataset, () => api.exportReport(props.entity, { ...question.value, dataset: asked.dataset, format }));
/** Everything behind the registers, whatever the choices above are. */
const takeAll = () => fetched('zip', 'evidence-package', () => api.evidencePackage(props.entity));
</script>

<template>
  <ResourceState :resource="catalogue" :rows="3">
    <PageSection v-if="!only && known.saved.length > 0" :title="t('legal.compliance.report.saved')" class="saved">
      <ul class="kept">
        <li v-for="one in known.saved" :key="one.id">
          <button type="button" class="kept__name" @click="recall(one)"><bdi>{{ one.name }}</bdi></button>
          <span class="quiet"><bdi>{{ one.saved_by }}</bdi></span>
          <span v-if="one.entities_left_out > 0" class="quiet">{{ isolateFigures(tn('legal.compliance.report.leftOut', one.entities_left_out, { n: formatNumber(one.entities_left_out, { locale }) })) }}</span>
          <UiButton v-if="actions.mayWrite.value" size="sm" variant="ghost" :loading="actions.busy.value === `forget-${one.id}`" @click="forget(one)">{{ t('legal.compliance.remove') }}</UiButton>
        </li>
      </ul>
    </PageSection>

    <PageSection :title="report ? said(report, locale) : ''" :subtitle="report ? said(report, locale, 'about') : null" framed>
      <template #actions>
        <div class="acts">
          <UiButton v-if="!only && actions.mayWrite.value" size="sm" :disabled="backwards" @click="keep">{{ t('legal.compliance.report.keep') }}</UiButton>
          <template v-if="mayTake">
            <UiButton v-for="format in known.formats" :key="format" size="sm" :disabled="backwards" :loading="taking === format" :aria-label="t('legal.compliance.report.take', { format: format.toUpperCase() })" @click="take(format)">{{ format.toUpperCase() }}</UiButton>
          </template>
        </div>
      </template>
      <WaitedFile v-if="waited && waited.format !== 'zip'" :file="waited" />
      <div v-if="report" class="choices">
        <UiField v-if="!only" :label="t('legal.compliance.report.which')" for-id="report-which" class="choices__wide">
          <UiSelect id="report-which" :model-value="asked.dataset" :options="known.reports.map((one) => ({ value: one.key, label: said(one, locale) }))" @update:model-value="ask" />
        </UiField>
        <UiField v-if="known.modules.length > 0" :label="t('legal.compliance.report.module')" for-id="report-module">
          <UiSelect id="report-module" v-model="asked.module" :options="choicesFrom(known.modules, locale)" :placeholder="t('legal.compliance.report.every')" />
        </UiField>
        <UiField :label="t('legal.compliance.report.status')" for-id="report-status">
          <UiSelect id="report-status" v-model="asked.status" :options="choicesFrom(report.statuses, locale)" :placeholder="t('legal.compliance.report.every')" />
        </UiField>
        <UiField v-if="hasCountry(report)" :label="t('legal.compliance.form.country')" for-id="report-country">
          <UiSelect id="report-country" v-model="asked.jurisdiction_id" :options="choicesFrom(known.places, locale)" :placeholder="t('legal.compliance.report.every')" />
        </UiField>
        <UiField v-if="report.counts_documents" :label="t('legal.compliance.report.documents')" for-id="report-documents">
          <UiSelect id="report-documents" v-model="asked.documents" :options="choicesFrom(known.documents, locale)" :placeholder="t('legal.compliance.report.every')" />
        </UiField>
        <UiField :label="t('legal.compliance.report.from')" for-id="report-from">
          <UiInput id="report-from" v-model="asked.from" type="date" :max="asked.to || null" />
        </UiField>
        <UiField :label="t('legal.compliance.report.to')" for-id="report-to" :error="backwards ? t('legal.compliance.report.backwards') : null">
          <UiInput id="report-to" v-model="asked.to" type="date" :min="asked.from || null" :invalid="backwards" />
        </UiField>
        <UiField v-if="known.others.length > 0" :label="t('legal.compliance.report.others')" for-id="report-others">
          <PickSeveral id="report-others" v-model="asked.others" :options="choicesFrom(known.others, locale)" />
        </UiField>
        <p v-if="asked.from || asked.to" class="choices__wide quiet">{{ said(report, locale, 'period') }}</p>
        <details class="columns">
          <summary>{{ isolateFigures(t('legal.compliance.report.columns', { shown: formatNumber(report.columns.filter(shows).length, { locale }), of: formatNumber(report.columns.length, { locale }) })) }}</summary>
          <div class="columns__all" role="group" :aria-label="t('legal.compliance.report.chooseColumns')">
            <label v-for="column in report.columns" :key="column.key"><input type="checkbox" :checked="shows(column)" @change="toggle(column)" /> {{ said(column, locale) }}</label>
          </div>
        </details>
      </div>
      <ResourceState v-if="!backwards" :resource="answer" :rows="4">
        <p class="total">{{ isolateFigures(tn('legal.compliance.report.lines', answer.data.value.meta.total, { n: formatNumber(answer.data.value.meta.total, { locale }) })) }}</p>
        <ReportTable :answer="answer.data.value" @page="page = $event" @per-page="perPage = $event" />
      </ResourceState>
    </PageSection>

    <PageSection v-if="asked.dataset === 'evidence' && (known.mayPackage || known.packageNeeds)" :title="t('legal.compliance.report.package')" :subtitle="t('legal.compliance.report.packageNote')" class="package">
      <template v-if="known.mayPackage" #actions>
        <UiButton size="sm" :loading="taking === 'zip'" @click="takeAll">{{ t('legal.compliance.report.packageTake') }}</UiButton>
      </template>
      <WaitedFile v-if="waited && waited.format === 'zip'" :file="waited" />
      <FileNeeds :needs="known.packageNeeds" />
    </PageSection>
  </ResourceState>
</template>

<style scoped>
.choices { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--space-3) var(--space-4); padding: var(--space-4) var(--space-4); border-block-end: 1px solid var(--border); }
.choices__wide { grid-column: 1 / -1; margin: 0; }
.columns { grid-column: 1 / -1; font-size: var(--type-1); color: var(--text-muted); }
.columns summary { width: fit-content; min-height: 32px; cursor: pointer; }
.columns__all { display: grid; grid-template-columns: repeat(auto-fill, minmax(11rem, 1fr)); gap: 0 var(--space-4); padding-block-start: var(--space-1); color: var(--text); }
.columns__all label { display: flex; align-items: center; gap: var(--space-2); min-height: 36px; }
.total { margin: 0; padding: var(--space-3) var(--space-4); font-size: var(--type-1); color: var(--text-muted); }
.saved { margin-block-end: var(--space-5); }
.acts { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.package { margin-block-start: var(--space-5); padding-block-start: var(--space-5); border-block-start: 1px solid var(--border); }
.kept { margin: 0; padding: 0; list-style: none; border-block: 1px solid var(--border); }
.kept li { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); padding: var(--space-2) var(--space-1); }
.kept li + li { border-block-start: 1px solid var(--border); }
.kept__name { min-height: 36px; padding: 0; border: 0; background: none; font: inherit; font-size: var(--type-2); font-weight: 500; color: var(--brand-ink); cursor: pointer; }
.quiet { font-size: var(--type-1); color: var(--text-muted); }
@media (min-width: 640px) {
    .choices { grid-template-columns: repeat(auto-fit, minmax(12rem, 1fr)); }
    .field.choices__wide { grid-column: auto; }
}
</style>
