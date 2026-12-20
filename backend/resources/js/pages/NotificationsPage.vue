<script setup>
/*
 * Notifications, and the rules behind them.
 *
 * A few alert types cannot be switched off — synchronisation failures and key expiry are
 * platform health, and an owner who silences them would not know the figures had stopped
 * being true. The switch for those is disabled and says why.
 */
import { computed, onMounted, ref } from 'vue';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import UiCard from '../components/UiCard.vue';
import UiButton from '../components/UiButton.vue';
import UiSwitch from '../components/UiSwitch.vue';
import UiInput from '../components/UiInput.vue';
import SegmentedTabs from '../components/SegmentedTabs.vue';
import StatusChip from '../components/StatusChip.vue';
import StateBlock from '../components/StateBlock.vue';
import { notifications as notificationsApi } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { useUiStore } from '../stores/ui.js';
import { useAuthStore } from '../stores/auth.js';
import { useI18n } from '../i18n/index.js';
import { formatDateTime } from '../lib/format.js';

const ui = useUiStore();
const auth = useAuthStore();
const { t, tn, locale } = useI18n();

/*
 * The server writes every alert in both languages and picks one by the reader's saved
 * preference. Switching the interface mid-session has to win over that preference, so the
 * page reads the language it is showing and falls back to whatever the server chose.
 */
const say = (item, field) => (locale.value === 'ar'
    ? item[`${field}_ar`] || item[field]
    : item[`${field}_en`] || item[field]);

const tab = ref('inbox');
const drafts = ref({});

const inbox = useResource(() => notificationsApi.index({ per_page: 50 }));
const rules = useResource(() => notificationsApi.rules());

const items = computed(() => inbox.data.value?.data ?? []);
const unread = computed(() => items.value.filter((item) => !item.read_at).length);
const ruleRows = computed(() => rules.data.value?.data ?? []);

const tabs = computed(() => [
    { value: 'inbox', label: t('notifications.title') },
    { value: 'rules', label: t('notifications.rules') },
]);

// The engine's own severities. `critical` is kept as a synonym for `danger` so an older
// stored notification does not lose its colour and fall back to grey.
const TONES = { danger: 'danger', critical: 'danger', warning: 'warning', info: 'info', success: 'positive' };

async function markAllRead() {
    try {
        await notificationsApi.markRead({});
        await inbox.load();
    } catch (cause) {
        ui.toast(cause.message, 'danger');
    }
}

/*
 * Each catalogue entry names the threshold fields that alert type actually supports
 * (`thresholds`), so the form offers an amount only where an amount means something.
 */
function thresholdFields(entry) {
    return entry.thresholds ?? [];
}

function draftFor(entry) {
    if (!drafts.value[entry.type]) {
        drafts.value[entry.type] = {
            threshold_amount: entry.rule?.threshold_amount ?? '',
            threshold_currency: entry.rule?.threshold_currency ?? auth.reportingCurrency,
            threshold_qty: entry.rule?.threshold_qty ?? '',
            threshold_days: entry.rule?.threshold_days ?? '',
        };
    }
    return drafts.value[entry.type];
}

async function saveRule(entry, patch = {}) {
    const draft = draftFor(entry);
    const payload = {
        type: entry.type,
        enabled: patch.enabled ?? entry.enabled ?? true,
        channels: entry.rule?.channels?.length ? entry.rule.channels : ['push', 'in_app'],
    };

    thresholdFields(entry).forEach((field) => {
        const value = draft[field];
        payload[field] = value === '' || value === null ? null : value;
    });

    // The currency is only meaningful alongside an amount, and the API rejects one without
    // the other, so it is dropped when the amount is cleared.
    if ('threshold_amount' in payload && payload.threshold_amount === null) {
        delete payload.threshold_currency;
    }

    try {
        await notificationsApi.upsertRule(payload);
        ui.toast(t('app.saved'), 'success');
        await rules.load();
    } catch (cause) {
        ui.toast(cause.message, 'danger');
        await rules.load();
    }
}

onMounted(() => {
    inbox.load();
    rules.load();
});
</script>

<template>
    <PageBody>
        <PageHeader :title="t('notifications.title')">
            <template #actions>
                <StatusChip v-if="unread" tone="brand" :label="tn('notifications.unread', unread)" />
                <SegmentedTabs v-model="tab" :options="tabs" />
            </template>
        </PageHeader>

        <template v-if="tab === 'inbox'">
            <UiCard padded="false">
                <template #actions>
                    <UiButton v-if="unread" size="sm" @click="markAllRead">{{ t('notifications.markAllRead') }}</UiButton>
                </template>

                <StateBlock v-if="inbox.blocked.value" :state="inbox.state.value" @retry="inbox.load" />
                <StateBlock v-else-if="inbox.isLoading.value && !items.length" state="loading" :rows="5" />
                <StateBlock v-else-if="!items.length" state="empty" :body="t('notifications.empty')" :retryable="false" />

                <ul v-else class="feed">
                    <li v-for="item in items" :key="item.id" class="feed__item" :class="{ 'feed__item--unread': !item.read_at }">
                        <StatusChip
                            :tone="TONES[item.severity] ?? 'neutral'"
                            :label="t(`notifications.severities.${item.severity ?? 'info'}`, {}, item.severity ?? '')"
                            dot
                        />
                        <div class="feed__body">
                            <p class="feed__title" dir="auto">{{ say(item, 'title') }}</p>
                            <p class="t-body-sm feed__text" dir="auto">{{ say(item, 'body') }}</p>
                            <!-- An alert whose amount filter could not be applied says so on
                                 its own face. Dropping it would have been the other option,
                                 and a figure withheld in silence reads as nothing happened. -->
                            <p v-if="item.data?.threshold_applied === false" class="t-body-sm feed__note">
                                {{ item.data.threshold_note }}
                            </p>
                        </div>
                        <time class="t-body-sm feed__time num">{{ formatDateTime(item.created_at, locale) }}</time>
                    </li>
                </ul>
            </UiCard>
        </template>

        <template v-else>
            <UiCard :title="t('notifications.rules')" :subtitle="t('notifications.rulesHint')">
                <StateBlock v-if="rules.blocked.value" :state="rules.state.value" @retry="rules.load" />
                <StateBlock v-else-if="rules.isLoading.value && !ruleRows.length" state="loading" :rows="5" />

                <ul v-else class="rules">
                    <li v-for="entry in ruleRows" :key="entry.type" class="rules__item">
                        <div class="rules__text">
                            <p class="rules__name">{{ locale === 'ar' ? entry.name_ar ?? entry.name : entry.name }}</p>
                            <p class="t-body-sm rules__hint">
                                {{ entry.configurable === false ? t('notifications.alwaysOn') : entry.description ?? '' }}
                            </p>
                        </div>

                        <div class="rules__controls">
                            <UiInput
                                v-if="thresholdFields(entry).includes('threshold_amount')"
                                v-model="draftFor(entry).threshold_amount"
                                inputmode="decimal"
                                numeric
                                class="rules__threshold"
                                :placeholder="t('notifications.threshold')"
                            />
                            <UiInput
                                v-if="thresholdFields(entry).includes('threshold_qty')"
                                v-model="draftFor(entry).threshold_qty"
                                inputmode="decimal"
                                numeric
                                class="rules__threshold"
                                :placeholder="t('inventory.quantity')"
                            />
                            <UiInput
                                v-if="thresholdFields(entry).includes('threshold_days')"
                                v-model="draftFor(entry).threshold_days"
                                inputmode="numeric"
                                numeric
                                class="rules__threshold"
                                :placeholder="t('inventory.daysRemaining')"
                            />
                            <UiButton v-if="thresholdFields(entry).length" size="sm" @click="saveRule(entry)">
                                {{ t('app.save') }}
                            </UiButton>
                            <UiSwitch
                                :model-value="Boolean(entry.enabled)"
                                :disabled="entry.configurable === false"
                                :label="t('notifications.enabled')"
                                @update:model-value="saveRule(entry, { enabled: $event })"
                            />
                        </div>
                    </li>
                </ul>
            </UiCard>
        </template>
    </PageBody>
</template>

<style scoped>
.feed { list-style: none; margin: 0; padding: 0; }
.feed__item {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    padding: 14px 20px;
    border-bottom: 1px solid var(--border);
}
.feed__item:last-child { border-bottom: 0; }
.feed__item--unread { background: var(--brand-50); }
.feed__body { flex: 1; min-width: 0; }
.feed__title { margin: 0; font-weight: 600; font-size: 14px; }
.feed__text { margin: 2px 0 0; color: var(--text-muted); }
.feed__time { color: var(--text-subtle); flex-shrink: 0; }
.feed__note {
    margin: 4px 0 0;
    padding: 4px 8px;
    border-inline-start: 2px solid var(--warning);
    background: var(--warning-tint);
    color: var(--text-muted);
    border-radius: 0 var(--radius-sm, 4px) var(--radius-sm, 4px) 0;
}
.rules { list-style: none; margin: 0; padding: 0; }
.rules__item {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    padding: 12px 0;
    border-bottom: 1px solid var(--border);
    flex-wrap: wrap;
}
.rules__item:last-child { border-bottom: 0; }
.rules__text { flex: 1; min-width: 200px; }
.rules__name { margin: 0; font-weight: 600; font-size: 14px; }
.rules__hint { margin: 2px 0 0; color: var(--text-muted); }
.rules__controls { display: flex; align-items: center; gap: 10px; }
.rules__threshold { width: 120px; }
</style>
