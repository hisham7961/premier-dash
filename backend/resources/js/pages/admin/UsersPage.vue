<script setup>
/*
 * Users.
 *
 * There is no "set a password" field. The server mints a one-time password, returns it once,
 * and marks the account as having to change it before it can reach anything. This screen
 * shows that password exactly once and says it cannot be retrieved — any other design ends
 * with the administrator choosing a password they then know.
 *
 * The owner account is protected server-side; the controls for it are disabled here so the
 * refusal is not a surprise.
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
import UiSwitch from '../../components/UiSwitch.vue';
import DataTable from '../../components/DataTable.vue';
import StatusChip from '../../components/StatusChip.vue';
import AlertBanner from '../../components/AlertBanner.vue';
import { admin } from '../../api/endpoints.js';
import { useResource } from '../../composables/useResource.js';
import { useUiStore } from '../../stores/ui.js';
import { useI18n } from '../../i18n/index.js';
import { formatList } from '../../lib/format.js';
import { ApiError } from '../../api/client.js';

const ui = useUiStore();
const { t, locale } = useI18n();

const { data, state, load, blocked } = useResource(() => admin.users({ include_deactivated: 1 }));

const rows = computed(() => data.value?.data ?? []);
const roles = computed(() => data.value?.meta?.roles ?? []);
const companies = computed(() => data.value?.meta?.companies ?? []);

const open = ref(false);
const editing = ref(null);
const busy = ref(false);
const errors = ref({});
const temporaryPassword = ref(null);

const form = ref({ name: '', email: '', role_id: '', company_ids: [] });

const roleOptions = computed(() =>
    roles.value.map((role) => ({ value: role.id, label: locale.value === 'ar' ? role.name_ar : role.name })),
);

const columns = computed(() => [
    { key: 'name', label: t('admin.users.name') },
    { key: 'email', label: t('admin.users.email') },
    { key: 'role', label: t('admin.users.role') },
    { key: 'companies', label: t('admin.users.companies') },
    { key: 'status', label: t('admin.users.active'), align: 'center' },
    { key: 'actions', label: '', align: 'end' },
]);

function startCreate() {
    editing.value = null;
    errors.value = {};
    temporaryPassword.value = null;
    form.value = { name: '', email: '', role_id: roles.value[0]?.id ?? '', company_ids: companies.value.map((c) => c.id) };
    open.value = true;
}

function startEdit(user) {
    editing.value = user;
    errors.value = {};
    temporaryPassword.value = null;
    form.value = {
        name: user.name,
        email: user.email,
        role_id: user.role?.id ?? '',
        company_ids: user.companies.map((c) => c.id),
    };
    open.value = true;
}

function toggleCompany(id) {
    form.value.company_ids = form.value.company_ids.includes(id)
        ? form.value.company_ids.filter((c) => c !== id)
        : [...form.value.company_ids, id];
}

async function submit() {
    busy.value = true;
    errors.value = {};
    try {
        if (editing.value) {
            await admin.updateUser(editing.value.id, form.value);
            open.value = false;
            ui.toast(t('app.saved'), 'success');
        } else {
            const result = await admin.createUser(form.value);
            temporaryPassword.value = result.meta?.temporary_password ?? null;
        }
        await load();
    } catch (cause) {
        if (cause instanceof ApiError && cause.isValidation) {
            errors.value = Object.fromEntries(
                Object.entries(cause.errors ?? {}).map(([key, messages]) => [key, messages[0]]),
            );
        } else {
            errors.value = { _: cause.message };
        }
    } finally {
        busy.value = false;
    }
}

async function setActive(user, isActive) {
    try {
        await admin.updateUser(user.id, { is_active: isActive });
        ui.toast(t('app.saved'), 'success');
        await load();
    } catch (cause) {
        ui.toast(cause.message, 'danger');
    }
}

async function remove(user) {
    if (!window.confirm(`${t('admin.users.remove')}: ${user.name}`)) return;
    try {
        await admin.removeUser(user.id);
        await load();
    } catch (cause) {
        ui.toast(cause.message, 'danger');
    }
}

async function restore(user) {
    try {
        await admin.restoreUser(user.id);
        await load();
    } catch (cause) {
        ui.toast(cause.message, 'danger');
    }
}

onMounted(load);
</script>

<template>
    <PageBody>
        <PageHeader :title="t('admin.users.title')">
            <template #actions>
                <UiButton variant="primary" size="sm" @click="startCreate">{{ t('admin.users.invite') }}</UiButton>
            </template>
        </PageHeader>

        <UiCard padded="false">
            <DataTable
                :columns="columns"
                :rows="rows"
                :loading="state === 'loading' && !rows.length"
                :error="blocked"
                @retry="load"
            >
                <template #cell-role="{ row }">
                    {{ locale === 'ar' ? row.role?.name_ar : row.role?.name }}
                </template>
                <template #cell-companies="{ row }">
                    <bdi>{{ formatList(row.companies.map((c) => c.name), locale) }}</bdi>
                </template>
                <template #cell-status="{ row }">
                    <StatusChip v-if="row.is_deactivated" tone="neutral" :label="t('admin.users.remove')" />
                    <StatusChip v-else-if="!row.is_active" tone="warning" :label="t('admin.users.deactivate')" />
                    <StatusChip v-else tone="positive" :label="t('app.yes')" />
                    <StatusChip v-if="row.two_factor_enabled" tone="brand" label="2FA" class="chip-gap" />
                </template>
                <template #cell-actions="{ row }">
                    <span v-if="!row.is_owner" class="actions">
                        <button type="button" class="link" @click.stop="startEdit(row)">{{ t('app.edit') }}</button>
                        <button
                            v-if="!row.is_deactivated"
                            type="button"
                            class="link"
                            @click.stop="setActive(row, !row.is_active)"
                        >
                            {{ row.is_active ? t('admin.users.deactivate') : t('admin.users.activate') }}
                        </button>
                        <button v-if="row.is_deactivated" type="button" class="link" @click.stop="restore(row)">
                            {{ t('admin.users.restore') }}
                        </button>
                        <button v-else type="button" class="link link--danger" @click.stop="remove(row)">
                            {{ t('admin.users.remove') }}
                        </button>
                    </span>
                    <span v-else class="t-body-sm muted">{{ t('admin.users.ownerProtected') }}</span>
                </template>
            </DataTable>
        </UiCard>

        <UiModal
            :open="open"
            :title="editing ? t('app.edit') : t('admin.users.invite')"
            @close="open = false"
        >
            <div v-if="temporaryPassword" class="created">
                <AlertBanner
                    tone="warning"
                    icon="!"
                    :title="t('admin.users.oneTimePassword')"
                    :body="t('admin.users.oneTimePasswordHint')"
                />
                <p class="mono created__password">{{ temporaryPassword }}</p>
                <UiButton variant="primary" @click="open = false">{{ t('app.close') }}</UiButton>
            </div>

            <div v-else class="form">
                <UiField :label="t('admin.users.name')" :error="errors.name" required>
                    <UiInput v-model="form.name" />
                </UiField>
                <UiField :label="t('admin.users.email')" :error="errors.email" required>
                    <UiInput v-model="form.email" type="email" />
                </UiField>
                <UiField :label="t('admin.users.role')" :error="errors.role_id" required>
                    <UiSelect v-model="form.role_id" :options="roleOptions" />
                </UiField>
                <UiField :label="t('admin.users.companies')" :error="errors.company_ids" required>
                    <div class="companies">
                        <UiSwitch
                            v-for="company in companies"
                            :key="company.id"
                            :model-value="form.company_ids.includes(company.id)"
                            :label="company.display_name_override || company.name"
                            @update:model-value="toggleCompany(company.id)"
                        />
                    </div>
                </UiField>
                <p v-if="errors._" class="t-body-sm error">{{ errors._ }}</p>
            </div>

            <template v-if="!temporaryPassword" #footer>
                <UiButton variant="ghost" @click="open = false">{{ t('app.cancel') }}</UiButton>
                <UiButton variant="primary" :loading="busy" @click="submit">{{ t('app.save') }}</UiButton>
            </template>
        </UiModal>
    </PageBody>
</template>

<style scoped>
.form { display: flex; flex-direction: column; gap: 14px; }
.companies { display: flex; flex-direction: column; gap: 4px; }
.created { display: flex; flex-direction: column; gap: 14px; align-items: flex-start; }
.created__password {
    font-size: 16px;
    padding: 12px 16px;
    background: var(--surface-sunken);
    border-radius: var(--radius-md);
    user-select: all;
    word-break: break-all;
}
.actions { display: inline-flex; gap: 10px; flex-wrap: wrap; justify-content: flex-end; }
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
.link--danger { color: var(--danger-text); }
.muted { color: var(--text-subtle); }
.error { color: var(--danger-text); margin: 0; }
.chip-gap { margin-inline-start: 6px; }
</style>
