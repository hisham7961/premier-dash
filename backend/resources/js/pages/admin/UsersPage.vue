<script setup>
/*
 * Users.
 *
 * The owner creates every account on this screen and hands it to the person. There is no
 * public registration and no invitation e-mail, so note ٤ of the owner's own notes asks for
 * the friction of both to go: he types the password, says it out loud, and the account works.
 *
 * What that changed here:
 *
 * - There is a password field. This screen used to have none, because the server minted a
 *   sixteen-character password, showed it once and forced a change at first sign-in — so the
 *   owner read out a string he had not chosen, and the person then replaced it with one the
 *   owner could not help them recover. The form now asks for the password the owner means to
 *   hand over, and the server's rules for it are permissive (`meta.password_policy`).
 * - An e-mail address is optional. A username is a sign-in identifier in its own right, so the
 *   list shows what the person actually types rather than an address that may not exist, and
 *   the form asks for at least one of the two.
 * - The forced change at first sign-in is a switch, and it is off. Turning it on hands the
 *   account to the colleague and takes it away from the owner in the same breath, which is
 *   right for a password dictated over the telephone and wrong for the ordinary handover.
 * - Two-factor is not required of anybody, so the badge is a statement about the account
 *   rather than a step it has not finished, and the form says so.
 * - "Set a password" exists, because an account with no address has no reset link: when
 *   somebody forgets theirs, the owner is the only way back.
 *
 * The owner account is protected server-side; the controls for it are disabled here so the
 * refusal is not a surprise. Its الشركات cell reads "all companies" rather than the empty cell
 * the owner photographed — his reach is implied by being the owner and is not a list anybody
 * granted him, which the row's `implicit_companies` is how the server says so.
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
import CopyButton from '../../components/CopyButton.vue';
import { admin } from '../../api/endpoints.js';
import { useResource } from '../../composables/useResource.js';
import { useAuthStore } from '../../stores/auth.js';
import { useUiStore } from '../../stores/ui.js';
import { useI18n } from '../../i18n/index.js';
import { companiesHeld } from '../../lib/companiesHeld.js';
import { asWritten } from '../../lib/bilingual.js';
import { linesOf } from '../../lib/refusals.js';

const auth = useAuthStore();
const ui = useUiStore();
const { t, tn, locale } = useI18n();

const { data, state, load } = useResource(() => admin.users({ include_deactivated: 1 }));

const rows = computed(() => data.value?.data ?? []);
const roles = computed(() => data.value?.meta?.roles ?? []);
const companies = computed(() => data.value?.meta?.companies ?? []);

/*
 * The server's own password rules, so the form can state the minimum rather than let the owner
 * discover it by being refused. The fallback of 4 is the shipped default and is only ever read
 * on the first render, before the list has loaded.
 */
const passwordMinimum = computed(() => Number(data.value?.meta?.password_policy?.min_length ?? 4));
const twoFactorRequired = computed(() => Boolean(data.value?.meta?.two_factor_required_for_admin));

const open = ref(false);
const editing = ref(null);
const busy = ref(false);
const errors = ref({});
const created = ref(false);

// A separate, smaller dialogue: resetting a password is not editing an account, and putting the
// field in the edit form would invite an owner to re-type a password they only meant to leave
// alone.
const passwordFor = ref(null);
const newPassword = ref('');
const passwordMustChange = ref(false);

const form = ref({
    name: '',
    username: '',
    email: '',
    password: '',
    must_change_password: false,
    role_id: '',
    company_ids: [],
});

const roleOptions = computed(() =>
    roles.value.map((role) => ({ value: role.id, label: locale.value === 'ar' ? role.name_ar : role.name })),
);

// What somebody has besides is said on the form that cannot show it, because saving leaves it as it is.
const companyHint = computed(() => {
    const others = editing.value?.other_companies ?? 0;

    return others > 0
        ? tn('admin.users.keepsOtherCompanies', others)
        : form.value.company_ids.length > 0 ? null : t('admin.users.noCompanyHint');
});

const columns = computed(() => [
    { key: 'name', label: t('admin.users.name') },
    // What the person types, which is a username as often as an address now. The address is
    // shown underneath when the account has both and they differ.
    { key: 'identifier', label: t('admin.users.signInName') },
    { key: 'role', label: t('admin.users.role') },
    { key: 'companies', label: t('admin.users.companies') },
    { key: 'status', label: t('admin.users.active'), align: 'center' },
    { key: 'actions', label: '', align: 'end' },
]);

function startCreate() {
    editing.value = null;
    errors.value = {};
    created.value = false;
    form.value = {
        name: '',
        username: '',
        email: '',
        password: '',
        must_change_password: false,
        role_id: roles.value[0]?.id ?? '',
        company_ids: companies.value.map((c) => c.id),
    };
    open.value = true;
}

function startEdit(user) {
    editing.value = user;
    errors.value = {};
    created.value = false;
    form.value = {
        name: user.name,
        username: user.username ?? '',
        email: user.email ?? '',
        // Not editable from the edit form: see `passwordFor` above.
        password: '',
        must_change_password: false,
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

/*
 * Both identifiers are sent as null rather than as an empty string when the owner has left
 * them blank.
 *
 * The server reads a blank as "not given", but an empty string would meet the `email` rule
 * before it ever reached that leniency, so an account created with a username and no address
 * would be refused for an address nobody asked for. Sending null is what makes optional mean
 * optional.
 */
function payload() {
    const body = {
        name: form.value.name,
        username: form.value.username.trim() === '' ? null : form.value.username.trim(),
        email: form.value.email.trim() === '' ? null : form.value.email.trim(),
        role_id: form.value.role_id,
        company_ids: form.value.company_ids,
    };

    if (!editing.value) {
        body.password = form.value.password;
        body.must_change_password = form.value.must_change_password;
    }

    return body;
}

async function submit() {
    busy.value = true;
    errors.value = {};
    try {
        if (editing.value) {
            await admin.updateUser(editing.value.id, payload());
            open.value = false;
            ui.toast(t('app.saved'), 'success');
        } else {
            await admin.createUser(payload());
            created.value = true;
        }
        await load();
    } catch (cause) {
        errors.value = linesOf(cause);
    } finally {
        busy.value = false;
    }
}

function startSetPassword(user) {
    passwordFor.value = user;
    newPassword.value = '';
    passwordMustChange.value = false;
    errors.value = {};
}

async function submitPassword() {
    busy.value = true;
    errors.value = {};
    try {
        await admin.setUserPassword(passwordFor.value.id, {
            password: newPassword.value,
            must_change_password: passwordMustChange.value,
        });
        passwordFor.value = null;
        // Not the password itself in the toast: the owner typed it and knows it, and a toast
        // lives on screen long enough for somebody standing behind them to read.
        ui.toast(t('admin.users.passwordSet'), 'success');
        await load();
    } catch (cause) {
        errors.value = linesOf(cause);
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

/** An account that came back, and the password it came back with, which the server says this once. */
const restored = ref(null);

async function restore(user) {
    try {
        const { meta } = await admin.restoreUser(user.id);
        restored.value = { name: user.name, password: meta.temporary_password };
        await load();
    } catch (cause) {
        ui.toast(cause.message, 'danger');
    }
}

/** Whoever lost the phone their second factor is on is let back in by somebody else, and nobody does it for themselves. */
const mayRecover = (row) => auth.can('admin.recover_accounts') && row.two_factor_enabled && !row.is_deactivated && row.id !== auth.user?.id;

onMounted(load);
</script>

<template>
    <PageBody>
        <PageHeader :title="t('admin.users.title')">
            <template #actions>
                <UiButton variant="primary" size="sm" @click="startCreate">{{ t('admin.users.invite') }}</UiButton>
            </template>
        </PageHeader>

        <UiCard :padded="false">
            <DataTable
                :columns="columns"
                :rows="rows"
                :loading="state === 'loading' && !rows.length"
                :state="state"
                @retry="load"
            >
                <template #cell-name="{ row }">
                    {{ row.name }}
                    <!-- Whoever gave somebody their password is no second person beside them until they have chosen another. -->
                    <span v-if="row.password_given_by" class="t-body-sm muted block">{{ t('admin.users.passwordGivenBy', { name: asWritten(row.password_given_by) }) }}</span>
                </template>
                <template #cell-identifier="{ row }">
                    <bdi class="mono address">{{ row.sign_in_identifier }}</bdi>
                    <!--
                        The address, only where it is not already the line above. An account
                        with both signs in with the username, so repeating the address as the
                        sign-in name would be telling the owner to read out the wrong one.
                    -->
                    <span v-if="row.email && row.email !== row.sign_in_identifier" class="t-body-sm muted block">
                        <bdi class="address">{{ row.email }}</bdi>
                    </span>
                </template>
                <template #cell-role="{ row }">
                    {{ locale === 'ar' ? row.role?.name_ar : row.role?.name }}
                </template>
                <template #cell-companies="{ row }">
                    <!--
                        The owner's reach is every company and is not a list anybody granted
                        him, so it is named rather than enumerated: an enumeration would read as
                        stale the day Odoo turns up another company.
                    -->
                    <span v-if="row.implicit_companies">{{ t('admin.users.allCompanies') }}</span>
                    <bdi v-else-if="companiesHeld(row, tn, locale)">{{ companiesHeld(row, tn, locale) }}</bdi>
                    <span v-else class="muted">{{ t('admin.users.noCompany') }}</span>
                </template>
                <template #cell-status="{ row }">
                    <StatusChip v-if="row.is_deactivated" tone="neutral" :label="t('admin.users.remove')" />
                    <StatusChip v-else-if="!row.is_active" tone="warning" :label="t('admin.users.deactivate')" />
                    <StatusChip v-else tone="positive" :label="t('app.yes')" />
                    <StatusChip v-if="row.two_factor_enabled" tone="brand" label="2FA" class="chip-gap" />
                </template>
                <template #cell-actions="{ row }">
                    <span class="actions">
                        <template v-if="!row.is_owner && !row.is_deactivated">
                            <button type="button" class="link" @click.stop="startEdit(row)">{{ t('app.edit') }}</button>
                            <button
                                type="button"
                                class="link"
                                @click.stop="setActive(row, !row.is_active)"
                            >
                                {{ row.is_active ? t('admin.users.deactivate') : t('admin.users.activate') }}
                            </button>
                        </template>
                        <!--
                            Offered on the owner's row too. The server lets the owner set their
                            own password and refuses anybody else, and the owner reaching their
                            own is the one case this control is for on that row.
                        -->
                        <button
                            v-if="!row.is_deactivated"
                            type="button"
                            class="link"
                            @click.stop="startSetPassword(row)"
                        >
                            {{ t('admin.users.setPassword') }}
                        </button>
                        <router-link v-if="mayRecover(row)" class="link" :to="{ path: '/admin/recoveries', query: { person: row.id } }" @click.stop>
                            {{ t('admin.users.recover') }}
                        </router-link>
                        <template v-if="!row.is_owner">
                            <button v-if="row.is_deactivated" type="button" class="link" @click.stop="restore(row)">
                                {{ t('admin.users.restore') }}
                            </button>
                            <button v-else type="button" class="link link--danger" @click.stop="remove(row)">
                                {{ t('admin.users.remove') }}
                            </button>
                        </template>
                        <span v-if="row.is_owner" class="t-body-sm muted">{{ t('admin.users.ownerProtected') }}</span>
                    </span>
                </template>
            </DataTable>
        </UiCard>

        <UiModal
            :open="open"
            :title="editing ? t('app.edit') : t('admin.users.invite')"
            @close="open = false"
        >
            <div v-if="created" class="created">
                <AlertBanner
                    tone="info"
                    :title="t('admin.users.created')"
                    :body="`${t('admin.users.createdHint')} ${t('admin.users.notSecondYet')}`"
                />
                <UiButton variant="primary" @click="open = false">{{ t('app.close') }}</UiButton>
            </div>

            <div v-else class="form">
                <UiField :label="t('admin.users.name')" :error="errors.name" required>
                    <UiInput v-model="form.name" />
                </UiField>

                <UiField
                    :label="t('admin.users.username')"
                    :error="errors.username"
                    :hint="t('admin.users.usernameHint')"
                >
                    <!--
                        type="text", deliberately. `type="email"` on a sign-in identifier is
                        what makes a username unenterable: the browser refuses to submit a value
                        with no @ in it, before anything reaches the server at all.
                    -->
                    <UiInput v-model="form.username" type="text" autocomplete="off" />
                </UiField>

                <UiField
                    :label="t('admin.users.emailOptional')"
                    :error="errors.email"
                    :hint="t('admin.users.identifierHint')"
                >
                    <UiInput v-model="form.email" type="email" autocomplete="off" />
                </UiField>

                <template v-if="!editing">
                    <UiField
                        :label="t('admin.users.password')"
                        :error="errors.password"
                        :hint="`${t('admin.users.passwordHint')} ${t('admin.users.passwordMin', { n: passwordMinimum })}`"
                        required
                    >
                        <UiInput v-model="form.password" type="password" autocomplete="new-password" />
                    </UiField>

                    <UiField :label="t('admin.users.mustChange')" :hint="t('admin.users.mustChangeHint')">
                        <UiSwitch
                            :model-value="form.must_change_password"
                            :label="t('admin.users.mustChange')"
                            @update:model-value="form.must_change_password = $event"
                        />
                    </UiField>
                </template>

                <UiField :label="t('admin.users.role')" :error="errors.role_id" required>
                    <UiSelect v-model="form.role_id" :options="roleOptions" />
                </UiField>

                <UiField
                    :label="t('admin.users.companies')"
                    :error="errors.company_ids"
                    :hint="companyHint"
                >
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

                <!--
                    Said once, on the form that creates the account, because "will they need an
                    authenticator?" is the question an owner asks at exactly this moment.
                -->
                <p class="t-body-sm muted">
                    {{ twoFactorRequired ? t('admin.users.twoFactorRequired') : t('admin.users.twoFactorOptional') }}
                </p>

                <p v-if="editing?.made_by" class="t-body-sm muted">{{ t('admin.users.madeBy', { name: asWritten(editing.made_by) }) }}</p>

                <p v-if="errors._" class="t-body-sm error">{{ errors._ }}</p>
            </div>

            <template v-if="!created" #footer>
                <UiButton variant="ghost" @click="open = false">{{ t('app.cancel') }}</UiButton>
                <UiButton variant="primary" :loading="busy" @click="submit">{{ t('app.save') }}</UiButton>
            </template>
        </UiModal>

        <UiModal
            :open="Boolean(passwordFor)"
            :title="t('admin.users.setPasswordTitle', { name: passwordFor?.name ?? '' })"
            @close="passwordFor = null"
        >
            <div class="form">
                <AlertBanner
                    tone="warning"
                    :title="t('admin.users.setPassword')"
                    :body="passwordFor?.id === auth.user?.id ? t('admin.users.setPasswordHint') : `${t('admin.users.setPasswordHint')} ${t('admin.users.notSecondYet')}`"
                />

                <UiField
                    :label="t('admin.users.password')"
                    :error="errors.password"
                    :hint="t('admin.users.passwordMin', { n: passwordMinimum })"
                    required
                >
                    <UiInput v-model="newPassword" type="password" autocomplete="new-password" />
                </UiField>

                <UiField :label="t('admin.users.mustChange')" :hint="t('admin.users.mustChangeHint')">
                    <UiSwitch
                        :model-value="passwordMustChange"
                        :label="t('admin.users.mustChange')"
                        @update:model-value="passwordMustChange = $event"
                    />
                </UiField>

                <p v-if="errors._" class="t-body-sm error">{{ errors._ }}</p>
            </div>

            <template #footer>
                <UiButton variant="ghost" @click="passwordFor = null">{{ t('app.cancel') }}</UiButton>
                <UiButton variant="primary" :loading="busy" @click="submitPassword">{{ t('app.save') }}</UiButton>
            </template>
        </UiModal>

        <UiModal
            :open="Boolean(restored)"
            :title="t('admin.users.restoredTitle', { name: asWritten(restored?.name) })"
            @close="restored = null"
        >
            <div v-if="restored" class="form">
                <UiField :label="t('admin.users.oneTimePassword')" for-id="one-time-password" :hint="t('admin.users.oneTimePasswordHint')">
                    <div class="once">
                        <output id="one-time-password" class="once__password mono" dir="ltr">{{ restored.password }}</output>
                        <CopyButton :text="restored.password" :label="t('admin.users.copyPassword')" :copied="t('app.copied')" />
                    </div>
                </UiField>
            </div>

            <template #footer>
                <UiButton variant="primary" @click="restored = null">{{ t('app.close') }}</UiButton>
            </template>
        </UiModal>
    </PageBody>
</template>

<style scoped>
.form { display: flex; flex-direction: column; gap: var(--space-3); }
.companies { display: flex; flex-direction: column; gap: var(--space-1); }
.once { display: flex; flex-wrap: wrap; gap: var(--space-2); align-items: center; }
.once__password {
    padding: var(--space-2) var(--space-3);
    font-size: var(--type-2);
    color: var(--text);
    background: var(--surface-sunken);
    border: 1px solid var(--border);
    border-radius: var(--radius-md);
    user-select: all;
    overflow-wrap: anywhere;
}
.created { display: flex; flex-direction: column; gap: var(--space-3); align-items: flex-start; }
.actions { display: inline-flex; gap: var(--space-2); flex-wrap: wrap; justify-content: flex-end; align-items: center; }
.link {
    border: 0;
    background: transparent;
    color: var(--brand-ink);
    font: inherit;
    font-size: var(--type-1);
    font-weight: 500;
    cursor: pointer;
    padding: var(--space-1);
    text-decoration-line: underline;
}
.link--danger { color: var(--danger-text); }
.muted { color: var(--text-subtle); }
.block { display: block; }
/* On a phone each row is a card, and a long address breaks before it runs out of it. */
@media (max-width: 640px) {
    .address { overflow-wrap: anywhere; }
}
.error { color: var(--danger-text); margin: 0; }
.chip-gap { margin-inline-start: var(--space-2); }
</style>
