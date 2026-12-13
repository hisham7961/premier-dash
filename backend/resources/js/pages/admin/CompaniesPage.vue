<script setup>
/*
 * Companies.
 *
 * These records come from Odoo and are never written back. Only presentation is editable
 * here — a display name, an accent colour, the order they appear in. The card says so,
 * because an administrator looking at an editable form reasonably assumes it saves to the
 * system of record.
 */
import { computed, onMounted, ref } from 'vue';
import PageBody from '../../components/PageBody.vue';
import PageHeader from '../../components/PageHeader.vue';
import UiCard from '../../components/UiCard.vue';
import UiButton from '../../components/UiButton.vue';
import UiField from '../../components/UiField.vue';
import UiInput from '../../components/UiInput.vue';
import StatusChip from '../../components/StatusChip.vue';
import AlertBanner from '../../components/AlertBanner.vue';
import StateBlock from '../../components/StateBlock.vue';
import { admin } from '../../api/endpoints.js';
import { useResource } from '../../composables/useResource.js';
import { useUiStore } from '../../stores/ui.js';
import { useI18n } from '../../i18n/index.js';
import { formatDateTime } from '../../lib/format.js';

const ui = useUiStore();
const { t, locale } = useI18n();

const { data, state, load, blocked } = useResource(() => admin.companies());
const companies = computed(() => data.value?.data ?? []);

const drafts = ref({});
const saving = ref(null);

function draftFor(company) {
    if (!drafts.value[company.id]) {
        drafts.value[company.id] = {
            display_name_override: company.display_name_override ?? '',
            accent_color: company.accent_color ?? '#4f46e5',
            sequence: company.sequence ?? 0,
        };
    }
    return drafts.value[company.id];
}

async function save(company) {
    saving.value = company.id;
    const draft = draftFor(company);
    try {
        await admin.updateCompany(company.id, {
            display_name_override: draft.display_name_override || null,
            accent_color: draft.accent_color || null,
            sequence: Number(draft.sequence) || 0,
        });
        ui.toast(t('app.saved'), 'success');
        await load();
    } catch (cause) {
        ui.toast(cause.message, 'danger');
    } finally {
        saving.value = null;
    }
}

onMounted(load);
</script>

<template>
    <PageBody>
        <PageHeader :title="t('admin.companies.title')" />

        <AlertBanner tone="info" icon="i" :title="t('admin.companies.title')" :body="t('admin.companies.readOnlyNote')" />

        <StateBlock v-if="blocked" :state="state" @retry="load" />
        <StateBlock v-else-if="state === 'loading' && !companies.length" state="loading" :rows="3" />

        <UiCard v-for="company in companies" v-else :key="company.id" :title="company.display_name">
            <template #header>
                <p class="t-body-sm sub">
                    {{ t('admin.companies.name') }}: {{ company.name }}
                    <template v-if="company.legal_name"> &middot; {{ company.legal_name }}</template>
                </p>
            </template>
            <template #actions>
                <StatusChip tone="neutral" :label="company.currency_code" />
                <StatusChip :tone="company.is_active ? 'positive' : 'neutral'" :label="company.is_active ? t('app.yes') : t('app.no')" />
            </template>

            <div class="form">
                <UiField :label="t('admin.companies.displayName')">
                    <UiInput v-model="draftFor(company).display_name_override" :placeholder="company.name" />
                </UiField>
                <UiField :label="t('admin.companies.accent')">
                    <UiInput v-model="draftFor(company).accent_color" type="color" />
                </UiField>
                <UiField :label="t('admin.companies.sequence')">
                    <UiInput v-model="draftFor(company).sequence" inputmode="numeric" numeric />
                </UiField>
                <div class="form__submit">
                    <UiButton variant="primary" :loading="saving === company.id" @click="save(company)">
                        {{ t('app.save') }}
                    </UiButton>
                </div>
            </div>

            <p class="t-body-sm meta num">
                <span v-if="company.vat">{{ company.vat }} &middot; </span>
                <span v-if="company.country_code">{{ company.country_code }} &middot; </span>
                <span>{{ t('freshness.lastUpdated') }}: {{ formatDateTime(company.synced_at, locale) }}</span>
            </p>
        </UiCard>
    </PageBody>
</template>

<style scoped>
.sub { margin: 2px 0 0; color: var(--text-subtle); }
.form {
    display: grid;
    gap: 14px;
    grid-template-columns: 1fr;
    align-items: end;
}
@media (min-width: 900px) {
    .form { grid-template-columns: 2fr 1fr 1fr auto; }
}
.form__submit { display: flex; }
.meta { margin: 12px 0 0; color: var(--text-subtle); }
</style>
