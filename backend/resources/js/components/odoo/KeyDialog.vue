<script setup>
/*
 * The form for the key of one account: a new one, or only when the one that is installed ends.
 *
 * What it asks for follows the version of that account's Odoo, which the server says in `api_key.asks`.
 * Keys up to 17.0 have no end date, so none is asked for. Where they have one, that a key has none is said
 * by somebody and not concluded from a field left empty.
 */
import { computed, ref, watch } from 'vue';
import UiModal from '../UiModal.vue';
import UiButton from '../UiButton.vue';
import UiField from '../UiField.vue';
import UiInput from '../UiInput.vue';
import UiSwitch from '../UiSwitch.vue';
import { useI18n } from '../../i18n/index.js';
import { saidIn } from '../../lib/bilingual.js';

const props = defineProps({
    /** `key` for a new key, `end` for its end date alone, null while it is closed. */
    mode: { type: String, default: null },
    account: { type: Object, default: null },
    busy: { type: Boolean, default: false },
    errors: { type: Object, default: () => ({}) },
});

const emit = defineEmits(['close', 'save']);

const { t, locale } = useI18n();

const blank = () => ({ api_key: '', expires_at: '', without_end: false, expires_at_confirmed: false, auth_login: props.account?.auth_login ?? '', current_password: '' });
const form = ref(blank());

// Neither a key nor a password stays in memory once this is closed.
watch(() => props.mode, () => { form.value = blank(); });

const asks = computed(() => props.account?.api_key?.asks ?? {});
const asksForAnEnd = computed(() => asks.value.have_an_end !== false);
/** The two older protocols sign in with it. Until the server has said which version it is, it may be needed. */
const asksForALogin = computed(() => props.mode === 'key'
    && (!props.account?.server?.series || (props.account?.signs_in_with ?? []).includes('auth_login')));

const inDays = (days) => new Date(Date.now() + days * 86400000).toISOString().slice(0, 10);
const furtherAhead = computed(() => !form.value.without_end
    && form.value.expires_at !== ''
    && form.value.expires_at > inDays((asks.value.usual_days ?? 90) + 1));

function save() {
    const { api_key: key, expires_at: on, without_end: never, expires_at_confirmed: confirmed, auth_login: login, current_password } = form.value;

    emit('save', {
        ...(props.mode === 'key' ? { api_key: key } : {}),
        ...(asksForAnEnd.value ? { expires_at: never ? null : on || null, without_end: never } : {}),
        ...(furtherAhead.value ? { expires_at_confirmed: confirmed } : {}),
        ...(asksForALogin.value && login ? { auth_login: login } : {}),
        current_password,
    });
}
</script>

<template>
    <UiModal :open="mode !== null" :title="t(mode === 'end' ? 'admin.odoo.keyEndTitle' : 'admin.odoo.installKey')" @close="emit('close')">
        <form id="odoo-key" class="stack" @submit.prevent="save">
            <!-- Which account the key is being installed on. This is the one act on the
                 screen that hands a credential to a particular Odoo database, so the
                 account is named inside the dialog and not only behind it. -->
            <p class="t-body-sm muted">{{ t('admin.odoo.keyForAccount', { name: account?.name ?? '' }) }}</p>

            <UiField v-if="mode === 'key'" for-id="odoo-key-value" :label="t('admin.odoo.keyValue')" :error="errors.api_key" :hint="saidIn(asks.made, locale)" required>
                <UiInput id="odoo-key-value" v-model="form.api_key" type="password" autocomplete="off" />
            </UiField>

            <template v-if="asksForAnEnd">
                <UiField
                    v-if="!form.without_end"
                    for-id="odoo-key-end"
                    :label="t('admin.odoo.keyExpiry')"
                    :error="errors.expires_at"
                    :hint="saidIn(asks.says, locale)"
                    required
                >
                    <UiInput id="odoo-key-end" v-model="form.expires_at" type="date" :min="inDays(1)" />
                </UiField>
                <UiSwitch v-if="furtherAhead" v-model="form.expires_at_confirmed" :label="t('admin.odoo.keyShownByOdoo', { days: asks.usual_days })" />
                <UiSwitch v-model="form.without_end" :label="t('admin.odoo.keyWithoutEnd')" />
            </template>
            <p v-else class="t-body-sm muted">{{ saidIn(asks.says, locale) }}</p>

            <UiField v-if="asksForALogin" for-id="odoo-key-login" :label="t('admin.odoo.keyLogin')" :error="errors.auth_login" :hint="t('admin.odoo.keyLoginHint')">
                <UiInput id="odoo-key-login" v-model="form.auth_login" autocomplete="off" />
            </UiField>

            <UiField
                for-id="odoo-key-password"
                :label="t('admin.odoo.currentPassword')"
                :error="errors.current_password"
                :hint="t('admin.odoo.currentPasswordHint')"
                required
            >
                <UiInput id="odoo-key-password" v-model="form.current_password" type="password" autocomplete="current-password" />
            </UiField>

            <p v-if="errors._" class="t-body-sm error" role="alert">{{ errors._ }}</p>
        </form>

        <template #footer>
            <p v-if="mode === 'key'" class="does">{{ t(account?.api_key?.installed ? 'admin.odoo.keyReplaces' : 'admin.odoo.keyKept') }}</p>
            <UiButton variant="ghost" @click="emit('close')">{{ t('app.cancel') }}</UiButton>
            <UiButton variant="primary" type="submit" form="odoo-key" :loading="busy">{{ t('app.save') }}</UiButton>
        </template>
    </UiModal>
</template>

<style scoped>
.stack { display: flex; flex-direction: column; gap: var(--space-3); }
.stack p { margin: 0; }
.muted { color: var(--text-muted); }
.error { color: var(--danger-text); }
.does { flex: 1 1 100%; margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
</style>
