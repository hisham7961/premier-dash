<script setup>
/*
 * Brands.
 *
 * Odoo has no brand field in this catalogue, so a brand is ours: a name plus the rules that
 * match products to it (an SKU prefix, a category, a word in the name). Products assigned by
 * hand are locked and a rule will not move them.
 */
import { computed, onMounted, ref } from 'vue';
import PageBody from '../../components/PageBody.vue';
import PageHeader from '../../components/PageHeader.vue';
import UiCard from '../../components/UiCard.vue';
import UiButton from '../../components/UiButton.vue';
import UiModal from '../../components/UiModal.vue';
import UiField from '../../components/UiField.vue';
import UiInput from '../../components/UiInput.vue';
import UiSelect from '../../components/UiSelect.vue';
import StatusChip from '../../components/StatusChip.vue';
import StateBlock from '../../components/StateBlock.vue';
import { admin } from '../../api/endpoints.js';
import { useResource } from '../../composables/useResource.js';
import { useUiStore } from '../../stores/ui.js';
import { useI18n } from '../../i18n/index.js';
import { formatNumber } from '../../lib/format.js';
import { ApiError } from '../../api/client.js';

const ui = useUiStore();
const { t, locale } = useI18n();

const { data, state, load, blocked } = useResource(() => admin.brands());
const brands = computed(() => data.value?.data ?? []);
const matchTypes = computed(() => data.value?.meta?.match_types ?? ['sku_prefix', 'category', 'name_contains']);
const unassigned = computed(() => data.value?.meta?.unassigned_products ?? 0);

const open = ref(false);
const editing = ref(null);
const busy = ref(false);
const errors = ref({});
const form = ref({ name: '', name_ar: '', color: '#4f46e5', sort_order: 0 });

const mappingOpen = ref(false);
const mappingBrand = ref(null);
const mappingForm = ref({ match_type: 'sku_prefix', match_field: 'default_code', match_value: '', category: '', priority: 100 });

const matchOptions = computed(() => matchTypes.value.map((key) => ({ value: key, label: t(`admin.brands.types.${key}`) })));

/*
 * A category is chosen by its name and its account together: Odoo's number for it is another
 * category in the next account, so neither is typed in.
 */
const categories = computed(() => data.value?.meta?.categories ?? []);
const categoryOptions = computed(() => categories.value.map((category) => ({
    value: `${category.odoo_connection_id}:${category.number}`,
    label: `${category.name} (${category.account})`,
})));

function saidOf(mapping) {
    if (mapping.match_type !== 'category') return mapping.match_value;
    return mapping.category ? `${mapping.category.name} (${mapping.category.account})` : t('admin.brands.categoryNumber', { number: mapping.match_value });
}

function startCreate() {
    editing.value = null;
    errors.value = {};
    form.value = { name: '', name_ar: '', color: '#4f46e5', sort_order: 0 };
    open.value = true;
}

function startEdit(brand) {
    editing.value = brand;
    errors.value = {};
    form.value = {
        name: brand.name,
        name_ar: brand.name_ar ?? '',
        color: brand.color ?? '#4f46e5',
        sort_order: brand.sort_order ?? 0,
    };
    open.value = true;
}

async function submit() {
    busy.value = true;
    errors.value = {};
    const payload = {
        name: form.value.name,
        name_ar: form.value.name_ar || null,
        color: form.value.color || null,
        sort_order: Number(form.value.sort_order) || 0,
    };
    try {
        if (editing.value) await admin.updateBrand(editing.value.id, payload);
        else await admin.createBrand(payload);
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

function startMapping(brand) {
    mappingBrand.value = brand;
    mappingForm.value = { match_type: 'sku_prefix', match_field: 'default_code', match_value: '', category: '', priority: 100 };
    mappingOpen.value = true;
}

async function submitMapping() {
    busy.value = true;
    try {
        const { category, ...rule } = mappingForm.value;
        const [account, number] = category.split(':');
        await admin.addMapping(mappingBrand.value.id, {
            ...rule,
            ...(rule.match_type === 'category' ? { match_field: null, match_value: number ?? '', odoo_connection_id: Number(account) || null } : {}),
            priority: Number(rule.priority) || 100,
        });
        mappingOpen.value = false;
        ui.toast(t('app.saved'), 'success');
        await load();
    } catch (cause) {
        ui.toast(cause.message, 'danger');
    } finally {
        busy.value = false;
    }
}

async function removeMapping(brand, mapping) {
    try {
        await admin.removeMapping(brand.id, mapping.id);
        await load();
    } catch (cause) {
        ui.toast(cause.message, 'danger');
    }
}

async function remove(brand) {
    if (!window.confirm(`${t('app.delete')}: ${brand.name}`)) return;
    try {
        await admin.removeBrand(brand.id);
        await load();
    } catch (cause) {
        ui.toast(cause.message, 'danger');
    }
}

onMounted(load);
</script>

<template>
    <PageBody>
        <PageHeader
            :title="t('admin.brands.title')"
            :subtitle="`${formatNumber(unassigned, { locale })} ${t('admin.brands.unassigned')}`"
        >
            <template #actions>
                <UiButton variant="primary" size="sm" @click="startCreate">{{ t('admin.brands.create') }}</UiButton>
            </template>
        </PageHeader>

        <StateBlock v-if="blocked" :state="state" @retry="load" />
        <StateBlock v-else-if="state === 'loading' && !brands.length" state="loading" :rows="4" />

        <UiCard v-for="brand in brands" v-else :key="brand.id" :title="locale === 'ar' ? brand.name_ar || brand.name : brand.name">
            <template #header>
                <p class="t-body-sm sub mono">{{ brand.slug }}</p>
            </template>
            <template #actions>
                <StatusChip tone="neutral" :label="`${formatNumber(brand.product_count, { locale })} ${t('admin.brands.products')}`" />
                <button type="button" class="link" @click="startEdit(brand)">{{ t('app.edit') }}</button>
                <button type="button" class="link" @click="startMapping(brand)">{{ t('admin.brands.addMapping') }}</button>
                <button type="button" class="link link--danger" @click="remove(brand)">{{ t('app.delete') }}</button>
            </template>

            <ul v-if="brand.mappings.length" class="maps">
                <li v-for="mapping in brand.mappings" :key="mapping.id" class="maps__item">
                    <StatusChip :tone="mapping.is_active ? 'brand' : 'neutral'" :label="t(`admin.brands.types.${mapping.match_type}`)" />
                    <bdi class="maps__value">{{ saidOf(mapping) }}</bdi>
                    <button type="button" class="link link--danger" @click="removeMapping(brand, mapping)">{{ t('app.delete') }}</button>
                    <p v-if="mapping.needs_account" class="t-body-sm maps__off">{{ t('admin.brands.needsAccount') }}</p>
                </li>
            </ul>
            <p v-else class="t-body-sm muted">{{ t('admin.brands.mappings') }}: —</p>
        </UiCard>

        <UiModal :open="open" :title="editing ? t('app.edit') : t('admin.brands.create')" @close="open = false">
            <div class="form">
                <UiField :label="t('admin.brands.name') + ' (EN)'" :error="errors.name" required>
                    <UiInput v-model="form.name" />
                </UiField>
                <UiField :label="t('admin.brands.name') + ' (AR)'" :error="errors.name_ar">
                    <UiInput v-model="form.name_ar" />
                </UiField>
                <UiField :label="t('admin.companies.accent')" :error="errors.color">
                    <UiInput v-model="form.color" type="color" />
                </UiField>
                <UiField :label="t('admin.companies.sequence')" :error="errors.sort_order">
                    <UiInput v-model="form.sort_order" inputmode="numeric" numeric />
                </UiField>
                <p v-if="errors._" class="t-body-sm error">{{ errors._ }}</p>
            </div>
            <template #footer>
                <UiButton variant="ghost" @click="open = false">{{ t('app.cancel') }}</UiButton>
                <UiButton variant="primary" :loading="busy" @click="submit">{{ t('app.save') }}</UiButton>
            </template>
        </UiModal>

        <UiModal :open="mappingOpen" :title="t('admin.brands.addMapping')" @close="mappingOpen = false">
            <div class="form">
                <UiField :label="t('admin.brands.mappings')" required>
                    <UiSelect v-model="mappingForm.match_type" :options="matchOptions" />
                </UiField>
                <UiField v-if="mappingForm.match_type === 'category'" :label="t('admin.brands.category')" :hint="categoryOptions.length ? '' : t('admin.brands.noCategories')" required>
                    <UiSelect v-model="mappingForm.category" :options="categoryOptions" />
                </UiField>
                <UiField v-else :label="t('admin.brands.pattern')" required>
                    <UiInput v-model="mappingForm.match_value" placeholder="ORN-" />
                </UiField>
                <UiField :label="t('admin.brands.priority')">
                    <UiInput v-model="mappingForm.priority" inputmode="numeric" numeric />
                </UiField>
            </div>
            <template #footer>
                <UiButton variant="ghost" @click="mappingOpen = false">{{ t('app.cancel') }}</UiButton>
                <UiButton variant="primary" :loading="busy" @click="submitMapping">{{ t('app.save') }}</UiButton>
            </template>
        </UiModal>
    </PageBody>
</template>

<style scoped>
.sub { margin: var(--space-1) 0 0; color: var(--text-subtle); }
.form { display: flex; flex-direction: column; gap: var(--space-3); }
.maps { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: var(--space-2); }
.maps__item { display: flex; align-items: center; gap: var(--space-2); flex-wrap: wrap; }
.maps__value { font-size: var(--type-0); color: var(--text-muted); }
.maps__off { flex-basis: 100%; margin: 0; color: var(--text-muted); }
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
.muted { margin: 0; color: var(--text-subtle); }
.error { color: var(--danger-text); margin: 0; }
</style>
