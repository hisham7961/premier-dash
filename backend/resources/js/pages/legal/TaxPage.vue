<script setup>
/*
 * Tax settings: what was said about each company's tax, beside what Odoo recorded.
 *
 * The two are kept apart. What Odoo recorded (a tax, its rate, what it is used on and the
 * classification read from the record) is read-only here and everywhere. What is declared (the
 * registration, whether the reports offer their tax part, and the line of a return each tax is
 * reported on) groups figures and never changes one. Where the two disagree the server says so and
 * settles nothing.
 *
 * What a change to the declaration asks for waits until somebody else who may approve it agrees, and
 * is shown beside what holds now. Who may change which part is said company by company.
 *
 * What leads is what was said of the company's registration, over the lines of a return its taxes are reported on; a tax nobody has
 * decided about stands on the signal.
 *
 * Four settings left this page on 2026-12-19, because nothing read them: a default presentation,
 * "prices are entered including tax", "show tax columns in reports" and a reporting currency of a
 * company's own. The server takes them no longer, and their columns keep what was answered.
 */
import { computed, onMounted, ref, watch } from 'vue';
import ClosedPart from '../../components/ClosedPart.vue';
import BarField from '../../components/frame/BarField.vue';
import DataTable from '../../components/DataTable.vue';
import DateRangePill from '../../components/DateRangePill.vue';
import EarlierRegistrations from '../../components/legal/tax/EarlierRegistrations.vue';
import FactList from '../../components/legal/FactList.vue';
import FindingRows from '../../components/legal/FindingRows.vue';
import LeadArea from '../../components/layout/LeadArea.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import ListNotes from '../../components/legal/ListNotes.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import ResourceState from '../../components/ResourceState.vue';
import ReturnLines from '../../components/legal/tax/ReturnLines.vue';
import Sheet from '../../components/layout/Sheet.vue';
import SheetPart from '../../components/layout/SheetPart.vue';
import StateBlock from '../../components/StateBlock.vue';
import Tile from '../../components/layout/Tile.vue';
import UiButton from '../../components/UiButton.vue';
import UiSelect from '../../components/UiSelect.vue';
import WaitingChanges from '../../components/legal/WaitingChanges.vue';
import { tax as taxApi } from '../../api/endpoints.js';
import { formatDate, formatList, formatNumber } from '../../lib/format.js';
import { asWritten, inLocale, saidIn } from '../../lib/bilingual.js';
import { isolateFigures } from '../../components/figureText.js';
import { useDialog } from '../../composables/useDialog.js';
import { onSignal } from '../../lib/signal.js';
import { useAuthStore } from '../../stores/auth.js';
import { useFilterStore } from '../../stores/filters.js';
import { useI18n } from '../../i18n/index.js';
import { useResource } from '../../composables/useResource.js';

const auth = useAuthStore();
const filters = useFilterStore();
const { t, tn, locale } = useI18n();

const settings = useResource(() => taxApi.settings());
/** The one part of the page that reads a period, which is the period of every other screen. */
const checks = useResource(() => taxApi.consistency(filters.analyticsQuery));

const checksAreClosed = computed(() => auth.closedPartOf('legal.tax', 'consistency') !== null);
const readChecks = () => (checksAreClosed.value ? null : checks.load());

onMounted(() => { settings.load(); readChecks(); });
watch([() => filters.analyticsQuery, checksAreClosed], readChecks, { deep: true });

const companies = computed(() => settings.data.value?.data ?? []);
const meta = computed(() => settings.data.value?.meta ?? {});
const selected = ref(null);
const current = computed(() => companies.value.find(({ company_id }) => company_id === selected.value) ?? companies.value[0] ?? null);
const tab = computed({ get: () => current.value?.company_id ?? null, set: (id) => { selected.value = Number(id); } });
/** The company the figures of this page are of, where it is one: its settings are read beside them. */
const followed = () => (filters.companies.length === 1 && companies.value.some(({ company_id }) => company_id === filters.companies[0]) ? filters.companies[0] : null);
/** A notice brings somebody here to decide on a change, so the page opens on a company that has one for them. */
watch(companies, (all) => {
    selected.value ??= all.find(({ waiting }) => waiting?.some((one) => one.may_decide))?.company_id ?? followed() ?? all[0]?.company_id ?? null;
});
watch(() => filters.companies, () => { selected.value = followed() ?? selected.value; });
/** Each with the number of changes that wait on it, where any do. */
const tabs = computed(() => companies.value.map(({ company_id: value, company: label, waiting }) => ({
    value, label: waiting?.length > 0 ? `${label} (${formatNumber(waiting.length, { locale: locale.value })})` : label,
})));
const may = computed(() => current.value?.may ?? {});
const mayChange = computed(() => may.value.registrations === true || may.value.settings === true);
/** Companies whose tax settings are not for this reader, named beside those that are, with what it takes. */
const notShown = computed(() => (meta.value.withheld?.length > 0 ? t('admin.tax.notShown', {
    companies: formatList(meta.value.withheld.map(({ company }) => asWritten(company)), locale.value), why: saidIn(meta.value.withheld_because, locale.value),
}) : null));

const categories = computed(() => (meta.value.categories ?? []).map((one) => ({ value: one.id, label: inLocale(one, 'label', locale.value) })));
const categoryName = (id) => categories.value.find(({ value }) => value === id)?.label ?? id;
const states = computed(() => (meta.value.states ?? []).map((state) => ({ value: state, label: t(`admin.tax.states.${state}`) })));

const SEVERITY_TONES = { high: 'danger', medium: 'warning', low: 'info' };
const USED_ON = { sale: 'sales', purchase: 'purchase', none: 'none' };

const declared = computed(() => {
    const said = current.value.settings;

    return [
        { key: 'number', label: t('admin.tax.registrationNumber'), value: said.registration_number },
        { key: 'from', label: t('admin.tax.registeredFrom'), value: said.registered_from && formatDate(said.registered_from, locale.value) },
        { key: 'until', label: t('admin.tax.registeredUntil'), value: said.registered_until && formatDate(said.registered_until, locale.value) },
        { key: 'reports', label: t('admin.tax.reportsVisible'), value: t(said.reports_visible ? 'app.yes' : 'app.no') },
        { key: 'note', label: t('admin.tax.note'), value: said.note },
    ];
});

/** What is on record about its tax, which stays whatever is chosen here. */
const kept = computed(() => {
    const held = current.value.on_record;
    const count = (n) => formatNumber(n, { locale: locale.value });

    return [
        { key: 'books', label: t('admin.tax.kept.inTheBooks'), value: t(held.in_the_books ? 'app.yes' : 'app.no') },
        { key: 'returns', label: t('admin.tax.kept.returns'), value: count(held.returns) },
        { key: 'payments', label: t('admin.tax.kept.payments'), value: count(held.payments) },
        { key: 'claims', label: t('admin.tax.kept.claims'), value: count(held.claims) },
        { key: 'events', label: t('admin.tax.kept.events'), value: count(held.other_events) },
    ];
});
const earlier = computed(() => (current.value.earlier_registrations ?? []).map((one, at) => ({ ...one, key: at })));

/** A tax nobody has decided about is why this page exists, so it is counted aloud. */
const undecided = computed(() => (current.value?.taxes ?? []).filter(({ category }) => category === null));
/** The lines of a return this company uses, each with the taxes that are reported on it. */
const lines = computed(() => (current.value.settings.enabled_categories ?? []).map((key) => ({
    key, name: categoryName(key), taxes: (current.value.taxes ?? []).filter(({ category }) => category === key).map(({ name }) => name),
})));
/** The signal asks for the registration, and then the act stands there and not in the head as well. */
const asksHere = computed(() => mayChange.value && Boolean(current.value) && undecided.value.length === 0 && isUnsaid.value);
const isUnsaid = computed(() => !['registered', 'not_registered'].includes(current.value.settings.registration_state));

/** `amount` has four places in the column, and an invoice says 5%. */
function rate(value) {
    const number = Number(value);

    return `${Number.isFinite(number) ? Number(number.toFixed(4)) : value}%`;
}

const columns = computed(() => [
    { key: 'name', label: t('admin.tax.taxName') },
    { key: 'use', label: t('admin.tax.use') },
    { key: 'rate', label: t('admin.tax.rate'), align: 'end' },
    { key: 'classification', label: t('admin.tax.odooSays') },
    { key: 'category', label: t('admin.tax.category') },
    ...(may.value.settings === true ? [{ key: 'actions', label: '' }] : []),
]);

const findings = computed(() => (checks.data.value?.data ?? []).map((finding, at) => ({
    key: `${finding.code}-${at}`,
    name: inLocale(finding, 'title', locale.value),
    state: finding.company,
    tone: SEVERITY_TONES[finding.severity] ?? 'warning',
    says: inLocale(finding, 'detail', locale.value),
})));

/** A change was agreed to, refused or taken back, and what holds now is the server's to say. */
function changed() {
    settings.load();
    checks.load();
}

// Both answer with all of the settings, so the page shows what was saved and not what was typed.
const dialog = useDialog((fresh) => { settings.data.value = fresh; checks.load(); });

const changeSettings = () => {
    const { company_id: company, settings } = current.value;
    const held = { ...settings, registration_state: settings.registration_state ?? 'unknown', reports_visible: settings.reports_visible ?? true };
    /** The registration is one permission, and how the tax is divided and shown is another. */
    const [registration, division] = [may.value.registrations === true, may.value.settings === true];

    dialog.ask({
        title: t('admin.tax.title'),
        body: `${current.value.company}. ${t('admin.tax.waitsFor')}`,
        size: 'lg',
        held,
        fields: [
            ...(registration ? [
                { key: 'registration_state', type: 'choice', label: t('admin.tax.registration'), options: states.value, required: true },
                { key: 'registration_number', type: 'text', label: t('admin.tax.registrationNumber') },
                { key: 'registered_from', type: 'date', label: t('admin.tax.registeredFrom') },
                { key: 'registered_until', type: 'date', label: t('admin.tax.registeredUntil') },
            ] : []),
            ...(division ? [
                { key: 'enabled_categories', type: 'several', label: t('admin.tax.enabledCategories'), options: categories.value },
                { key: 'reports_visible', type: 'yes_no', label: t('admin.tax.reportsVisible'), required: true },
            ] : []),
            { key: 'note', type: 'long', label: t('admin.tax.note'), placeholder: t('admin.tax.notePlaceholder') },
        ],
        // Both are always asked for, and the one that is not theirs goes back as it is.
        send: (body) => taxApi.updateSettings(company, { registration_state: held.registration_state, reports_visible: held.reports_visible, ...body }),
    });
};

/** Only the lines Odoo's own record leaves open: the server works them out, and checks the answer against them. */
const decide = (row) => dialog.ask({
    title: t('admin.tax.assignTitle'),
    body: `${row.name}. ${t('admin.tax.assignHint')} ${t('admin.tax.waitsFor')}`,
    held: { category: row.category },
    fields: [
        {
            key: 'category', type: 'choice', label: t('admin.tax.category'), placeholder: t('admin.tax.unassigned'), wide: true,
            options: (row.category_candidates ?? []).map((id) => ({ value: id, label: categoryName(id) })),
        },
        { key: 'note', type: 'text', label: t('admin.tax.assignNote'), wide: true },
    ],
    // No line is an answer as well: the decision is taken back.
    send: (body) => taxApi.assignCategory(row.id, { category: null, ...body }),
});
</script>

<template>
  <LegalPage :title="t('admin.tax.title')" :subtitle="t('admin.tax.lead')">
    <template #actions>
      <UiButton v-if="mayChange && !asksHere" variant="primary" size="sm" @click="changeSettings">{{ t('app.edit') }}</UiButton>
    </template>

    <template v-if="companies.length > 1" #choices>
      <BarField :label="t('admin.tax.company')" for-id="tax-company"><UiSelect id="tax-company" v-model="tab" :options="tabs" /></BarField>
    </template>

    <ResourceState :resource="settings" :rows="8">
      <StateBlock v-if="!current && notShown" state="forbidden" :body="isolateFigures(notShown)" :retryable="false" />
      <StateBlock v-else-if="!current" state="empty" />
      <template v-else>
        <LeadArea form="step" :label="current.company" :period="current.currency" :statement="t(`admin.tax.states.${current.settings.registration_state}`)" :finding="current.settings.configured ? inLocale(current.registration_kind, 'label', locale) : t('admin.tax.notConfigured')">
          <ReturnLines :lines="lines" :undecided="undecided.map(({ name }) => name)" :title="t('admin.tax.enabledCategories')" :open="t('admin.tax.unassigned')" />
          <template #beside="{ grips }">
            <Tile v-if="undecided.length > 0" v-bind="onSignal(may.settings === true)" :title="t('admin.tax.unassigned')" :grips="grips">
              <p class="large">{{ tn('admin.tax.uncategorisedCount', undecided.length) }}</p>
              <p class="says">{{ t('admin.tax.uncategorisedWarning') }}</p>
              <UiButton v-if="may.settings === true" class="act" variant="primary" size="sm" @click="decide(undecided[0])">{{ t('admin.tax.assign') }}</UiButton>
            </Tile>
            <Tile v-else v-bind="onSignal(asksHere)" :title="t('admin.tax.registration')" :grips="grips">
              <p v-if="isUnsaid" class="asks">{{ isolateFigures(t('legal.taxRegister.findings.unsaid', { company: asWritten(current.company) })) }}</p>
              <p v-else class="large">{{ current.settings.registration_number ?? t(`admin.tax.states.${current.settings.registration_state}`) }}</p>
              <UiButton v-if="asksHere" class="act" variant="primary" size="sm" @click="changeSettings">{{ t('app.edit') }}</UiButton>
            </Tile>
          </template>
          <template #others>
            <Tile v-if="current.on_record" :title="t('admin.tax.kept.title')" hue="sky">
              <dl class="counts"><div v-for="one in kept" :key="one.key"><dt>{{ one.label }}</dt> <dd class="num">{{ one.value }}</dd></div></dl>
            </Tile>
          </template>
        </LeadArea>
        <ListNotes v-if="current.on_record" :notes="[inLocale(current.on_record, 'text', locale)]" />
        <WaitingChanges :changes="current.waiting" :desk="taxApi.changes" @changed="changed" />

        <Sheet :title="t('admin.tax.taxes')" :notes="[inLocale(meta, 'note', locale)].filter(Boolean)">
          <NothingYet v-if="current.taxes.length === 0" :text="t('admin.tax.noTaxes')" />
          <SheetPart v-else flush>
          <DataTable :columns="columns" :rows="current.taxes" row-key="id">
            <template #cell-name="{ row }">
              <bdi>{{ row.name }}</bdi>
              <span v-if="!row.active" class="quiet">{{ t('admin.tax.archived') }}</span>
            </template>
            <template #cell-use="{ row }">{{ t(`admin.tax.${USED_ON[row.type_tax_use] ?? 'none'}`) }}</template>
            <template #cell-rate="{ row }">
              <span v-if="row.amount_type === 'percent'" class="num">{{ rate(row.rate) }}</span>
              <span v-else class="quiet">{{ inLocale(row, 'classification_label', locale) }}</span>
            </template>
            <template #cell-classification="{ row }">{{ inLocale(row, 'classification_label', locale) }}</template>
            <template #cell-category="{ row }">
              <span v-if="row.category">{{ categoryName(row.category) }}</span>
              <span v-else class="quiet">{{ t('admin.tax.unassigned') }}</span>
            </template>
            <template #cell-actions="{ row }">
              <UiButton variant="ghost" size="sm" @click="decide(row)">{{ t('admin.tax.assign') }}</UiButton>
            </template>
          </DataTable>
          </SheetPart>
          <template #margin><FactList :facts="declared" /></template>
        </Sheet>
        <Sheet v-if="earlier.length > 0" :title="t('legal.taxRegister.before.title')" :notes="[t('legal.taxRegister.before.note')]"><SheetPart flush><EarlierRegistrations :registrations="earlier" /></SheetPart></Sheet>
        <p v-if="notShown" class="unshown">{{ isolateFigures(notShown) }}</p>
      </template>
    </ResourceState>

    <ClosedPart v-if="current" part="consistency" />
    <Sheet v-if="current && !checksAreClosed" :title="t('admin.tax.consistency')" :notes="[inLocale(checks.data.value?.meta ?? {}, 'note', locale)].filter(Boolean)">
      <template #acts><DateRangePill /></template>
      <ResourceState :resource="checks">
        <NothingYet v-if="findings.length === 0" :text="t('admin.tax.consistencyAgrees')" />
        <FindingRows v-else :rows="findings" />
      </ResourceState>
    </Sheet>
    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
.large { margin: 0; font-size: var(--figure-middle); font-weight: var(--weight-lead); line-height: var(--leading-head); overflow-wrap: anywhere; }
.asks { margin: 0 0 var(--space-3); font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-body); }
.says { margin: var(--space-2) 0 var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); }
.act { align-self: flex-start; margin-block-start: auto; }
.counts { display: grid; grid-template-columns: repeat(auto-fit, minmax(120px, 1fr)); gap: var(--space-3) var(--space-5); margin: 0; font-size: var(--type-1); line-height: var(--leading-head); }
.counts > div { display: flex; flex-direction: column; justify-content: space-between; }
.counts dd { margin: 0; font-size: var(--figure-middle); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.unshown { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.quiet { font-size: var(--type-1); color: var(--text-2); }
bdi + .quiet { display: block; }
</style>
