<script setup>
/*
 * Connecting another Odoo account.
 *
 * The endpoint this posts to has existed all along; what was missing was any way to reach it
 * from the screen, which is why the owner could not add a second account. Nothing here is
 * new behaviour on the server and nothing here sends a credential.
 *
 * Three things the form deliberately does not ask for:
 *
 *  - The API key. An account is created disabled, on fixtures, with no key, because adding
 *    an account must not be the act that first sends a credential to a third party. The key
 *    is installed afterwards, as its own authorised step, on the account's own card.
 *  - The reader's password. `POST /admin/odoo` sits behind the re-authentication window, and
 *    the API client raises the shared password prompt and retries the request by itself. A
 *    second password field here would ask for the same thing twice.
 *  - The queue lane. The server assigns one so this account's synchronisation does not wait
 *    behind another account's chain. A free-text queue name is the single mistake that makes
 *    jobs disappear, so the owner is never shown one.
 *
 * The name is the owner's own label and is what every destructive step later asks to be
 * typed back, so it is the field the dialog leads with — not the URL.
 */
import { ref, watch } from 'vue';
import UiModal from '../UiModal.vue';
import UiButton from '../UiButton.vue';
import UiField from '../UiField.vue';
import UiInput from '../UiInput.vue';
import AlertBanner from '../AlertBanner.vue';
import { admin } from '../../api/endpoints.js';
import { useI18n } from '../../i18n/index.js';
import { ApiError } from '../../api/client.js';

const props = defineProps({
    open: { type: Boolean, default: false },
});

const emit = defineEmits(['close', 'added']);

const { t } = useI18n();

const form = ref({ name: '', base_url: '', database_name: '' });
const busy = ref(false);
const errors = ref({});
const refusal = ref('');

watch(() => props.open, (isOpen) => {
    if (!isOpen) return;
    form.value = { name: '', base_url: '', database_name: '' };
    errors.value = {};
    refusal.value = '';
});

async function submit() {
    busy.value = true;
    errors.value = {};
    refusal.value = '';

    try {
        const created = await admin.createOdooConnection({
            name: form.value.name,
            base_url: form.value.base_url,
            database_name: form.value.database_name || null,
        });

        emit('added', created?.data?.id ?? null);
    } catch (cause) {
        if (cause instanceof ApiError && cause.errors) {
            errors.value = Object.fromEntries(
                Object.entries(cause.errors).map(([field, messages]) => [field, messages[0]]),
            );
        } else if (cause instanceof ApiError && cause.error === 'host_not_allowed') {
            /*
             * The host guard refused the destination before anything was stored — the same
             * guard that stops this server being pointed at a cloud metadata endpoint. Its
             * own message is shown rather than a general one, because it names what is wrong
             * with the URL and a generic "could not save" would send the owner looking at the
             * name field.
             */
            refusal.value = cause.message;
        } else {
            refusal.value = cause.message;
        }
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <UiModal :open="open" :title="t('admin.odoo.addAccount')" @close="emit('close')">
        <div class="form">
            <AlertBanner
                tone="info"
                icon="i"
                :title="t('admin.odoo.addAccount')"
                :body="t('admin.odoo.addAccountBody')"
            />

            <UiField
                :label="t('admin.odoo.accountName')"
                :hint="t('admin.odoo.accountNameHint')"
                :error="errors.name"
                for-id="odoo-account-name"
                required
            >
                <UiInput id="odoo-account-name" v-model="form.name" :invalid="!!errors.name" />
            </UiField>

            <UiField :label="t('admin.odoo.baseUrl')" :error="errors.base_url" for-id="odoo-account-url" required>
                <UiInput id="odoo-account-url" v-model="form.base_url" type="url" :invalid="!!errors.base_url" />
            </UiField>

            <UiField :label="t('admin.odoo.database')" :error="errors.database_name" for-id="odoo-account-db">
                <UiInput id="odoo-account-db" v-model="form.database_name" :invalid="!!errors.database_name" />
            </UiField>

            <p v-if="refusal" class="t-body-sm error" role="alert">{{ refusal }}</p>
        </div>

        <template #footer>
            <UiButton variant="ghost" @click="emit('close')">{{ t('app.cancel') }}</UiButton>
            <UiButton
                variant="primary"
                :loading="busy"
                :disabled="!form.name || !form.base_url"
                @click="submit"
            >{{ t('app.save') }}</UiButton>
        </template>
    </UiModal>
</template>

<style scoped>
.form { display: flex; flex-direction: column; gap: 14px; }
.error { color: var(--danger-text); margin: 0; }
</style>
