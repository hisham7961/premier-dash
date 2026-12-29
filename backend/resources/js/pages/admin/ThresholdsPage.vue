<script setup>
/*
 * Stock thresholds: when stock counts as low, and for what.
 *
 * What leads is the order they are asked in, drawn from the narrowest to the widest, with how many stand on each level: it is as
 * true before the first of them is set as after it. In the list they stand in the same order. What a
 * threshold is for leads its row, and beside it stand its two figures; that it is off, or the owner's, stands under the name.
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
import ActDialog from '../../components/legal/ActDialog.vue';
import AskOnce from '../../components/legal/AskOnce.vue';
import FoldedPart from '../../components/legal/FoldedPart.vue';
import ClosedPart from '../../components/ClosedPart.vue';
import PageBody from '../../components/PageBody.vue';
import PageHeader from '../../components/PageHeader.vue';
import Gripping from '../../components/layout/Gripping.vue';
import Sheet from '../../components/layout/Sheet.vue';
import Tile from '../../components/layout/Tile.vue';
import UiIcon from '../../components/UiIcon.vue';
import WhoIsAsked from '../../components/access/WhoIsAsked.vue';
import UiButton from '../../components/UiButton.vue';
import UiField from '../../components/UiField.vue';
import UiInput from '../../components/UiInput.vue';
import UiSelect from '../../components/UiSelect.vue';
import UiSwitch from '../../components/UiSwitch.vue';
import StateBlock from '../../components/StateBlock.vue';
import DataTable from '../../components/DataTable.vue';
import { admin } from '../../api/endpoints.js';
import { useAsk } from '../../composables/useAsk.js';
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
const { asked, ask, answer } = useAsk();

const { data, state, load, blocked } = useResource(() => admin.thresholds());
const brandsRes = useResource(() => admin.brands());

/* The order they are asked in: one for a product, for a supplier, for a brand, for a company, and last the one for all. */
const ASKED = ['product', 'supplier', 'brand', 'company', 'all companies'];
const rows = computed(() => [...(data.value?.data ?? [])].sort((one, other) => ASKED.indexOf(one.scope) - ASKED.indexOf(other.scope)
    || (one.priority ?? 0) - (other.priority ?? 0)));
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

/** Every level by how many thresholds stand on it, the one asked first on top. */
const levels = computed(() => ASKED.map((scope) => ({ key: scope, name: levelOf({ scope }), held: rows.value.filter((row) => row.scope === scope && row.is_active).length })));
const columns = computed(() => [
    { key: 'target', label: t('admin.thresholds.target'), primary: true, prose: true },
    { key: 'low_stock_qty', label: t('admin.thresholds.lowStockQty'), align: 'end', numeric: true, nothing: (row) => row.low_stock_qty === null },
    { key: 'expiry_warning_days', label: t('admin.thresholds.expiryDays'), align: 'end', numeric: true, nothing: (row) => row.expiry_warning_days === null },
    { key: 'priority', label: t('admin.thresholds.priority'), align: 'end', numeric: true },
    { key: 'actions', label: '' },
]);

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
    const yes = await ask({ title: `${t('app.delete')}: ${targetLabel(row)}`, body: t('admin.thresholds.removeSays'), action: t('app.delete'), danger: true });
    if (!yes) return;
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
    if (row.product_brand_id !== null && row.product_brand_id !== undefined) {
        const brand = (brandsRes.data.value?.data ?? []).find(({ id }) => id === row.product_brand_id);
        if (brand) return locale.value === 'ar' ? brand.name_ar || brand.name : brand.name;
    }
    if (row.company) return row.company;
    return row.scope === 'all companies' ? t('admin.thresholds.anyCompany') : '—';
}

onMounted(() => {
    load();
    if (!auth.closedPartOf('admin.thresholds', 'brands')) brandsRes.load();
});
</script>

<template>
    <PageBody>
        <PageHeader :title="t('admin.thresholds.title')" />

        <StateBlock v-if="blocked" :state="state" page @retry="load" />
        <template v-else>
            <Gripping form="step" :rows="rows.length ? [210, 170] : [300, 270]">
                <template #lead="{ grips }">
                    <Tile rank="lead" :title="t('admin.thresholds.precedence')" :wide="12" :grips="grips">
                        <div class="order">
                            <WhoIsAsked :levels="levels" :none="t('admin.thresholds.noneOnLevel')" />
                            <p>{{ t('admin.thresholds.hint') }}</p>
                        </div>
                    </Tile>
                </template>
                <template #beside="{ grips }">
                    <Tile :hue="data && rows.length === 0 ? 'lime' : 'teal'" :title="t('admin.thresholds.inForce')" :wide="12" :grips="grips">
                        <p class="many"><bdi>{{ data ? formatNumber(rows.length, { locale }) : '' }}</bdi></p>
                        <p v-if="data && rows.length === 0" class="tells">{{ t('admin.thresholds.none') }}</p>
                        <UiButton class="at-foot" variant="primary" icon="plus" @click="startCreate">{{ t('admin.thresholds.create') }}</UiButton>
                    </Tile>
                </template>
                <Tile hue="amber" :title="t('admin.thresholds.whatItSays')" :wide="12">
                    <ul class="says">
                        <li><UiIcon name="inventory" :size="22" /><span><b>{{ t('admin.thresholds.lowStockQty') }}</b> {{ t('admin.thresholds.lowSays') }}</span></li>
                        <li><UiIcon name="calendar" :size="22" /><span><b>{{ t('admin.thresholds.expiryDays') }}</b> {{ t('admin.thresholds.expirySays') }}</span></li>
                    </ul>
                </Tile>
            </Gripping>

            <Sheet v-if="rows.length > 0" :title="t('admin.thresholds.title')" :notes="precedence ? [precedence] : []">
            <DataTable :columns="columns" :rows="rows" :loading="state === 'loading' && !rows.length" :state="state" row-key="id" :empty-text="t('admin.thresholds.none')" @retry="load">
                <template #cell-target="{ row }">
                    <bdi>{{ targetLabel(row) }}</bdi>
                    <span class="under">{{ levelOf(row) }}<template v-if="row.company && row.scope !== 'company'">. <bdi>{{ row.company }}</bdi></template></span>
                    <span v-if="!row.is_active" class="under under--off">{{ t('admin.thresholds.off') }}</span>
                    <span v-if="!mayChange(row)" class="under">{{ t('admin.thresholds.setByTheOwner') }}</span>
                </template>
                <template #cell-low_stock_qty="{ row }">{{ row.low_stock_qty === null ? '—' : formatNumber(row.low_stock_qty, { locale }) }}</template>
                <template #cell-expiry_warning_days="{ row }">{{ row.expiry_warning_days === null ? '—' : formatNumber(row.expiry_warning_days, { locale }) }}</template>
                <template #cell-actions="{ row }">
                    <div v-if="mayChange(row)" class="acts">
                        <UiButton size="sm" :aria-label="`${t('app.edit')}: ${targetLabel(row)}`" @click="startEdit(row)">{{ t('app.edit') }}</UiButton>
                        <UiButton size="sm" variant="danger-quiet" :aria-label="`${t('app.delete')}: ${targetLabel(row)}`" @click="remove(row)">{{ t('app.delete') }}</UiButton>
                    </div>
                </template>
            </DataTable>
            </Sheet>
        </template>

        <ActDialog
            :open="open"
            holds
            :title="editing ? `${t('app.edit')}: ${targetLabel(editing)}` : t('admin.thresholds.create')"
            :body="t(form.is_active ? 'admin.thresholds.saveSays' : 'admin.thresholds.saveSaysOff')"
            :action="t('app.save')"
            :busy="busy"
            :refusals="errors._ ? [errors._] : []"
            @close="open = false"
            @done="submit"
        >
            <div class="form">
                <!-- What it is for, then the two figures it sets, then what decides between two of one kind. -->
                <UiField :label="t('admin.thresholds.company')" :error="errors.company_id" :required="!auth.isOwner">
                    <UiSelect v-model="form.company_id" :options="companyOptions" />
                </UiField>
                <ClosedPart part="brands" />
                <UiField v-if="!auth.closedPartOf('admin.thresholds', 'brands')" :label="t('admin.thresholds.brand')" :error="errors.product_brand_id">
                    <UiSelect v-model="form.product_brand_id" :options="brandOptions" />
                </UiField>
                <UiField :label="t('admin.thresholds.productId')" :hint="t('admin.thresholds.productHint')" :error="errors.product_id">
                    <UiInput v-model="form.product_id" inputmode="numeric" numeric />
                </UiField>
                <div class="form__pair">
                    <UiField :label="t('admin.thresholds.lowStockQty')" :error="errors.low_stock_qty">
                        <UiInput v-model="form.low_stock_qty" inputmode="decimal" numeric />
                    </UiField>
                    <UiField :label="t('admin.thresholds.expiryDays')" :error="errors.expiry_warning_days">
                        <UiInput v-model="form.expiry_warning_days" inputmode="numeric" numeric />
                    </UiField>
                </div>
                <FoldedPart :label="t('admin.thresholds.more')" :says="t('admin.thresholds.moreSays', { priority: form.priority })" :open="Boolean(errors.priority) || !form.is_active">
                    <div class="form">
                        <UiField :label="t('admin.thresholds.priority')" :hint="t('admin.thresholds.priorityHint')" :error="errors.priority">
                            <UiInput v-model="form.priority" inputmode="numeric" numeric />
                        </UiField>
                        <UiSwitch v-model="form.is_active" :label="t('admin.companies.active')" />
                    </div>
                </FoldedPart>
            </div>
        </ActDialog>
        <AskOnce :asked="asked" @answer="answer" />
    </PageBody>
</template>

<style scoped>
.order { display: flex; flex: 1; flex-direction: column; gap: var(--space-4); }
.order p, .tells { margin: 0; line-height: var(--leading-body); color: var(--text-2); }
.many { margin: 0; font-size: var(--figure-lead); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.at-foot { align-self: start; margin-block-start: auto; }
p:has(+ .at-foot) { margin-block-end: var(--space-3); }
.says { display: grid; gap: var(--space-3); margin: 0; padding: 0; list-style: none; }
.says li { display: flex; gap: var(--space-3); line-height: var(--leading-body); }
.says b { display: block; font-weight: var(--weight-name); }
.says svg { flex: none; }
.under { display: block; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.under--off { color: var(--warning-text); }
.acts { display: flex; justify-content: flex-end; gap: var(--space-1); }
.form { display: grid; gap: var(--space-4); }
.form__pair { display: grid; gap: var(--space-4); }
@media (min-width: 600px) { .form__pair { grid-template-columns: repeat(2, minmax(0, 1fr)); align-items: end; } }
</style>
