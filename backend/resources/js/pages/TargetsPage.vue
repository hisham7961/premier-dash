<script setup>
/*
 * Targets.
 *
 * A target's metric and period are what it *is* — the API refuses to change either, because
 * rewriting them would silently restate a card someone has been watching all month. The form
 * reflects that: editing offers the amount, the currency and the note, and nothing else.
 */
import { computed, onMounted, ref } from 'vue';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import UiCard from '../components/UiCard.vue';
import UiButton from '../components/UiButton.vue';
import UiModal from '../components/UiModal.vue';
import UiField from '../components/UiField.vue';
import UiInput from '../components/UiInput.vue';
import UiSelect from '../components/UiSelect.vue';
import DataTable from '../components/DataTable.vue';
import MoneyText from '../components/MoneyText.vue';
import StatusChip from '../components/StatusChip.vue';
import { targets as targetsApi } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { useAuthStore } from '../stores/auth.js';
import { useUiStore } from '../stores/ui.js';
import { useI18n } from '../i18n/index.js';
import { formatDate, toApiDate } from '../lib/format.js';
import { moneyDecimals } from '../lib/money.js';
import { ApiError } from '../api/client.js';

const auth = useAuthStore();
const ui = useUiStore();
const { t, tn, locale } = useI18n();

const { data, state, load, blocked } = useResource(() => targetsApi.index());
const rows = computed(() => data.value?.data ?? []);

const canManage = computed(() => auth.can('targets.manage'));

const open = ref(false);
const editing = ref(null);
const busy = ref(false);
const errors = ref({});

const form = ref({
    company_id: '',
    metric: 'net_invoiced_sales',
    period_type: 'month',
    period_start: toApiDate(new Date()),
    target_amount: '',
    currency_code: auth.reportingCurrency,
    note: '',
});

const companyOptions = computed(() => auth.companies.map((c) => ({ value: c.id, label: c.name })));
const metricOptions = computed(() =>
    ['confirmed_orders', 'net_invoiced_sales', 'gross_profit'].map((key) => ({
        value: key,
        label: t(`dashboard.${key}`, {}, key),
    })),
);
const periodOptions = computed(() =>
    ['month', 'quarter', 'year'].map((key) => ({ value: key, label: t(`targets.${key}`) })),
);
/*
 * The codes the server will accept, read from the answer rather than assembled here. The
 * store rule validates against the currencies table; a list built from the companies in
 * scope could offer a code that rule then refuses, which is a form that only fails once it
 * has been filled in. The old list is kept as the fallback for a server without the field.
 */
const currencyOptions = computed(() => {
    const served = data.value?.meta?.currencies ?? [];
    if (served.length) return served.map((code) => ({ value: code, label: code }));

    const codes = new Set([auth.reportingCurrency]);
    auth.companies.forEach((c) => c.currency_code && codes.add(c.currency_code));
    return [...codes].sort().map((code) => ({ value: code, label: code }));
});

const columns = computed(() => [
    { key: 'scope', label: t('targets.company') },
    { key: 'metric', label: t('targets.metric') },
    { key: 'period', label: t('targets.period') },
    { key: 'target_amount', label: t('targets.amount'), align: 'end', numeric: true },
    { key: 'actions', label: '', align: 'end' },
]);

function startCreate() {
    editing.value = null;
    errors.value = {};
    form.value = {
        company_id: auth.companies[0]?.id ?? '',
        metric: 'net_invoiced_sales',
        period_type: 'month',
        period_start: toApiDate(new Date()),
        target_amount: '',
        currency_code: auth.reportingCurrency,
        note: '',
    };
    open.value = true;
}

function startEdit(row) {
    editing.value = row;
    errors.value = {};
    form.value = { ...form.value, target_amount: row.target_amount, currency_code: row.currency_code, note: row.note ?? '' };
    open.value = true;
}

async function submit() {
    busy.value = true;
    errors.value = {};
    try {
        if (editing.value) {
            await targetsApi.update(editing.value.id, {
                target_amount: form.value.target_amount,
                currency_code: form.value.currency_code,
                note: form.value.note || null,
            });
        } else {
            await targetsApi.create({ ...form.value, note: form.value.note || null });
        }
        open.value = false;
        ui.toast(t('app.saved'), 'success');
        await load();
    } catch (cause) {
        if (cause instanceof ApiError && cause.isValidation) {
            errors.value = Object.fromEntries(
                Object.entries(cause.errors ?? {}).map(([key, messages]) => [key, messages[0]]),
            );
        } else if (cause instanceof ApiError) {
            errors.value = { target_amount: cause.message };
        }
    } finally {
        busy.value = false;
    }
}

async function remove(row) {
    if (!window.confirm(`${t('app.delete')}: ${row.scope ?? row.id}`)) return;
    try {
        await targetsApi.remove(row.id);
        ui.toast(t('app.saved'), 'success');
        await load();
    } catch (cause) {
        ui.toast(cause.message, 'danger');
    }
}

onMounted(load);
</script>

<template>
    <PageBody>
        <PageHeader :title="t('targets.title')">
            <template #actions>
                <UiButton v-if="canManage" variant="primary" size="sm" @click="startCreate">{{ t('targets.setTarget') }}</UiButton>
            </template>
        </PageHeader>

        <UiCard :padded="false">
            <DataTable
                :columns="columns"
                :rows="rows"
                :loading="state === 'loading' && !rows.length"
                :state="state"
                :empty-text="t('targets.empty')"
                @retry="load"
            >
                <template #cell-scope="{ row }">
                    <span class="cell">
                        <span>{{ row.company }}</span>
                        <span v-if="row.brand" class="cell__sub">{{ row.brand }}</span>
                        <span v-else-if="row.salesperson_name" class="cell__sub">{{ row.salesperson_name }}</span>
                    </span>
                </template>
                <template #cell-metric="{ row }">
                    <StatusChip tone="brand" :label="t(`dashboard.${row.metric}`, {}, row.metric)" />
                </template>
                <template #cell-period="{ row }">
                    <span class="cell">
                        <span>{{ t(`targets.${row.period_type}`) }}</span>
                        <span class="cell__sub figures">
                            {{ formatDate(row.period_start, locale) }} – {{ formatDate(row.period_end, locale) }}
                        </span>
                    </span>
                </template>
                <template #cell-target_amount="{ row }">
                    <MoneyText :value="row.target_amount" :currency="row.currency_code" :decimals="moneyDecimals(row.currency_decimals)" />
                </template>
                <template #cell-actions="{ row }">
                    <span v-if="canManage" class="actions">
                        <button type="button" class="link" @click.stop="startEdit(row)">{{ t('app.edit') }}</button>
                        <button type="button" class="link link--danger" @click.stop="remove(row)">{{ t('app.delete') }}</button>
                    </span>
                </template>
            </DataTable>
        </UiCard>

        <UiModal :open="open" :title="editing ? t('targets.editTarget') : t('targets.setTarget')" @close="open = false">
            <div class="form">
                <template v-if="!editing">
                    <UiField :label="t('orders.company')" :error="errors.company_id" required>
                        <UiSelect v-model="form.company_id" :options="companyOptions" />
                    </UiField>
                    <UiField :label="t('targets.metric')" :error="errors.metric" required>
                        <UiSelect v-model="form.metric" :options="metricOptions" />
                    </UiField>
                    <UiField :label="t('targets.period')" :error="errors.period_type" required>
                        <UiSelect v-model="form.period_type" :options="periodOptions" />
                    </UiField>
                    <UiField
                        :label="t('filters.start')"
                        :error="errors.period_start"
                        :hint="tn('targets.daysElapsed', 0, { elapsed: '—', total: '—' })"
                        required
                    >
                        <UiInput v-model="form.period_start" type="date" />
                    </UiField>
                </template>

                <UiField :label="t('targets.amount')" :error="errors.target_amount" required>
                    <UiInput v-model="form.target_amount" inputmode="decimal" numeric />
                </UiField>
                <UiField :label="t('filters.currency')" :error="errors.currency_code" required>
                    <UiSelect v-model="form.currency_code" :options="currencyOptions" />
                </UiField>
                <UiField :label="t('admin.audit.context')" :error="errors.note">
                    <UiInput v-model="form.note" />
                </UiField>
            </div>

            <template #footer>
                <UiButton variant="ghost" @click="open = false">{{ t('app.cancel') }}</UiButton>
                <UiButton variant="primary" :loading="busy" @click="submit">{{ t('app.save') }}</UiButton>
            </template>
        </UiModal>
    </PageBody>
</template>

<style scoped>
.cell { display: flex; flex-direction: column; }
.cell__sub { color: var(--text-subtle); font-size: var(--type-0); }
.form { display: flex; flex-direction: column; gap: var(--space-3); }
.actions { display: inline-flex; gap: var(--space-2); }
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
