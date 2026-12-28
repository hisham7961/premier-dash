<script setup>
/*
 * Roles.
 *
 * Removing a permission from a role signs out everyone holding it, so the change takes
 * effect on the next request rather than whenever their token happens to expire. The screen
 * warns before saving, because an administrator should not discover that by surprise.
 */
import { computed, onMounted, ref } from 'vue';
import PageBody from '../../components/PageBody.vue';
import PageHeader from '../../components/PageHeader.vue';
import UiCard from '../../components/UiCard.vue';
import UiButton from '../../components/UiButton.vue';
import UiModal from '../../components/UiModal.vue';
import UiField from '../../components/UiField.vue';
import UiInput from '../../components/UiInput.vue';
import UiSwitch from '../../components/UiSwitch.vue';
import StatusChip from '../../components/StatusChip.vue';
import AlertBanner from '../../components/AlertBanner.vue';
import StateBlock from '../../components/StateBlock.vue';
import { admin } from '../../api/endpoints.js';
import { useResource } from '../../composables/useResource.js';
import { useUiStore } from '../../stores/ui.js';
import { useI18n } from '../../i18n/index.js';
import { linesOf } from '../../lib/refusals.js';

const ui = useUiStore();
const { t, locale } = useI18n();

const { data, state, load, blocked } = useResource(() => admin.roles());

const roles = computed(() => data.value?.data ?? []);
/* The catalogue arrives already grouped: [{ group, permissions: [{ key, name, ... }] }]. */
const groups = computed(() => data.value?.meta?.catalogue ?? []);

/* A flat key → meta map, for labelling the chips on each role card. */
const catalogue = computed(() => {
    const out = {};
    groups.value.forEach((group) => {
        (group.permissions ?? []).forEach((permission) => {
            out[permission.key] = permission;
        });
    });
    return out;
});

/* What this reader may write into a role. What it holds already may stay, and may be taken away. */
const grantable = computed(() => new Set(data.value?.meta?.grantable ?? []));
const mayChoose = (key) => grantable.value.has(key) || (editing.value?.permissions.includes(key) ?? false);

const open = ref(false);
const editing = ref(null);
const busy = ref(false);
const errors = ref({});
const form = ref({ key: '', name: '', name_ar: '', description: '', permissions: [] });

const nameOf = (key) => {
    const known = catalogue.value[key];

    return (locale.value === 'ar' ? known?.name_ar : known?.name) ?? known?.name ?? key;
};
/** What it opens, for whoever has to decide whether a role gets it. */
const says = (item) => (locale.value === 'ar' ? item.description_ar : item.description) ?? item.description;

const removesPermission = computed(
    () => editing.value && editing.value.permissions.some((key) => !form.value.permissions.includes(key)),
);

function startCreate() {
    editing.value = null;
    errors.value = {};
    form.value = { key: '', name: '', name_ar: '', description: '', permissions: [] };
    open.value = true;
}

function startEdit(role) {
    editing.value = role;
    errors.value = {};
    form.value = {
        key: role.key,
        name: role.name,
        name_ar: role.name_ar,
        description: role.description ?? '',
        permissions: [...role.permissions],
    };
    open.value = true;
}

function togglePermission(key) {
    form.value.permissions = form.value.permissions.includes(key)
        ? form.value.permissions.filter((p) => p !== key)
        : [...form.value.permissions, key];
}

async function submit() {
    busy.value = true;
    errors.value = {};
    try {
        if (editing.value) {
            await admin.updateRole(editing.value.id, {
                name: form.value.name,
                name_ar: form.value.name_ar,
                description: form.value.description || null,
                permissions: form.value.permissions,
            });
        } else {
            await admin.createRole(form.value);
        }
        open.value = false;
        ui.toast(t('app.saved'), 'success');
        await load();
    } catch (cause) {
        errors.value = linesOf(cause);
    } finally {
        busy.value = false;
    }
}

async function remove(role) {
    if (!window.confirm(`${t('app.delete')}: ${role.name}`)) return;
    try {
        await admin.removeRole(role.id);
        await load();
    } catch (cause) {
        ui.toast(cause.message, 'danger');
    }
}

onMounted(load);
</script>

<template>
    <PageBody>
        <PageHeader :title="t('admin.roles.title')">
            <template #actions>
                <UiButton variant="primary" size="sm" @click="startCreate">{{ t('admin.roles.create') }}</UiButton>
            </template>
        </PageHeader>

        <StateBlock v-if="blocked" :state="state" @retry="load" />
        <StateBlock v-else-if="state === 'loading' && !roles.length" state="loading" :rows="4" />

        <UiCard v-for="role in roles" v-else :key="role.id" :title="locale === 'ar' ? role.name_ar : role.name">
            <template #header>
                <p class="t-body-sm sub facts-line">
                    <span class="mono">{{ role.key }}</span>
                    <span>{{ t('admin.roles.members') }}: {{ role.user_count }}</span>
                </p>
            </template>
            <template #actions>
                <StatusChip v-if="role.is_system" tone="neutral" :label="t('admin.roles.system')" />
                <button v-if="!role.is_owner_role" type="button" class="link" @click="startEdit(role)">{{ t('app.edit') }}</button>
                <button v-if="!role.is_system" type="button" class="link link--danger" @click="remove(role)">{{ t('app.delete') }}</button>
            </template>

            <p v-if="role.is_owner_role" class="t-body-sm muted">{{ t('admin.roles.immutable') }}</p>
            <div class="perms">
                <StatusChip
                    v-for="key in role.permissions"
                    :key="key"
                    :tone="catalogue[key]?.sensitive ? 'warning' : 'neutral'"
                    :label="nameOf(key)"
                />
            </div>
        </UiCard>

        <UiModal :open="open" :title="editing ? t('app.edit') : t('admin.roles.create')" size="lg" @close="open = false">
            <div class="form">
                <div class="form__row">
                    <UiField v-if="!editing" :label="t('admin.roles.name')" :error="errors.key" required>
                        <UiInput v-model="form.key" placeholder="finance_manager" />
                    </UiField>
                    <UiField :label="t('admin.roles.name') + ' (EN)'" :error="errors.name" required>
                        <UiInput v-model="form.name" />
                    </UiField>
                    <UiField :label="t('admin.roles.name') + ' (AR)'" :error="errors.name_ar" required>
                        <UiInput v-model="form.name_ar" />
                    </UiField>
                </div>

                <AlertBanner
                    v-if="removesPermission"
                    tone="warning"
                    :title="t('admin.roles.permissions')"
                    :body="t('admin.roles.revokeWarning')"
                />

                <div v-for="group in groups" :key="group.group" class="group">
                    <p class="group__title">{{ t(`permissions.group.${group.group}`, {}, group.group) }}</p>
                    <div class="group__items">
                        <div v-for="item in group.permissions" :key="item.key">
                            <label class="perm">
                                <UiSwitch
                                    :model-value="form.permissions.includes(item.key)"
                                    :label="nameOf(item.key)"
                                    :disabled="!mayChoose(item.key)"
                                    @update:model-value="togglePermission(item.key)"
                                />
                                <StatusChip v-if="item.sensitive" tone="warning" :label="t('admin.roles.sensitive')" />
                            </label>
                            <p v-if="says(item)" class="perm__what" dir="auto">{{ says(item) }}</p>
                            <p v-if="item.by_an_owner_only && !grantable.has(item.key)" class="perm__what perm__what--strong">{{ t('permissions.byAnOwner') }}</p>
                        </div>
                    </div>
                </div>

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
.sub { margin: var(--space-1) 0 0; color: var(--text-subtle); }
.perms { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.form { display: flex; flex-direction: column; gap: var(--space-4); }
.form__row { display: grid; gap: var(--space-3); grid-template-columns: 1fr; }
@media (min-width: 640px) {
    .form__row { grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); }
}
.group__title {
    margin: 0 0 var(--space-2);
    font-size: var(--type-1);
    font-weight: 500;
    color: var(--text-muted);
}
.group__items { display: grid; gap: var(--space-2) var(--space-4); grid-template-columns: 1fr; }
@media (min-width: 640px) {
    .group__items { grid-template-columns: 1fr 1fr; }
}
.perm { display: flex; align-items: center; gap: var(--space-2); }
.perm__what { margin: var(--space-1) 0 0; max-width: 44rem; font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-muted); }
.perm__what--strong { font-weight: 500; color: var(--text); }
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
.muted { color: var(--text-subtle); margin: 0 0 var(--space-2); }
.error { color: var(--danger-text); margin: 0; }
</style>
