<script setup>
/*
 * Stock thresholds.
 *
 * A threshold says when a product counts as low. They are layered: a rule for one product
 * beats a rule for its brand, which beats a rule for its company. A product that no rule
 * reaches is reported as unmonitored — never as healthy — which is why the precedence is
 * printed on the page rather than left for someone to infer.
 *
 * One that names no company holds for every company there is, so only the owner sets one, changes it
 * or takes it away. Everybody else says which of their own companies a threshold is for.
 */
import { computed, onMounted, ref } from 'vue';
import ClosedPart from '../../components/ClosedPart.vue';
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
import { admin } from '../../api/endpoints.js';
import { useResource } from '../../composables/useResource.js';
import { useAuthStore } from '../../stores/auth.js';
import { useFilterStore } from '../../stores/filters.js';
import { useUiStore } from '../../stores/ui.js';
import { useI18n } from '../../i18n/index.js';
import { formatNumber } from '../../lib/format.js';
import { ApiError } from '../../api/client.js';

const ui = useUiStore();
const auth = useAuthStore();
const filters = useFilterStore();
const { t, locale } = useI18n();

const { data, state, load, blocked } = useResource(() => admin.thresholds());
const brandsRes = useResource(() => admin.brands());

const rows = computed(() => data.value?.data ?? []);
const precedence = computed(() => (locale.value === 'ar'
    ? data.value?.meta?.precedence_ar
    : data.value?.meta?.precedence) ?? null);

/* The companies chosen at the top. The server takes a threshold for no other. */
const companies = computed(() => auth.companies.filter(({ id }) => filters.companies.includes(id)));
const companyOptions = computed(() => [
    auth.isOwner
        ? { value: '', label: t('admin.thresholds.anyCompany') }
        : { value: '', label: t('admin.thresholds.chooseCompany'), disabled: true },
    ...companies.value.map(({ id, name }) => ({ value: String(id), label: name })),
]);
const mayChange = (row) => row.company_id !== null || auth.isOwner;
const brandOptions = computed(() => [
    { value: '', label: t('admin.thresholds.anyBrand') },
    ...(brandsRes.data.value?.data ?? []).map((b) => ({
        value: String(b.id),
        label: locale.value === 'ar' ? b.name_ar || b.name : b.name,
    })),
]);

const columns = computed(() => [
    { key: 'scope', label: t('admin.thresholds.scope') },
    { key: 'target', label: t('admin.thresholds.target') },
    { key: 'low_stock_qty', label: t('admin.thresholds.lowStockQty'), align: 'end' },
    { key: 'expiry_warning_days', label: t('admin.thresholds.expiryDays'), align: 'end' },
    { key: 'priority', label: t('admin.thresholds.priority'), align: 'end' },
    { key: 'actions', label: '' },
]);

const scopeTone = { product: 'brand', brand: 'info', company: 'neutral' };
const levelOf = ({ scope }) => t(`admin.thresholds.${scope === 'all companies' ? 'anyCompany' : scope}`);

const open = ref(false);
const editing = ref(null);
const busy = ref(false);
const errors = ref({});
const form = ref(blank());

function blank() {
    return {
        // Where there is only one it could be for, that one is chosen already.
        company_id: !auth.isOwner && companies.value.length === 1 ? String(companies.value[0].id) : '',
        product_id: '',
        product_brand_id: '',
        low_stock_qty: '',
        expiry_warning_days: '',
        priority: 100,
        is_active: true,
    };
}

function startCreate() {
    editing.value = null;
    errors.value = {};
    form.value = blank();
    open.value = true;
}

function startEdit(row) {
    editing.value = row;
    errors.value = {};
    form.value = {
        company_id: row.company_id == null ? '' : String(row.company_id),
        product_id: row.product_id == null ? '' : String(row.product_id),
        product_brand_id: row.product_brand_id == null ? '' : String(row.product_brand_id),
        low_stock_qty: row.low_stock_qty ?? '',
        expiry_warning_days: row.expiry_warning_days ?? '',
        priority: row.priority ?? 100,
        is_active: row.is_active,
    };
    open.value = true;
}

/* Blank means "no constraint", which the API expects as null rather than an empty string. */
function nullable(value) {
    return value === '' || value === null ? null : Number(value);
}

async function submit() {
    busy.value = true;
    errors.value = {};
    const payload = {
        company_id: nullable(form.value.company_id),
        product_id: nullable(form.value.product_id),
        product_brand_id: nullable(form.value.product_brand_id),
        low_stock_qty: nullable(form.value.low_stock_qty),
        expiry_warning_days: nullable(form.value.expiry_warning_days),
        priority: Number(form.value.priority) || 100,
        is_active: form.value.is_active,
    };
    try {
        if (editing.value) await admin.updateThreshold(editing.value.id, payload);
        else await admin.createThreshold(payload);
        open.value = false;
        ui.toast(t('app.saved'), 'success');
        await load();
    } catch (cause) {
        if (cause instanceof ApiError && cause.errors) {
            errors.value = Object.fromEntries(Object.entries(cause.errors).map(([k, m]) => [k, m[0]]));
        } else {
            errors.value = { _: cause.message };
        }
    } finally {
        busy.value = false;
    }
}

async function remove(row) {
    if (!window.confirm(t('app.confirm'))) return;
    try {
        await admin.removeThreshold(row.id);
        await load();
    } catch (cause) {
        ui.toast(cause.message, 'danger');
    }
}

function targetLabel(row) {
    if (row.product) return `${row.product.name}${row.product.sku ? ` (${row.product.sku})` : ''}`;
    if (row.supplier) return row.supplier;
    if (row.company) return row.company;
    return '—';
}

onMounted(() => {
    load();
    if (!auth.closedPartOf('admin.thresholds', 'brands')) brandsRes.load();
});
</script>

<template>
    <PageBody>
        <PageHeader :title="t('admin.thresholds.title')">
            <template #actions>
                <UiButton variant="primary" size="sm" @click="startCreate">{{ t('admin.thresholds.create') }}</UiButton>
            </template>
        </PageHeader>

        <AlertBanner tone="info" :title="t('admin.thresholds.precedence')" :body="precedence ?? t('admin.thresholds.hint')" />

        <StateBlock v-if="blocked" :state="state" @retry="load" />
        <UiCard v-else>
            <DataTable :columns="columns" :rows="rows" :loading="state === 'loading' && !rows.length"
                :state="state"
                row-key="id"
                @retry="load"
            >
                <template #cell-scope="{ row }">
                    <StatusChip :tone="scopeTone[row.scope] ?? 'neutral'" :label="levelOf(row)" />
                </template>
                <template #cell-target="{ row }">{{ targetLabel(row) }}</template>
                <template #cell-low_stock_qty="{ row }">
                    <span v-if="row.low_stock_qty === null" class="muted">—</span>
                    <span v-else class="num">{{ formatNumber(row.low_stock_qty, { locale }) }}</span>
                </template>
                <template #cell-expiry_warning_days="{ row }">
                    <span v-if="row.expiry_warning_days === null" class="muted">—</span>
                    <span v-else class="num">{{ formatNumber(row.expiry_warning_days, { locale }) }}</span>
                </template>
                <template #cell-priority="{ row }"><span class="num">{{ row.priority }}</span></template>
                <template #cell-actions="{ row }">
                    <div class="rowacts">
                        <StatusChip v-if="!row.is_active" tone="neutral" :label="t('app.no')" />
                        <template v-if="mayChange(row)">
                            <button type="button" class="link" @click="startEdit(row)">{{ t('app.edit') }}</button>
                            <button type="button" class="link link--danger" @click="remove(row)">{{ t('app.delete') }}</button>
                        </template>
                        <span v-else class="t-body-sm muted">{{ t('admin.thresholds.setByTheOwner') }}</span>
                    </div>
                </template>
            </DataTable>
        </UiCard>

        <UiModal :open="open" :title="editing ? t('app.edit') : t('admin.thresholds.create')" @close="open = false">
            <div class="form">
                <UiField :label="t('admin.thresholds.company')" :error="errors.company_id" :required="!auth.isOwner">
                    <UiSelect v-model="form.company_id" :options="companyOptions" />
                </UiField>
                <ClosedPart part="brands" />
                <UiField v-if="!auth.closedPartOf('admin.thresholds', 'brands')" :label="t('admin.thresholds.brand')" :error="errors.product_brand_id">
                    <UiSelect v-model="form.product_brand_id" :options="brandOptions" />
                </UiField>
                <UiField :label="t('admin.thresholds.productId')" :error="errors.product_id">
                    <UiInput v-model="form.product_id" inputmode="numeric" numeric />
                </UiField>
                <UiField :label="t('admin.thresholds.lowStockQty')" :error="errors.low_stock_qty">
                    <UiInput v-model="form.low_stock_qty" inputmode="decimal" numeric />
                </UiField>
                <UiField :label="t('admin.thresholds.expiryDays')" :error="errors.expiry_warning_days">
                    <UiInput v-model="form.expiry_warning_days" inputmode="numeric" numeric />
                </UiField>
                <UiField :label="t('admin.thresholds.priority')" :error="errors.priority">
                    <UiInput v-model="form.priority" inputmode="numeric" numeric />
                </UiField>
                <UiSwitch v-model="form.is_active" :label="t('admin.companies.active')" />
                <p v-if="errors._" class="t-body-sm error">{{ errors._ }}</p>
            </div>
            <template #footer>
                <UiButton variant="ghost" @click="open = false">{{ t('app.cancel') }}</UiButton>
                <UiButton variant="primary" :loading="busy" @click="submit">{{ t('app.save') }}</UiButton>
            </template>
        </UiModal>
    </PageBody>
</template>

<style scoped>
.form { display: flex; flex-direction: column; gap: var(--space-3); }
.rowacts { display: flex; align-items: center; gap: var(--space-2); justify-content: flex-end; }
.muted { color: var(--text-subtle); }
.error { color: var(--danger-text); margin: 0; }
.link {
    border: 0;
    background: transparent;
    color: var(--brand-ink);
    font: inherit;
    font-size: var(--type-1);
    font-weight: 500;
    cursor: pointer;
    padding: var(--space-1);
}
.link--danger { color: var(--danger-text); }
</style>
