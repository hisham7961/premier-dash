<script setup>
/*
 * Tax settings — what the owner has said, against what Odoo recorded.
 *
 * Four routes have existed since the tax work landed (`tax/settings`, `tax/consistency`,
 * `PUT tax/settings/{company}`, `PUT tax/taxes/{tax}/category`) and nothing called any of
 * them: there was no screen on either client, so `tax_category_assignments` had exactly one
 * writer — the controller — and no way to reach it. The *Tax by return line* report could
 * therefore only ever answer `unknown`, which is what its own methodology says it does for a
 * tax nobody has decided about (TAX-02).
 *
 * Two kinds of statement live here and the page keeps them apart, because conflating them is
 * how an application starts overruling the books:
 *
 *   · What Odoo recorded — the tax, its rate, what it is used on, and the classification the
 *     mirror derived from the record. Read-only here and everywhere.
 *   · What the owner declares — registration, presentation defaults, and which line of a
 *     return each tax is reported on. Presentation and grouping only.
 *
 * Where the two disagree the server reports it rather than resolving it, and the findings are
 * printed at the foot of this page over the period in the global filter.
 */
import { computed, onMounted, ref, watch } from 'vue';
import PageBody from '../../components/PageBody.vue';
import PageHeader from '../../components/PageHeader.vue';
import UiCard from '../../components/UiCard.vue';
import UiButton from '../../components/UiButton.vue';
import UiModal from '../../components/UiModal.vue';
import UiField from '../../components/UiField.vue';
import UiInput from '../../components/UiInput.vue';
import UiSelect from '../../components/UiSelect.vue';
import UiSwitch from '../../components/UiSwitch.vue';
import StatusChip from '../../components/StatusChip.vue';
import StateBlock from '../../components/StateBlock.vue';
import AlertBanner from '../../components/AlertBanner.vue';
import DataTable from '../../components/DataTable.vue';
import SegmentedTabs from '../../components/SegmentedTabs.vue';
import DateRangePill from '../../components/DateRangePill.vue';
import { tax as taxApi } from '../../api/endpoints.js';
import { useResource } from '../../composables/useResource.js';
import { useFilterStore } from '../../stores/filters.js';
import { useUiStore } from '../../stores/ui.js';
import { useI18n } from '../../i18n/index.js';
import { ApiError } from '../../api/client.js';

const ui = useUiStore();
const filters = useFilterStore();
const { t, tn, locale } = useI18n();

const { data, state, load, blocked } = useResource(() => taxApi.settings());

/*
 * The disagreement list is the only part of this page that reads a period, so it takes the
 * global filter's own query rather than a second date state of its own — the same engine, the
 * same semantics, and a change of period reloads it and nothing else.
 */
const checks = useResource(() => taxApi.consistency(filters.analyticsQuery));

const companies = computed(() => data.value?.data ?? []);
const meta = computed(() => data.value?.meta ?? {});
const selected = ref(null);

const current = computed(
    () => companies.value.find((c) => c.company_id === selected.value) ?? companies.value[0] ?? null,
);

watch(companies, (list) => {
    if (selected.value === null && list.length) selected.value = list[0].company_id;
});

watch(() => filters.analyticsQuery, () => checks.load(), { deep: true });

const companyTabs = computed(() =>
    companies.value.map((c) => ({ value: c.company_id, label: c.company })),
);

const categoryLabels = computed(() =>
    Object.fromEntries(
        (meta.value.categories ?? []).map((c) => [c.id, locale.value === 'ar' ? c.label_ar : c.label]),
    ),
);

const stateOptions = computed(() =>
    (meta.value.states ?? []).map((s) => ({ value: s, label: t(`admin.tax.states.${s}`) })),
);
const presentationOptions = computed(() =>
    (meta.value.presentations ?? []).map((p) => ({ value: p, label: t(`taxPresentation.${p}`) })),
);

const stateTone = { registered: 'positive', not_registered: 'neutral', unknown: 'warning' };
const severityTone = { high: 'danger', medium: 'warning', low: 'info' };

/*
 * A rate as an invoice writes it, not as the column stores it. `amount` is a decimal with
 * four places, so an ordinary 5% arrives as "5.0000" and a reader has to count zeros.
 */
function rate(value) {
    const number = Number(value);
    return (Number.isFinite(number) ? String(Number(number.toFixed(4))) : String(value)) + '%';
}
const useLabel = { sale: 'sales', purchase: 'purchase', none: 'none' };

/* A tax nobody has decided about is the reason this screen exists, so it is counted aloud. */
const undecided = computed(() => (current.value?.taxes ?? []).filter((x) => x.category === null));

const columns = computed(() => [
    { key: 'name', label: t('admin.tax.taxName') },
    { key: 'use', label: t('admin.tax.use') },
    { key: 'rate', label: t('admin.tax.rate'), align: 'end' },
    { key: 'classification', label: t('admin.tax.odooSays') },
    { key: 'category', label: t('admin.tax.category') },
    { key: 'actions', label: '' },
]);

/* ----------------------------------------------------------- company settings */

const settingsOpen = ref(false);
const busy = ref(false);
const errors = ref({});
const form = ref({});

function startEditSettings() {
    const s = current.value?.settings ?? {};
    errors.value = {};
    form.value = {
        registration_state: s.registration_state ?? 'unknown',
        registered_from: s.registered_from ?? '',
        registered_until: s.registered_until ?? '',
        registration_number: s.registration_number ?? '',
        presentation: s.presentation ?? 'excluding',
        prices_include_tax: s.prices_include_tax ?? false,
        show_tax_columns: s.show_tax_columns ?? true,
        reporting_currency: s.reporting_currency ?? '',
        enabled_categories: [...(s.enabled_categories ?? [])],
        reports_visible: s.reports_visible ?? true,
        note: s.note ?? '',
    };
    settingsOpen.value = true;
}

function toggleCategory(id) {
    const list = form.value.enabled_categories;
    const at = list.indexOf(id);
    if (at === -1) list.push(id);
    else list.splice(at, 1);
}

/* An empty field means "not stated", which the API expects as null rather than "". */
function blank(value) {
    return value === '' || value === undefined ? null : value;
}

async function saveSettings() {
    if (!current.value) return;
    busy.value = true;
    errors.value = {};
    try {
        const fresh = await taxApi.updateSettings(current.value.company_id, {
            registration_state: form.value.registration_state,
            registered_from: blank(form.value.registered_from),
            registered_until: blank(form.value.registered_until),
            registration_number: blank(form.value.registration_number),
            presentation: form.value.presentation,
            prices_include_tax: form.value.prices_include_tax,
            show_tax_columns: form.value.show_tax_columns,
            reporting_currency: blank(form.value.reporting_currency) || null,
            enabled_categories: form.value.enabled_categories,
            reports_visible: form.value.reports_visible,
            note: blank(form.value.note),
        });
        /* The writer answers with the whole settings payload, so the page re-renders from the
         * server's view of what it saved rather than from an optimistic guess. */
        data.value = fresh;
        settingsOpen.value = false;
        ui.toast(t('app.saved'), 'success');
        checks.load();
    } catch (cause) {
        if (cause instanceof ApiError && cause.errors) {
            errors.value = Object.fromEntries(
                Object.entries(cause.errors).map(([k, m]) => [k, m[0]]),
            );
        } else {
            errors.value = { _: cause.message };
        }
    } finally {
        busy.value = false;
    }
}

/* ------------------------------------------------------------ return lines */

const assignOpen = ref(false);
const assigning = ref(null);
const assignForm = ref({ category: '', note: '' });
const assignError = ref(null);

function startAssign(row) {
    assigning.value = row;
    assignError.value = null;
    assignForm.value = { category: row.category ?? '', note: '' };
    assignOpen.value = true;
}

/*
 * Only the lines Odoo's own record leaves open. `category_candidates` is computed from the
 * classification server-side and re-checked there on save, so this select narrows the choice
 * for a reader rather than enforcing it.
 */
const candidateOptions = computed(() => [
    { value: '', label: t('admin.tax.unassigned') },
    ...(assigning.value?.category_candidates ?? []).map((id) => ({
        value: id,
        label: categoryLabels.value[id] ?? id,
    })),
]);

async function saveAssignment() {
    if (!assigning.value) return;
    busy.value = true;
    assignError.value = null;
    try {
        const fresh = await taxApi.assignCategory(assigning.value.id, {
            category: assignForm.value.category === '' ? null : assignForm.value.category,
            note: blank(assignForm.value.note),
        });
        data.value = fresh;
        assignOpen.value = false;
        ui.toast(t('app.saved'), 'success');
    } catch (cause) {
        assignError.value = cause.message;
    } finally {
        busy.value = false;
    }
}

onMounted(() => {
    load();
    checks.load();
});
</script>

<template>
    <PageBody>
        <PageHeader :title="t('admin.tax.title')">
            <template #actions>
                <UiButton v-if="current" variant="primary" size="sm" @click="startEditSettings">
                    {{ t('app.edit') }}
                </UiButton>
            </template>
        </PageHeader>

        <p class="t-body-sm lead">{{ t('admin.tax.lead') }}</p>

        <StateBlock v-if="blocked" :state="state" @retry="load" />

        <template v-else-if="current">
            <SegmentedTabs
                v-if="companyTabs.length > 1"
                v-model="selected"
                :options="companyTabs"
                :aria-label="t('admin.tax.company')"
            />

            <UiCard :title="current.company" :subtitle="t('admin.tax.companyCurrency') + ': ' + current.currency">
                <dl class="facts">
                    <div class="facts__item">
                        <dt class="t-label">{{ t('admin.tax.registration') }}</dt>
                        <dd>
                            <StatusChip
                                :tone="stateTone[current.settings.registration_state] ?? 'neutral'"
                                :label="t(`admin.tax.states.${current.settings.registration_state}`)"
                            />
                        </dd>
                    </div>
                    <div v-if="current.settings.registration_number" class="facts__item">
                        <dt class="t-label">{{ t('admin.tax.registrationNumber') }}</dt>
                        <dd class="num">{{ current.settings.registration_number }}</dd>
                    </div>
                    <div v-if="current.settings.registered_from" class="facts__item">
                        <dt class="t-label">{{ t('admin.tax.registeredFrom') }}</dt>
                        <dd class="num">{{ current.settings.registered_from }}</dd>
                    </div>
                    <div v-if="current.settings.registered_until" class="facts__item">
                        <dt class="t-label">{{ t('admin.tax.registeredUntil') }}</dt>
                        <dd class="num">{{ current.settings.registered_until }}</dd>
                    </div>
                    <div class="facts__item">
                        <dt class="t-label">{{ t('admin.tax.presentation') }}</dt>
                        <dd>{{ t(`taxPresentation.${current.settings.presentation}`) }}</dd>
                    </div>
                    <div class="facts__item">
                        <dt class="t-label">{{ t('admin.tax.reportingCurrency') }}</dt>
                        <dd class="num">{{ current.settings.reporting_currency ?? current.currency }}</dd>
                    </div>
                    <div class="facts__item">
                        <dt class="t-label">{{ t('admin.tax.showColumns') }}</dt>
                        <dd>{{ current.settings.show_tax_columns ? t('app.yes') : t('app.no') }}</dd>
                    </div>
                    <div class="facts__item">
                        <dt class="t-label">{{ t('admin.tax.reportsVisible') }}</dt>
                        <dd>{{ current.settings.reports_visible ? t('app.yes') : t('app.no') }}</dd>
                    </div>
                </dl>

                <p v-if="current.settings.note" class="t-body-sm note">{{ current.settings.note }}</p>
                <p v-if="!current.settings.configured" class="t-body-sm note">
                    {{ t('admin.tax.notConfigured') }}
                </p>
            </UiCard>

            <AlertBanner
                v-if="undecided.length"
                tone="warning"
                :title="tn('admin.tax.uncategorisedCount', undecided.length, { n: undecided.length })"
                :body="t('admin.tax.uncategorisedWarning')"
            />

            <UiCard :title="t('admin.tax.taxes')" :subtitle="locale === 'ar' ? meta.note_ar : meta.note">
                <DataTable :columns="columns" :rows="current.taxes" row-key="id">
                    <template #cell-name="{ row }">
                        <span>{{ row.name }}</span>
                        <span v-if="!row.active" class="muted"> · {{ t('app.no') }}</span>
                    </template>
                    <template #cell-use="{ row }">
                        {{ t(`admin.tax.${useLabel[row.type_tax_use] ?? 'none'}`) }}
                    </template>
                    <template #cell-rate="{ row }">
                        <span v-if="row.amount_type === 'percent'" class="num">{{ rate(row.rate) }}</span>
                        <span v-else class="muted">{{ row.classification_label }}</span>
                    </template>
                    <template #cell-classification="{ row }">
                        {{ locale === 'ar' ? row.classification_label_ar : row.classification_label }}
                    </template>
                    <template #cell-category="{ row }">
                        <StatusChip
                            v-if="row.category"
                            tone="info"
                            :label="categoryLabels[row.category] ?? row.category"
                        />
                        <span v-else class="muted">{{ t('admin.tax.unassigned') }}</span>
                    </template>
                    <template #cell-actions="{ row }">
                        <button type="button" class="link" @click="startAssign(row)">
                            {{ t('admin.tax.assign') }}
                        </button>
                    </template>
                </DataTable>
            </UiCard>

            <UiCard :title="t('admin.tax.consistency')">
                <template #actions><DateRangePill /></template>
                <StateBlock v-if="checks.blocked.value" :state="checks.state.value" @retry="checks.load" />
                <template v-else>
                    <p v-if="!(checks.data.value?.data ?? []).length" class="t-body-sm note">
                        {{ t('admin.tax.consistencyAgrees') }}
                    </p>
                    <ul v-else class="findings">
                        <li v-for="(finding, i) in checks.data.value.data" :key="i">
                            <p class="t-label finding__head">
                                <StatusChip
                                    :tone="severityTone[finding.severity] ?? 'warning'"
                                    :label="finding.company"
                                />
                                {{ locale === 'ar' ? finding.title_ar : finding.title }}
                            </p>
                            <p class="t-body-sm finding__detail">
                                {{ locale === 'ar' ? finding.detail_ar : finding.detail }}
                            </p>
                        </li>
                    </ul>
                    <p class="t-body-sm note">
                        {{ locale === 'ar' ? checks.data.value?.meta?.note_ar : checks.data.value?.meta?.note }}
                    </p>
                </template>
            </UiCard>
        </template>

        <UiModal :open="settingsOpen" :title="t('admin.tax.title')" size="lg" @close="settingsOpen = false">
            <div class="form">
                <UiField :label="t('admin.tax.registration')" :error="errors.registration_state">
                    <UiSelect v-model="form.registration_state" :options="stateOptions" />
                </UiField>
                <UiField :label="t('admin.tax.registrationNumber')" :error="errors.registration_number">
                    <UiInput v-model="form.registration_number" />
                </UiField>
                <UiField :label="t('admin.tax.registeredFrom')" :error="errors.registered_from">
                    <UiInput v-model="form.registered_from" type="date" />
                </UiField>
                <UiField :label="t('admin.tax.registeredUntil')" :error="errors.registered_until">
                    <UiInput v-model="form.registered_until" type="date" />
                </UiField>
                <UiField :label="t('admin.tax.presentation')" :error="errors.presentation">
                    <UiSelect v-model="form.presentation" :options="presentationOptions" />
                </UiField>
                <UiField :label="t('admin.tax.reportingCurrency')" :error="errors.reporting_currency">
                    <UiInput v-model="form.reporting_currency" />
                </UiField>
                <UiField :label="t('admin.tax.enabledCategories')" :error="errors.enabled_categories">
                    <div class="chips">
                        <button
                            v-for="category in meta.categories ?? []"
                            :key="category.id"
                            type="button"
                            class="toggle"
                            :class="{ 'toggle--on': form.enabled_categories.includes(category.id) }"
                            :aria-pressed="form.enabled_categories.includes(category.id)"
                            @click="toggleCategory(category.id)"
                        >
                            {{ locale === 'ar' ? category.label_ar : category.label }}
                        </button>
                    </div>
                </UiField>
                <UiSwitch v-model="form.prices_include_tax" :label="t('admin.tax.pricesIncludeTax')" />
                <UiSwitch v-model="form.show_tax_columns" :label="t('admin.tax.showColumns')" />
                <UiSwitch v-model="form.reports_visible" :label="t('admin.tax.reportsVisible')" />
                <UiField :label="t('admin.tax.note')" :error="errors.note">
                    <UiInput v-model="form.note" :placeholder="t('admin.tax.notePlaceholder')" />
                </UiField>
                <p v-if="errors._" class="t-body-sm error">{{ errors._ }}</p>
            </div>
            <template #footer>
                <UiButton variant="ghost" @click="settingsOpen = false">{{ t('app.cancel') }}</UiButton>
                <UiButton variant="primary" :loading="busy" @click="saveSettings">{{ t('app.save') }}</UiButton>
            </template>
        </UiModal>

        <UiModal :open="assignOpen" :title="t('admin.tax.assignTitle')" @close="assignOpen = false">
            <div class="form">
                <p class="t-body-sm note">{{ assigning?.name }}</p>
                <UiField :label="t('admin.tax.category')">
                    <UiSelect v-model="assignForm.category" :options="candidateOptions" />
                </UiField>
                <p class="t-body-sm note">{{ t('admin.tax.assignHint') }}</p>
                <UiField :label="t('admin.tax.assignNote')">
                    <UiInput v-model="assignForm.note" />
                </UiField>
                <p v-if="assignError" class="t-body-sm error">{{ assignError }}</p>
            </div>
            <template #footer>
                <UiButton variant="ghost" @click="assignOpen = false">{{ t('app.cancel') }}</UiButton>
                <UiButton variant="primary" :loading="busy" @click="saveAssignment">{{ t('app.save') }}</UiButton>
            </template>
        </UiModal>
    </PageBody>
</template>

<style scoped>
.lead { color: var(--text-subtle); margin: 0; max-width: 72ch; }
.facts {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
    gap: 14px 24px;
    margin: 0;
}
.facts__item { display: flex; flex-direction: column; gap: 4px; }
.facts dt { color: var(--text-subtle); margin: 0; }
.facts dd { margin: 0; font-weight: 600; }
.note { color: var(--text-subtle); margin: 12px 0 0; max-width: 72ch; }
.findings { margin: 0; padding: 0; list-style: none; display: flex; flex-direction: column; }
.findings li { padding: 12px 0; border-block-start: 1px solid var(--border); }
.findings li:first-child { border-block-start: 0; padding-block-start: 0; }
.finding__head { display: flex; align-items: center; gap: 8px; margin: 0 0 4px; }
.finding__detail { color: var(--text-subtle); margin: 0; max-width: 78ch; }
.form { display: flex; flex-direction: column; gap: 14px; }
.chips { display: flex; flex-wrap: wrap; gap: 8px; }
.toggle {
    border: 1px solid var(--border);
    background: transparent;
    color: var(--text-subtle);
    border-radius: 999px;
    padding: 5px 12px;
    font: inherit;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
}
.toggle--on {
    border-color: var(--brand-600);
    color: var(--brand-600);
    background: var(--brand-50);
}
.muted { color: var(--text-subtle); }
.error { color: var(--danger-text); margin: 0; }
.link {
    border: 0;
    background: transparent;
    color: var(--brand-600);
    font: inherit;
    font-size: 13.5px;
    font-weight: 600;
    cursor: pointer;
    padding: 4px;
}
</style>
