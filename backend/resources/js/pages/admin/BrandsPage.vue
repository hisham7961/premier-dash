<script setup>
/*
 * Brands: which products belong to which, and how many belong to none.
 *
 * Every brand is a shelf with a point for each of its products, and under its name the rules that bring them in, each in the words it
 * is read in, with what can be done about it. The last shelf holds the products of no brand, open, which are the work of this page.
 * Before there is a brand that shelf is the only one, and what begins the work stands on lime.
 *
 * Odoo has no brand field in this catalogue, so a brand is ours: a name plus the rules that
 * match products to it (an SKU prefix, a category, a word in the name). Products assigned by
 * hand are locked and a rule will not move them.
 */
import { computed, onMounted, ref } from 'vue';
import PageBody from '../../components/PageBody.vue';
import PageComing from '../../components/layout/PageComing.vue';
import PageHeader from '../../components/PageHeader.vue';
import ActDialog from '../../components/legal/ActDialog.vue';
import AskOnce from '../../components/legal/AskOnce.vue';
import Gripping from '../../components/layout/Gripping.vue';
import Tile from '../../components/layout/Tile.vue';
import WhatBelongs from '../../components/access/WhatBelongs.vue';
import UiButton from '../../components/UiButton.vue';
import UiField from '../../components/UiField.vue';
import UiInput from '../../components/UiInput.vue';
import UiSelect from '../../components/UiSelect.vue';
import StateBlock from '../../components/StateBlock.vue';
import { admin } from '../../api/endpoints.js';
import { useAsk } from '../../composables/useAsk.js';
import { useResource } from '../../composables/useResource.js';
import { useUiStore } from '../../stores/ui.js';
import { useI18n } from '../../i18n/index.js';
import { formatNumber } from '../../lib/format.js';
import { ApiError } from '../../api/client.js';

const ui = useUiStore();
const { t, locale } = useI18n();
const { asked, ask, answer } = useAsk();
const named = (brand) => (locale.value === 'ar' ? brand.name_ar || brand.name : brand.name);

const { data, state, load, blocked } = useResource(() => admin.brands());
const brands = computed(() => data.value?.data ?? []);
const matchTypes = computed(() => data.value?.meta?.match_types ?? ['sku_prefix', 'category', 'name_contains']);
const unassigned = computed(() => data.value?.meta?.unassigned_products ?? 0);
/** One point stands for this many products, on every shelf alike. */
const each = computed(() => Math.max(1, Math.ceil((unassigned.value + brands.value.reduce((sum, one) => sum + one.product_count, 0)) / 260)));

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
    mappingErrors.value = {};
    mappingForm.value = { match_type: 'sku_prefix', match_field: 'default_code', match_value: '', category: '', priority: 100 };
    mappingOpen.value = true;
}

const mappingErrors = ref({});

async function submitMapping() {
    busy.value = true;
    mappingErrors.value = {};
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
        mappingErrors.value = cause instanceof ApiError && cause.errors
            ? Object.fromEntries(Object.entries(cause.errors).map(([key, said]) => [key, said[0]]))
            : { _: cause.message };
    } finally {
        busy.value = false;
    }
}

async function removeMapping(brand, mapping) {
    const yes = await ask({ title: `${t('admin.brands.removeRule')}: ${named(brand)}`, body: t('admin.brands.removeRuleSays', { rule: `${t(`admin.brands.types.${mapping.match_type}`)} ${saidOf(mapping)}` }), action: t('admin.brands.removeRule'), danger: true });
    if (!yes) return;
    try {
        await admin.removeMapping(brand.id, mapping.id);
        await load();
    } catch (cause) {
        ui.toast(cause.message, 'danger');
    }
}

async function remove(brand) {
    if (!await ask({ title: `${t('app.delete')}: ${named(brand)}`, body: t('admin.brands.removeSays'), action: t('app.delete'), danger: true })) return;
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
        <PageHeader :title="t('admin.brands.title')" />

        <!-- A brand can be written while the list of them does not answer. -->
        <StateBlock v-if="blocked" :state="state" page @retry="load"><UiButton v-if="state !== 'forbidden'" variant="secondary" @click="startCreate">{{ t('admin.brands.create') }}</UiButton></StateBlock>
        <PageComing v-else-if="!data" state="loading" :wide="8" :rows="[230, 150]" />
        <template v-else>
            <Gripping form="step" :wide="8" :rows="[230, 150]" stacked>
                <template #lead="{ grips }">
                    <Tile rank="lead" :title="t('admin.brands.byBrand')" :wide="12" :grips="grips">
                        <ul class="shelves" :class="{ 'shelves--alone': !brands.length }">
                            <li v-for="brand in brands" :key="brand.id" class="shelf">
                                <div class="shelf__is">
                                    <h3><i :style="{ background: brand.color ?? 'var(--body)' }" aria-hidden="true" /><bdi>{{ named(brand) }}</bdi></h3>
                                    <p class="shelf__held"><b class="num">{{ formatNumber(brand.product_count, { locale }) }}</b> {{ t('admin.brands.products') }}</p>
                                </div>
                                <div class="shelf__what">
                                    <WhatBelongs v-if="brand.product_count > 0" :held="brand.product_count" :each="each" :colour="brand.color" />
                                    <ul v-if="brand.mappings.length" class="rules">
                                        <li v-for="mapping in brand.mappings" :key="mapping.id">
                                            <p>{{ t(`admin.brands.types.${mapping.match_type}`) }} <bdi class="rules__value">{{ saidOf(mapping) }}</bdi></p>
                                            <UiButton size="sm" variant="ghost" :aria-label="`${t('admin.brands.removeRule')}: ${saidOf(mapping)}`" @click="removeMapping(brand, mapping)">{{ t('admin.brands.removeRule') }}</UiButton>
                                            <p v-if="mapping.needs_account" class="rules__off">{{ t('admin.brands.needsAccount') }}</p>
                                        </li>
                                    </ul>
                                    <p v-else class="quiet">{{ t('admin.brands.noRule') }}</p>
                                </div>
                                <div class="shelf__acts">
                                    <UiButton size="sm" :aria-label="`${t('admin.brands.addMapping')}: ${named(brand)}`" @click="startMapping(brand)">{{ t('admin.brands.addMapping') }}</UiButton>
                                    <UiButton size="sm" variant="ghost" :aria-label="`${t('app.edit')}: ${named(brand)}`" @click="startEdit(brand)">{{ t('app.edit') }}</UiButton>
                                    <!-- The server keeps a brand that has products, so that a report made before still reads. -->
                                    <UiButton v-if="!brand.product_count" size="sm" variant="danger-quiet" :aria-label="`${t('app.delete')}: ${named(brand)}`" @click="remove(brand)">{{ t('app.delete') }}</UiButton>
                                </div>
                            </li>
                            <li v-if="unassigned > 0 || brands.length > 0" class="shelf shelf--none">
                                <p class="shelf__is shelf__held"><b class="num">{{ formatNumber(unassigned, { locale }) }}</b> {{ t('admin.brands.unassigned') }}</p>
                                <WhatBelongs v-if="unassigned > 0" class="shelf__what" :held="unassigned" :each="each" open />
                            </li>
                        </ul>
                        <p v-if="each > 1 || brands.length" class="quiet">{{ [each > 1 ? t('admin.brands.eachPoint', { n: formatNumber(each, { locale }) }) : null, brands.length ? t('admin.brands.keptWithProducts') : null].filter(Boolean).join(' ') }}</p>
                    </Tile>
                </template>
                <template #beside="{ grips }">
                    <Tile :hue="brands.length === 0 ? 'lime' : 'teal'" :title="t('admin.brands.title')" :wide="12" :grips="grips">
                        <p v-if="brands.length" class="many"><bdi>{{ formatNumber(brands.length, { locale }) }}</bdi></p>
                        <p v-else class="begins">{{ t('admin.brands.none') }}</p>
                        <UiButton class="at-foot" variant="primary" icon="plus" @click="startCreate">{{ t('admin.brands.create') }}</UiButton>
                    </Tile>
                </template>
                <Tile hue="petrol" :title="t('admin.brands.howJoins')" :wide="12">
                    <ul class="ways"><li v-for="kind in ['explicit', ...matchTypes.filter((one) => one !== 'explicit')]" :key="kind">{{ t(`admin.brands.types.${kind}`) }}</li></ul>
                    <p class="tells at-foot">{{ t('admin.brands.locked') }}</p>
                </Tile>
            </Gripping>
        </template>

        <ActDialog
            :open="open"
            :title="editing ? `${t('app.edit')}: ${named(editing)}` : t('admin.brands.create')"
            :body="editing ? null : t('admin.brands.createSays')"
            :action="t('app.save')"
            :busy="busy"
            :refusals="errors._ ? [errors._] : []"
            @close="open = false"
            @done="submit"
        >
            <div class="form">
                <div class="form__pair">
                    <UiField :label="t('admin.brands.name') + ' (EN)'" :error="errors.name" required><UiInput v-model="form.name" /></UiField>
                    <UiField :label="t('admin.brands.name') + ' (AR)'" :error="errors.name_ar"><UiInput v-model="form.name_ar" /></UiField>
                    <UiField :label="t('admin.companies.accent')" :error="errors.color"><UiInput v-model="form.color" type="color" /></UiField>
                    <UiField :label="t('admin.companies.sequence')" :error="errors.sort_order"><UiInput v-model="form.sort_order" inputmode="numeric" numeric /></UiField>
                </div>
            </div>
        </ActDialog>

        <ActDialog
            :open="mappingOpen"
            :title="`${t('admin.brands.addMapping')}: ${mappingBrand ? named(mappingBrand) : ''}`"
            :body="t('admin.brands.ruleSays')"
            :action="t('app.save')"
            :busy="busy"
            :refusals="mappingErrors._ ? [mappingErrors._] : []"
            @close="mappingOpen = false"
            @done="submitMapping"
        >
            <div class="form">
                <UiField :label="t('admin.brands.ruleOn')" :error="mappingErrors.match_type" required>
                    <UiSelect v-model="mappingForm.match_type" :options="matchOptions" />
                </UiField>
                <UiField v-if="mappingForm.match_type === 'category'" :label="t('admin.brands.category')" :hint="categoryOptions.length ? '' : t('admin.brands.noCategories')" :error="mappingErrors.match_value ?? mappingErrors.odoo_connection_id" required>
                    <UiSelect v-model="mappingForm.category" :options="categoryOptions" />
                </UiField>
                <UiField v-else :label="t('admin.brands.pattern')" :error="mappingErrors.match_value" required>
                    <UiInput v-model="mappingForm.match_value" placeholder="ORN-" />
                </UiField>
                <UiField :label="t('admin.brands.priority')" :hint="t('admin.brands.priorityHint')" :error="mappingErrors.priority">
                    <UiInput v-model="mappingForm.priority" inputmode="numeric" numeric />
                </UiField>
            </div>
        </ActDialog>
        <AskOnce :asked="asked" @answer="answer" />
    </PageBody>
</template>

<style scoped>
.many { margin: 0; font-size: var(--figure-lead); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.tells { margin: 0; line-height: var(--leading-body); color: var(--text-2); }
.at-foot { align-self: start; margin-block-start: auto; }
p:has(+ .at-foot) { margin-block-end: var(--space-3); }
.ways { display: flex; flex-wrap: wrap; gap: var(--space-2); margin: 0 0 var(--space-3); padding: 0; list-style: none; }
.ways li { padding: var(--space-2) var(--space-3); border-radius: var(--corner-pill); background: var(--control); font-weight: var(--weight-word); }
.begins { margin: 0; font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-head); }
.shelves, .rules { margin: 0; padding: 0; list-style: none; }
.shelves { display: grid; align-content: center; flex: 1; gap: var(--space-5); padding-block: var(--space-4); }
.shelf { display: grid; gap: var(--space-3) var(--space-5); align-items: start; }
.shelf p { margin: 0; line-height: var(--leading-body); }
.shelf + .shelf { padding-block-start: var(--space-5); border-block-start: 1px solid var(--lit-b); }
.shelf h3 { display: flex; align-items: center; gap: var(--space-2); margin: 0; font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.shelf h3 i { flex: none; inline-size: 12px; block-size: 12px; border-radius: var(--corner-pill); }
.shelf__held { color: var(--text-2); font-size: var(--type-1); }
.shelf__held b { color: var(--text); font-size: var(--type-5); font-weight: var(--weight-lead); }
.shelf__what { display: grid; gap: var(--space-2); min-width: 0; }
.shelf--none .shelf__what { display: flex; }
.shelf__acts { display: flex; flex-wrap: wrap; gap: var(--space-1); }
.quiet { margin: 0; font-size: var(--type-1); color: var(--text-3); }
.rules { display: grid; gap: var(--space-1); }
.rules li { display: flex; flex-wrap: wrap; align-items: center; gap: 0 var(--space-2); font-size: var(--type-1); color: var(--text-2); }
.rules__value { font-weight: 500; color: var(--text); overflow-wrap: anywhere; }
.rules__off { flex-basis: 100%; color: var(--warning-text); }
@media (min-width: 900px) { .shelf { grid-template-columns: 10rem minmax(0, 1fr) auto; } .shelf--none { grid-template-columns: 10rem minmax(0, 1fr); } .shelf__acts { justify-content: flex-end; max-inline-size: 17rem; } }
/* Before there is a brand the open products are the whole drawing, and as large as the piece lets them be. */
.shelves--alone .shelf { --bead: 40px; grid-template-columns: minmax(0, 1fr); }
.shelves--alone .shelf__held { font-size: var(--type-3); }
.shelves--alone .shelf__held b { font-size: var(--figure-lead); line-height: var(--leading-tight); }
@media (max-width: 640px) { .shelves--alone .shelf { --bead: 18px; } }
.form, .form__pair { display: grid; gap: var(--space-4); }
@media (min-width: 600px) { .form__pair { grid-template-columns: repeat(2, minmax(0, 1fr)); align-items: end; } }
</style>
