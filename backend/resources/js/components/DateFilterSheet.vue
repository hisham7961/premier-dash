<script setup>
/*
 * The whole analytics question in one sheet: period, companies, reporting currency and tax
 * basis. Nothing is applied until "Apply", so a half-chosen custom range never fires a
 * request — and the custom range is validated here rather than by a 422 from the server.
 */
import { ref, computed, watch } from 'vue';
import UiModal from './UiModal.vue';
import UiButton from './UiButton.vue';
import UiField from './UiField.vue';
import UiInput from './UiInput.vue';
import UiSelect from './UiSelect.vue';
import SegmentedTabs from './SegmentedTabs.vue';
import { useFilterStore, RANGE_PRESETS } from '../stores/filters.js';
import { useAuthStore } from '../stores/auth.js';
import { useI18n } from '../i18n/index.js';

const props = defineProps({ open: { type: Boolean, default: false } });
const emit = defineEmits(['close', 'applied']);

const filters = useFilterStore();
const auth = useAuthStore();
const { t } = useI18n();

const range = ref(filters.range);
const start = ref(filters.start ?? '');
const end = ref(filters.end ?? '');
const companies = ref([...filters.companies]);
const currency = ref(filters.currency ?? '');
const taxBasis = ref(filters.taxBasis);
const error = ref(null);

watch(
    () => props.open,
    (isOpen) => {
        if (!isOpen) return;
        range.value = filters.range;
        start.value = filters.start ?? '';
        end.value = filters.end ?? '';
        companies.value = [...filters.companies];
        currency.value = filters.currency ?? '';
        taxBasis.value = filters.taxBasis;
        error.value = null;
    },
);

const presets = computed(() => [...RANGE_PRESETS, 'custom'].map((key) => ({ value: key, label: t(`range.${key}`) })));

/* Currencies on offer are the ones the companies in scope actually use, plus the user's own
   reporting currency — not a hardcoded list, which would go stale the moment a company is
   added in Odoo.

   No override is the normal state, and `null` matches no option, so the select rendered as an
   empty box under a label: a control that looks like a value the page failed to load. The
   placeholder names what no override means, so the default is a reading rather than a gap. */
const currencyOptions = computed(() => {
    const codes = new Set([auth.reportingCurrency]);
    auth.companies.forEach((company) => {
        if (company.currency_code) codes.add(company.currency_code);
    });
    return [...codes].sort().map((code) => ({ value: code, label: code }));
});

const taxOptions = computed(() => [
    { value: 'excluding_tax', label: t('filters.excludingTax') },
    { value: 'including_tax', label: t('filters.includingTax') },
]);

function toggleCompany(id) {
    companies.value = companies.value.includes(id)
        ? companies.value.filter((c) => c !== id)
        : [...companies.value, id];
}

function apply() {
    if (range.value === 'custom') {
        if (!start.value || !end.value) {
            error.value = t('filters.custom');
            return;
        }
        if (end.value < start.value) {
            error.value = t('filters.custom');
            return;
        }
        filters.setCustomRange(start.value, end.value);
    } else {
        filters.setRange(range.value);
    }

    filters.setCompanies(companies.value);
    filters.setCurrency(currency.value);
    filters.setTaxBasis(taxBasis.value);

    emit('applied');
    emit('close');
}
</script>

<template>
    <UiModal :open="open" :title="t('filters.range')" @close="$emit('close')">
        <div class="sheet">
            <div class="sheet__section">
                <p class="t-label sheet__legend">{{ t('filters.range') }}</p>
                <div class="presets">
                    <button
                        v-for="preset in presets"
                        :key="preset.value"
                        type="button"
                        class="preset"
                        :class="{ 'preset--active': preset.value === range }"
                        @click="range = preset.value"
                    >
                        {{ preset.label }}
                    </button>
                </div>
            </div>

            <div v-if="range === 'custom'" class="sheet__row">
                <UiField :label="t('filters.start')" for-id="range-start">
                    <UiInput id="range-start" v-model="start" type="date" />
                </UiField>
                <UiField :label="t('filters.end')" for-id="range-end">
                    <UiInput id="range-end" v-model="end" type="date" />
                </UiField>
            </div>

            <div v-if="auth.companies.length > 1" class="sheet__section">
                <p class="t-label sheet__legend">{{ t('filters.companies') }}</p>
                <div class="presets">
                    <button
                        type="button"
                        class="preset"
                        :class="{ 'preset--active': companies.length === 0 }"
                        @click="companies = []"
                    >
                        {{ t('filters.allCompanies') }}
                    </button>
                    <button
                        v-for="company in auth.companies"
                        :key="company.id"
                        type="button"
                        class="preset"
                        :class="{ 'preset--active': companies.includes(company.id) }"
                        @click="toggleCompany(company.id)"
                    >
                        <bdi>{{ company.display_name ?? company.name }}</bdi>
                    </button>
                </div>
            </div>

            <div class="sheet__row">
                <UiField :label="t('filters.currency')" for-id="range-currency">
                    <UiSelect
                        id="range-currency"
                        v-model="currency"
                        :options="currencyOptions"
                        :placeholder="t('filters.currencyDefault', { code: auth.reportingCurrency })"
                    />
                </UiField>
                <UiField :label="t('filters.taxBasis')">
                    <SegmentedTabs v-model="taxBasis" :options="taxOptions" :aria-label="t('filters.taxBasis')" />
                </UiField>
            </div>

            <p v-if="error" class="t-body-sm sheet__error" role="alert">{{ error }}</p>
        </div>

        <template #footer>
            <UiButton variant="ghost" @click="$emit('close')">{{ t('app.cancel') }}</UiButton>
            <UiButton variant="primary" @click="apply">{{ t('filters.apply') }}</UiButton>
        </template>
    </UiModal>
</template>

<style scoped>
.sheet {
    display: flex;
    flex-direction: column;
    gap: 20px;
}
.sheet__section {
    display: flex;
    flex-direction: column;
    gap: 8px;
}
.sheet__legend {
    margin: 0;
    color: var(--text-muted);
}
.sheet__row {
    display: grid;
    gap: 14px;
    grid-template-columns: 1fr;
}
@media (min-width: 560px) {
    .sheet__row {
        grid-template-columns: 1fr 1fr;
    }
}
.presets {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
}
.preset {
    border: 1px solid var(--border-strong);
    background: var(--surface);
    color: var(--text);
    border-radius: 999px;
    padding: 6px 13px;
    font: inherit;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    min-height: 32px;
}
.preset--active {
    background: var(--brand-50);
    border-color: var(--brand-500);
    color: var(--brand-600);
}
.sheet__error {
    margin: 0;
    color: var(--danger-text);
}
</style>
