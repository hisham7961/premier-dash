<script setup>
/*
 * Removing an Odoo account — and, far more often, being told why it cannot be removed.
 *
 * Every foreign key pointing at `odoo_connections` is ON DELETE CASCADE, and `companies` is
 * one of them with more cascading keys of its own, so a single delete would take that
 * account's whole mirror and with it the owner's own sales targets, inventory thresholds,
 * notification rules and per-company staff access — none of which can be re-read from Odoo.
 * A `deleting` listener on the model refuses while the account still holds anything, on
 * every path there is: HTTP, console, queue or tinker.
 *
 * This dialog does not work around that guard. It does the opposite: it reads the account's
 * inventory first so the refusal is visible BEFORE the button is pressed, and if the attempt
 * is made anyway it prints the server's own refusal, with the server's own numbers, instead
 * of a general failure message.
 *
 * It deliberately offers no purge. Purging deletes work that is the owner's rather than
 * Odoo's and cannot be undone or re-read, and the owner asked for several accounts to be
 * organised, not for a way to erase one. The way to retire an account whose history still
 * matters is to disable it, which keeps every mirrored row exactly where it is — and that is
 * what this dialog says, in the server's own words, when an account holds data.
 *
 * The two safeguards on the request itself are the server's and are left alone: the reader's
 * own password, and the account's name typed back. The name is what stops the right action
 * being taken against the wrong account, which with several connected is the mistake to
 * design for.
 */
import { computed, ref, watch } from 'vue';
import UiModal from '../UiModal.vue';
import UiButton from '../UiButton.vue';
import UiField from '../UiField.vue';
import UiInput from '../UiInput.vue';
import StateBlock from '../StateBlock.vue';
import { admin } from '../../api/endpoints.js';
import { useResource } from '../../composables/useResource.js';
import { useI18n } from '../../i18n/index.js';
import { formatNumber } from '../../lib/format.js';
import { ApiError } from '../../api/client.js';

const props = defineProps({
    open: { type: Boolean, default: false },
    account: { type: Object, default: null },
});

const emit = defineEmits(['close', 'removed']);

const { t, locale } = useI18n();

const inventory = useResource(() => admin.odooData(props.account.id));
const form = ref({ confirm_name: '', current_password: '' });
const busy = ref(false);
const errors = ref({});
const refusal = ref('');

const held = computed(() => inventory.data.value?.data ?? null);
const guidance = computed(() => inventory.data.value?.meta ?? null);
/* The server is the authority on this; the local read only decides what the dialog leads
   with, and the request is still sent and still refused on its own terms. */
const holdsData = computed(() => (held.value?.mirror_total ?? 0) > 0);

watch(() => props.open, (isOpen) => {
    if (!isOpen || !props.account) return;
    form.value = { confirm_name: '', current_password: '' };
    errors.value = {};
    refusal.value = '';
    inventory.load();
});

async function submit() {
    busy.value = true;
    errors.value = {};
    refusal.value = '';

    try {
        await admin.removeOdooConnection(props.account.id, {
            confirm_name: form.value.confirm_name,
            current_password: form.value.current_password,
        });

        emit('removed', props.account.id);
    } catch (cause) {
        if (cause instanceof ApiError && cause.errors) {
            errors.value = Object.fromEntries(
                Object.entries(cause.errors).map(([field, messages]) => [field, messages[0]]),
            );
        } else {
            // Includes the 409 the guard answers with. Its message carries the row counts and
            // the two honest options, so it is shown as written rather than summarised.
            refusal.value = cause.message;
            inventory.load();
        }
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <UiModal
        v-if="account"
        :open="open"
        :title="t('admin.odoo.removeAccount', { name: account.name })"
        @close="emit('close')"
    >
        <StateBlock v-if="inventory.blocked.value" :state="inventory.state.value" @retry="inventory.load" />
        <StateBlock v-else-if="inventory.isLoading.value && !held" state="loading" :rows="3" />

        <div v-else class="remove">
            <div class="says" role="status">
                <h3>{{ t(holdsData ? 'admin.odoo.removeHoldsTitle' : 'admin.odoo.removeEmptyTitle') }}</h3>
                <p>{{ holdsData ? guidance?.keeping_the_data ?? t('admin.odoo.removeHoldsBody') : t('admin.odoo.removeEmptyBody') }}</p>
            </div>

            <!--
                What the account holds, counted. Shown whether or not it blocks the removal,
                because "this account holds nothing" is a claim the owner should be able to
                check rather than take on trust before pressing a button that cascades.
            -->
            <dl class="held">
                <div>
                    <dt class="t-label">{{ t('admin.odoo.heldMirror') }}</dt>
                    <dd class="num">{{ formatNumber(held?.mirror_total ?? 0, { locale }) }}</dd>
                </div>
                <div>
                    <dt class="t-label">{{ t('admin.odoo.heldCompanies') }}</dt>
                    <dd class="num">{{ formatNumber(held?.companies?.length ?? 0, { locale }) }}</dd>
                </div>
                <div>
                    <dt class="t-label">{{ t('admin.odoo.heldLocal') }}</dt>
                    <dd class="num">{{ formatNumber(held?.local_configuration_total ?? 0, { locale }) }}</dd>
                </div>
            </dl>

            <p v-if="guidance?.local_configuration_warning" class="t-body-sm warn">
                {{ guidance.local_configuration_warning }}
            </p>

            <template v-if="!holdsData">
                <UiField
                    :label="t('admin.odoo.confirmName')"
                    :hint="t('admin.odoo.confirmNameHint', { name: account.name })"
                    :error="errors.confirm_name"
                    for-id="odoo-remove-name"
                    required
                >
                    <UiInput
                        id="odoo-remove-name"
                        v-model="form.confirm_name"
                        :invalid="!!errors.confirm_name"
                        autocomplete="off"
                    />
                </UiField>

                <UiField
                    :label="t('admin.odoo.currentPassword')"
                    :hint="t('admin.odoo.currentPasswordHint')"
                    :error="errors.current_password"
                    for-id="odoo-remove-password"
                    required
                >
                    <UiInput
                        id="odoo-remove-password"
                        v-model="form.current_password"
                        type="password"
                        :invalid="!!errors.current_password"
                        autocomplete="current-password"
                    />
                </UiField>
            </template>

            <p v-if="refusal" class="t-body-sm error" role="alert">{{ refusal }}</p>
        </div>

        <template #footer>
            <p v-if="!holdsData" class="does">{{ t('admin.odoo.removeBody', { name: account.name }) }}</p>
            <UiButton variant="ghost" @click="emit('close')">{{ t('app.cancel') }}</UiButton>
            <UiButton
                v-if="!holdsData"
                variant="danger"
                :loading="busy"
                :disabled="!form.confirm_name || !form.current_password"
                @click="submit"
            >{{ t('admin.odoo.removeAccountAction') }}</UiButton>
        </template>
    </UiModal>
</template>

<style scoped>
.remove { display: flex; flex-direction: column; gap: var(--space-3); }
.held {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(120px, 1fr));
    gap: var(--space-3);
    margin: 0;
}
.held dt { color: var(--text-muted); }
.held dd { margin: var(--space-1) 0 0; font-variant-numeric: tabular-nums; }
.warn { margin: 0; color: var(--warning-text, var(--text)); }
.error { color: var(--danger-text); margin: 0; }
.says h3 { margin: 0 0 var(--space-1); font-size: var(--type-2); font-weight: 500; }
.says p { margin: 0; line-height: var(--leading-body); color: var(--text-2); }
.does { flex: 1 1 100%; margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
</style>
