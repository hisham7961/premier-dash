<script setup>
/*
 * The Odoo connection.
 *
 * Four things this screen is careful about:
 *
 *  1. The API key is write-only. It is posted once, encrypted server-side, and only its last
 *     four characters ever come back. There is no "show key" and there never will be.
 *  2. Installing or removing a key asks for the administrator's own password, so a stolen
 *     session is not enough to hand the platform a new credential.
 *  3. Switching to the live connection requires acknowledging that demo figures are replaced
 *     by real ones — the two must never silently mix.
 *  4. Everything this platform does with Odoo is a read. The page says so, and the capability
 *     probe shows which models were actually readable when it was last checked.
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
import { formatDate } from '../../lib/format.js';
import { ApiError } from '../../api/client.js';
import { isolateFigures } from '../../components/figureText.js';

const ui = useUiStore();
const { t, tn, locale } = useI18n();

/* There is one connection per deployment; the API addresses it by id and 1 is the one the
   installer creates. If that ever changes, this is the single place to change. */
const CONNECTION_ID = 1;

const { data, state, load, blocked } = useResource(() => admin.odoo(CONNECTION_ID));
const capabilities = useResource(() => admin.capabilities(CONNECTION_ID));

const connection = computed(() => data.value?.data ?? null);
const key = computed(() => connection.value?.api_key ?? null);
const health = computed(() => connection.value?.health ?? null);

const settings = ref({ base_url: '', database_name: '', timeout_seconds: 60, page_size: 200 });
const settingsBusy = ref(false);
const settingsErrors = ref({});

const keyOpen = ref(false);
const keyForm = ref({ api_key: '', expires_at: '', current_password: '' });
const keyBusy = ref(false);
const keyErrors = ref({});

const clearOpen = ref(false);
const clearPassword = ref('');

const providerOpen = ref(false);
const providerAck = ref(false);
const busy = ref(false);

const HEALTH_TONES = { healthy: 'positive', degraded: 'warning', failing: 'danger', unknown: 'neutral' };

/* Odoo 19 caps an API key's life at three months; offering a later date would only produce
   a rejection, so the picker stops there. */
const maxExpiry = computed(() => {
    const date = new Date();
    date.setMonth(date.getMonth() + 3);
    return date.toISOString().slice(0, 10);
});

function syncSettings() {
    if (!connection.value) return;
    settings.value = {
        base_url: connection.value.base_url ?? '',
        database_name: connection.value.database_name ?? '',
        timeout_seconds: connection.value.transport?.timeout_seconds ?? 60,
        page_size: connection.value.transport?.page_size ?? 200,
    };
}

function errorsFrom(cause) {
    if (cause instanceof ApiError && cause.errors) {
        return Object.fromEntries(Object.entries(cause.errors).map(([k, messages]) => [k, messages[0]]));
    }
    return { _: cause.message };
}

async function saveSettings() {
    settingsBusy.value = true;
    settingsErrors.value = {};
    try {
        await admin.updateOdoo(CONNECTION_ID, {
            base_url: settings.value.base_url,
            database_name: settings.value.database_name || null,
            timeout_seconds: Number(settings.value.timeout_seconds),
            page_size: Number(settings.value.page_size),
        });
        ui.toast(t('app.saved'), 'success');
        await load();
    } catch (cause) {
        settingsErrors.value = errorsFrom(cause);
    } finally {
        settingsBusy.value = false;
    }
}

async function installKey() {
    keyBusy.value = true;
    keyErrors.value = {};
    try {
        await admin.installKey(CONNECTION_ID, keyForm.value);
        // The plaintext never stays in memory longer than the request needs it.
        keyForm.value = { api_key: '', expires_at: '', current_password: '' };
        keyOpen.value = false;
        ui.toast(t('app.saved'), 'success');
        await load();
    } catch (cause) {
        keyErrors.value = errorsFrom(cause);
    } finally {
        keyBusy.value = false;
    }
}

async function clearKey() {
    busy.value = true;
    try {
        await admin.clearKey(CONNECTION_ID, { current_password: clearPassword.value });
        clearPassword.value = '';
        clearOpen.value = false;
        await load();
    } catch (cause) {
        ui.toast(cause.message, 'danger');
    } finally {
        busy.value = false;
    }
}

async function switchProvider(provider) {
    busy.value = true;
    try {
        await admin.switchProvider(CONNECTION_ID, {
            provider,
            ...(provider === 'json2' ? { acknowledge_demo_data_replaced: true } : {}),
        });
        providerOpen.value = false;
        providerAck.value = false;
        ui.toast(t('app.saved'), 'success');
        await load();
    } catch (cause) {
        ui.toast(cause.message, 'danger');
    } finally {
        busy.value = false;
    }
}

async function testConnection() {
    if (!window.confirm(t('admin.odoo.testConfirm'))) return;
    busy.value = true;
    try {
        const result = await admin.testOdoo(CONNECTION_ID);
        ui.toast(result.meta?.warning ?? result.meta?.result?.message ?? t('app.saved'), result.meta?.warning ? 'warning' : 'success');
        await load();
    } catch (cause) {
        ui.toast(cause.message, 'danger');
        await load();
    } finally {
        busy.value = false;
    }
}

onMounted(async () => {
    await load();
    syncSettings();
    capabilities.load();
});
</script>

<template>
    <PageBody>
        <PageHeader :title="t('admin.odoo.title')" />

        <AlertBanner tone="info" icon="i" :body="t('admin.odoo.readOnlyNote')" />

        <StateBlock v-if="blocked" :state="state" @retry="load" />
        <StateBlock v-else-if="!connection" state="loading" :rows="4" />

        <template v-else>
            <UiCard :title="connection.name">
                <template #actions>
                    <StatusChip
                        :tone="connection.is_demo ? 'warning' : 'positive'"
                        :label="connection.is_demo ? t('admin.odoo.providerMock') : t('admin.odoo.providerJson2')"
                    />
                    <StatusChip :tone="HEALTH_TONES[health?.state] ?? 'neutral'" :label="health?.state ? t(`admin.odoo.health.${health.state}`, {}, health.state) : '—'" />
                    <StatusChip
                        v-if="connection.read_only_verified_at"
                        tone="positive"
                        :label="t('admin.odoo.readOnlyVerified')"
                    />
                </template>

                <AlertBanner
                    v-if="connection.is_demo"
                    tone="warning"
                    icon="D"
                    :title="t('freshness.demo')"
                    :body="t('admin.odoo.notAuthorised')"
                />

                <div class="form">
                    <UiField :label="t('admin.odoo.baseUrl')" :error="settingsErrors.base_url" required>
                        <UiInput v-model="settings.base_url" type="url" />
                    </UiField>
                    <UiField :label="t('admin.odoo.database')" :error="settingsErrors.database_name">
                        <UiInput v-model="settings.database_name" />
                    </UiField>
                    <UiField :label="t('admin.odoo.timeout')" :error="settingsErrors.timeout_seconds">
                        <UiInput v-model="settings.timeout_seconds" inputmode="numeric" numeric />
                    </UiField>
                    <UiField :label="t('admin.odoo.pageSize')" :error="settingsErrors.page_size">
                        <UiInput v-model="settings.page_size" inputmode="numeric" numeric />
                    </UiField>
                    <div class="form__submit">
                        <UiButton variant="primary" :loading="settingsBusy" @click="saveSettings">{{ t('app.save') }}</UiButton>
                    </div>
                </div>

                <p v-if="settingsErrors._" class="t-body-sm error">{{ settingsErrors._ }}</p>
            </UiCard>

            <UiCard :title="t('admin.odoo.apiKey')" :subtitle="t('admin.odoo.keyMaxLifetime')">
                <div class="key">
                    <div class="key__status">
                        <StatusChip
                            v-if="key?.installed"
                            :tone="key.expired ? 'danger' : key.days_remaining <= 14 ? 'warning' : 'positive'"
                            :label="t('admin.odoo.keyInstalled', { last4: key.last_four })"
                        />
                        <StatusChip v-else tone="warning" :label="t('admin.odoo.keyMissing')" />
                        <p v-if="key?.installed && key.expires_at" class="t-body-sm muted figures">
                            {{ isolateFigures(tn('admin.odoo.keyExpires', key.days_remaining, { date: formatDate(key.expires_at, locale), days: key.days_remaining })) }}
                        </p>
                    </div>

                    <div class="key__actions">
                        <UiButton variant="primary" size="sm" @click="keyOpen = true">
                            {{ key?.installed ? t('admin.odoo.replaceKey') : t('admin.odoo.installKey') }}
                        </UiButton>
                        <UiButton v-if="key?.installed" size="sm" variant="danger" @click="clearOpen = true">
                            {{ t('admin.odoo.clearKey') }}
                        </UiButton>
                        <UiButton size="sm" :loading="busy" @click="testConnection">{{ t('admin.odoo.testConnection') }}</UiButton>
                        <UiButton
                            size="sm"
                            :disabled="!key?.installed && connection.provider === 'mock'"
                            @click="connection.provider === 'mock' ? (providerOpen = true) : switchProvider('mock')"
                        >
                            {{ connection.provider === 'mock' ? t('admin.odoo.providerJson2') : t('admin.odoo.providerMock') }}
                        </UiButton>
                    </div>
                </div>

                <p v-if="health?.last_error" class="t-body-sm error">{{ health.last_error }}</p>
            </UiCard>

            <UiCard :title="t('admin.odoo.capabilities')" :subtitle="t('admin.odoo.capabilitiesHint')">
                <StateBlock v-if="capabilities.isLoading.value" state="loading" :rows="3" />
                <div v-else class="caps">
                    <StatusChip
                        v-for="model in capabilities.data.value?.data ?? []"
                        :key="model.model"
                        :tone="model.readable ? 'positive' : model.available ? 'warning' : 'neutral'"
                        :label="model.model"
                    />
                </div>
            </UiCard>
        </template>

        <UiModal :open="keyOpen" :title="t('admin.odoo.installKey')" @close="keyOpen = false">
            <div class="form form--stack">
                <UiField :label="t('admin.odoo.keyValue')" :error="keyErrors.api_key" required>
                    <UiInput v-model="keyForm.api_key" type="password" autocomplete="off" />
                </UiField>
                <UiField
                    :label="t('admin.odoo.keyExpiry')"
                    :error="keyErrors.expires_at"
                    :hint="t('admin.odoo.keyMaxLifetime')"
                    required
                >
                    <UiInput v-model="keyForm.expires_at" type="date" :max="maxExpiry" />
                </UiField>
                <UiField
                    :label="t('admin.odoo.currentPassword')"
                    :error="keyErrors.current_password"
                    :hint="t('admin.odoo.currentPasswordHint')"
                    required
                >
                    <UiInput v-model="keyForm.current_password" type="password" autocomplete="current-password" />
                </UiField>
                <p v-if="keyErrors._" class="t-body-sm error">{{ keyErrors._ }}</p>
            </div>

            <template #footer>
                <UiButton variant="ghost" @click="keyOpen = false">{{ t('app.cancel') }}</UiButton>
                <UiButton variant="primary" :loading="keyBusy" @click="installKey">{{ t('app.save') }}</UiButton>
            </template>
        </UiModal>

        <UiModal :open="clearOpen" :title="t('admin.odoo.clearKey')" size="sm" @close="clearOpen = false">
            <UiField :label="t('admin.odoo.currentPassword')" required>
                <UiInput v-model="clearPassword" type="password" autocomplete="current-password" />
            </UiField>
            <template #footer>
                <UiButton variant="ghost" @click="clearOpen = false">{{ t('app.cancel') }}</UiButton>
                <UiButton variant="danger" :loading="busy" @click="clearKey">{{ t('app.confirm') }}</UiButton>
            </template>
        </UiModal>

        <UiModal :open="providerOpen" :title="t('admin.odoo.providerJson2')" size="sm" @close="providerOpen = false">
            <AlertBanner tone="warning" icon="!" :title="t('freshness.demo')" :body="t('freshness.demoBody')" />
            <div class="ack">
                <UiSwitch v-model="providerAck" :label="t('app.confirm')" />
            </div>
            <template #footer>
                <UiButton variant="ghost" @click="providerOpen = false">{{ t('app.cancel') }}</UiButton>
                <UiButton variant="primary" :disabled="!providerAck" :loading="busy" @click="switchProvider('json2')">
                    {{ t('app.confirm') }}
                </UiButton>
            </template>
        </UiModal>
    </PageBody>
</template>

<style scoped>
.form {
    display: grid;
    gap: 14px;
    grid-template-columns: 1fr;
    align-items: end;
}
@media (min-width: 900px) {
    .form { grid-template-columns: 2fr 1fr 1fr 1fr auto; }
}
.form--stack { display: flex; flex-direction: column; }
.form__submit { display: flex; }
.key {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    flex-wrap: wrap;
}
.key__status { display: flex; flex-direction: column; gap: 6px; align-items: flex-start; }
.key__actions { display: flex; gap: 8px; flex-wrap: wrap; }
.caps { display: flex; flex-wrap: wrap; gap: 6px; }
.muted { margin: 0; color: var(--text-muted); }
.error { color: var(--danger-text); margin: 10px 0 0; }
.ack { margin-top: 14px; }
</style>
